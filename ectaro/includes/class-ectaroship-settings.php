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
		add_action( 'admin_notices', array( __CLASS__, 'connect_notice' ) );
		add_action( 'admin_post_ectaroship_hello_dismiss', array( __CLASS__, 'handle_not_now' ) );
		add_action( 'admin_post_ectaroship_hello', array( __CLASS__, 'handle_try_again' ) );
		add_action( 'admin_post_ectaroship_checkout_toggle', array( __CLASS__, 'handle_checkout_toggle' ) );
		add_filter( 'woocommerce_get_sections_shipping', array( __CLASS__, 'add_section' ) );
		add_filter( 'woocommerce_get_settings_shipping', array( __CLASS__, 'get_settings' ), 10, 2 );
		add_action( 'woocommerce_admin_field_ectaroship_logo', array( __CLASS__, 'render_logo' ) );
		add_action( 'woocommerce_admin_field_ectaroship_status', array( __CLASS__, 'render_status' ) );
		add_action( 'woocommerce_admin_field_ectaroship_key', '__return_null' ); // Rendered inside the status card.
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'woocommerce_admin_settings_sanitize_option_' . Ectaroship_Api::OPT_KEY, array( __CLASS__, 'sanitize_key' ), 10, 3 );
		add_action( 'update_option_' . Ectaroship_Api::OPT_KEY, array( 'Ectaroship_Api', 'reset_state' ) );
		add_action( 'add_option_' . Ectaroship_Api::OPT_KEY, array( 'Ectaroship_Api', 'reset_state' ) );
	}

	/**
	 * Notice offering to connect the store after activation. Showing it sends nothing: the store URL only goes to
	 * Ectaroship when the admin clicks Connect.
	 */
	public static function connect_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! ectaroship_hello_notice_due( get_option( Ectaroship_Api::OPT_HELLO ), '' !== Ectaroship_Api::connection_key(), current_user_can( 'manage_woocommerce' ) ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only decides where the notice is shown.
		$on_settings = 'woocommerce_page_wc-settings' === $screen->id && isset( $_GET['section'] ) && self::SECTION === sanitize_key( wp_unslash( $_GET['section'] ) );
		if ( ! in_array( $screen->id, array( 'plugins', 'dashboard' ), true ) && ! $on_settings ) {
			return;
		}
		$connect = wp_nonce_url( admin_url( 'admin-post.php?action=ectaroship_hello' ), 'ectaroship_hello' );
		$not_now = wp_nonce_url( admin_url( 'admin-post.php?action=ectaroship_hello_dismiss' ), 'ectaroship_hello_dismiss' );
		?>
		<div class="notice notice-info">
			<p><strong><?php esc_html_e( 'Connect Ectaro to your Ectaroship account', 'ectaro' ); ?></strong></p>
			<p><?php esc_html_e( 'If this store is already connected in Ectaroship, click Connect: your store address (URL) is sent to Ectaroship to find your account and set up the plugin. Nothing is sent until you click.', 'ectaro' ); ?></p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( $connect ); ?>"><?php esc_html_e( 'Connect', 'ectaro' ); ?></a>
				<a class="button" href="<?php echo esc_url( $not_now ); ?>"><?php esc_html_e( 'Not now', 'ectaro' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * The Connect button of the notice and the Try again button: nonce and capability checked, sends the hello (the
	 * store URL) because the admin clicked, forgets the one-shot flag, goes back to the settings page.
	 */
	public static function handle_try_again() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'ectaro' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'ectaroship_hello' );
		Ectaroship_Api::send_hello( true );
		delete_option( Ectaroship_Api::OPT_HELLO );
		wp_safe_redirect( add_query_arg( 'ectaroship_hello', '1', self::settings_url() ) );
		exit;
	}

	/**
	 * The Not now button of the notice: nonce and capability checked, only forgets the one-shot flag (no request).
	 */
	public static function handle_not_now() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'ectaro' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'ectaroship_hello_dismiss' );
		delete_option( Ectaroship_Api::OPT_HELLO );
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : self::settings_url() );
		exit;
	}

	/**
	 * The checkout switch: nonce and capability checked, asks Ectaroship, stores the confirmed value, goes back.
	 */
	public static function handle_checkout_toggle() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'ectaro' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'ectaroship_checkout_toggle' );
		$want   = isset( $_GET['enabled'] ) && 'yes' === sanitize_key( wp_unslash( $_GET['enabled'] ) );
		$result = Ectaroship_Api::set_checkout_enabled( $want );
		if ( null === $result ) {
			$flag = 'fail';
		} else {
			update_option( Ectaroship_Api::OPT_CHECKOUT, $result ? 'yes' : 'no', false );
			$flag = $result ? 'on' : 'off';
		}
		wp_safe_redirect( add_query_arg( 'ectaroship_toggle', $flag, self::settings_url() ) );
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
				'id'   => Ectaroship_Api::OPT_KEY,
				'type' => 'ectaroship_key',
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
	 * Admin CSS, only on our settings section.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function enqueue( $hook ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only decides whether to load a stylesheet.
		if ( 'woocommerce_page_wc-settings' !== $hook || ! isset( $_GET['section'] ) || self::SECTION !== sanitize_key( wp_unslash( $_GET['section'] ) ) ) {
			return;
		}
		wp_enqueue_style( 'ectaroship-admin', plugins_url( 'assets/admin.css', ECTAROSHIP_FILE ), array(), ectaroship_asset_ver( 'admin.css' ) );
	}

	/**
	 * Status card: connected (green) or not connected (amber) with Connect / Try again, the last request and the
	 * connection key behind a "Change" / "I have a key" toggle (a native details element, no script).
	 */
	public static function render_status() {
		$key      = Ectaroship_Api::connection_key();
		$has_key  = '' !== $key;
		$last     = get_option( Ectaroship_Api::OPT_LAST_CALL );
		$connect  = Ectaroship_Api::api_base() . '/platform/v1/callback/woocommerce_install?shop=' . rawurlencode( home_url() ) . '&from=plugin';
		$checkout = get_option( Ectaroship_Api::OPT_CHECKOUT, '' );
		$is_on    = 'yes' === $checkout;
		$toggle   = wp_nonce_url(
			add_query_arg(
				array(
					'action'  => 'ectaroship_checkout_toggle',
					'enabled' => $is_on ? 'no' : 'yes',
				),
				admin_url( 'admin-post.php' )
			),
			'ectaroship_checkout_toggle'
		);
		$notice   = isset( $_GET['ectaroship_toggle'] ) ? sanitize_key( wp_unslash( $_GET['ectaroship_toggle'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only selects a fixed notice.
		$retry    = wp_nonce_url( admin_url( 'admin-post.php?action=ectaroship_hello' ), 'ectaroship_hello' );
		?>
		<tr valign="top">
			<td class="forminp" colspan="2" style="padding-left:0;">
				<?php if ( isset( $_GET['ectaroship_hello'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only switches a fixed notice on. ?>
					<div class="notice notice-info inline"><p><?php esc_html_e( 'Request sent. Reload this page in a few seconds.', 'ectaro' ); ?></p></div>
				<?php endif; ?>
				<?php if ( 'on' === $notice ) : ?>
					<div class="notice notice-success inline"><p><?php esc_html_e( 'Ectaroship rates switched on', 'ectaro' ); ?></p></div>
				<?php elseif ( 'off' === $notice ) : ?>
					<div class="notice notice-success inline"><p><?php esc_html_e( 'Ectaroship rates switched off', 'ectaro' ); ?></p></div>
				<?php elseif ( 'fail' === $notice ) : ?>
					<div class="notice notice-error inline"><p><?php esc_html_e( 'Could not reach Ectaroship, try again', 'ectaro' ); ?></p></div>
				<?php endif; ?>
				<div class="ectaroship-card <?php echo $has_key ? 'is-connected' : 'is-missing'; ?>">
					<div class="ectaroship-card__head">
						<span class="ectaroship-card__icon dashicons <?php echo $has_key ? 'dashicons-yes-alt' : 'dashicons-warning'; ?>" aria-hidden="true"></span>
						<div>
							<h3 class="ectaroship-card__title">
								<?php echo $has_key ? esc_html__( 'Connected to Ectaroship', 'ectaro' ) : esc_html__( 'Not connected yet', 'ectaro' ); ?>
							</h3>
							<p class="ectaroship-card__text">
								<?php
								if ( $has_key ) {
									if ( $is_on ) {
										esc_html_e( 'Ectaroship rates are shown at checkout.', 'ectaro' );
									} else {
										esc_html_e( 'Ectaroship rates are not shown at checkout. Switch on here or in your Ectaroship panel.', 'ectaro' );
									}
								} else {
									esc_html_e( 'Is your store already connected in Ectaroship? Click Try again (this sends your store address (URL) to Ectaroship to find your account), or copy the connection key from the Checkout tab of your WooCommerce integration in the Ectaroship panel and paste it below.', 'ectaro' );
								}
								?>
							</p>
						</div>
					</div>

					<?php if ( $has_key ) : ?>
						<div class="ectaroship-card__switch">
							<a class="ectaroship-switch <?php echo $is_on ? 'is-on' : ''; ?>" href="<?php echo esc_url( $toggle ); ?>" role="switch" aria-checked="<?php echo $is_on ? 'true' : 'false'; ?>">
								<span class="ectaroship-switch__track" aria-hidden="true"><span class="ectaroship-switch__knob"></span></span>
								<span class="ectaroship-switch__label"><?php esc_html_e( 'Show Ectaroship rates at checkout', 'ectaro' ); ?></span>
								<span class="ectaroship-switch__state"><?php echo $is_on ? esc_html__( 'On', 'ectaro' ) : esc_html__( 'Off', 'ectaro' ); ?></span>
							</a>
							<?php if ( '' === $checkout ) : ?>
								<span class="ectaroship-switch__hint"><?php esc_html_e( 'Not synced yet — use the switch or your Ectaroship panel', 'ectaro' ); ?></span>
							<?php endif; ?>
						</div>
					<?php endif; ?>

					<div class="ectaroship-card__actions">
						<?php if ( $has_key ) : ?>
							<a class="button" href="https://app.ectaroship.nl" target="_blank" rel="noopener"><?php esc_html_e( 'Open Ectaroship panel', 'ectaro' ); ?></a>
						<?php else : ?>
							<a class="button button-primary" href="<?php echo esc_url( $connect ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Connect your store to Ectaroship', 'ectaro' ); ?></a>
							<a class="button" href="<?php echo esc_url( $retry ); ?>"><?php esc_html_e( 'Try again', 'ectaro' ); ?></a>
						<?php endif; ?>
					</div>

					<p class="ectaroship-card__meta">
						<?php
						if ( is_array( $last ) && ! empty( $last['time'] ) ) {
							$when = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $last['time'] );
							if ( ! empty( $last['ok'] ) ) {
								echo '<span class="ectaroship-dot is-ok" aria-hidden="true"></span>';
								/* translators: %s: date and time */
								echo esc_html( sprintf( __( 'Last request to Ectaroship: OK (%s)', 'ectaro' ), $when ) );
							} else {
								echo '<span class="ectaroship-dot is-fail" aria-hidden="true"></span>';
								/* translators: 1: date and time, 2: reason */
								echo esc_html( sprintf( __( 'Last request to Ectaroship failed (%1$s): %2$s', 'ectaro' ), $when, isset( $last['msg'] ) ? $last['msg'] : '' ) );
							}
						} elseif ( $has_key ) {
							echo '<span class="ectaroship-dot" aria-hidden="true"></span>';
							esc_html_e( 'No checkout has asked for rates yet.', 'ectaro' );
						}
						?>
					</p>

					<details class="ectaroship-card__key" <?php echo $has_key ? '' : 'open'; ?>>
						<summary><?php echo $has_key ? esc_html__( 'Change connection key', 'ectaro' ) : esc_html__( 'I have a connection key', 'ectaro' ); ?></summary>
						<label for="<?php echo esc_attr( Ectaroship_Api::OPT_KEY ); ?>" class="screen-reader-text"><?php esc_html_e( 'Connection key', 'ectaro' ); ?></label>
						<input type="password" autocomplete="off" spellcheck="false" class="regular-text code"
							id="<?php echo esc_attr( Ectaroship_Api::OPT_KEY ); ?>"
							name="<?php echo esc_attr( Ectaroship_Api::OPT_KEY ); ?>"
							value=""
							placeholder="<?php echo esc_attr( $has_key ? '••••' . substr( $key, -4 ) : __( '64 characters, 0-9 and a-f', 'ectaro' ) ); ?>">
						<p class="description"><?php esc_html_e( 'Normally filled in automatically. Paste a key here only if Ectaroship asked you to, then click Save changes. Leave the field empty to keep the current key.', 'ectaro' ); ?></p>
					</details>
				</div>
				<?php if ( ! $has_key ) : ?>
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
	 * Validate the manual key: 64 hex replaces the stored key. Empty clears it over REST and keeps it in the admin form (the
	 * field is rendered empty); anything else keeps the old value.
	 *
	 * @param mixed $value     New value.
	 * @param array $option    Field definition.
	 * @param mixed $raw_value Raw value.
	 * @return string
	 */
	public static function sanitize_key( $value, $option = array(), $raw_value = '' ) {
		if ( null === $raw_value ) {
			return (string) get_option( Ectaroship_Api::OPT_KEY, '' ); // Not in the form: keep it.
		}
		$value = is_string( $value ) ? trim( $value ) : '';
		if ( '' === $value ) {
			// REST (Ectaroship's server, when the merchant deletes the connection) sends "" to clear the key.
			if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
				return '';
			}
			return (string) get_option( Ectaroship_Api::OPT_KEY, '' ); // Admin form: the field is rendered empty, so empty = keep the stored key.
		}
		if ( ectaroship_is_valid_key( $value ) ) {
			return strtolower( $value );
		}
		WC_Admin_Settings::add_error( __( 'The connection key must be 64 characters (0-9 and a-f). It was not saved.', 'ectaro' ) );
		return (string) get_option( Ectaroship_Api::OPT_KEY, '' );
	}
}
