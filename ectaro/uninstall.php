<?php
/**
 * Remove all Ectaroship options and transients on uninstall.
 *
 * @package Ectaroship
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

delete_option( 'ectaroship_connection_key' );
delete_option( 'ectaroship_map' );
delete_option( 'ectaroship_last_call' );
delete_option( 'ectaroship_hello_pending' );
delete_option( 'ectaroship_checkout_enabled' );
delete_option( 'woocommerce_ectaroship_settings' );
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'woocommerce_ectaroship_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

// Cached rate answers and the circuit breaker (transients and their timeouts).
// phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_ectaroship_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_ectaroship_' ) . '%',
		$wpdb->esc_like( '_site_transient_ectaroship_' ) . '%',
		$wpdb->esc_like( '_site_transient_timeout_ectaroship_' ) . '%'
	)
);
