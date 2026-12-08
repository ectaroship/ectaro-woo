<?php
/**
 * EC-1623: REST settings group "ectaroship" so Ectaroship's server can push the connection key with the store's own
 * WooCommerce REST key: PUT /wc/v3/settings/ectaroship/ectaroship_connection_key {"value": "<64 hex>"} (manage_woocommerce).
 * Only connection_key is exposed (plan §7 row 4); the API base is a wp-config constant, never REST-writable.
 */
defined('ABSPATH') || exit;

add_filter('woocommerce_settings_groups', function ($groups) {
    $groups[] = ['id' => 'ectaroship', 'label' => 'Ectaroship', 'description' => '', 'parent_id' => '', 'sub_groups' => []];
    return $groups;
});

add_filter('woocommerce_settings-ectaroship', function ($settings) {
    $settings[] = [
        'id'          => 'ectaroship_connection_key', // must equal option_key: WC_Admin_Settings::save_fields reads the value by id (WC 11.3.1)
        'option_key'  => 'ectaroship_connection_key',
        'label'       => 'Connection key',
        'description' => '',
        'type'        => 'password',
        'default'     => '',
    ];
    return $settings;
});
