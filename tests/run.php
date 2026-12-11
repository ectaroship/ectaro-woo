<?php
/**
 * PHPUnit-free tests for the pure helpers. Run: php tests/run.php
 */
define( 'ABSPATH', __DIR__ . '/' );
function wp_json_encode( $d, $o = 0 ) { return json_encode( $d, $o ); }
function sanitize_text_field( $s ) { return trim( strip_tags( $s ) ); }
function wp_strip_all_tags( $s ) { return trim( strip_tags( $s ) ); }
require __DIR__ . '/../ectaro/includes/helpers.php';

$fail = 0;
$n    = 0;
function check( $name, $got, $want ) {
	global $fail, $n;
	++$n;
	if ( $got !== $want ) {
		++$fail;
		echo "FAIL $name\n  got:  " . var_export( $got, true ) . "\n  want: " . var_export( $want, true ) . "\n";
	}
}

// Units.
check( 'g->kg', round( ectaroship_convert_unit( 300, 'g', 'kg', 'weight' ), 6 ), 0.3 );
check( 'lbs->kg', round( ectaroship_convert_unit( 10, 'lbs', 'kg', 'weight' ), 4 ), 4.5359 );
check( 'oz->kg', round( ectaroship_convert_unit( 16, 'oz', 'kg', 'weight' ), 4 ), 0.4536 );
check( 'mm->cm', ectaroship_convert_unit( 300, 'mm', 'cm', 'dimension' ), 30.0 );
check( 'in->cm', ectaroship_convert_unit( 10, 'in', 'cm', 'dimension' ), 25.4 );
check( 'm->cm', ectaroship_convert_unit( 1.2, 'm', 'cm', 'dimension' ), 120.0 );
check( 'unknown unit untouched', ectaroship_convert_unit( 5, 'xx', 'cm', 'dimension' ), 5.0 );

// Decimals.
check( 'dec trim', ectaroship_decimal( 0.3, 4 ), '0.3' );
check( 'dec int', ectaroship_decimal( 30, 2 ), '30' );
check( 'dec zero', ectaroship_decimal( 0, 2 ), '0' );
check( 'dec 19.95', ectaroship_decimal( 19.95, 4 ), '19.95' );
check( 'money', ectaroship_money( 5.9, 2 ), '5.90' );

// Line.
$line = ectaroship_build_line( array( 'productId' => 11, 'sku' => 'A', 'ean' => '', 'name' => 'T', 'quantity' => 2, 'weightKg' => 0.3, 'lengthCm' => 30, 'widthCm' => 20, 'heightCm' => 3, 'lineTotal' => 39.9, 'virtual' => false ) );
check( 'line unitPrice', $line['unitPrice'], '19.95' );
check( 'line total', $line['lineTotal'], '39.90' );
check( 'line weight', $line['weightKg'], '0.3' );

// VAT split: tax off / exclusive / inclusive store x EU rate / incoterm rate / non taxable method.
$r = ectaroship_rate_cost( '5.99', '21', null, true, true, 2 );
check( 'vat split taxable', $r, array( 'cost' => '4.9504', 'taxes' => true ) );
$r = ectaroship_rate_cost( '5.99', '21', null, false, true, 2 );
check( 'tax disabled store: price as is', $r, array( 'cost' => '5.9900', 'taxes' => false ) );
$r = ectaroship_rate_cost( '5.99', '21', null, true, false, 2 );
check( 'tax status none: price as is', $r, array( 'cost' => '5.9900', 'taxes' => false ) );
$r = ectaroship_rate_cost( '12.50', '0', 'DDP', true, true, 2 );
check( 'incoterm: untouched, no tax', $r, array( 'cost' => '12.5000', 'taxes' => false ) );
$r = ectaroship_rate_cost( '12.50', '21', 'DDU', true, true, 2 );
check( 'incoterm with vat given: still untouched', $r, array( 'cost' => '12.5000', 'taxes' => false ) );
$r = ectaroship_rate_cost( '5.99', '0', null, true, true, 2 );
check( 'vat 0: price as is', $r, array( 'cost' => '5.9900', 'taxes' => false ) );
// Round trip: net * 1.21 back to the quote within 0.01.
$net = (float) ectaroship_rate_cost( '5.99', '21', null, true, true, 2 )['cost'];
check( 'round trip', abs( round( $net * 1.21, 2 ) - 5.99 ) < 0.011, true );

// Cache key.
$body = array(
	'currency' => 'EUR', 'context' => 'checkout',
	'destination' => array( 'country' => 'NL', 'postcode' => '1012 LG', 'city' => 'Amsterdam' ),
	'lines' => array( $line ),
);
$k1 = ectaroship_cache_key( 'k', $body );
$b2 = $body; $b2['destination']['postcode'] = '1012lg'; $b2['destination']['city'] = 'amsterdam';
check( 'key stable across postcode/city notation', ectaroship_cache_key( 'k', $b2 ), $k1 );
$b3 = $body; $b3['context'] = 'cart';
check( 'context in key', ectaroship_cache_key( 'k', $b3 ) !== $k1, true );
$b4 = $body; $b4['lines'][0]['quantity'] = 3;
check( 'qty in key', ectaroship_cache_key( 'k', $b4 ) !== $k1, true );
$b5 = $body; $b5['currency'] = 'USD';
check( 'currency in key', ectaroship_cache_key( 'k', $b5 ) !== $k1, true );
$b6 = $body; $b6['lines'][0]['name'] = 'Other name';
check( 'name not in key', ectaroship_cache_key( 'k', $b6 ), $k1 );
check( 'connection key in key', ectaroship_cache_key( 'z', $body ) !== $k1, true );

// Circuit breaker.
list( $s, $trip ) = ectaroship_breaker_next( false, 1000 );
check( 'first failure: no trip', $trip, false );
list( $s, $trip ) = ectaroship_breaker_next( $s, 1030 );
check( 'second within 60s: trip', $trip, true );
list( $s, $trip ) = ectaroship_breaker_next( array( 'n' => 1, 't' => 1000 ), 1061 );
check( 'second after window: no trip', $trip, false );

// Map.
check( 'map ok', ectaroship_clean_map( array( 'tileUrl' => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', 'attribution' => '<b>© OSM</b>' ) ),
	array( 'tileUrl' => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', 'attribution' => '© OSM' ) );
check( 'map http refused', ectaroship_clean_map( array( 'tileUrl' => 'http://x.org/{z}/{x}/{y}.png' ) ), null );
check( 'map js refused', ectaroship_clean_map( array( 'tileUrl' => 'javascript:alert(1)//{z}{x}{y}' ) ), null );
check( 'map without placeholders refused', ectaroship_clean_map( array( 'tileUrl' => 'https://x.org/a.png' ) ), null );
check( 'map null', ectaroship_clean_map( null ), null );

// Point rebuild: only {rateId,id} from the browser; the rest from the server list.
$points = wp_json_encode( array(
	array( 'id' => 'P1', 'alias' => '1001', 'name' => 'Primera', 'street' => 'Damstraat', 'houseNo' => '1', 'postalCode' => '1012LG', 'city' => 'Amsterdam', 'countryCode' => 'NL', 'latitude' => 52.37, 'longitude' => 4.89 ),
	array( 'id' => 'P2', 'alias' => '1002', 'name' => 'Bruna', 'street' => 'Kalverstraat', 'houseNo' => '20', 'postalCode' => '1012PK', 'city' => 'Amsterdam', 'countryCode' => 'NL' ),
) );
$choice = array( 'rateId' => 'ectaroship:1:171', 'id' => 'P2', 'name' => 'FORGED NAME', 'street' => 'FORGED' );
$p = ectaroship_rebuild_point( $choice, 'ectaroship:1:171', 'DPD', $points );
check( 'rebuild uses server data', $p['name'], 'Bruna' );
check( 'rebuild carrier from rate', $p['carrier'], 'DPD' );
check( 'rebuild keys', array_keys( $p ), array( 'carrier', 'id', 'alias', 'name', 'street', 'houseNo', 'postalCode', 'city', 'countryCode' ) );
check( 'forged id: nothing', ectaroship_rebuild_point( array( 'rateId' => 'ectaroship:1:171', 'id' => 'EVIL' ), 'ectaroship:1:171', 'DPD', $points ), null );
check( 'other rate: nothing', ectaroship_rebuild_point( $choice, 'ectaroship:1:999', 'DPD', $points ), null );
check( 'no carrier (home delivery): nothing', ectaroship_rebuild_point( $choice, 'ectaroship:1:171', '', $points ), null );
check( 'no points: nothing', ectaroship_rebuild_point( $choice, 'ectaroship:1:171', 'DPD', '' ), null );
check( 'no choice: nothing', ectaroship_rebuild_point( null, 'ectaroship:1:171', 'DPD', $points ), null );

// Point cleaning.
check( 'clean point drops unknown keys', array_key_exists( 'evil', ectaroship_clean_point( array( 'id' => 'x', 'evil' => '<script>' ) ) ), false );
check( 'clean point needs id', ectaroship_clean_point( array( 'name' => 'x' ) ), null );

// Key.
check( 'key valid', ectaroship_is_valid_key( str_repeat( 'a1', 32 ) ), true );
check( 'key short', ectaroship_is_valid_key( 'abc' ), false );
check( 'key non hex', ectaroship_is_valid_key( str_repeat( 'g', 64 ) ), false );

// Rate title with HTML entities.
check( 'title entity decoded', ectaroship_clean_title( 'DPD Home &#8211; Age Check' ), "DPD Home \u{2013} Age Check" );
check( 'title plain untouched', ectaroship_clean_title( 'DPD Home - Age Check' ), 'DPD Home - Age Check' );
check( 'title amp', ectaroship_clean_title( 'A &amp; B' ), 'A & B' );
check( 'title double encoded decoded once', ectaroship_clean_title( 'A &amp;#8211; B' ), 'A &#8211; B' );
check( 'title tags stripped', ectaroship_clean_title( 'DPD <script>x</script>Home' ), 'DPD xHome' );

// Connect notice after Activate: one-shot flag, only with the capability and without a key (nothing is sent by it).
check( 'notice due', ectaroship_hello_notice_due( 1, false, true ), true );
check( 'notice not pending', ectaroship_hello_notice_due( false, false, true ), false );
check( 'notice no capability', ectaroship_hello_notice_due( 1, false, false ), false );
check( 'notice key present', ectaroship_hello_notice_due( 1, true, true ), false );

// Checkout switch sanitiser.
check( 'yes_no yes', ectaroship_clean_yes_no( 'yes' ), 'yes' );
check( 'yes_no no', ectaroship_clean_yes_no( 'no' ), 'no' );
check( 'yes_no true', ectaroship_clean_yes_no( true ), 'yes' );
check( 'yes_no junk', ectaroship_clean_yes_no( 'maybe' ), 'no' );
check( 'yes_no empty', ectaroship_clean_yes_no( '' ), 'no' );

// REST mask decision: group id of the matched route, case-insensitive (WordPress matches routes case-insensitively).
check( 'rest group lower', ectaroship_is_settings_group_request( '/wc/v3/settings/ectaroship/ectaroship_connection_key', 'ectaroship' ), true );
check( 'rest route upper-case', ectaroship_is_settings_group_request( '/WC/v3/settings/ECTAROSHIP/ectaroship_connection_key', 'ECTAROSHIP' ), true );
check( 'rest mixed case', ectaroship_is_settings_group_request( '/Wc/V3/Settings/Ectaroship', 'Ectaroship' ), true );
check( 'rest other group', ectaroship_is_settings_group_request( '/wc/v3/settings/general', 'general' ), false );
check( 'rest no group', ectaroship_is_settings_group_request( '/wc/v3/settings/ectaroship', null ), false );
check( 'rest other namespace', ectaroship_is_settings_group_request( '/other/v1/ectaroship', 'ectaroship' ), false );

// Locale is part of the cache key.
$b7 = $body; $b7['locale'] = 'nl_NL';
$b8 = $body; $b8['locale'] = 'de_DE';
check( 'locale in key', ectaroship_cache_key( 'k', $b7 ) !== ectaroship_cache_key( 'k', $b8 ), true );


// Every ectaroship_*() function the plugin calls must be defined somewhere in the plugin (a removed helper = fatal error).
$src = '';
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( dirname( __DIR__ ) . '/ectaro' ) ) as $f ) {
	if ( substr( (string) $f, -4 ) === '.php' ) {
		$src .= file_get_contents( (string) $f ) . "\n";
	}
}
preg_match_all( '/\bfunction\s+(ectaroship_[a-z0-9_]+)\s*\(/i', $src, $defined );
preg_match_all( '/(?<![\w>:$\'"])(ectaroship_[a-z0-9_]+)\s*\(/', $src, $called );
$missing = array_values( array_diff( array_unique( $called[1] ), $defined[1] ) );
check( 'every called ectaroship_* function is defined', $missing, array() );

echo "$n checks, $fail failed\n";
exit( $fail ? 1 : 0 );
