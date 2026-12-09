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
		add_action( 'admin_init', array( __CLASS__, 'maybe_send_hello' ) );
		add_action( 'admin_post_ectaroship_hello', array( __CLASS__, 'handle_try_again' ) );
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
	 * The page after the user's Activate click: send the one-shot hello, once, without waiting for the answer.
	 */
	public static function maybe_send_hello() {
		$pending = get_option( Ectaroship_Api::OPT_HELLO );
		if ( ! ectaroship_hello_due( $pending, '' !== Ectaroship_Api::connection_key(), current_user_can( 'manage_woocommerce' ) ) ) {
			if ( $pending && current_user_can( 'manage_woocommerce' ) ) {
				delete_option( Ectaroship_Api::OPT_HELLO ); // Already connected: nothing to announce.
			}
			return;
		}
		delete_option( Ectaroship_Api::OPT_HELLO );
		Ectaroship_Api::send_hello( false );
	}

	/**
	 * The Try again button: nonce and capability checked, sends the hello, goes back to the settings page.
	 */
	public static function handle_try_again() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'ectaro' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'ectaroship_hello' );
		Ectaroship_Api::send_hello( true );
		wp_safe_redirect( add_query_arg( 'ectaroship_hello', '1', self::settings_url() ) );
		exit;
	}

	/**
	 * URL of our settings section.
	 *
	 * @return string
	 */
	public static function settings_url() {
		return admin_url( 'admin.php?page=wc-settings&tab=shipping&section=' . self::SECTION );
	}

	/**
	 * Add the section tab.
	 *
	 * @param array $sections Sections.
	 * @return array
	 */
	public static function add_section( $sections ) {
		$sections[ self::SECTION ] = __( 'Ectaroship', 'ectaro' );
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
				'title' => __( 'Ectaroship', 'ectaro' ),
				'type'  => 'title',
				'desc'  => __( 'Live shipping rates and pickup points from your Ectaroship account. After connecting, add "Ectaroship" as a shipping method to a shipping zone.', 'ectaro' ),
				'id'    => 'ectaroship_connection_title',
			),
			array(
				'type' => 'ectaroship_status',
				'id'   => 'ectaroship_status',
			),
			array(
				'title'    => __( 'Connection key', 'ectaro' ),
				'desc'     => __( 'Normally filled in automatically when you connect. Paste it here only if you were asked to (64 characters, 0-9 and a-f).', 'ectaro' ),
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
			esc_attr__( 'Ectaroship', 'ectaro' )
		);
	}

	/**
	 * Status row, Connect / Try again buttons.
	 */
	public static function render_status() {
		$has_key = '' !== Ectaroship_Api::connection_key();
		$last    = get_option( Ectaroship_Api::OPT_LAST_CALL );
		$connect = Ectaroship_Api::api_base() . '/platform/v1/callback/woocommerce_install?shop=' . rawurlencode( home_url() ) . '&from=plugin';
		$retry   = wp_nonce_url( admin_url( 'admin-post.php?action=ectaroship_hello' ), 'ectaroship_hello' );
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php esc_html_e( 'Connection', 'ectaro' ); ?></th>
			<td class="forminp">
				<?php if ( isset( $_GET['ectaroship_hello'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only switches a fixed notice on. ?>
					<div class="notice notice-info inline"><p><?php esc_html_e( 'Request sent. Reload this page in a few seconds.', 'ectaro' ); ?></p></div>
				<?php endif; ?>
				<p>
					<strong><?php esc_html_e( 'Connection key:', 'ectaro' ); ?></strong>
					<?php echo $has_key ? esc_html__( 'present', 'ectaro' ) : esc_html__( 'missing', 'ectaro' ); ?>
				</p>
				<?php if ( $has_key ) : ?>
					<p><?php esc_html_e( "Connected to Ectaroship. Rates show at checkout when 'Show Ectaroship rates' is switched on in your Ectaroship panel.", 'ectaro' ); ?></p>
				<?php endif; ?>
				<p>
					<strong><?php esc_html_e( 'Last request to Ectaroship:', 'ectaro' ); ?></strong>
					<?php
					if ( is_array( $last ) && ! empty( $last['time'] ) ) {
						$when = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $last['time'] );
						if ( ! empty( $last['ok'] ) ) {
							/* translators: %s: date and time */
							echo esc_html( sprintf( __( 'OK (%s)', 'ectaro' ), $when ) );
						} else {
							/* translators: 1: date and time, 2: reason */
							echo esc_html( sprintf( __( 'failed (%1$s): %2$s', 'ectaro' ), $when, isset( $last['msg'] ) ? $last['msg'] : '' ) );
						}
					} else {
						esc_html_e( 'no request yet', 'ectaro' );
					}
					?>
				</p>
				<?php if ( ! $has_key ) : ?>
					<p>
						<a class="button button-primary" href="<?php echo esc_url( $connect ); ?>" target="_blank" rel="noopener">
							<?php esc_html_e( 'Connect your store to Ectaroship', 'ectaro' ); ?>
						</a>
						<a class="button" href="<?php echo esc_url( $retry ); ?>">
							<?php esc_html_e( 'Try again', 'ectaro' ); ?>
						</a>
					</p>
					<p class="description"><?php esc_html_e( 'Is your store already connected in Ectaroship? Click Try again, or copy the connection key from the Checkout tab of your WooCommerce integration in the Ectaroship panel and paste it below.', 'ectaro' ); ?></p>
					<p class="description">
						<?php esc_html_e( 'No Ectaroship account yet? Sign up first:', 'ectaro' ); ?>
						<a href="https://app.ectaroship.nl/create-account" target="_blank" rel="noopener">https://app.ectaroship.nl/create-account</a>
					</p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Read-only API base row, only when ECTAROSHIP_API_BASE overrides the default.
	 */
	public static function render_api_base() {
		// Shown only on a developer/test install that overrides the address in wp-config.php; merchants never see it.
		if ( 'https://api.ectaro.com' === Ectaroship_Api::api_base() ) {
			return;
		}
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php esc_html_e( 'API base', 'ectaro' ); ?></th>
			<td class="forminp">
				<code><?php echo esc_html( Ectaroship_Api::api_base() ); ?></code>
				<p class="description"><?php esc_html_e( 'Read only. Developers can override it with the constant ECTAROSHIP_API_BASE in wp-config.php.', 'ectaro' ); ?></p>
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
		WC_Admin_Settings::add_error( __( 'The connection key must be 64 characters (0-9 and a-f). It was not saved.', 'ectaro' ) );
		return (string) get_option( Ectaroship_Api::OPT_KEY, '' );
	}
}
