<?php
/**
 * WooCommerce > Settings > Shipping > Ectaroship.
 *
 * @package Ectaroship
 */

defined( 'ABSPATH' ) || exit;

/**
 * Connection status, "Connect" button and the manual connection key.
 */
class Ectaroship_Settings {

	const SECTION = 'ectaroship-connection'; // Not 'ectaroship': WooCommerce routes a section named like a shipping method id to that method's save handler.

	/**
	 * Hook in.
	 */
	public static function init() {
		add_filter( 'woocommerce_get_sections_shipping', array( __CLASS__, 'add_section' ) );
		add_filter( 'woocommerce_get_settings_shipping', array( __CLASS__, 'get_settings' ), 10, 2 );
		add_action( 'woocommerce_admin_field_ectaroship_logo', array( __CLASS__, 'render_logo' ) );
		add_action( 'woocommerce_admin_field_ectaroship_status', array( __CLASS__, 'render_status' ) );
		add_action( 'woocommerce_admin_field_ectaroship_api_base', array( __CLASS__, 'render_api_base' ) );
		add_filter( 'woocommerce_admin_settings_sanitize_option_' . Ectaroship_Api::OPT_KEY, array( __CLASS__, 'sanitize_key' ), 10, 3 );
		add_action( 'update_option_' . Ectaroship_Api::OPT_KEY, array( 'Ectaroship_Api', 'reset_state' ) );
		add_action( 'add_option_' . Ectaroship_Api::OPT_KEY, array( 'Ectaroship_Api', 'reset_state' ) );
	}

	/**
	 * Add the section tab.
	 *
	 * @param array $sections Sections.
	 * @return array
	 */
	public static function add_section( $sections ) {
		$sections[ self::SECTION ] = __( 'Ectaroship', 'ectaroship' );
		return $sections;
	}

	/**
	 * Fields of our section.
	 *
	 * @param array  $settings Settings.
	 * @param string $section  Current section.
	 * @return array
	 */
	public static function get_settings( $settings, $section ) {
		if ( self::SECTION !== $section ) {
			return $settings;
		}
		return array(
			array(
				'type' => 'ectaroship_logo',
				'id'   => 'ectaroship_logo',
			),
			array(
				'title' => __( 'Ectaroship', 'ectaroship' ),
				'type'  => 'title',
				'desc'  => __( 'Live shipping rates and pickup points from your Ectaroship account. After connecting, add "Ectaroship" as a shipping method to a shipping zone.', 'ectaroship' ),
				'id'    => 'ectaroship_connection_title',
			),
			array(
				'type' => 'ectaroship_status',
				'id'   => 'ectaroship_status',
			),
			array(
				'title'    => __( 'Connection key', 'ectaroship' ),
				'desc'     => __( 'Normally filled in automatically when you connect. Paste it here only if you were asked to (64 characters, 0-9 and a-f).', 'ectaroship' ),
				'desc_tip' => true,
				'id'       => Ectaroship_Api::OPT_KEY,
				'type'     => 'password',
				'default'  => '',
				'css'      => 'min-width:420px;',
			),
			array(
				'type' => 'ectaroship_api_base',
				'id'   => 'ectaroship_api_base',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'ectaroship_connection_title',
			),
		);
	}

	/**
	 * Logo at the top of the section (static file bundled with the plugin).
	 */
	public static function render_logo() {
		printf(
			'<p class="ectaroship-settings-logo"><img src="%s" alt="%s" width="114" height="50" style="height:50px;width:auto;"></p>',
			esc_url( plugins_url( 'assets/ectaroship-logo.svg', ECTAROSHIP_FILE ) ),
			esc_attr__( 'Ectaroship', 'ectaroship' )
		);
	}

	/**
	 * Status row + Connect button.
	 */
	public static function render_status() {
		$has_key = '' !== Ectaroship_Api::connection_key();
		$last    = get_option( Ectaroship_Api::OPT_LAST_CALL );
		$connect = 'https://app.ectaroship.nl/integrations/woocommerce/connect?store=' . rawurlencode( home_url() );
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php esc_html_e( 'Connection', 'ectaroship' ); ?></th>
			<td class="forminp">
				<p>
					<strong><?php esc_html_e( 'Connection key:', 'ectaroship' ); ?></strong>
					<?php echo $has_key ? esc_html__( 'present', 'ectaroship' ) : esc_html__( 'missing', 'ectaroship' ); ?>
				</p>
				<p>
					<strong><?php esc_html_e( 'Last request to Ectaroship:', 'ectaroship' ); ?></strong>
					<?php
					if ( is_array( $last ) && ! empty( $last['time'] ) ) {
						$when = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $last['time'] );
						if ( ! empty( $last['ok'] ) ) {
							/* translators: %s: date and time */
							echo esc_html( sprintf( __( 'OK (%s)', 'ectaroship' ), $when ) );
						} else {
							/* translators: 1: date and time, 2: reason */
							echo esc_html( sprintf( __( 'failed (%1$s): %2$s', 'ectaroship' ), $when, isset( $last['msg'] ) ? $last['msg'] : '' ) );
						}
					} else {
						esc_html_e( 'no request yet', 'ectaroship' );
					}
					?>
				</p>
				<p>
					<a class="button button-primary" href="<?php echo esc_url( $connect ); ?>" target="_blank" rel="noopener">
						<?php esc_html_e( 'Connect to Ectaroship', 'ectaroship' ); ?>
					</a>
				</p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Read-only API base row.
	 */
	public static function render_api_base() {
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php esc_html_e( 'API base', 'ectaroship' ); ?></th>
			<td class="forminp">
				<code><?php echo esc_html( Ectaroship_Api::api_base() ); ?></code>
				<p class="description"><?php esc_html_e( 'Read only. Developers can override it with the constant ECTAROSHIP_API_BASE in wp-config.php.', 'ectaroship' ); ?></p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Validate the manual key: empty (clears) or 64 hex. Anything else keeps the old value.
	 *
	 * @param mixed $value     New value.
	 * @param array $option    Field definition.
	 * @param mixed $raw_value Raw value.
	 * @return string
	 */
	public static function sanitize_key( $value, $option = array(), $raw_value = '' ) {
		$value = is_string( $value ) ? trim( $value ) : '';
		if ( '' === $value ) {
			return '';
		}
		if ( ectaroship_is_valid_key( $value ) ) {
			return strtolower( $value );
		}
		WC_Admin_Settings::add_error( __( 'The connection key must be 64 characters (0-9 and a-f). It was not saved.', 'ectaroship' ) );
		return (string) get_option( Ectaroship_Api::OPT_KEY, '' );
	}
}
