<?php
/**
 * REST settings group "ectaroship" so Ectaroship's server can push the connection key with the store's own
 * WooCommerce REST key: PUT /wc/v3/settings/ectaroship/ectaroship_connection_key {"value": "<64 hex>"} (manage_woocommerce).
 * Only connection_key is exposed; the API base is a wp-config constant, never REST-writable.
 *
 * @package Ectaroship
 */

defined( 'ABSPATH' ) || exit;

add_filter(
	'woocommerce_settings_groups',
	function ( $groups ) {
		$groups[] = array(
			'id'          => 'ectaroship',
			'label'       => __( 'Ectaroship', 'ectaro' ),
			'description' => '',
			'parent_id'   => '',
			'sub_groups'  => array(),
		);
		return $groups;
	}
);

add_filter(
	'woocommerce_settings-ectaroship',
	function ( $settings ) {
		$settings[] = array(
			'id'          => 'ectaroship_connection_key', // Must equal option_key: WC_Admin_Settings::save_fields reads the value by id (WC 11.3.1).
			'option_key'  => 'ectaroship_connection_key',
			'label'       => __( 'Connection key', 'ectaro' ),
			'description' => '',
			'type'        => 'password',
			'default'     => '',
		);
		$settings[] = array(
			'id'          => 'ectaroship_checkout_enabled', // The id is the option_key, same trap as above.
			'option_key'  => 'ectaroship_checkout_enabled',
			'label'       => __( 'Show Ectaroship rates at checkout', 'ectaro' ),
			'description' => '',
			'type'        => 'select',
			'options'     => array(
				'yes' => 'yes',
				'no'  => 'no',
			),
			'default'     => '',
		);
		return $settings;
	}
);

add_filter(
	'woocommerce_admin_settings_sanitize_option_ectaroship_checkout_enabled',
	function ( $value ) {
		return ectaroship_clean_yes_no( $value );
	}
);

/**
 * Never return the key itself over REST (a read-only WooCommerce REST key could read it): only a mask with its last
 * 4 characters. Ectaroship's server only checks that a value is there after its PUT.
 */
add_filter(
	'rest_request_after_callbacks',
	function ( $response, $handler, $request ) {
		if ( ! $response instanceof WP_REST_Response || ! ectaroship_is_settings_group_request( (string) $request->get_route(), $request['group_id'] ) ) {
			return $response;
		}
		$data = $response->get_data();
		if ( isset( $data['id'] ) ) {
			$data = ectaroship_mask_setting( $data );
		} elseif ( is_array( $data ) ) {
			$data = array_map( 'ectaroship_mask_setting', $data );
		}
		$response->set_data( $data );
		return $response;
	},
	10,
	3
);

/**
 * Mask the value of the connection key setting.
 *
 * @param mixed $setting One setting as the REST API returns it.
 * @return mixed
 */
function ectaroship_mask_setting( $setting ) {
	if ( is_array( $setting ) && isset( $setting['id'], $setting['value'] ) && 'ectaroship_connection_key' === $setting['id'] && is_string( $setting['value'] ) && '' !== $setting['value'] ) {
		$setting['value'] = str_repeat( '*', 8 ) . substr( $setting['value'], -4 );
	}
	return $setting;
}
