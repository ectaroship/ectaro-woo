<?php
/**
 * Plugin Name:       Ectaro
 * Plugin URI:        https://github.com/ectaroship/ectaro-woo
 * Description:       Live Ectaroship shipping rates and pickup point selection at checkout.
 * Version:           0.1.2
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Ectaro
 * Author URI:        https://ectaroship.nl
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ectaro
 * Domain Path:       /languages
 * WC requires at least: 8.0
 * WC tested up to:   11.3
 *
 * @package Ectaroship
 */

defined( 'ABSPATH' ) || exit;

define( 'ECTAROSHIP_VERSION', '0.1.2' );
define( 'ECTAROSHIP_FILE', __FILE__ );
define( 'ECTAROSHIP_MIN_WC', '8.0' );

// HPOS + Checkout block compatibility declarations.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

/**
 * Activation only sets a one-shot flag. The hello to Ectaroship is sent on the next admin page load, after the
 * user's Activate click (see Ectaroship_Settings::maybe_send_hello()).
 */
register_activation_hook(
	__FILE__,
	function () {
		update_option( 'ectaroship_hello_pending', 1, false );
	}
);

/**
 * Translations: WordPress loads the ones from translate.wordpress.org itself (language packs in wp-content/languages/
 * plugins/). Only when no language pack exists for the current locale, load the .mo bundled in languages/, so the
 * bundled NL/DE/FR/TR keep working. (load_plugin_textdomain() is discouraged for wordpress.org-hosted plugins.)
 */
add_action(
	'init',
	function () {
		$locale = determine_locale();
		if ( file_exists( WP_LANG_DIR . '/plugins/ectaro-' . $locale . '.mo' ) ) {
			return;
		}
		$mofile = plugin_dir_path( __FILE__ ) . 'languages/ectaro-' . $locale . '.mo';
		if ( file_exists( $mofile ) ) {
			load_textdomain( 'ectaro', $mofile, $locale );
		}
	}
);

/**
 * Is WooCommerce active and recent enough?
 *
 * @return bool
 */
function ectaroship_wc_ok() {
	return defined( 'WC_VERSION' ) && version_compare( WC_VERSION, ECTAROSHIP_MIN_WC, '>=' );
}

/**
 * Admin notice when WooCommerce is missing or too old. The plugin stays inert.
 */
function ectaroship_wc_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	/* translators: %s: minimum WooCommerce version */
	$text = sprintf( __( 'Ectaro for WooCommerce needs WooCommerce %s or newer and is inactive until then.', 'ectaro' ), ECTAROSHIP_MIN_WC );
	echo '<div class="notice notice-error"><p>' . esc_html( $text ) . '</p></div>';
}

/**
 * Does the shipping zone matching this package have an enabled Ectaroship method?
 *
 * @param array $package Shipping package.
 * @return bool
 */
function ectaroship_package_has_method( $package ) {
	if ( ! class_exists( 'WC_Shipping_Zones' ) ) {
		return false;
	}
	$zone = WC_Shipping_Zones::get_zone_matching_package( $package );
	foreach ( $zone->get_shipping_methods( true ) as $method ) {
		if ( 'ectaroship' === $method->id ) {
			return true;
		}
	}
	return false;
}

/**
 * Load the plugin once WooCommerce is there. Idempotent.
 *
 * @return bool True when the plugin is active.
 */
function ectaroship_load() {
	static $loaded = false;
	if ( $loaded ) {
		return true;
	}
	if ( ! ectaroship_wc_ok() ) {
		return false;
	}
	$loaded = true;

	require_once __DIR__ . '/includes/helpers.php';
	require_once __DIR__ . '/includes/class-ectaroship-api.php';
	require_once __DIR__ . '/includes/class-ectaroship-settings.php';
	require_once __DIR__ . '/includes/pickup.php';
	require_once __DIR__ . '/includes/settings-rest.php';

	Ectaroship_Settings::init();

	add_action(
		'woocommerce_shipping_init',
		function () {
			require_once __DIR__ . '/includes/class-ectaroship-shipping-method.php';
		}
	);

	add_filter(
		'woocommerce_shipping_methods',
		function ( $methods ) {
			$methods['ectaroship'] = 'Ectaroship_Shipping_Method';
			return $methods;
		}
	);

	// WooCommerce caches package rates by a hash of the package. Put the context and the on/off switch in the package so
	// rates calculated on the cart page (no pickup points) are not reused at checkout, and switched-off rates disappear.
	add_filter(
		'woocommerce_cart_shipping_packages',
		function ( $packages ) {
			$context = Ectaroship_Api::context();
			foreach ( $packages as $i => $package ) {
				// Only packages whose zone has an Ectaroship method: other methods keep their cached rates.
				if ( ectaroship_package_has_method( $package ) ) {
					$packages[ $i ]['ectaroship_context'] = $context;
					// The switch is part of the hash too: turning rates off or on (here or from the panel) must not reuse
					// rates WooCommerce already cached in the session for the same cart and address.
					$packages[ $i ]['ectaroship_on'] = Ectaroship_Api::checkout_enabled() ? 1 : 0;
				}
			}
			return $packages;
		}
	);

	add_filter(
		'plugin_action_links_' . plugin_basename( __FILE__ ),
		function ( $links ) {
			$url = admin_url( 'admin.php?page=wc-settings&tab=shipping&section=ectaroship-connection' );
			array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'ectaro' ) . '</a>' );
			return $links;
		}
	);
	return true;
}

// WooCommerce Blocks boots before plugins_loaded, so this hook has to be registered at file load.
add_action(
	'woocommerce_blocks_loaded',
	function () {
		if ( ectaroship_load() ) {
			ectaroship_register_block_callback();
		}
	}
);

add_action(
	'plugins_loaded',
	function () {
		if ( ! ectaroship_load() ) {
			add_action( 'admin_notices', 'ectaroship_wc_notice' );
		}
	},
	20
);
