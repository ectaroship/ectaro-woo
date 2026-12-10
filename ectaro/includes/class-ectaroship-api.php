<?php
/**
 * Ectaroship API client: connection key, API base, request, cache and circuit breaker.
 *
 * @package Ectaroship
 */

defined( 'ABSPATH' ) || exit;

/**
 * Talks to the Ectaroship rates endpoint. Never throws.
 */
class Ectaroship_Api {

	const OPT_KEY        = 'ectaroship_connection_key';
	const OPT_MAP        = 'ectaroship_map';
	const OPT_LAST_CALL  = 'ectaroship_last_call';
	const T_DOWN         = 'ectaroship_api_down';
	const T_FAILS        = 'ectaroship_api_fails';
	const OPT_HELLO      = 'ectaroship_hello_pending';
	const OPT_CHECKOUT   = 'ectaroship_checkout_enabled';
	const TIMEOUT        = 5;
	const TTL_CAP        = 600;
	const EMPTY_TTL      = 60;
	const CONTEXT_HEADER = 'HTTP_X_ECTAROSHIP_CONTEXT';

	/**
	 * API base without trailing slash. Constant ECTAROSHIP_API_BASE (wp-config.php) wins.
	 *
	 * @return string
	 */
	public static function api_base() {
		$base = 'https://api.ectaro.com';
		if ( defined( 'ECTAROSHIP_API_BASE' ) && is_string( ECTAROSHIP_API_BASE ) && '' !== trim( ECTAROSHIP_API_BASE ) ) {
			$base = trim( ECTAROSHIP_API_BASE );
		}
		return untrailingslashit( $base );
	}

	/**
	 * The stored connection key, or '' when missing / malformed.
	 *
	 * @return string
	 */
	public static function connection_key() {
		$key = get_option( self::OPT_KEY, '' );
		return ectaroship_is_valid_key( $key ) ? strtolower( $key ) : '';
	}

	/**
	 * Tell Ectaroship the plugin is installed on this store ("hello"). Only ever called after an explicit click
	 * (Connect in the admin notice, or the Try again button on the settings page). The answer is 202 without a body: if the store is already connected,
	 * Ectaroship pushes the connection key into this store through the plugin's REST settings; the plugin never
	 * receives a key in the response.
	 *
	 * @param bool $blocking Wait for the answer or fire and forget.
	 * @return bool True when the request was accepted (non-blocking: when it was handed off without error).
	 */
	public static function send_hello( $blocking ) {
		$response = wp_remote_post(
			self::api_base() . '/platform/v1/callback/woocommerce_plugin_hello',
			array(
				'timeout'  => self::TIMEOUT,
				'blocking' => (bool) $blocking,
				'headers'  => array(
					'Content-Type'        => 'application/json',
					'X-Ectaroship-Plugin' => ECTAROSHIP_VERSION,
				),
				'body'     => wp_json_encode( array( 'shop' => home_url() ) ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return false;
		}
		return ! $blocking || 202 === (int) wp_remote_retrieve_response_code( $response );
	}

	/**
	 * Switch "show Ectaroship rates at checkout" in Ectaroship. Only ever called after a user click on the switch.
	 * Sends the connection key, the store URL and the wanted value.
	 *
	 * @param bool $enabled Wanted state.
	 * @return bool|null The state Ectaroship confirmed, or null on any failure.
	 */
	public static function set_checkout_enabled( $enabled ) {
		$key = self::connection_key();
		if ( '' === $key ) {
			return null;
		}
		$response = wp_remote_post(
			self::api_base() . '/platform/v1/callback/woocommerce_checkout_toggle',
			array(
				'timeout' => 10,
				'headers' => array(
					'Content-Type'        => 'application/json',
					'X-Ectaroship-Plugin' => ECTAROSHIP_VERSION,
				),
				'body'    => wp_json_encode(
					array(
						'key'     => $key,
						'shop'    => home_url(),
						'enabled' => (bool) $enabled,
					)
				),
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) || ! isset( $data['enabled'] ) || ! is_bool( $data['enabled'] ) ) {
			return null;
		}
		return $data['enabled'];
	}

	/**
	 * Has the merchant switched Ectaroship rates off at checkout? (Option never set = on.)
	 *
	 * @return bool
	 */
	public static function checkout_enabled() {
		return 'no' !== get_option( self::OPT_CHECKOUT, '' );
	}

	/**
	 * Is the breaker open (API considered down)?
	 *
	 * @return bool
	 */
	public static function is_down() {
		return (bool) get_transient( self::T_DOWN );
	}

	/**
	 * Reset the breaker and the last-call status (used when the key changes).
	 */
	public static function reset_state() {
		delete_transient( self::T_DOWN );
		delete_transient( self::T_FAILS );
		delete_option( self::OPT_LAST_CALL );
	}

	/**
	 * Context of this calculation: "checkout" on the checkout page / checkout block requests, else "cart".
	 *
	 * @return string
	 */
	public static function context() {
		if ( function_exists( 'is_checkout' ) && is_checkout() && ! self::is_store_api_request() ) {
			return 'checkout';
		}
		if ( self::is_store_api_request() ) {
			$route = self::rest_route();
			if ( '/wc/store/v1/checkout' === substr( $route, 0, 21 ) || '/wc/store/checkout' === substr( $route, 0, 18 ) ) {
				return 'checkout';
			}
			// Cart updates made by the checkout block: pickup-blocks.js (loaded only on the block checkout page) adds the
			// header X-Ectaroship-Context: checkout to every Store API request. No Referer guessing.
			if ( isset( $_SERVER[ self::CONTEXT_HEADER ] ) && 'checkout' === sanitize_text_field( wp_unslash( $_SERVER[ self::CONTEXT_HEADER ] ) ) ) {
				return 'checkout';
			}
			return 'cart';
		}
		if ( defined( 'WOOCOMMERCE_CHECKOUT' ) && WOOCOMMERCE_CHECKOUT ) {
			return 'checkout';
		}
		return 'cart';
	}

	/**
	 * Is this a WooCommerce Store API request?
	 *
	 * @return bool
	 */
	private static function is_store_api_request() {
		return 0 === strpos( self::rest_route(), '/wc/store' );
	}

	/**
	 * Current REST route (pretty permalinks or ?rest_route=), or ''.
	 *
	 * @return string
	 */
	private static function rest_route() {
		if ( ! defined( 'REST_REQUEST' ) || ! REST_REQUEST ) {
			return '';
		}
		if ( ! empty( $GLOBALS['wp']->query_vars['rest_route'] ) ) {
			return '/' . ltrim( (string) $GLOBALS['wp']->query_vars['rest_route'], '/' );
		}
		if ( isset( $_GET['rest_route'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return '/' . ltrim( sanitize_text_field( wp_unslash( $_GET['rest_route'] ) ), '/' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$pos  = strpos( $path, '/' . rest_get_url_prefix() . '/' );
		return false === $pos ? '' : substr( $path, $pos + strlen( rest_get_url_prefix() ) + 1 );
	}

	/**
	 * Get the rates answer for this request body: from cache, or from the API.
	 *
	 * @param string $key  Connection key.
	 * @param array  $body Request body.
	 * @return array|null array( rates, map, ttlSeconds ) or null (failure / breaker open).
	 */
	public static function rates( $key, array $body ) {
		if ( self::is_down() ) {
			return null;
		}
		$cache_key = ectaroship_cache_key( $key, $body );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) && isset( $cached['rates'] ) ) {
			return $cached;
		}

		$answer = self::call( $key, $body );
		if ( null === $answer ) {
			return null;
		}
		$ttl = isset( $answer['ttlSeconds'] ) && is_numeric( $answer['ttlSeconds'] ) ? (int) $answer['ttlSeconds'] : 60;
		$ttl = min( $ttl, self::TTL_CAP );
		// An empty answer (rates off, non-EUR, no rate for the destination, rate limit) is cached only briefly so a
		// cart change does not cost a blocking call each time. Transport errors never get here (call() returns null).
		if ( empty( $answer['rates'] ) ) {
			$ttl = min( $ttl, self::EMPTY_TTL );
		}
		if ( $ttl > 0 ) {
			set_transient( $cache_key, $answer, $ttl );
		}
		return $answer;
	}

	/**
	 * One real call. Records the outcome, feeds the breaker.
	 *
	 * @param string $key  Connection key.
	 * @param array  $body Request body.
	 * @return array|null
	 */
	private static function call( $key, array $body ) {
		$url      = self::api_base() . '/v3/woocommerce/shipping-rates/' . rawurlencode( $key );
		$response = wp_remote_post(
			$url,
			array(
				'timeout' => self::TIMEOUT,
				'headers' => array(
					'Content-Type'        => 'application/json',
					'X-Ectaroship-Plugin' => ECTAROSHIP_VERSION,
				),
				'body'    => wp_json_encode( $body ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return self::failed( $response->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			/* translators: %d: HTTP status code */
			return self::failed( sprintf( __( 'HTTP status %d', 'ectaro' ), $code ) );
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) || ! isset( $data['rates'] ) || ! is_array( $data['rates'] ) ) {
			return self::failed( __( 'Unreadable answer', 'ectaro' ) );
		}

		$map = ectaroship_clean_map( isset( $data['map'] ) ? $data['map'] : null );
		if ( $map ) {
			update_option( self::OPT_MAP, $map, false );
		}
		update_option(
			self::OPT_LAST_CALL,
			array(
				'ok'   => true,
				'time' => time(),
				'msg'  => '',
			),
			false
		);
		delete_transient( self::T_FAILS );

		return array(
			'rates'      => $data['rates'],
			'map'        => $map,
			'ttlSeconds' => isset( $data['ttlSeconds'] ) ? $data['ttlSeconds'] : null,
		);
	}

	/**
	 * Record a failure and maybe open the breaker.
	 *
	 * @param string $message Reason (stored for the settings page).
	 * @return null
	 */
	private static function failed( $message ) {
		update_option(
			self::OPT_LAST_CALL,
			array(
				'ok'   => false,
				'time' => time(),
				'msg'  => wp_strip_all_tags( (string) $message ),
			),
			false
		);
		list( $state, $trip ) = ectaroship_breaker_next( get_transient( self::T_FAILS ), time(), 60 );
		set_transient( self::T_FAILS, $state, max( 1, 60 - ( time() - $state['t'] ) ) );
		if ( $trip ) {
			set_transient( self::T_DOWN, 1, 60 );
		}
		return null;
	}

	/**
	 * Map settings for the pickers (last good answer, else the OSM default).
	 *
	 * @return array
	 */
	public static function map_settings() {
		$map = ectaroship_clean_map( get_option( self::OPT_MAP ) );
		if ( $map ) {
			return $map;
		}
		return array(
			'tileUrl'     => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
			'attribution' => '© OpenStreetMap contributors',
		);
	}
}
