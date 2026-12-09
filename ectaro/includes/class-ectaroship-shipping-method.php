<?php
/**
 * The Ectaroship shipping method.
 *
 * @package Ectaroship
 */

defined( 'ABSPATH' ) || exit;

/**
 * Live rates from Ectaroship (POST {apiBase}/v3/woocommerce/shipping-rates/{key}).
 */
class Ectaroship_Shipping_Method extends WC_Shipping_Method {

	/**
	 * Constructor.
	 *
	 * @param int $instance_id Shipping zone instance id.
	 */
	public function __construct( $instance_id = 0 ) {
		parent::__construct( $instance_id );
		$this->id                 = 'ectaroship';
		$this->instance_id        = absint( $instance_id );
		$this->method_title       = __( 'Ectaroship', 'ectaro' );
		$this->method_description = __( 'Live shipping rates and pickup points from Ectaroship.', 'ectaro' );
		$this->supports           = array( 'shipping-zones', 'instance-settings', 'instance-settings-modal' );
		$this->init();
	}

	/**
	 * Load settings.
	 */
	private function init() {
		$this->instance_form_fields = array(
			'tax_status' => array(
				'title'   => __( 'Tax status', 'ectaro' ),
				'type'    => 'select',
				'class'   => 'wc-enhanced-select',
				'default' => 'taxable',
				'options' => array(
					'taxable' => __( 'Taxable', 'ectaro' ),
					'none'    => _x( 'None', 'Tax status', 'ectaro' ),
				),
			),
		);
		$this->title                = $this->method_title;
		$this->enabled              = 'yes';
		$this->tax_status           = $this->get_option( 'tax_status' );
		add_action( 'woocommerce_update_options_shipping_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	/**
	 * Ask Ectaroship for rates and add them. Never throws, never blocks the checkout.
	 *
	 * @param array $package WooCommerce shipping package.
	 */
	public function calculate_shipping( $package = array() ) {
		try {
			$key = Ectaroship_Api::connection_key();
			if ( '' === $key || ! Ectaroship_Api::checkout_enabled() || Ectaroship_Api::is_down() ) {
				return;
			}
			$body = $this->build_body( $package );
			if ( null === $body ) {
				return;
			}
			$answer = Ectaroship_Api::rates( $key, $body );
			if ( ! $answer ) {
				return;
			}
			foreach ( $answer['rates'] as $rate ) {
				$this->add_ectaroship_rate( $rate, $package );
			}
		} catch ( \Throwable $e ) {
			return;
		}
	}

	/**
	 * Add one rate of the answer.
	 *
	 * @param mixed $rate    Rate from the API.
	 * @param array $package Package.
	 */
	private function add_ectaroship_rate( $rate, $package ) {
		if ( ! is_array( $rate ) || empty( $rate['serviceId'] ) || ! is_scalar( $rate['serviceId'] ) || empty( $rate['title'] ) || ! isset( $rate['priceInclVat'] ) || ! is_numeric( $rate['priceInclVat'] ) ) {
			return;
		}
		$incoterm = isset( $rate['incoterm'] ) && is_string( $rate['incoterm'] ) && '' !== $rate['incoterm'] ? $rate['incoterm'] : null;
		$cost     = ectaroship_rate_cost(
			$rate['priceInclVat'],
			isset( $rate['vatRate'] ) && is_numeric( $rate['vatRate'] ) ? $rate['vatRate'] : 0,
			$incoterm,
			wc_tax_enabled(),
			'taxable' === $this->tax_status,
			wc_get_price_decimals()
		);

		$service_id = (string) $rate['serviceId'];
		$meta       = array( 'ect_service_id' => $service_id );
		if ( ! empty( $rate['pickupCarrier'] ) && is_string( $rate['pickupCarrier'] ) ) {
			$meta['ect_pickup_carrier'] = sanitize_text_field( $rate['pickupCarrier'] );
			$points                     = array();
			if ( ! empty( $rate['pickupLocations'] ) && is_array( $rate['pickupLocations'] ) ) {
				foreach ( $rate['pickupLocations'] as $p ) {
					$clean = ectaroship_clean_point( $p );
					if ( $clean ) {
						$points[] = $clean;
					}
				}
			}
			if ( $points ) {
				$meta['ect_points'] = wp_json_encode( $points );
			}
		}

		$args = array(
			'id'        => $this->get_rate_id( $service_id ),
			'label'     => ectaroship_clean_title( $rate['title'] ),
			'cost'      => $cost['cost'],
			'meta_data' => $meta,
			'package'   => $package,
		);
		if ( ! $cost['taxes'] ) {
			$args['taxes'] = false;
		}
		$this->add_rate( $args );
	}

	/**
	 * Request body of the C1 contract. Null when there is nothing to quote.
	 *
	 * @param array $package Package.
	 * @return array|null
	 */
	private function build_body( $package ) {
		$lines = array();
		$total = 0.0;
		foreach ( isset( $package['contents'] ) ? $package['contents'] : array() as $item ) {
			if ( empty( $item['data'] ) || ! $item['data'] instanceof WC_Product ) {
				continue;
			}
			$product    = $item['data'];
			$line_total = round( (float) ( isset( $item['line_total'] ) ? $item['line_total'] : 0 ) + (float) ( isset( $item['line_tax'] ) ? $item['line_tax'] : 0 ), 2 );
			$total     += $line_total;
			$ean        = method_exists( $product, 'get_global_unique_id' ) ? (string) $product->get_global_unique_id() : '';
			$lines[]    = ectaroship_build_line(
				array(
					'productId' => $product->get_id(),
					'sku'       => $product->get_sku(),
					'ean'       => $ean,
					'name'      => wp_strip_all_tags( $product->get_name() ),
					'quantity'  => isset( $item['quantity'] ) ? $item['quantity'] : 1,
					'weightKg'  => $this->to_unit( $product->get_weight(), 'weight' ),
					'lengthCm'  => $this->to_unit( $product->get_length(), 'dimension' ),
					'widthCm'   => $this->to_unit( $product->get_width(), 'dimension' ),
					'heightCm'  => $this->to_unit( $product->get_height(), 'dimension' ),
					'lineTotal' => $line_total,
					'virtual'   => $product->is_virtual(),
				)
			);
		}
		if ( ! $lines ) {
			return null;
		}
		$dest = isset( $package['destination'] ) ? $package['destination'] : array();
		return array(
			'site'              => home_url(),
			'currency'          => get_woocommerce_currency(),
			'locale'            => determine_locale(),
			'context'           => Ectaroship_Api::context(),
			'destination'       => array(
				'country'  => isset( $dest['country'] ) ? (string) $dest['country'] : '',
				'state'    => isset( $dest['state'] ) ? (string) $dest['state'] : '',
				'postcode' => isset( $dest['postcode'] ) ? (string) $dest['postcode'] : '',
				'city'     => isset( $dest['city'] ) ? (string) $dest['city'] : '',
			),
			'lines'             => $lines,
			'goodsTotal'        => ectaroship_money( $total ),
			'goodsTotalInclVat' => true,
		);
	}

	/**
	 * Convert a product weight / dimension to kg / cm.
	 *
	 * @param mixed  $value Value in the store unit.
	 * @param string $kind  'weight' or 'dimension'.
	 * @return float
	 */
	private function to_unit( $value, $kind ) {
		if ( '' === $value || null === $value || ! is_numeric( $value ) ) {
			return 0.0;
		}
		return 'weight' === $kind ? (float) wc_get_weight( $value, 'kg' ) : (float) wc_get_dimension( $value, 'cm' );
	}
}
