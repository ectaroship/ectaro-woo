<?php
/**
 * Plugin Name:       Ectaroship for WooCommerce
 * Plugin URI:        https://ectaroship.nl
 * Description:       Live Ectaroship shipping rates and pickup point selection at checkout.
 * Version:           0.1.0-spike
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Ectaro
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ectaroship
 * WC requires at least: 8.0
 *
 * EC-1623 SPIKE: mock rates only. Proves (1) our rates show in classic + block checkout,
 * (2) a pickup point can be chosen in both, (3) the point lands in order meta.
 */

defined('ABSPATH') || exit;

define('ECTAROSHIP_VERSION', '0.1.0-spike');
define('ECTAROSHIP_FILE', __FILE__);

// HPOS + Checkout block compatibility declarations.
add_action('before_woocommerce_init', function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
    }
});

add_action('woocommerce_shipping_init', function () {
    require_once __DIR__ . '/includes/class-ectaroship-shipping-method.php';
});

add_filter('woocommerce_shipping_methods', function ($methods) {
    $methods['ectaroship'] = 'Ectaroship_Shipping_Method';
    return $methods;
});

require_once __DIR__ . '/includes/pickup.php';
require_once __DIR__ . '/includes/settings-rest.php';
