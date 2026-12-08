<?php
/**
 * EC-1623 spike: pickup point choice for both checkouts.
 *
 * One store for the choice: the WC session key `ectaroship_pickup` ({rateId, carrier, id, alias, name, ...}).
 * - Block checkout: assets/pickup-blocks.js -> extensionCartUpdate(namespace 'ectaroship') -> session.
 * - Classic checkout: a <select> under the rate -> posted with the form -> session at checkout.
 * At order creation the choice is copied to order meta `_ectaroship_pickup` (JSON) when the chosen rate is
 * the pickup rate it was made for; otherwise nothing is written (label falls back to the nearest point).
 */
defined('ABSPATH') || exit;

const ECTAROSHIP_PICKUP_SESSION = 'ectaroship_pickup';

/** Points of a rate, from its meta. */
function ectaroship_rate_points($rate): array
{
    $meta = $rate->get_meta_data();
    if (empty($meta['ect_points'])) {
        return [];
    }
    $points = json_decode($meta['ect_points'], true);
    return is_array($points) ? $points : [];
}

/** Keep the internal meta out of order item displays. */
add_filter('woocommerce_hidden_order_itemmeta', function ($hidden) {
    return array_merge($hidden, ['ect_service_id', 'ect_pickup_carrier', 'ect_points']);
});

/* ---------- Block checkout ---------- */

add_action('woocommerce_blocks_loaded', function () {
    if (function_exists('woocommerce_store_api_register_update_callback')) {
        woocommerce_store_api_register_update_callback([
            'namespace' => 'ectaroship',
            'callback'  => function ($data) {
                WC()->session->set(ECTAROSHIP_PICKUP_SESSION, ectaroship_clean_choice($data));
            },
        ]);
    }
});

add_action('wp_enqueue_scripts', function () {
    if (!function_exists('is_checkout') || !is_checkout()) {
        return;
    }
    wp_enqueue_script(
        'ectaroship-pickup-blocks',
        plugins_url('assets/pickup-blocks.js', ECTAROSHIP_FILE),
        ['wp-plugins', 'wp-element', 'wp-data', 'wc-blocks-checkout'],
        ECTAROSHIP_VERSION,
        true
    );
    wp_enqueue_style('ectaroship-pickup', plugins_url('assets/pickup.css', ECTAROSHIP_FILE), [], ECTAROSHIP_VERSION);
});

add_action('woocommerce_store_api_checkout_update_order_from_request', function ($order) {
    ectaroship_write_order_pickup($order, WC()->session ? WC()->session->get(ECTAROSHIP_PICKUP_SESSION) : null);
}, 10, 1);

/* ---------- Classic checkout ---------- */

add_action('woocommerce_after_shipping_rate', function ($rate) {
    if (!is_checkout() || has_block('woocommerce/checkout')) {
        return;
    }
    $chosen = WC()->session ? (array) WC()->session->get('chosen_shipping_methods') : [];
    if (!in_array($rate->get_id(), $chosen, true)) {
        return;
    }
    $points = ectaroship_rate_points($rate);
    if (!$points) {
        return;
    }
    $saved = WC()->session->get(ECTAROSHIP_PICKUP_SESSION);
    echo '<div class="ectaroship-pickup"><label for="ectaroship_pickup">' . esc_html__('Pickup point', 'ectaroship') . '</label>';
    echo '<select name="ectaroship_pickup" id="ectaroship_pickup">';
    foreach ($points as $p) {
        $value = wp_json_encode(['rateId' => $rate->get_id(), 'carrier' => $rate->get_meta_data()['ect_pickup_carrier'] ?? ''] + $p);
        $sel   = ($saved && ($saved['id'] ?? '') === $p['id']) ? ' selected' : '';
        printf('<option value="%s"%s>%s</option>', esc_attr($value), $sel,
            esc_html(sprintf('%s, %s %s, %s (%.1f km)', $p['name'], $p['street'], $p['houseNo'], $p['city'], $p['distanceKm'] ?? 0)));
    }
    echo '</select></div>';
});

add_action('woocommerce_checkout_create_order', function ($order) {
    if (empty($_POST['ectaroship_pickup'])) { // phpcs:ignore WordPress.Security.NonceVerification -- WC verified the checkout nonce
        return;
    }
    $choice = ectaroship_clean_choice(json_decode(wp_unslash($_POST['ectaroship_pickup']), true)); // phpcs:ignore
    ectaroship_write_order_pickup($order, $choice);
});

/* ---------- Shared ---------- */

function ectaroship_clean_choice($data): ?array
{
    if (!is_array($data) || empty($data['id']) || empty($data['rateId'])) {
        return null;
    }
    $keys = ['rateId', 'carrier', 'id', 'alias', 'name', 'street', 'houseNo', 'postalCode', 'city', 'countryCode'];
    $out  = [];
    foreach ($keys as $k) {
        $out[$k] = isset($data[$k]) ? sanitize_text_field((string) $data[$k]) : '';
    }
    return $out;
}

function ectaroship_write_order_pickup(WC_Order $order, ?array $choice): void
{
    $order->delete_meta_data('_ectaroship_pickup');
    if (!$choice) {
        return;
    }
    foreach ($order->get_shipping_methods() as $item) {
        $rateId = $item->get_method_id() . ':' . $item->get_instance_id() . ':' . $item->get_meta('ect_service_id');
        if ($item->get_method_id() === 'ectaroship' && $item->get_meta('ect_pickup_carrier') !== ''
            && $choice['rateId'] === $rateId) {
            $order->update_meta_data('_ectaroship_pickup', wp_json_encode($choice));
            return;
        }
    }
}
