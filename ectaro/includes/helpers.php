<?php
/**
 * Pure helpers: no WooCommerce state, easy to unit test (tests/run.php).
 *
 * @package Ectaroship
 */

defined( 'ABSPATH' ) || exit;

/**
 * Convert a weight or dimension between the units WooCommerce supports.
 * Fallback and test twin of wc_get_weight() / wc_get_dimension().
 *
 * @param float|string $value Value in $from.
 * @param string       $from  Unit of $value.
 * @param string       $to    Target unit.
 * @param string       $kind  'weight' or 'dimension'.
 * @return float
 */
function ectaroship_convert_unit( $value, $from, $to, $kind ) {
	$value = (float) $value;
	if ( 'weight' === $kind ) {
		$table = array(
			'kg'  => 1,
			'g'   => 0.001,
			'lbs' => 0.45359237,
			'oz'  => 0.028349523125,
		);
	} else {
		$table = array(
			'm'  => 100,
			'cm' => 1,
			'mm' => 0.1,
			'in' => 2.54,
			'yd' => 91.44,
		);
	}
	if ( ! isset( $table[ $from ], $table[ $to ] ) ) {
		return $value;
	}
	return $value * $table[ $from ] / $table[ $to ];
}

/**
 * Locale independent decimal string with '.', trailing zeros trimmed.
 *
 * @param float|string $value    Number.
 * @param int          $decimals Maximum decimals.
 * @return string
 */
function ectaroship_decimal( $value, $decimals = 2 ) {
	$out = number_format( (float) $value, $decimals, '.', '' );
	if ( false !== strpos( $out, '.' ) ) {
		$out = rtrim( rtrim( $out, '0' ), '.' );
	}
	if ( '' === $out || '-0' === $out ) {
		$out = '0';
	}
	return $out;
}

/**
 * Money with exactly $decimals decimals.
 *
 * @param float|string $value    Number.
 * @param int          $decimals Decimals.
 * @return string
 */
function ectaroship_money( $value, $decimals = 2 ) {
	return number_format( (float) $value, $decimals, '.', '' );
}

/**
 * Build one request line from already gathered product data (weights/dimensions already in kg / cm).
 *
 * @param array $d Keys: productId, sku, ean, name, quantity, weightKg, lengthCm, widthCm, heightCm, lineTotal (incl. VAT), virtual.
 * @return array
 */
function ectaroship_build_line( array $d ) {
	$qty   = max( 1, (int) $d['quantity'] );
	$total = round( (float) $d['lineTotal'], 2 );
	return array(
		'productId' => (int) $d['productId'],
		'sku'       => (string) $d['sku'],
		'ean'       => (string) $d['ean'],
		'name'      => (string) $d['name'],
		'quantity'  => $qty,
		'weightKg'  => ectaroship_decimal( $d['weightKg'], 4 ),
		'lengthCm'  => ectaroship_decimal( $d['lengthCm'], 2 ),
		'widthCm'   => ectaroship_decimal( $d['widthCm'], 2 ),
		'heightCm'  => ectaroship_decimal( $d['heightCm'], 2 ),
		'unitPrice' => ectaroship_decimal( $total / $qty, 4 ),
		'lineTotal' => ectaroship_money( $total ),
		'virtual'   => (bool) $d['virtual'],
	);
}

/**
 * Cost to hand to add_rate() for one Ectaroship rate (plan section 7 row 1).
 *
 * - incoterm (DDP/DDU, non-EU): the buyer pays exactly priceInclVat, never taxed again.
 * - taxes on and this method instance taxable: net = priceInclVat / (1 + vat/100), WooCommerce adds its tax.
 * - otherwise: priceInclVat as is.
 *
 * @param string|float $price_incl_vat Price the buyer pays.
 * @param string|float $vat_rate       VAT percentage, e.g. "21".
 * @param string|null  $incoterm       Incoterm or null.
 * @param bool         $tax_enabled    wc_tax_enabled().
 * @param bool         $taxable        Instance tax_status is 'taxable'.
 * @param int          $price_decimals wc_get_price_decimals().
 * @return array { cost: string, taxes: bool } taxes=false means "do not tax"; true means "let WooCommerce tax it".
 */
function ectaroship_rate_cost( $price_incl_vat, $vat_rate, $incoterm, $tax_enabled, $taxable, $price_decimals ) {
	$price = (float) $price_incl_vat;
	$vat   = (float) $vat_rate;
	if ( null !== $incoterm && '' !== $incoterm ) {
		return array(
			'cost'  => ectaroship_money( $price, $price_decimals + 2 ),
			'taxes' => false,
		);
	}
	if ( $tax_enabled && $taxable && $vat > 0 ) {
		return array(
			'cost'  => ectaroship_money( $price / ( 1 + $vat / 100 ), $price_decimals + 2 ),
			'taxes' => true,
		);
	}
	return array(
		'cost'  => ectaroship_money( $price, $price_decimals + 2 ),
		'taxes' => false,
	);
}

/**
 * Normalise a postcode for cache keys.
 *
 * @param string $postcode Postcode.
 * @return string
 */
function ectaroship_norm_postcode( $postcode ) {
	return strtoupper( preg_replace( '/\s+/', '', (string) $postcode ) );
}

/**
 * Cache key for one rates answer: key + country + postcode + city + currency + context + lines (product, sku, qty, weight, dims,
 * price, virtual).
 * address1 is deliberately not part of it (it is not sent either).
 *
 * @param string $key      Connection key.
 * @param array  $body     Request body as built for the API.
 * @return string
 */
function ectaroship_cache_key( $key, array $body ) {
	$dest  = isset( $body['destination'] ) ? $body['destination'] : array();
	$lines = array();
	foreach ( isset( $body['lines'] ) ? $body['lines'] : array() as $l ) {
		$lines[] = array(
			isset( $l['productId'] ) ? $l['productId'] : 0,
			$l['sku'],
			$l['quantity'],
			$l['weightKg'],
			$l['lengthCm'],
			$l['widthCm'],
			$l['heightCm'],
			$l['unitPrice'],
			! empty( $l['virtual'] ),
		);
	}
	$parts = array(
		$key,
		isset( $dest['country'] ) ? strtoupper( $dest['country'] ) : '',
		ectaroship_norm_postcode( isset( $dest['postcode'] ) ? $dest['postcode'] : '' ),
		strtolower( isset( $dest['city'] ) ? $dest['city'] : '' ),
		$body['currency'],
		$body['context'],
		isset( $body['locale'] ) ? $body['locale'] : '',
		$lines,
	);
	return 'ectaroship_r_' . md5( wp_json_encode( $parts ) );
}

/**
 * Next circuit breaker state. State is array( 'n' => failures, 't' => time of first failure in the window ).
 *
 * @param array|false $state  Current state or false.
 * @param int         $now    Current time.
 * @param int         $window Window in seconds.
 * @return array array( state, trip ) - trip is true when the breaker should open.
 */
function ectaroship_breaker_next( $state, $now, $window = 60 ) {
	if ( ! is_array( $state ) || ! isset( $state['n'], $state['t'] ) || $now - $state['t'] >= $window ) {
		$state = array(
			'n' => 0,
			't' => $now,
		);
	}
	++$state['n'];
	return array( $state, $state['n'] >= 2 );
}

/**
 * Validate the tile settings that came from the server.
 *
 * @param mixed $map Decoded "map" object of the answer.
 * @return array|null array( tileUrl, attribution ) or null when unusable.
 */
function ectaroship_clean_map( $map ) {
	if ( ! is_array( $map ) || empty( $map['tileUrl'] ) || ! is_string( $map['tileUrl'] ) ) {
		return null;
	}
	$url = trim( $map['tileUrl'] );
	if ( ! preg_match( '#^https://[A-Za-z0-9.\-]+(:\d+)?/[^\s"\'<>]*$#', $url ) || false === strpos( $url, '{z}' ) || false === strpos( $url, '{x}' ) || false === strpos( $url, '{y}' ) ) {
		return null;
	}
	$attr = isset( $map['attribution'] ) && is_string( $map['attribution'] ) ? $map['attribution'] : '';
	return array(
		'tileUrl'     => $url,
		'attribution' => wp_strip_all_tags( $attr ),
	);
}

/**
 * Keep only known, sanitised fields of a pickup point from the API answer.
 *
 * @param mixed $p Raw point.
 * @return array|null
 */
function ectaroship_clean_point( $p ) {
	if ( ! is_array( $p ) || empty( $p['id'] ) || ! is_scalar( $p['id'] ) ) {
		return null;
	}
	$out = array();
	foreach ( array( 'id', 'alias', 'name', 'street', 'houseNo', 'postalCode', 'city', 'countryCode' ) as $k ) {
		$out[ $k ] = isset( $p[ $k ] ) && is_scalar( $p[ $k ] ) ? sanitize_text_field( (string) $p[ $k ] ) : '';
	}
	foreach ( array( 'latitude', 'longitude', 'distanceKm' ) as $k ) {
		if ( isset( $p[ $k ] ) && is_numeric( $p[ $k ] ) ) {
			$out[ $k ] = (float) $p[ $k ];
		}
	}
	return $out;
}

/**
 * Rebuild the chosen pickup point from the SERVER's list. Only {rateId, id} of the browser choice is used.
 *
 * @param array|null $choice      Browser choice { rateId, id }.
 * @param string     $rate_id     Rate id of the order's shipping item.
 * @param string     $carrier     ect_pickup_carrier of that item.
 * @param string     $points_json ect_points of that item (server answer).
 * @return array|null Order meta payload or null (write nothing).
 */
function ectaroship_rebuild_point( $choice, $rate_id, $carrier, $points_json ) {
	if ( ! is_array( $choice ) || empty( $choice['id'] ) || empty( $choice['rateId'] ) || $choice['rateId'] !== $rate_id || '' === (string) $carrier ) {
		return null;
	}
	$points = json_decode( (string) $points_json, true );
	if ( ! is_array( $points ) ) {
		return null;
	}
	foreach ( $points as $p ) {
		if ( is_array( $p ) && isset( $p['id'] ) && (string) $p['id'] === (string) $choice['id'] ) {
			return array(
				'carrier'     => (string) $carrier,
				'id'          => (string) $p['id'],
				'alias'       => isset( $p['alias'] ) ? (string) $p['alias'] : '',
				'name'        => isset( $p['name'] ) ? (string) $p['name'] : '',
				'street'      => isset( $p['street'] ) ? (string) $p['street'] : '',
				'houseNo'     => isset( $p['houseNo'] ) ? (string) $p['houseNo'] : '',
				'postalCode'  => isset( $p['postalCode'] ) ? (string) $p['postalCode'] : '',
				'city'        => isset( $p['city'] ) ? (string) $p['city'] : '',
				'countryCode' => isset( $p['countryCode'] ) ? (string) $p['countryCode'] : '',
			);
		}
	}
	return null;
}

/**
 * Is this a well formed connection key (64 hex)?
 *
 * @param mixed $key Key.
 * @return bool
 */
function ectaroship_is_valid_key( $key ) {
	return is_string( $key ) && 1 === preg_match( '/^[a-f0-9]{64}$/i', $key );
}

/**
 * Rate label from the API: decode HTML entities once (WooCommerce escapes the label on output, so a literal
 * "&#8211;" would show up as text), then strip tags. A double-encoded "&amp;#8211;" is decoded once only.
 *
 * @param mixed $title Title from the API answer.
 * @return string
 */
function ectaroship_clean_title( $title ) {
	return sanitize_text_field( html_entity_decode( (string) $title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
}

/**
 * Should the "Connect Ectaro to your Ectaroship account" notice be shown? Nothing is sent by showing it: the hello
 * is only sent when the admin clicks Connect.
 *
 * @param mixed $pending Value of the one-shot option set on activation.
 * @param bool  $has_key A connection key is already stored.
 * @param bool  $can     The current user can manage WooCommerce.
 * @return bool
 */
function ectaroship_hello_notice_due( $pending, $has_key, $can ) {
	return ! empty( $pending ) && $can && ! $has_key;
}

/**
 * Normalise the checkout switch value to "yes" or "no" (anything unknown is "no").
 *
 * @param mixed $value Raw value.
 * @return string
 */
function ectaroship_clean_yes_no( $value ) {
	return ( 'yes' === $value || true === $value || 1 === $value || '1' === $value ) ? 'yes' : 'no';
}

/**
 * Is this REST request one for the ectaroship settings group of WooCommerce's settings API? Decided on the matched
 * route's group_id (WordPress matches routes case-insensitively, so "/WC/v3/settings/ECTAROSHIP/..." is the same route).
 *
 * @param string $route    Matched route, e.g. /wc/v3/settings/ectaroship/ectaroship_connection_key.
 * @param mixed  $group_id The route's group_id argument.
 * @return bool
 */
function ectaroship_is_settings_group_request( $route, $group_id ) {
	return is_string( $group_id ) && 'ectaroship' === strtolower( $group_id ) && 1 === preg_match( '#^/wc/v[0-9]+/settings/#i', (string) $route );
}

/**
 * Cache-busting version of one of our own assets: plugin version + file time (CDNs cache static files for hours).
 *
 * @param string $file File name below assets/.
 * @return string
 */
function ectaroship_asset_ver( $file ) {
	$path  = plugin_dir_path( ECTAROSHIP_FILE ) . 'assets/' . $file;
	$mtime = file_exists( $path ) ? filemtime( $path ) : 0;
	return ECTAROSHIP_VERSION . ( $mtime ? '.' . $mtime : '' );
}
