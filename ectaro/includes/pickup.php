<?php
/**
 * Pickup point choice for both checkouts.
 *
 * The browser only ever sends { rateId, id }. At order creation the point is rebuilt from the SERVER's answer
 * (the ect_points meta of the order's shipping item, copied from the rate) and written to the order meta
 * `_ectaroship_pickup`; an id that is not in that list writes nothing. The point list is then removed from the item.
 *
 * - Block checkout: assets/pickup-blocks.js -> extensionCartUpdate (namespace "ectaroship") -> WC session.
 * - Classic checkout: assets/pickup-classic.js -> hidden field "ectaroship_pickup" posted with the form.
 *
 * @package Ectaroship
 */

defined( 'ABSPATH' ) || exit;

const ECTAROSHIP_PICKUP_SESSION = 'ectaroship_pickup';

/**
 * Points of a rate, from its meta.
 *
 * @param WC_Shipping_Rate $rate Rate.
 * @return array
 */
function ectaroship_rate_points( $rate ) {
	$meta = $rate->get_meta_data();
	if ( empty( $meta['ect_points'] ) ) {
		return array();
	}
	$points = json_decode( $meta['ect_points'], true );
	return is_array( $points ) ? $points : array();
}

/**
 * Keep the internal meta out of order item displays.
 */
add_filter(
	'woocommerce_hidden_order_itemmeta',
	function ( $hidden ) {
		return array_merge( $hidden, array( 'ect_service_id', 'ect_pickup_carrier', 'ect_points' ) );
	}
);

/**
 * Reduce a browser choice to { rateId, id }.
 *
 * @param mixed $data Decoded browser data.
 * @return array|null
 */
function ectaroship_clean_choice( $data ) {
	if ( ! is_array( $data ) || empty( $data['id'] ) || empty( $data['rateId'] ) || ! is_scalar( $data['id'] ) || ! is_scalar( $data['rateId'] ) ) {
		return null;
	}
	return array(
		'rateId' => sanitize_text_field( (string) $data['rateId'] ),
		'id'     => sanitize_text_field( (string) $data['id'] ),
	);
}

/**
 * Write _ectaroship_pickup (rebuilt from the server list) and strip ect_points from the order's shipping items.
 *
 * @param WC_Order   $order  Order being created.
 * @param array|null $choice Browser choice { rateId, id }.
 */
function ectaroship_write_order_pickup( $order, $choice ) {
	$order->delete_meta_data( '_ectaroship_pickup' );
	foreach ( $order->get_shipping_methods() as $item ) {
		if ( 'ectaroship' !== $item->get_method_id() ) {
			continue;
		}
		$rate_id = $item->get_method_id() . ':' . $item->get_instance_id() . ':' . $item->get_meta( 'ect_service_id' );
		$point   = ectaroship_rebuild_point( $choice, $rate_id, (string) $item->get_meta( 'ect_pickup_carrier' ), (string) $item->get_meta( 'ect_points' ) );
		if ( $point ) {
			$order->update_meta_data( '_ectaroship_pickup', wp_json_encode( $point ) );
		}
		// S1: the full point list does not belong on the order.
		$item->delete_meta_data( 'ect_points' );
		if ( $item->get_id() ) {
			$item->save_meta_data();
		}
	}
}

/* ---------- Assets (both checkouts) ---------- */

/**
 * Is the checkout page the Checkout block? The page content first (has_block), then WooCommerce's own detection
 * (CartCheckoutUtils, which also looks at the block theme's checkout template).
 *
 * @return bool
 */
function ectaroship_is_block_checkout() {
	if ( function_exists( 'has_block' ) && has_block( 'woocommerce/checkout' ) ) {
		return true;
	}
	$utils = '\\Automattic\\WooCommerce\\Blocks\\Utils\\CartCheckoutUtils';
	return class_exists( $utils ) && method_exists( $utils, 'is_checkout_block_default' ) && (bool) $utils::is_checkout_block_default();
}

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_wc_endpoint_url( 'order-received' ) ) {
			return;
		}
		$is_block = ectaroship_is_block_checkout();
		$url      = plugins_url( 'assets/', ECTAROSHIP_FILE );

		wp_enqueue_style( 'ectaroship-leaflet', $url . 'vendor/leaflet/leaflet.css', array(), '1.9.4' );
		wp_enqueue_style( 'ectaroship-pickup', $url . 'pickup.css', array( 'ectaroship-leaflet' ), ectaroship_asset_ver( 'pickup.css' ) );
		wp_register_script( 'ectaroship-leaflet', $url . 'vendor/leaflet/leaflet.js', array(), '1.9.4', true );
		wp_register_script( 'ectaroship-picker', $url . 'pickup-modal.js', array( 'ectaroship-leaflet' ), ectaroship_asset_ver( 'pickup-modal.js' ), true );
		wp_localize_script(
			'ectaroship-picker',
			'ectaroshipPickup',
			array(
				'map'      => Ectaroship_Api::map_settings(),
				'carriers' => array(
					'dpd'    => $url . 'carriers/dpd.png',
					'postnl' => $url . 'carriers/postnl.png',
				),
				'strings'  => array(
					'pickupPoint'  => __( 'Pickup point', 'ectaro' ),
					'change'       => __( 'Change', 'ectaro' ),
					'chooseTitle'  => __( 'Choose a pickup point', 'ectaro' ),
					'choose'       => __( 'Choose this pickup point', 'ectaro' ),
					'close'        => __( 'Close', 'ectaro' ),
					'list'         => __( 'Pickup points', 'ectaro' ),
					'map'          => __( 'Map of pickup points', 'ectaro' ),
					'enterAddress' => __( 'Enter your address to see the pickup points near you.', 'ectaro' ),
					'nearest'      => __( 'Nearest', 'ectaro' ),
					/* translators: %s: distance in kilometres, e.g. 0.4 */
					'distance'     => __( '%s km', 'ectaro' ),
					/* translators: %s: pickup point name */
					'changeFor'    => __( 'Change pickup point: %s', 'ectaro' ),
				),
			)
		);

		if ( $is_block ) {
			wp_enqueue_script(
				'ectaroship-pickup-blocks',
				$url . 'pickup-blocks.js',
				array( 'wp-plugins', 'wp-element', 'wp-data', 'wp-api-fetch', 'wc-blocks-checkout', 'ectaroship-picker' ),
				ectaroship_asset_ver( 'pickup-blocks.js' ),
				true
			);
		} else {
			wp_enqueue_script( 'ectaroship-pickup-classic', $url . 'pickup-classic.js', array( 'jquery', 'ectaroship-picker' ), ectaroship_asset_ver( 'pickup-classic.js' ), true );
		}
	}
);

/* ---------- Block checkout ---------- */

/**
 * Register the update callback the block picker talks to. Called from the main file on woocommerce_blocks_loaded
 * (that action fires before plugins_loaded, so it must be hooked when the plugin file loads).
 */
function ectaroship_register_block_callback() {
	if ( function_exists( 'woocommerce_store_api_register_update_callback' ) ) {
		woocommerce_store_api_register_update_callback(
			array(
				'namespace' => 'ectaroship',
				'callback'  => function ( $data ) {
					if ( WC()->session ) {
						WC()->session->set( ECTAROSHIP_PICKUP_SESSION, ectaroship_clean_choice( $data ) );
					}
				},
			)
		);
	}
}

add_action(
	'woocommerce_store_api_checkout_update_order_from_request',
	function ( $order ) {
		ectaroship_write_order_pickup( $order, WC()->session ? WC()->session->get( ECTAROSHIP_PICKUP_SESSION ) : null );
	},
	10,
	1
);

/* ---------- Classic checkout ---------- */

add_action(
	'woocommerce_after_shipping_rate',
	function ( $rate ) {
		if ( ! is_checkout() || ectaroship_is_block_checkout() || 'ectaroship' !== $rate->get_method_id() ) {
			return;
		}
		$chosen = WC()->session ? (array) WC()->session->get( 'chosen_shipping_methods' ) : array();
		if ( ! in_array( $rate->get_id(), $chosen, true ) ) {
			return;
		}
		$points  = ectaroship_rate_points( $rate );
		$carrier = isset( $rate->get_meta_data()['ect_pickup_carrier'] ) ? $rate->get_meta_data()['ect_pickup_carrier'] : '';
		if ( ! $points && '' === $carrier ) {
			return; // Not a pickup rate.
		}
		printf(
			'<div class="ectaroship-pickup ectaroship-pickup-classic" data-rate-id="%s" data-carrier="%s" data-points="%s"></div>',
			esc_attr( $rate->get_id() ),
			esc_attr( $carrier ),
			esc_attr( wp_json_encode( $points ) )
		);
	}
);

add_action(
	'woocommerce_checkout_create_order',
	function ( $order ) {
		$choice = null;
		if ( ! empty( $_POST['ectaroship_pickup'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified the checkout nonce.
			$choice = ectaroship_clean_choice( json_decode( sanitize_textarea_field( wp_unslash( $_POST['ectaroship_pickup'] ) ), true ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
		ectaroship_write_order_pickup( $order, $choice );
	}
);
