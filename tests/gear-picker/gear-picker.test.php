<?php
/**
 * Gear picker tests. Run with: php tests/gear-picker/gear-picker.test.php
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/../../' );
define( 'GEAR_ENGINE_PATH', ABSPATH );
define( 'GEAR_ENGINE_URL', 'http://example.com/' );
define( 'GEAR_ENGINE_VERSION', '1.0.0' );

function add_action() {}
$GLOBALS['_test_filters'] = array();
function add_filter( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['_test_filters'][ $tag ][] = $callback;
}
function apply_filters( $tag, $value, ...$args ) {
	if ( ! empty( $GLOBALS['_test_filters'][ $tag ] ) ) {
		foreach ( $GLOBALS['_test_filters'][ $tag ] as $callback ) {
			$value = call_user_func_array( $callback, array_merge( array( $value ), $args ) );
		}
	}
	return $value;
}
function sanitize_key( $k ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ); }
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
function __( $s ) { return $s; }
function _n( $a, $b, $n ) { return 1 === $n ? $a : $b; }
function number_format_i18n( $n ) { return (string) $n; }
function esc_url_raw( $url ) { return (string) $url; }
function has_post_thumbnail( $id ) { return false; }
function get_the_title( $post ) { return $post->post_title ?? ''; }
$GLOBALS['_test_post_meta'] = array();
function get_post_meta( $id, $key, $single = false ) {
	return $GLOBALS['_test_post_meta'][ $id ][ $key ] ?? '';
}
function update_post_meta( $id, $key, $value ) {
	$GLOBALS['_test_post_meta'][ $id ][ $key ] = $value;
	return true;
}
function wp_get_post_terms( $id, $tax, $args = array() ) { return array(); }
$GLOBALS['_test_get_the_terms'] = array();
function get_the_terms( $post_id, $taxonomy ) {
	if ( Gear_Engine_CPT::TAXONOMY !== $taxonomy ) {
		return false;
	}
	return $GLOBALS['_test_get_the_terms'][ $post_id ] ?? false;
}

function shortcode_atts( $pairs, $atts ) { return array_merge( $pairs, (array) $atts ); }
function wp_unslash( $v ) { return $v; }
function add_query_arg( $a, $u = '' ) { return 'http://example.com/?' . http_build_query( (array) $a ); }
function remove_query_arg( $k, $u = '' ) { return 'http://example.com/'; }
$GLOBALS['_test_enqueued_styles']  = array();
$GLOBALS['_test_enqueued_scripts'] = array();
function wp_enqueue_style( $h ) { $GLOBALS['_test_enqueued_styles'][] = $h; }
function wp_enqueue_script( $h ) { $GLOBALS['_test_enqueued_scripts'][] = $h; }
function sanitize_title( $s ) { return sanitize_key( $s ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_url( $s ) { return (string) $s; }
function esc_html_e( $s ) { echo esc_html( $s ); }
function esc_attr_e( $s ) { echo esc_attr( $s ); }
function wp_json_encode( $d ) { return json_encode( $d, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); }
$GLOBALS['_test_track_transients'] = false;
$GLOBALS['_test_transients']       = array();
$GLOBALS['_test_options']             = array();
$GLOBALS['_test_update_option_calls'] = 0;
function get_option( $k, $d = false ) { return $GLOBALS['_test_options'][ $k ] ?? $d; }
function update_option( $k, $v, $autoload = null ) {
	$GLOBALS['_test_options'][ $k ] = $v;
	$GLOBALS['_test_update_option_calls']++;
	return true;
}
$GLOBALS['_test_post_types'] = array();
function get_post_type( $id ) { return $GLOBALS['_test_post_types'][ $id ] ?? false; }
function get_transient( $k ) { return $GLOBALS['_test_track_transients'] ? ( $GLOBALS['_test_transients'][ $k ] ?? false ) : false; }
function set_transient( $k, $v, $t = 0 ) {
	if ( $GLOBALS['_test_track_transients'] ) {
		$GLOBALS['_test_transients'][ $k ] = $v;
	}
	return true;
}
function delete_transient( $k ) {
	unset( $GLOBALS['_test_transients'][ $k ] );
	return true;
}

class WP_Error {}
function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
class WP_Post {
	public $ID = 0;
	public $post_type = '';
	public $post_title = '';
	public $post_excerpt = '';
	public $post_content = '';
}
class Gear_Engine_CPT {
	public const POST_TYPE          = 'exercise_gear';
	public const TAXONOMY           = 'gear_category';
	public const META_EAN           = '_product_ean';
	public const META_PRICE         = '_affiliate_price';
	public const META_REGULAR_PRICE = '_regular_price';
	public const META_IN_STOCK      = '_in_stock';
	public const META_AFFILIATE_URL = '_affiliate_url';
	public const META_MERCHANT      = '_merchant_name';
	public const META_IMAGE_URL     = '_product_image_url';
	public const META_CURRENCY      = '_currency';
	public const META_LAST_SYNCED   = '_last_synced';
	public const META_SPEC_PREFIX   = '_gear_engine_spec_';
}

require_once ABSPATH . 'includes/class-gear-engine-config-loader.php';
require_once ABSPATH . 'modules/gear-picker/class-gear-engine-gear-picker.php';
require_once ABSPATH . 'modules/gear-picker/class-gear-engine-picker-diagnostics.php';

$failures = 0;
function t( $name, $ok ) {
	global $failures;
	echo ( $ok ? '[PASS] ' : '[FAIL] ' ) . $name . "\n";
	if ( ! $ok ) {
		$failures++;
	}
}

$types = Gear_Engine_Gear_Picker::get_types();
t( 'treadmill config is listed', in_array( 'treadmill', $types, true ) );
$config = Gear_Engine_Gear_Picker::get_config( 'treadmill' );
t( 'treadmill config loads', is_array( $config ) );
t( 'unknown type is an error', Gear_Engine_Gear_Picker::get_config( 'nope' ) instanceof WP_Error );
t( 'client config hides extraction rules', ! isset( Gear_Engine_Gear_Picker::get_client_config( $config )['specs'] ) && isset( Gear_Engine_Gear_Picker::get_client_config( $config )['steps'] ) );

$all_patterns = array();
foreach ( $config['specs'] as $def ) {
	$all_patterns = array_merge( $all_patterns, $def['patterns'] ?? array() );
}
$all_patterns = array_merge( $all_patterns, $config['match']['exclude_patterns'] );
t( 'every config regex compiles', ! array_filter( $all_patterns, function ( $p ) { return false === @preg_match( $p, '' ); } ) );

$match = $config['match'];
t( 'treadmill title matches', Gear_Engine_Gear_Picker::is_match( 'Titan Tredemølle X5', array(), $match ) );
t( 'category name matches', Gear_Engine_Gear_Picker::is_match( 'Titan X5', array( 'Løpebånd' ), $match ) );
t( 'unrelated product rejected', ! Gear_Engine_Gear_Picker::is_match( 'Yogamatte', array( 'Trening' ), $match ) );
t( 'accessory rejected', ! Gear_Engine_Gear_Picker::is_match( 'Underlag til tredemølle', array(), $match ) );
t( 'spare part pattern rejected', ! Gear_Engine_Gear_Picker::is_match( 'Motor til tredemølle', array(), $match ) );
t( 'excluded category rejected', ! Gear_Engine_Gear_Picker::is_match( 'Titan Tredemølle', array( 'Reservedeler' ), $match ) );
t( 'title-only words do not reject on category', Gear_Engine_Gear_Picker::is_match( 'Titan Tredemølle', array( 'Sykkel og tredemølle' ), $match ) );
t( 'scope skips include keywords', Gear_Engine_Gear_Picker::is_match( 'Titan X5', array(), $match, true ) );
t( 'scope still applies excludes', ! Gear_Engine_Gear_Picker::is_match( 'Spray for tredemølle', array(), $match, true ) );

$text = '<p>Tredemølle med hastighet opptil 18 km/t. Brukervekt maks 150 kg. Stigning opptil 12 %. Sammenleggbar, Bluetooth og 10 tommer skjerm.</p>';
$read = Gear_Engine_Gear_Picker::extract_specs( $text, $config['specs'], 9000 );
$specs = $read['specs'];
t( 'speed', 18.0 === $specs['speed'] );
t( 'weight', 150.0 === $specs['weight'] );
t( 'incline level', 12.0 === $specs['incline'] );
t( 'flags', $specs['foldable'] && $specs['app'] && $specs['screen'] && $specs['motor_incline'] && $specs['cushion'] === false && ! $specs['rehab'] );
t( 'text values are not estimates', ! array_intersect( array( 'speed', 'weight', 'app', 'motor_incline' ), $read['est'] ) );

$cheap = Gear_Engine_Gear_Picker::extract_specs( 'Enkel mølle', $config['specs'], 5000 );
t( 'cheap: speed and weight estimated', 16 === $cheap['specs']['speed'] && 120 === $cheap['specs']['weight'] && array( 'speed', 'weight' ) === $cheap['est'] );
t( 'cheap: no incline guess', null === $cheap['specs']['incline'] && false === $cheap['specs']['motor_incline'] && false === $cheap['specs']['app'] );
$pricey = Gear_Engine_Gear_Picker::extract_specs( 'Enkel mølle', $config['specs'], 20000 );
t( 'expensive: estimates scale with price', 20 === $pricey['specs']['speed'] && 150 === $pricey['specs']['weight'] && true === $pricey['specs']['motor_incline'] && true === $pricey['specs']['app'] && true === $pricey['specs']['cushion'] );
t( 'estimate threshold is exclusive for gt', 16 === Gear_Engine_Gear_Picker::extract_specs( '', $config['specs'], 16000 )['specs']['speed'] );
t( 'estimate threshold is inclusive for gte', true === Gear_Engine_Gear_Picker::extract_specs( '', $config['specs'], 8500 )['specs']['motor_incline'] );

$decimal = Gear_Engine_Gear_Picker::extract_specs( 'Topphastighet 12,5 km/t', $config['specs'], 5000 );
t( 'decimal comma', 12.5 === $decimal['specs']['speed'] );
$range = Gear_Engine_Gear_Picker::extract_specs( 'Brukervekt 30 kg', $config['specs'], 5000 );
t( 'out of range ignored (falls back to estimate)', 120 === $range['specs']['weight'] );

// Every bundled config must load and have compiling regexes and consistent references.
foreach ( $types as $type ) {
	$c = Gear_Engine_Gear_Picker::get_config( $type );
	t( "$type: loads", is_array( $c ) );
	if ( ! is_array( $c ) ) {
		continue;
	}
	$patterns = $c['match']['exclude_patterns'] ?? array();
	foreach ( $c['specs'] as $def ) {
		$patterns = array_merge( $patterns, $def['patterns'] ?? array() );
	}
	t( "$type: regexes compile", ! array_filter( $patterns, function ( $p ) { return false === @preg_match( $p, '' ); } ) );
	$slider_ids = array_column( array_filter( $c['steps'], function ( $st ) { return 'slider' === $st['type']; } ), 'id' );
	t( "$type: scoring refs are sliders", in_array( $c['scoring']['price_margin']['ref'], $slider_ids, true ) );
	$fields = array_merge( array_keys( $c['specs'] ), array( 'price' ) );
	$used   = array_column( $c['pills'], 'field' );
	t( "$type: pills use defined specs", ! array_diff( $used, $fields ) );
	t( "$type: has base scoring", isset( $c['scoring']['base'], $c['scoring']['fallback_score'] ) );
}

// Diagnostics helpers.
$D     = 'Gear_Engine_Picker_Diagnostics';
$match = array( 'include' => array( 'tredemølle' ), 'exclude' => array( 'reservedel' ), 'exclude_title' => array( 'matte' ) );
t( 'reason: matches', '' === Gear_Engine_Gear_Picker::match_reason( 'Tredemølle X', array(), $match ) );
t( 'reason: other type', 'other_type' === Gear_Engine_Gear_Picker::match_reason( 'Romaskin', array(), $match ) );
t( 'reason: excluded', 'excluded' === Gear_Engine_Gear_Picker::match_reason( 'Tredemølle matte', array(), $match ) );
t( 'reason: scope skips include', '' === Gear_Engine_Gear_Picker::match_reason( 'Romaskin', array(), $match, true ) );

t( 'types: default treadmill', array( 'treadmill' ) === $D::shortcode_types_in( '[gear_engine_gear_picker]' ) );
t( 'types: explicit + unique', array( 'romaskin', 'treadmill' ) === $D::shortcode_types_in( '[gear_engine_gear_picker type="romaskin"] [gear_engine_gear_picker type=treadmill] [gear_engine_gear_picker type="romaskin" category="x"]' ) );
t( 'types: none', array() === $D::shortcode_types_in( 'hello [gallery]' ) );

$terms = array( array( 'name' => 'Tredemøller', 'slug' => 'tredemoller', 'count' => 3 ), array( 'name' => 'Yoga', 'slug' => 'yoga', 'count' => 1 ) );
t( 'categories: suggests match', 'tredemoller' === ( $D::suggest_categories( $terms, array( 'tredemøll' ) )[0]['slug'] ?? '' ) );
t( 'categories: none', array() === $D::suggest_categories( $terms, array( 'romaskin' ) ) );

$base = array( 'total' => 20, 'qualified' => 10, 'reasons' => array(), 'samples' => array(), 'specs' => array( 'speed' => array( 'type' => 'number', 'found' => 8, 'guessed' => 2, 'missing' => 0 ) ) );
t( 'advice: healthy is ready', 'ready' === $D::status( $D::advise( $base, array(), 1 ) ) );
t( 'advice: no gear is broken', 'broken' === $D::status( $D::advise( array( 'total' => 0, 'qualified' => 0, 'reasons' => array(), 'specs' => array() ) ) ) );
$none = array_merge( $base, array( 'qualified' => 0, 'reasons' => array( 'other_type' => 20 ) ) );
t( 'advice: zero qualified is broken', 'broken' === $D::status( $D::advise( $none, array(), 1 ) ) );
$adv = $D::advise( $none, array( array( 'name' => 'T', 'slug' => 'tredemoller', 'count' => 3 ) ), 1 );
t( 'advice: suggests category slug', false !== strpos( json_encode( $adv ), 'category=\"tredemoller\"' ) );
t( 'advice: few products needs attention', 'attention' === $D::status( $D::advise( array_merge( $base, array( 'qualified' => 3 ) ), array(), 1 ) ) );
$weak = $base;
$weak['specs']['speed']['found'] = 2;
t( 'advice: weak spec coverage needs attention', 'attention' === $D::status( $D::advise( $weak, array(), 1 ) ) );
t( 'advice: unused is only a tip', 'ready' === $D::status( $D::advise( $base, array(), 0 ) ) );

// Test manual spec overrides & gear_engine_picker_item filter in evaluate_post.
$post = new WP_Post();
$post->ID = 101;
$post->post_title = 'Testmølle X99 Tredemølle';
$post->post_excerpt = 'Solid tredemølle for løping i toppklasse.';
$post->post_content = 'Kraftig motor og god ramme.';

$GLOBALS['_test_post_meta'][101] = array(
	Gear_Engine_CPT::META_IN_STOCK      => '1',
	Gear_Engine_CPT::META_PRICE         => 24990,
	Gear_Engine_CPT::META_REGULAR_PRICE => 29990,
	Gear_Engine_CPT::META_AFFILIATE_URL => 'https://example.com/sole-f85',
	Gear_Engine_CPT::META_MERCHANT      => 'Treningspartner',
);

$res_auto = Gear_Engine_Gear_Picker::evaluate_post( $post, $config );
t( 'evaluate_post: qualifies', null !== $res_auto['item'] );
t( 'evaluate_post: speed estimated before override', in_array( 'speed', $res_auto['item']['est'], true ) );

// Apply manual overrides.
$GLOBALS['_test_post_meta'][101]['_gear_engine_spec_speed']   = '22.5';
$GLOBALS['_test_post_meta'][101]['_gear_engine_spec_cushion'] = '1';
$res_over = Gear_Engine_Gear_Picker::evaluate_post( $post, $config );

t( 'override: speed override value applied', 22.5 === $res_over['item']['specs']['speed'] );
t( 'override: speed removed from estimates', ! in_array( 'speed', $res_over['item']['est'], true ) );
t( 'override: cushion flag forced to true', true === $res_over['item']['specs']['cushion'] );

// Test filter modification.
add_filter( 'gear_engine_picker_item', function( $item, $post, $cfg ) {
	if ( 101 === $item['id'] ) {
		$item['custom_badge'] = 'Editor Pick';
	}
	return $item;
}, 10, 3 );
$res_filtered = Gear_Engine_Gear_Picker::evaluate_post( $post, $config );
t( 'filter: gear_engine_picker_item mutates item', 'Editor Pick' === ( $res_filtered['item']['custom_badge'] ?? '' ) );

// Test filter rejection.
add_filter( 'gear_engine_picker_item', function( $item ) {
	return null;
} );
$res_rejected = Gear_Engine_Gear_Picker::evaluate_post( $post, $config );
t( 'filter: gear_engine_picker_item can reject item', null === $res_rejected['item'] && 'filtered' === $res_rejected['reason'] );

// Hub data verification.
t( 'hub: shortcode constant defined', 'gear_engine_gear_picker_hub' === Gear_Engine_Gear_Picker::HUB_SHORTCODE_TAG );
$hub_data = Gear_Engine_Gear_Picker::get_hub_data();
t( 'hub: categories present', isset( $hub_data['categories']['kondisjon'], $hub_data['categories']['styrke'], $hub_data['categories']['rehab'] ) );
$hub_slugs = array_column( $hub_data['items'], 'slug' );
t( 'hub: treadmill and romaskin in items', in_array( 'treadmill', $hub_slugs, true ) && in_array( 'romaskin', $hub_slugs, true ) && in_array( 'rehab-guide', $hub_slugs, true ) );
$items_by_slug = array_column( $hub_data['items'], null, 'slug' );
t( 'hub: all 12 bundled configs are available', ! array_filter( $hub_data['items'], function ( $item ) { return true !== $item['available']; } ) );

$picker_instance = new Gear_Engine_Gear_Picker();
$hub_html_first  = $picker_instance->render_hub();
$hub_html_second = $picker_instance->render_hub();
t( 'hub: renders successfully without redeclaration error', false !== strpos( $hub_html_first, 'gear-engine-hub' ) );
t( 'hub: idempotent multiple renders work cleanly', false !== strpos( $hub_html_second, 'gear-engine-hub' ) );

// Product-count gating for hub pickers (requires >= MIN_HUB_PRODUCTS = 3 qualifying products).
$GLOBALS['_test_filters']['gear_engine_picker_item'] = array();

if ( ! class_exists( 'Gear_Engine_Product_Service', false ) ) {
	class Gear_Engine_Product_Service {
		public static $raw_posts = array();
		public static $raw_posts_calls = 0;
		public static function get_raw_posts( array $args = array() ): array {
			self::$raw_posts_calls++;
			return self::$raw_posts;
		}
	}
}

$make_mock_gear_post = static function ( int $id, string $title, float $price ): WP_Post {
	$p = new WP_Post();
	$p->ID = $id;
	$p->post_title = $title;
	$p->post_excerpt = $title;
	$p->post_content = $title;
	$GLOBALS['_test_post_meta'][ $id ] = array(
		Gear_Engine_CPT::META_IN_STOCK      => '1',
		Gear_Engine_CPT::META_PRICE         => $price,
		Gear_Engine_CPT::META_AFFILIATE_URL => 'https://example.com/product/' . $id,
		Gear_Engine_CPT::META_MERCHANT      => 'TestShop',
	);
	return $p;
};

Gear_Engine_Product_Service::$raw_posts = array(
	$make_mock_gear_post( 201, 'Titan Tredemølle A', 12990 ),
	$make_mock_gear_post( 202, 'Titan Tredemølle B', 14990 ),
	$make_mock_gear_post( 203, 'Titan Tredemølle C', 16990 ),
	$make_mock_gear_post( 204, 'Concept Romaskin 1', 11990 ),
	$make_mock_gear_post( 205, 'Concept Romaskin 2', 13990 ),
);
Gear_Engine_Gear_Picker::flush_cache();

$counts = Gear_Engine_Gear_Picker::get_product_counts();
t( 'hub gating: counts treadmill=3 and romaskin=2', is_array( $counts ) && 3 === ( $counts['treadmill'] ?? -1 ) && 2 === ( $counts['romaskin'] ?? -1 ) );
t( 'hub gating: has_products enforces minimum 3 by default', Gear_Engine_Gear_Picker::has_products( 'treadmill' ) && ! Gear_Engine_Gear_Picker::has_products( 'romaskin' ) && Gear_Engine_Gear_Picker::has_products( 'romaskin', 2 ) );

$gated_hub  = Gear_Engine_Gear_Picker::get_hub_data();
$gated_slug = array_column( $gated_hub['items'], 'slug' );
t( 'hub gating: only pickers with >= 3 products stay in hub', array( 'treadmill' ) === $gated_slug );
t( 'hub gating: item carries product_count=3', 3 === ( $gated_hub['items'][0]['product_count'] ?? 0 ) );
t( 'hub gating: empty categories are omitted from hub tabs', isset( $gated_hub['categories']['all'], $gated_hub['categories']['kondisjon'] ) && ! isset( $gated_hub['categories']['styrke'], $gated_hub['categories']['rehab'] ) );

Gear_Engine_Product_Service::$raw_posts = array();
Gear_Engine_Gear_Picker::flush_cache();
$empty_hub_html = $picker_instance->render_hub();
t( 'hub gating: empty hub renders empty notice without category chips', false !== strpos( $empty_hub_html, 'gear-engine-hub__empty' ) && false === strpos( $empty_hub_html, 'gear-engine-hub__chips' ) );

// Knee support: structural flags must come from text evidence, never from price or negated/soft wording.
$knee_config = json_decode( (string) file_get_contents( __DIR__ . '/../../modules/gear-picker/configs/knestotte.json' ), true );
$knee        = static function ( string $text, float $price = 1600.0 ) use ( $knee_config ): array {
	return Gear_Engine_Gear_Picker::extract_specs( $text, $knee_config['specs'], $price )['specs'];
};

$plain_sleeve = $knee( 'Premium knestøtte sleeve i strikk, pustende og komfortabel', 2000 );
t( 'knee: expensive plain sleeve is not hinged and has no side support (no price guessing)', false === $plain_sleeve['hinged'] && false === $plain_sleeve['side_support'] && true === $plain_sleeve['sleeve'] );
t( 'knee: negated hinges ("uten hengsler") do not count', false === $knee( 'Kneskinne uten hengsler, enkel kompresjon' )['hinged'] );
t( 'knee: "ikke hengslet" does not count', false === $knee( 'Knebandasje, ikke hengslet modell' )['hinged'] );
t( 'knee: "hengselløs" does not count', false === $knee( 'Hengselløs knestøtte i neopren' )['hinged'] );

$soft = $knee( 'Knestøtte med myke sidehengsler i strikk', 900 );
t( 'knee: soft side hinges are side support, not hinged', false === $soft['hinged'] && true === $soft['side_support'] );
t( 'knee: 3D-hengsler (spiral springs) are not hinged', false === $knee( 'Knebandasje med 3D-hengsler for dynamisk støtte' )['hinged'] );
t( 'knee: spring-hinge wording is not hinged', false === $knee( 'Kneortose med fjærhengsel i tekstil' )['hinged'] );

t( 'knee: real hinged brace is hinged', true === $knee( 'Hengslet kneskinne med aluminiumsskinner og ROM-justerbar' , 2200 )['hinged'] );
t( 'knee: metal splints alone count as hinged', true === $knee( 'Kneortose med aluminiumsskinner på begge sider' )['hinged'] );
t( 'knee: negation does not hide a later real hinge ("uten hengsler" then metal splints)', true === $knee( 'Uten hengsler i foringen, men med aluminiumsskinner på sidene' )['hinged'] );
t( 'knee: "rom" as a plain word followed by adjustable straps is not ROM evidence', false === $knee( 'Gir rom for bevegelse. Justerbare stropper.' )['hinged'] );
t( 'knee: "uten sideavstivere" is not side support', false === $knee( 'Enkel kneleddsstøtte uten sideavstivere' )['side_support'] );
t( 'knee: "patellastabiliserende ring" is patella support, not side support', false === $knee( 'Komfort knestøtte med patellastabiliserende ring for optimal stabilitet' )['side_support'] );
t( 'knee: patellastabiliserende ring still counts as patella', true === $knee( 'Komfort knestøtte med patellastabiliserende ring for optimal stabilitet' )['patella'] );
t( 'knee: price estimates are gone from structural flags', ! isset( $knee_config['specs']['hinged']['estimate'] ) && ! isset( $knee_config['specs']['side_support']['estimate'] ) );

// Size-variant parsing and dedupe (bandasjeshop feed: ZK-X S–XXXXL, 50K90 side+size).
$parsed_xxxxl = Gear_Engine_Gear_Picker::strip_size_variant( 'Hengslet knestøtte | ZK-X - XXXXL' );
t( 'size: XXXXL suffix stripped', 'Hengslet knestøtte | ZK-X' === $parsed_xxxxl['base'] && 'XXXXL' === $parsed_xxxxl['size'] );
$parsed_xxxl = Gear_Engine_Gear_Picker::strip_size_variant( 'Hengslet knestøtte | ZK-X - XXXL' );
t( 'size: XXXL suffix still stripped', 'Hengslet knestøtte | ZK-X' === $parsed_xxxl['base'] && 'XXXL' === $parsed_xxxl['size'] );
$parsed_side = Gear_Engine_Gear_Picker::strip_size_variant( 'Knestøtte med hengsler | 50K90 - Høyre, L' );
t( 'size: side and size suffixes stripped', 'Knestøtte med hengsler | 50K90' === $parsed_side['base'] && 'L' === $parsed_side['size'] );

$mk_variant = static function ( string $name, float $price ): array {
	return array( 'name' => $name, 'shop' => 'Bandasjeshop', 'price' => $price, 'old' => 0 );
};
$zkx = Gear_Engine_Gear_Picker::dedupe_variants(
	array(
		$mk_variant( 'Hengslet knestøtte | ZK-X - S', 1999 ),
		$mk_variant( 'Hengslet knestøtte | ZK-X - M', 1999 ),
		$mk_variant( 'Hengslet knestøtte | ZK-X - L', 1999 ),
		$mk_variant( 'Hengslet knestøtte | ZK-X - XL', 1999 ),
		$mk_variant( 'Hengslet knestøtte | ZK-X - XXL', 1999 ),
		$mk_variant( 'Hengslet knestøtte | ZK-X - XXXL', 1999 ),
		$mk_variant( 'Hengslet knestøtte | ZK-X - XXXXL', 1749 ),
	)
);
t( 'dedupe: extreme-size sale does not hijack the representative', 1 === count( $zkx ) && 'Hengslet knestøtte | ZK-X' === $zkx[0]['name'] && 1999.0 === $zkx[0]['price'] );

$only_extreme = Gear_Engine_Gear_Picker::dedupe_variants(
	array(
		$mk_variant( 'Hengslet knestøtte | ZK-X - XXXXL', 1749 ),
	)
);
t( 'dedupe: lone extreme variant is kept', 1 === count( $only_extreme ) && 'Hengslet knestøtte | ZK-X - XXXXL' === $only_extreme[0]['name'] );

$unsized = Gear_Engine_Gear_Picker::dedupe_variants(
	array(
		$mk_variant( 'Knestøtte med hengsler | 50K90', 3279 ),
		$mk_variant( 'Knestøtte med hengsler | 50K90 - M', 3279 ),
		$mk_variant( 'Knestøtte med hengsler | 50K90 - XL', 3279 ),
	)
);
t( 'dedupe: unsized listing wins as canonical representative', 1 === count( $unsized ) && 'Knestøtte med hengsler | 50K90' === $unsized[0]['name'] );

// Merchant "Brand (Shop)" parsing: brand exposed for the card eyebrow, suppressed when the title already names it.
$post_otto = new WP_Post();
$post_otto->ID = 301;
$post_otto->post_title = 'Knestøtte med hengsler | 50K90';
$post_otto->post_excerpt = 'Ottobock Agilium Softfit 50K90 gir stabilitet.';
$post_otto->post_content = 'Ottobock Agilium Softfit 50K90 gir stabilitet.';
$GLOBALS['_test_post_meta'][301] = array(
	Gear_Engine_CPT::META_IN_STOCK      => '1',
	Gear_Engine_CPT::META_PRICE         => 3279,
	Gear_Engine_CPT::META_AFFILIATE_URL => 'https://example.com/50k90',
	Gear_Engine_CPT::META_MERCHANT      => 'Ottobock (Bandasjeshop)',
);
$res_otto = Gear_Engine_Gear_Picker::evaluate_post( $post_otto, $knee_config );
t( 'merchant: brand parsed from "Brand (Shop)"', null !== $res_otto['item'] && 'Ottobock' === $res_otto['item']['brand'] && 'Bandasjeshop' === $res_otto['item']['shop'] );

$post_dup = new WP_Post();
$post_dup->ID = 302;
$post_dup->post_title = 'Abilica - SP 900 Tredemølle';
$post_dup->post_excerpt = 'Robust spinningsykkel.';
$post_dup->post_content = 'Robust spinningsykkel.';
$GLOBALS['_test_post_meta'][302] = array(
	Gear_Engine_CPT::META_IN_STOCK      => '1',
	Gear_Engine_CPT::META_PRICE         => 14990,
	Gear_Engine_CPT::META_AFFILIATE_URL => 'https://example.com/sp900',
	Gear_Engine_CPT::META_MERCHANT      => 'Abilica (Treningspartner)',
);
$res_dup = Gear_Engine_Gear_Picker::evaluate_post( $post_dup, $config );
t( 'merchant: brand eyebrow suppressed when title already contains the brand', null !== $res_dup['item'] && '' === $res_dup['item']['brand'] && 'Treningspartner' === $res_dup['item']['shop'] );

$post_plain = new WP_Post();
$post_plain->ID = 303;
$post_plain->post_title = 'Hengslet knestøtte | ZK-X';
$post_plain->post_excerpt = 'Zamst ZK-X med borrelås.';
$post_plain->post_content = 'Zamst ZK-X med borrelås.';
$GLOBALS['_test_post_meta'][303] = array(
	Gear_Engine_CPT::META_IN_STOCK      => '1',
	Gear_Engine_CPT::META_PRICE         => 1999,
	Gear_Engine_CPT::META_AFFILIATE_URL => 'https://example.com/zkx',
	Gear_Engine_CPT::META_MERCHANT      => 'Bandasjeshop',
);
$res_plain = Gear_Engine_Gear_Picker::evaluate_post( $post_plain, $knee_config );
t( 'merchant: plain shop name yields no brand', null !== $res_plain['item'] && '' === $res_plain['item']['brand'] && 'Bandasjeshop' === $res_plain['item']['shop'] );

// Knee support: quick-preset coverage fixes (bandasjeshop feed wording).
t( 'knee: sewn-in stays count as side support', true === $knee( 'ZAMST EK-1 designet med supertynne innsydde skinner som gir god støtte' )['side_support'] );
t( 'knee: Regin Stays count as side support', true === $knee( 'ZK-PROTECT har funksjonelle Regin Stays som beskytter mot overdreven sidebevegelse' )['side_support'] );
t( 'knee: elements on each side of the knee count as side support', true === $knee( 'Fire flate elastiske elementer – to på hver side av kneet – støtter leddbåndene' )['side_support'] );
t( 'knee: silicone pad under kne cap is patella strap, not side support', false === $knee( 'Knestropp med anatomisk riktig silikonpute plassert direkte under kneskålen' )['side_support'] );
t( 'knee: wash instructions about removing splints are not hinged', false === $knee( 'Når du har fjernet aluminiumsskinnene, kan du vaske produktet ved 30 grader' )['hinged'] );
t( 'knee: compatibility mention of other braces is not hinged', false === $knee( 'Knesokken kan brukes med alle våre knebandasjer og kneskinner' )['hinged'] );
t( 'knee: real hinged brace survives the new ignore patterns', true === $knee( 'Knestøtte med hengsler og slanke aluminiumsskinner som stabiliserer hele kneleddet' )['hinged'] );
t( 'knee match: knestrømpe sock qualifies', '' === Gear_Engine_Gear_Picker::match_reason( 'Knestrømpe | 29K193 - XS/S', array(), $knee_config['match'] ) );
t( 'knee match: patella strap brace qualifies', '' === Gear_Engine_Gear_Picker::match_reason( 'Patella-støtte | 8320N - Høyre, M', array(), $knee_config['match'] ) );
t( 'knee match: kneskålstøtte qualifies', '' === Gear_Engine_Gear_Picker::match_reason( 'Kneskålstøtte | 8360 - L', array(), $knee_config['match'] ) );
t( 'knee match: knestropp for hopperkne is not killed by accessory pattern', '' === Gear_Engine_Gear_Picker::match_reason( 'Knestropp for hoppers kne | 40202', array(), $knee_config['match'] ) );
t( 'knee match: real accessory strap wording still excluded', 'excluded' === Gear_Engine_Gear_Picker::match_reason( 'Knestøtte | justerbar stropp for ekstra kompresjon', array(), $knee_config['match'] ) );
t( 'knee match: knebeskytter protection stays out of scope', 'other_type' === Gear_Engine_Gear_Picker::match_reason( 'Neopren knebeskytter med pute | 777 - L', array(), $knee_config['match'] ) );
t( 'knee presets: acl budget reaches premium hinged braces', 3500 === $knee_config['presets'][0]['answers']['b'] );
t( 'knee presets: moderate budget covers Regin Stays tier', 1500 === $knee_config['presets'][1]['answers']['b'] );

// Rehab guide: precise area/heat vocabulary and dynamic preset source.
$rehab_config = Gear_Engine_Gear_Picker::get_config( 'rehab-guide' );
$rehab = static function ( string $text ): array {
	$read = Gear_Engine_Gear_Picker::extract_specs( $text, Gear_Engine_Gear_Picker::get_config( 'rehab-guide' )['specs'], 500 );
	return $read['specs'];
};
t( 'rehab: fotball does not trigger ankle area', false === $rehab( 'Massasjeball for fotballspillere' )['area_ankle'] );
t( 'rehab: fotbue triggers ankle area', true === $rehab( 'Støtte for fotbue og hæl' )['area_ankle'] );
t( 'rehab: heat and cold products flagged', true === $rehab( 'Kuldepakning og varmepute for akutte skader' )['heat_cold'] );
t( 'rehab: wrist brace counts as support', true === $rehab( 'Håndleddsstøtte med borrelås' )['support'] );
t( 'rehab: compression stocking qualifies', '' === Gear_Engine_Gear_Picker::match_reason( 'Kompresjonsstrømper mot embolisme', array(), $rehab_config['match'] ) );
t( 'rehab: presets generated dynamically from goal step', is_array( $rehab_config['presets'] ) && 'goal' === $rehab_config['presets']['from'] );
t( 'rehab: weight slider has no global hard rule', array() === $rehab_config['steps'][3]['rules'] );

// Ankle support: tier vocabulary built from real bandasjeshop feed texts.
$ankle_config = Gear_Engine_Gear_Picker::get_config( 'ankelstotte' );
$ankle = static function ( string $text ): array {
	$read = Gear_Engine_Gear_Picker::extract_specs( $text, Gear_Engine_Gear_Picker::get_config( 'ankelstotte' )['specs'], 500 );
	return $read['specs'];
};
$ankle_sleeve = $ankle( 'Kombinasjon av elastiske og uelastiske materialer for optimal støtte' );
t( 'ankle: plain elastisk still counts as sleeve', true === $ankle_sleeve['sleeve'] );
$ankle_unelastisk = $ankle( 'Det smarte justeringssystemet med to uelastiske velurstrimler som strammes med spenner' );
t( 'ankle: uelastisk does not trigger sleeve', false === $ankle_unelastisk['sleeve'] );
$ankle_care = $ankle( 'Du kan enkelt holde bandasjen ren ved å vaske den i maskin på 40 grader – husk å feste alle stroppene for å ivareta borrelåsen. Den er ultratynn og elastisk.' );
t( 'ankle: strap mention only in care text does not trigger straps', false === $ankle_care['straps'] );
t( 'ankle: sleeve still detected alongside care text', true === $ankle_care['sleeve'] );
$ankle_shell = $ankle( 'Ankelskinne med to anatomisk formede plastkomponenter og minneskum som immobiliserer foten' );
t( 'ankle: plastic shell components trigger shell', true === $ankle_shell['shell'] );
$ankle_stays = $ankle( 'Zamst ankelstøtte med innsydde skinner og tre-veis borrelåsstroppsystem' );
t( 'ankle: sewn-in stays are not a rigid shell', false === $ankle_stays['shell'] );
t( 'ankle: strap system detected', true === $ankle_stays['straps'] );
$ankle_inv = $ankle( 'Støtten begrenser inversjon og eversjon og hindrer at leddbåndene rives over' );
t( 'ankle: inversion control detected', true === $ankle_inv['inversion'] );
t( 'ankle match: ankelskinne qualifies', '' === Gear_Engine_Gear_Picker::match_reason( 'Ankelskinne | 50S8 - S', array(), $ankle_config['match'] ) );
t( 'ankle match: kids bandage excluded', 'excluded' === Gear_Engine_Gear_Picker::match_reason( 'Ankelbandasje for barn | 284TK', array(), $ankle_config['match'] ) );
t( 'ankle match: training strap accessory excluded', 'other_type' === Gear_Engine_Gear_Picker::match_reason( 'Ankelstropp for treningsbånd', array(), $ankle_config['match'] ) );
t( 'ankle match: insoles stay out of scope', 'other_type' === Gear_Engine_Gear_Picker::match_reason( 'Støtabsorberende såler for hele foten | CNS - 44-45', array(), $ankle_config['match'] ) );
t( 'ankle: presets generated dynamically from problem step', is_array( $ankle_config['presets'] ) && 'problem' === $ankle_config['presets']['from'] );
t( 'ankle: budget slider reaches premium shell tier', 3500 === $ankle_config['steps'][3]['max'] );

// Enriched data files (data-pipeline output): curated specs keyed by group_id.
t( 'enriched: data files are not picker types', ! in_array( 'knestotter_enriched', Gear_Engine_Gear_Picker::get_types(), true ) );
t( 'enriched: plural slug resolves for type knestotte', is_array( Gear_Engine_Gear_Picker::get_enriched( 'knestotte' ) ) );
t( 'enriched: absent for types without a file', null === Gear_Engine_Gear_Picker::get_enriched( 'romaskin' ) );
t( 'enriched: signature empty without file', '' === Gear_Engine_Gear_Picker::get_enriched_signature( 'romaskin' ) && '' !== Gear_Engine_Gear_Picker::get_enriched_signature( 'knestotte' ) );
t( 'group_id: matches pipeline slug', 'knestotte-8353' === Gear_Engine_Gear_Picker::compute_group_id( 'Knestøtte | 8353 - M' ) );
t( 'group_id: norwegian folding (å/æ) like python', 'knestotte-med-stalfjaerer-170xt' === Gear_Engine_Gear_Picker::compute_group_id( 'Knestøtte med stålfjærer | 170XT - Høyre, L' ) );
t( 'group_id: en-dash and size stripped', 'knestotte-standard-40701' === Gear_Engine_Gear_Picker::compute_group_id( 'Knestøtte – standard | 40701 - XL' ) );

$mk_knee_post = static function ( int $id, string $title, float $price ): WP_Post {
	$p = new WP_Post();
	$p->ID = $id;
	$p->post_title = $title;
	$p->post_excerpt = 'Knestøtte fra testbutikk.';
	$p->post_content = 'Knestøtte.';
	$GLOBALS['_test_post_meta'][ $id ] = array(
		Gear_Engine_CPT::META_IN_STOCK      => '1',
		Gear_Engine_CPT::META_PRICE         => $price,
		Gear_Engine_CPT::META_AFFILIATE_URL => 'https://example.com/knee/' . $id,
		Gear_Engine_CPT::META_MERCHANT      => 'Bandasjeshop',
	);
	return $p;
};

$res_8353 = Gear_Engine_Gear_Picker::evaluate_post( $mk_knee_post( 401, 'Knestøtte | 8353 - M', 3029 ), $knee_config );
t( 'enriched: curated specs beat silent text', null !== $res_8353['item']
	&& true === $res_8353['item']['specs']['hinged']
	&& true === $res_8353['item']['specs']['wrap']
	&& true === $res_8353['item']['enriched']
	&& 'knestotte-8353' === $res_8353['item']['group_id'] );

$res_5090 = Gear_Engine_Gear_Picker::evaluate_post( $mk_knee_post( 402, 'Knestøtte med hengsler | 50K90 - Høyre, M', 3279 ), $knee_config );
t( 'enriched: 50K90 resolved with pull-on wrap=false', null !== $res_5090['item']
	&& false === $res_5090['item']['specs']['wrap']
	&& true === $res_5090['item']['specs']['hinged'] );

$enriched_prop = new ReflectionProperty( Gear_Engine_Gear_Picker::class, 'enriched_cache' );
$enriched_map  = $enriched_prop->getValue( null );
$enriched_map['test-null-enriched'] = array(
	'knestotte-nulltest' => array(
		'hinged' => true,
		'wrap'   => null,
	),
);
$enriched_prop->setValue( null, $enriched_map );
$null_post               = $mk_knee_post( 404, 'Knestøtte Nulltest - M', 1990 );
$null_post->post_excerpt = 'Med borrelås.';
$null_post->post_content = 'Med borrelås.';
$null_cfg                = $knee_config;
$null_cfg['id']          = 'test-null-enriched';
$res_null                = Gear_Engine_Gear_Picker::evaluate_post( $null_post, $null_cfg );
t( 'enriched: curated null stays unknown even when text says borrelås', null !== $res_null['item']
	&& null === $res_null['item']['specs']['wrap']
	&& true === $res_null['item']['specs']['hinged'] );
Gear_Engine_Gear_Picker::flush_cache();

$res_unknown = Gear_Engine_Gear_Picker::evaluate_post( $mk_knee_post( 403, 'Knestøtte | UKJENT-9 - M', 799 ), $knee_config );
t( 'enriched: group missing from file falls back to text extraction', null !== $res_unknown['item']
	&& false === $res_unknown['item']['enriched']
	&& false === $res_unknown['item']['specs']['hinged']
	&& 'knestotte-ukjent-9' === $res_unknown['item']['group_id'] );

$non_enr_post = $mk_knee_post( 409, 'Concept2 Romaskin', 12990 );
$non_enr_post->post_excerpt = 'Romaskin.';
$non_enr_post->post_content = 'Romaskin.';
$res_non_enr = Gear_Engine_Gear_Picker::evaluate_post( $non_enr_post, Gear_Engine_Gear_Picker::get_config( 'romaskin' ) );
t( 'enriched: non-enriched picker payload unchanged', null !== $res_non_enr['item'] && ! isset( $res_non_enr['item']['group_id'] ) && ! isset( $res_non_enr['item']['enriched'] ) && ! isset( $res_non_enr['item']['sizes'] ) );

$merged = Gear_Engine_Gear_Picker::merge_enriched_groups(
	array(
		array( 'name' => 'Hengslet knestøtte | ZK-X - S', 'price' => 1999.0, 'shop' => 'Bandasjeshop' ),
		array( 'name' => 'Hengslet knestøtte | ZK-X - M', 'price' => 1749.0, 'shop' => 'Bandasjeshop' ),
		array( 'name' => 'Hengslet knestøtte | ZK-X - Høyre, L', 'price' => 1999.0, 'shop' => 'Bandasjeshop' ),
		array( 'name' => 'Hengslet knestøtte | ZK-X - Høyre, L', 'price' => 1999.0, 'shop' => 'Annen Butikk' ),
		array( 'name' => 'Knestropp for hoppers kne | 40202', 'price' => 399.0, 'shop' => 'Bandasjeshop' ),
	)
);
t( 'merge: same-shop variants merge while separate shops stay distinct', 3 === count( $merged ) );
t( 'merge: representative is best size with fresh price, raw group_id and stripped name', 'Hengslet knestøtte | ZK-X' === $merged[0]['name'] && 1749.0 === $merged[0]['price'] && 'hengslet-knestotte-zk-x' === $merged[0]['group_id'] && 'Bandasjeshop' === $merged[0]['shop'] );
t( 'merge: available sizes collected per shop', array( 'M', 'L', 'S' ) === $merged[0]['sizes'] );
t( 'merge: second shop stays separate with its own sizes and raw group_id', 'Hengslet knestøtte | ZK-X - Høyre, L' === $merged[1]['name'] && 'Annen Butikk' === $merged[1]['shop'] && 'hengslet-knestotte-zk-x' === $merged[1]['group_id'] && array( 'L' ) === $merged[1]['sizes'] );
t( 'merge: lone listing keeps its name', 'Knestropp for hoppers kne | 40202' === $merged[2]['name'] && array() === $merged[2]['sizes'] );

$mk_shop_knee_post = static function ( int $id, string $title, float $price, string $shop ): WP_Post {
	$p = new WP_Post();
	$p->ID = $id;
	$p->post_title = $title;
	$p->post_excerpt = 'Knestøtte fra testbutikk.';
	$p->post_content = 'Knestøtte.';
	$GLOBALS['_test_post_meta'][ $id ] = array(
		Gear_Engine_CPT::META_IN_STOCK      => '1',
		Gear_Engine_CPT::META_PRICE         => $price,
		Gear_Engine_CPT::META_AFFILIATE_URL => 'https://example.com/knee/' . $id,
		Gear_Engine_CPT::META_MERCHANT      => $shop,
	);
	return $p;
};

Gear_Engine_Product_Service::$raw_posts = array(
	$mk_shop_knee_post( 410, 'Hengslet knestøtte | ZK-X - S', 1999.0, 'Bandasjeshop' ),
	$mk_shop_knee_post( 411, 'Hengslet knestøtte | ZK-X - M', 1749.0, 'Bandasjeshop' ),
	$mk_shop_knee_post( 412, 'Hengslet knestøtte | ZK-X - M', 1899.0, 'Annen Butikk' ),
);
$deduped_products = Gear_Engine_Gear_Picker::get_products( 'knestotte', $knee_config );
t( 'collapse: dedupe_variants=true collapses same shop and keeps other shop', 2 === count( $deduped_products ) && 1749.0 === $deduped_products[0]['price'] && array( 'M', 'S' ) === $deduped_products[0]['sizes'] && 'Annen Butikk' === $deduped_products[1]['shop'] );

$no_dedupe_knee = $knee_config;
$no_dedupe_knee['match']['dedupe_variants'] = false;
$uncollapsed_products = Gear_Engine_Gear_Picker::get_products( 'knestotte', $no_dedupe_knee );
t( 'collapse: dedupe_variants=false keeps all enriched listings unmerged', 3 === count( $uncollapsed_products ) && true === $uncollapsed_products[0]['enriched'] && true === $uncollapsed_products[2]['enriched'] );
Gear_Engine_Product_Service::$raw_posts = array();

$ankle_enriched = Gear_Engine_Gear_Picker::get_enriched( 'ankelstotte' );
t( 'ankle enriched: data file is not a picker type', ! in_array( 'ankelstotte_enriched', Gear_Engine_Gear_Picker::get_types(), true ) );
t( 'ankle enriched: resolves all 11 products', is_array( $ankle_enriched ) && 11 === count( $ankle_enriched ) );
t( 'ankle: dedupe_variants enabled for size/side collapsing', true === ( $ankle_config['match']['dedupe_variants'] ?? false ) );

$ankle_a2dx_post = $mk_shop_knee_post( 420, 'Kraftig ankelstøtte | A2-DX', 1299.0, 'Bandasjeshop' );
$ankle_a2dx_post->post_excerpt = 'Ankelstøtte.';
$ankle_a2dx_post->post_content = 'Ankelstøtte.';
$res_a2dx = Gear_Engine_Gear_Picker::evaluate_post( $ankle_a2dx_post, $ankle_config );
t( 'ankle enriched: curated shell beats silent text on A2-DX', null !== $res_a2dx['item']
	&& true === $res_a2dx['item']['specs']['shell']
	&& true === $res_a2dx['item']['specs']['straps']
	&& true === $res_a2dx['item']['specs']['inversion']
	&& true === $res_a2dx['item']['enriched']
	&& 'kraftig-ankelstotte-a2-dx' === $res_a2dx['item']['group_id'] );

$bike_config  = json_decode( file_get_contents( __DIR__ . '/../../modules/gear-picker/configs/ergometersykkel.json' ), true );
$tread_config = json_decode( file_get_contents( __DIR__ . '/../../modules/gear-picker/configs/treadmill.json' ), true );

$bike_neg = Gear_Engine_Gear_Picker::extract_specs(
	'Ergometersykkel. Setet kan enkelt innstilles, raskt å bestille. Ikke en spinningsykkel, alternativ til spinning og uten ryggstøtte. Ikke magnetisk motstand, friksjonsmotstand i stedet for magnetisk. Støtter ikke Zwift eller app, uten Bluetooth.',
	$bike_config['specs'],
	5000.0
);
t( 'bike fallback: negations and innstilles/bestille do not trigger false flags at 5000',
	false === $bike_neg['specs']['quiet']
	&& false === $bike_neg['specs']['spinning']
	&& false === $bike_neg['specs']['recumbent']
	&& false === $bike_neg['specs']['magnetic']
	&& false === $bike_neg['specs']['app']
	&& ! in_array( 'magnetic', $bike_neg['est'], true )
	&& ! in_array( 'quiet', $bike_neg['est'], true )
	&& ! in_array( 'app', $bike_neg['est'], true ) );

$bike_neg_low = Gear_Engine_Gear_Picker::extract_specs(
	'Ergometersykkel uten lavt innsteg.',
	$bike_config['specs'],
	5000.0
);
t( 'bike fallback: uten lavt innsteg keeps low_step false', false === $bike_neg_low['specs']['low_step'] );

$bike_fly_1 = Gear_Engine_Gear_Picker::extract_specs(
	'Trimsykkel med stillegående magnetmotstand og svingmasse på 12 kg. Bluetooth og lavt innsteg.',
	$bike_config['specs'],
	5000.0
);
$bike_fly_2 = Gear_Engine_Gear_Picker::extract_specs(
	'Trimsykkel med Svinghjulsvekt: 9,5 kg.',
	$bike_config['specs'],
	5000.0
);
t( 'bike fallback: flywheel parses svingmasse and svinghjulsvekt',
	12.0 === $bike_fly_1['specs']['flywheel']
	&& true === $bike_fly_1['specs']['quiet']
	&& true === $bike_fly_1['specs']['magnetic']
	&& true === $bike_fly_1['specs']['app']
	&& true === $bike_fly_1['specs']['low_step']
	&& 9.5 === $bike_fly_2['specs']['flywheel'] );

t( 'bike match_reason: keeps Spinningsykkel med SPD-pedaler og gel-sete',
	'' === Gear_Engine_Gear_Picker::match_reason( 'Spinningsykkel med SPD-pedaler og gel-sete', array(), $bike_config['match'] ) );
t( 'bike match_reason: excludes Sete til trimsykkel',
	'excluded' === Gear_Engine_Gear_Picker::match_reason( 'Sete til trimsykkel', array(), $bike_config['match'] ) );
t( 'bike match_reason: excludes Sykkelsete komfort',
	'excluded' === Gear_Engine_Gear_Picker::match_reason( 'Sykkelsete komfort', array( 'Ergometersykkel' ), $bike_config['match'] )
	&& 'excluded' === Gear_Engine_Gear_Picker::match_reason( 'Sykkelsete komfort', array(), $bike_config['match'], true ) );

$tread_range = Gear_Engine_Gear_Picker::extract_specs(
	'Tredemølle med hastighet 3–20 km/t.',
	$tread_config['specs'],
	6000.0
);
$tread_fra_til = Gear_Engine_Gear_Picker::extract_specs(
	'Tredemølle med hastighet fra 3 km/t til 20 km/t.',
	$tread_config['specs'],
	6000.0
);
$tread_top = Gear_Engine_Gear_Picker::extract_specs(
	'Tredemølle. Startfart 1 km/t. Topphastighet 22 km/t.',
	$tread_config['specs'],
	6000.0
);
t( 'treadmill fallback: speed reads upper bound and Topphastighet before lower start speed',
	20.0 === $tread_range['specs']['speed']
	&& 20.0 === $tread_fra_til['specs']['speed']
	&& 22.0 === $tread_top['specs']['speed'] );

$tread_neg = Gear_Engine_Gear_Picker::extract_specs(
	'Kompakt tredemølle til hjemmet. Ikke sammenleggbar. Manuell stigning, 0 % stigning. Tåler belastning opptil 140 kg. Ingen Bluetooth eller app, uten touchskjerm.',
	$tread_config['specs'],
	6000.0
);
t( 'treadmill fallback: compact non-foldable and negations stay false/null at 6000',
	false === $tread_neg['specs']['foldable']
	&& false === $tread_neg['specs']['motor_incline']
	&& null === $tread_neg['specs']['incline']
	&& false === $tread_neg['specs']['app']
	&& false === $tread_neg['specs']['screen']
	&& ! in_array( 'motor_incline', $tread_neg['est'], true )
	&& ! in_array( 'app', $tread_neg['est'], true ) );

$bike_enriched = Gear_Engine_Gear_Picker::get_enriched( 'ergometersykkel' );
t( 'bike enriched: data file is not a picker type', ! in_array( 'ergometersykkel_enriched', Gear_Engine_Gear_Picker::get_types(), true ) );
t( 'bike enriched: resolves all 50 products', is_array( $bike_enriched ) && 50 === count( $bike_enriched ) );

$bike_racer_post = $mk_shop_knee_post( 430, 'Abilica - Premium Racer 90 Spinningsykkel', 12999.0, 'Treningspartner' );
$bike_racer_post->post_excerpt = 'Spinningsykkel.';
$bike_racer_post->post_content = 'Spinningsykkel.';
$res_racer = Gear_Engine_Gear_Picker::evaluate_post( $bike_racer_post, $bike_config );
t( 'bike enriched: curated specs beat silent text on Premium Racer 90',
	null !== $res_racer['item']
	&& true === $res_racer['item']['enriched']
	&& 'abilica-premium-racer-90-spinningsykkel' === $res_racer['item']['group_id']
	&& 150.0 === $res_racer['item']['specs']['weight']
	&& 16.0 === $res_racer['item']['specs']['flywheel']
	&& false === $res_racer['item']['specs']['low_step']
	&& true === $res_racer['item']['specs']['spinning']
	&& false === $res_racer['item']['specs']['recumbent']
	&& true === $res_racer['item']['specs']['magnetic']
	&& true === $res_racer['item']['specs']['quiet']
	&& true === $res_racer['item']['specs']['app']
	&& array() === $res_racer['item']['est'] );

$bike_keiser_post = $mk_shop_knee_post( 431, 'Keiser - M3i FTMS display Spinningsykkel', 37990.0, 'Treningspartner' );
$bike_keiser_post->post_excerpt = 'Spinningsykkel.';
$bike_keiser_post->post_content = 'Spinningsykkel.';
$res_keiser = Gear_Engine_Gear_Picker::evaluate_post( $bike_keiser_post, $bike_config );
t( 'bike enriched: curated null flywheel stays unknown and unestimated at 37990',
	null !== $res_keiser['item']
	&& true === $res_keiser['item']['enriched']
	&& 'keiser-m3i-ftms-display-spinningsykkel' === $res_keiser['item']['group_id']
	&& 159.0 === $res_keiser['item']['specs']['weight']
	&& null === $res_keiser['item']['specs']['flywheel']
	&& ! in_array( 'flywheel', $res_keiser['item']['est'], true ) );

$tread_enriched = Gear_Engine_Gear_Picker::get_enriched( 'treadmill' );
t( 'treadmill enriched: data file is not a picker type', ! in_array( 'treadmill_enriched', Gear_Engine_Gear_Picker::get_types(), true ) );
t( 'treadmill enriched: resolves all 64 products', is_array( $tread_enriched ) && 64 === count( $tread_enriched ) );

$tread_f85_post = $mk_shop_knee_post( 440, 'Sole - F85 Tredemølle', 32999.0, 'Treningspartner' );
$tread_f85_post->post_excerpt = 'Tredemølle.';
$tread_f85_post->post_content = 'Tredemølle.';
$res_f85 = Gear_Engine_Gear_Picker::evaluate_post( $tread_f85_post, $tread_config );
t( 'treadmill enriched: curated specs beat silent text on Sole F85',
	null !== $res_f85['item']
	&& true === $res_f85['item']['enriched']
	&& 'sole-f85-tredemolle' === $res_f85['item']['group_id']
	&& 22.0 === $res_f85['item']['specs']['speed']
	&& 170.0 === $res_f85['item']['specs']['weight']
	&& 15.0 === $res_f85['item']['specs']['incline']
	&& true === $res_f85['item']['specs']['motor_incline']
	&& true === $res_f85['item']['specs']['foldable']
	&& true === $res_f85['item']['specs']['app']
	&& false === $res_f85['item']['specs']['screen']
	&& true === $res_f85['item']['specs']['cushion']
	&& false === $res_f85['item']['specs']['rehab']
	&& array() === $res_f85['item']['est'] );

$tread_wp_post = $mk_shop_knee_post( 441, 'Abilica - WalkPad 100', 5999.0, 'Treningspartner' );
$tread_wp_post->post_excerpt = 'Gåmølle.';
$tread_wp_post->post_content = 'Gåmølle.';
$res_wp = Gear_Engine_Gear_Picker::evaluate_post( $tread_wp_post, $tread_config, true );
t( 'treadmill enriched: curated WalkPad 100 resolves flat no-incline specs',
	null !== $res_wp['item']
	&& true === $res_wp['item']['enriched']
	&& 'abilica-walkpad-100' === $res_wp['item']['group_id']
	&& 12.0 === $res_wp['item']['specs']['speed']
	&& 100.0 === $res_wp['item']['specs']['weight']
	&& null === $res_wp['item']['specs']['incline']
	&& false === $res_wp['item']['specs']['motor_incline']
	&& true === $res_wp['item']['specs']['foldable']
	&& false === $res_wp['item']['specs']['cushion']
	&& array() === $res_wp['item']['est'] );

$tread_rehab_post = $mk_shop_knee_post( 442, 'Tredemølle Platinum TR30 Core', 62250.0, 'Sportgymbutikken' );
$tread_rehab_post->post_excerpt = 'Tredemølle.';
$tread_rehab_post->post_content = 'Tredemølle.';
$res_rehab = Gear_Engine_Gear_Picker::evaluate_post( $tread_rehab_post, $tread_config );
t( 'treadmill enriched: curated Platinum TR30 Core resolves rehab and cushion specs',
	null !== $res_rehab['item']
	&& true === $res_rehab['item']['enriched']
	&& 'tredemolle-platinum-tr30-core' === $res_rehab['item']['group_id']
	&& true === $res_rehab['item']['specs']['rehab']
	&& true === $res_rehab['item']['specs']['cushion']
	&& 20.0 === $res_rehab['item']['specs']['speed']
	&& 150.0 === $res_rehab['item']['specs']['weight']
	&& 15.0 === $res_rehab['item']['specs']['incline'] );

$parsed_talo = Gear_Engine_Gear_Picker::strip_size_variant( 'Actimove TaloMotion ankelstøtte høyre, Medium, 1 stk.' );
t( 'size: pack count, word size, and lowercase side stripped', 'Actimove TaloMotion ankelstøtte' === $parsed_talo['base'] && 'M' === $parsed_talo['size'] );

$parsed_onesize = Gear_Engine_Gear_Picker::strip_size_variant( 'Futuro Sport Ankelstøtte, Onesize, 1 stk.' );
t( 'size: pack count and Onesize normalized to ONE SIZE', 'Futuro Sport Ankelstøtte' === $parsed_onesize['base'] && 'ONE SIZE' === $parsed_onesize['size'] );

$parsed_rx = Gear_Engine_Gear_Picker::strip_size_variant( 'RX Knee Sleeve, 7 mm, black, xlarge' );
t( 'size: xlarge word suffix normalized to XL', 'RX Knee Sleeve, 7 mm, black' === $parsed_rx['base'] && 'XL' === $parsed_rx['size'] );

$parsed_sbd = Gear_Engine_Gear_Picker::strip_size_variant( 'SBD Knee Sleeves, 7 mm, black/red, xxxsmall' );
t( 'size: xxxsmall word suffix normalized to XXXS', 'SBD Knee Sleeves, 7 mm, black/red' === $parsed_sbd['base'] && 'XXXS' === $parsed_sbd['size'] );

t( 'knee match: excludes JOBST compression stocking without terms',
	'excluded' === Gear_Engine_Gear_Picker::match_reason( 'JOBST Opaque knestrømpe klasse1, Large, natural, 1 par', array(), $knee_config['match'] ) );
t( 'knee match: excludes JOBST compression stocking with category term',
	'excluded' === Gear_Engine_Gear_Picker::match_reason( 'JOBST Opaque knestrømpe klasse1, Large, natural, 1 par', array( 'Helse og livsstil > Hjerte og blodtrykk' ), $knee_config['match'] ) );
t( 'knee match: excludes Mabs compression stocking',
	'excluded' === Gear_Engine_Gear_Picker::match_reason( 'Mabs Nylon Knestrømpe Klasse 1, Small, sort, 1 par', array(), $knee_config['match'] ) );
t( 'knee match: still keeps Knestrømpe | 29K193 - XS/S',
	'' === Gear_Engine_Gear_Picker::match_reason( 'Knestrømpe | 29K193 - XS/S', array(), $knee_config['match'] ) );
t( 'ankle match: excludes Actimove Kids youth sleeve',
	'excluded' === Gear_Engine_Gear_Picker::match_reason( 'Actimove Actimove Kids Ankelstøtte Ungdom, 11-15 år, 1 stk.', array(), $ankle_config['match'] ) );

$knee_enriched = Gear_Engine_Gear_Picker::get_enriched( 'knestotte' );
t( 'knee enriched: resolves all 35 products', is_array( $knee_enriched ) && 35 === count( $knee_enriched ) );

$genu_post = $mk_shop_knee_post( 450, 'Actimove GenuMotion knestøtte, Large, 1 stk.', 549.0, 'Farmasiet' );
$genu_post->post_excerpt = 'Knestøtte.';
$genu_post->post_content = 'Knestøtte.';
$res_genu = Gear_Engine_Gear_Picker::evaluate_post( $genu_post, $knee_config );
t( 'knee enriched: Actimove GenuMotion collapses and resolves specs',
	null !== $res_genu['item']
	&& true === $res_genu['item']['enriched']
	&& 'actimove-genumotion-knestotte' === $res_genu['item']['group_id']
	&& false === $res_genu['item']['specs']['hinged']
	&& true === $res_genu['item']['specs']['side_support']
	&& true === $res_genu['item']['specs']['sleeve']
	&& true === $res_genu['item']['specs']['patella']
	&& false === $res_genu['item']['specs']['wrap'] );

$rx_post = $mk_shop_knee_post( 451, 'RX Knee Sleeve, 7 mm, black, large', 369.0, 'Sportgymbutikken' );
$rx_post->post_excerpt = 'Knee sleeve.';
$rx_post->post_content = 'Knee sleeve.';
$res_rx = Gear_Engine_Gear_Picker::evaluate_post( $rx_post, $knee_config );
t( 'knee enriched: RX Knee Sleeve 7 mm collapses and resolves specs',
	null !== $res_rx['item']
	&& true === $res_rx['item']['enriched']
	&& 'rx-knee-sleeve-7-mm-black' === $res_rx['item']['group_id']
	&& false === $res_rx['item']['specs']['hinged']
	&& false === $res_rx['item']['specs']['side_support']
	&& true === $res_rx['item']['specs']['sleeve']
	&& false === $res_rx['item']['specs']['patella']
	&& false === $res_rx['item']['specs']['wrap'] );

$futuro_ank_post = $mk_shop_knee_post( 452, 'Futuro Sport Ankelstøtte, Onesize, 1 stk.', 279.0, 'Farmasiet' );
$futuro_ank_post->post_excerpt = 'Ankelstøtte.';
$futuro_ank_post->post_content = 'Ankelstøtte.';
$res_futuro_ank = Gear_Engine_Gear_Picker::evaluate_post( $futuro_ank_post, $ankle_config );
t( 'ankle enriched: Futuro Sport Ankelstøtte collapses and resolves specs',
	null !== $res_futuro_ank['item']
	&& true === $res_futuro_ank['item']['enriched']
	&& 'futuro-sport-ankelstotte' === $res_futuro_ank['item']['group_id']
	&& false === $res_futuro_ank['item']['specs']['shell']
	&& true === $res_futuro_ank['item']['specs']['straps']
	&& true === $res_futuro_ank['item']['specs']['sleeve']
	&& true === $res_futuro_ank['item']['specs']['inversion'] );

// Cache pre-warming + lock behavior (single catalog scan).
Gear_Engine_Gear_Picker::flush_cache();
$GLOBALS['_test_track_transients'] = true;
$GLOBALS['_test_transients']       = array();
Gear_Engine_Product_Service::$raw_posts_calls = 0;
Gear_Engine_Product_Service::$raw_posts = array(
	$make_mock_gear_post( 460, 'Titan Tredemølle Warm Test', 13990 ),
);
$warmed_types = Gear_Engine_Gear_Picker::warm_caches();
$count_transients = array_filter( array_keys( $GLOBALS['_test_transients'] ), static function ( $k ) { return 0 === strpos( $k, 'gear_engine_picker_counts_' ); } );
$prod_transients  = array_filter( array_keys( $GLOBALS['_test_transients'] ), static function ( $k ) { return 0 === strpos( $k, 'gear_engine_picker_' ) && 0 !== strpos( $k, 'gear_engine_picker_counts_' ); } );
t( 'cache warm: warms all picker configs and releases lock transient',
	in_array( 'treadmill', $warmed_types, true )
	&& ! isset( $GLOBALS['_test_transients']['gear_engine_picker_cache_warming'] )
	&& ! empty( $GLOBALS['_test_transients'] ) );
t( 'cache warm: performs exactly 1 raw_posts scan and writes counts + per-type transients',
	1 === Gear_Engine_Product_Service::$raw_posts_calls
	&& 1 === count( $count_transients )
	&& count( $prod_transients ) === count( $warmed_types ) );

// Deletion cache invalidation: ignores non-gear post types, flushes for exercise_gear.
$GLOBALS['_test_update_option_calls'] = 0;
$blog_post            = new WP_Post();
$blog_post->ID        = 500;
$blog_post->post_type = 'post';
Gear_Engine_Gear_Picker::maybe_flush_cache_on_delete( 500, $blog_post );
$GLOBALS['_test_post_types'][501] = 'page';
Gear_Engine_Gear_Picker::maybe_flush_cache_on_delete( 501, null );
$calls_after_non_gear = $GLOBALS['_test_update_option_calls'];
$gear_post            = new WP_Post();
$gear_post->ID        = 502;
$gear_post->post_type = Gear_Engine_CPT::POST_TYPE;
Gear_Engine_Gear_Picker::maybe_flush_cache_on_delete( 502, $gear_post );
t( 'deleted_post: ignores post/page and flushes cache only for exercise_gear',
	0 === $calls_after_non_gear && 1 === $GLOBALS['_test_update_option_calls'] );

// Asset enqueuing: render() loads gear-picker and lightweight shared omnisearch/840px modal assets (not full catalog).
$GLOBALS['_test_enqueued_styles']  = array();
$GLOBALS['_test_enqueued_scripts'] = array();
$picker_instance = new Gear_Engine_Gear_Picker();
$rendered_picker = $picker_instance->render( array( 'type' => 'treadmill' ) );
t( 'render: enqueues gear-engine-gear-picker and shared gear-engine-omnisearch modal assets (without catalog)',
	in_array( 'gear-engine-gear-picker', $GLOBALS['_test_enqueued_styles'], true )
	&& in_array( 'gear-engine-gear-picker', $GLOBALS['_test_enqueued_scripts'], true )
	&& in_array( 'gear-engine-omnisearch', $GLOBALS['_test_enqueued_styles'], true )
	&& in_array( 'gear-engine-omnisearch', $GLOBALS['_test_enqueued_scripts'], true )
	&& ! in_array( 'gear-engine-price-comparison', $GLOBALS['_test_enqueued_styles'], true )
	&& ! in_array( 'gear-engine-price-comparison', $GLOBALS['_test_enqueued_scripts'], true )
	&& false !== strpos( $rendered_picker, 'gear-engine-picker' ) );
$picker_js_src = (string) file_get_contents( __DIR__ . '/../../modules/gear-picker/assets/js/gear-picker.js' );
t( 'detail: routes Detaljer button through shared GearEnginePriceComparison.openProductModal with hidePickerLink',
	false !== strpos( $picker_js_src, 'GearEnginePriceComparison.openProductModal' )
	&& false !== strpos( $picker_js_src, 'hidePickerLink: true' ) );
t( 'favicons: Gear Picker restores merchant favicon resolver for result and deals cards',
	false !== strpos( $picker_js_src, 'KNOWN_MERCHANT_DOMAINS' )
	&& false !== strpos( $picker_js_src, 'google.com/s2/favicons' ) );

$GLOBALS['_test_transients']['gear_engine_picker_cache_warming'] = 1;
t( 'cache warm: skips when lock transient is active', array() === Gear_Engine_Gear_Picker::warm_caches() );
unset( $GLOBALS['_test_transients']['gear_engine_picker_cache_warming'] );
Gear_Engine_Product_Service::$raw_posts = array();

// Regression: evaluate_post() resolves category via get_the_terms(..., Gear_Engine_CPT::TAXONOMY) without undefined-constant errors.
$GLOBALS['_test_get_the_terms'][461] = array( (object) array( 'name' => 'Tredemølle' ) );
$term_post                          = $make_mock_gear_post( 461, 'Titan Tredemølle Kategori Test', 12990 );
$term_eval                          = Gear_Engine_Gear_Picker::evaluate_post( $term_post, $config );
t( 'category: evaluate_post reads category via Gear_Engine_CPT::TAXONOMY cleanly',
	null !== $term_eval['item'] && 'Tredemølle' === ( $term_eval['item']['category'] ?? '' ) );
unset( $GLOBALS['_test_get_the_terms'][461] );

// Regression (AP1): dedupe_by_ean() collapses multi-store items sharing the same EAN into 1 (cheapest wins) while keeping distinct/empty EANs.
$ean_dedupe_input = array(
	array( 'id' => 10, 'ean' => '7090001', 'name' => 'RowErg PM5', 'shop' => 'Shop A', 'price' => 12990.0, 'sizes' => array( 'L' ) ),
	array( 'id' => 11, 'ean' => '7090001', 'name' => 'RowErg PM5', 'shop' => 'Shop B', 'price' => 11990.0, 'sizes' => array( 'M' ) ),
	array( 'id' => 12, 'ean' => '7090002', 'name' => 'Annen modell', 'shop' => 'Shop A', 'price' => 9990.0 ),
	array( 'id' => 13, 'ean' => '',        'name' => 'Uten EAN 1', 'shop' => 'Shop A', 'price' => 4990.0 ),
	array( 'id' => 14, 'ean' => '',        'name' => 'Uten EAN 2', 'shop' => 'Shop B', 'price' => 5990.0 ),
);
$ean_dedupe_out = Gear_Engine_Gear_Picker::dedupe_by_ean( $ean_dedupe_input );
t( 'dedupe_by_ean: collapses same EAN to cheapest item, merges sizes, preserves distinct and empty EANs',
	count( $ean_dedupe_out ) === 4
	&& 11 === $ean_dedupe_out[0]['id']
	&& 'Shop B' === $ean_dedupe_out[0]['shop']
	&& array( 'M', 'L' ) === ( $ean_dedupe_out[0]['sizes'] ?? array() )
	&& 12 === $ean_dedupe_out[1]['id']
	&& 13 === $ean_dedupe_out[2]['id']
	&& 14 === $ean_dedupe_out[3]['id'] );

// Raw enriched lookup (shared SSOT with Price Comparison) + modal spec priority guards.
$raw_nt = Gear_Engine_Gear_Picker::get_enriched_raw_for_title( 'NordicTrack C 1750 Tredemølle' );
t( 'get_enriched_raw_for_title: NordicTrack C 1750 returns curated specs',
	is_array( $raw_nt )
	&& 182 === ( $raw_nt['weight'] ?? null )
	&& 20 === ( $raw_nt['speed'] ?? null )
	&& 12 === ( $raw_nt['incline'] ?? null )
	&& true === ( $raw_nt['foldable'] ?? null ) );

$raw_ab = Gear_Engine_Gear_Picker::get_enriched_raw_for_title( 'Abilica Elite T 950 Tredemølle' );
t( 'get_enriched_raw_for_title: Abilica Elite T 950 preserves explicit null incline and false foldable',
	is_array( $raw_ab )
	&& array_key_exists( 'incline', $raw_ab )
	&& null === $raw_ab['incline']
	&& false === ( $raw_ab['foldable'] ?? null ) );

$price_comp_js_src = (string) file_get_contents( __DIR__ . '/../../modules/price-comparison/assets/js/omnisearch-core.js' );
t( 'modal specs: gear-picker.js uses shared buildDetailSpecs in both renderDetailSheet and openProductModal',
	substr_count( $picker_js_src, 'buildDetailSpecs( prod )' ) >= 2 );
t( 'modal specs: price-comparison.js preserves passed modalSpecs when opening via standaloneModalCtrl',
	false !== strpos( $price_comp_js_src, 'Object.assign({}, found, { specs: productOrId.modalSpecs })' ) );

// Tolerant slug matching & collision safety against *_enriched.json.
$raw_comm_1750 = Gear_Engine_Gear_Picker::get_enriched_raw_for_title( 'NordicTrack Commercial 1750' );
t( 'tolerant match: NordicTrack Commercial 1750 resolves to C 1750 specs',
	is_array( $raw_comm_1750 )
	&& 182 === ( $raw_comm_1750['weight'] ?? null )
	&& 20 === ( $raw_comm_1750['speed'] ?? null )
	&& 12 === ( $raw_comm_1750['incline'] ?? null ) );

$raw_year_1750 = Gear_Engine_Gear_Picker::get_enriched_raw_for_title( 'NordicTrack C 1750 (2025)' );
t( 'tolerant match: NordicTrack C 1750 (2025) strips year and matches',
	is_array( $raw_year_1750 )
	&& 182 === ( $raw_year_1750['weight'] ?? null )
	&& 20 === ( $raw_year_1750['speed'] ?? null ) );

$raw_compact_1750 = Gear_Engine_Gear_Picker::get_enriched_raw_for_title( 'NordicTrack C1750 Tredemølle' );
t( 'tolerant match: NordicTrack C1750 Tredemølle collapses letter-digit hyphen',
	is_array( $raw_compact_1750 )
	&& 182 === ( $raw_compact_1750['weight'] ?? null )
	&& 20 === ( $raw_compact_1750['speed'] ?? null ) );

$raw_comm_2450 = Gear_Engine_Gear_Picker::get_enriched_raw_for_title( 'NordicTrack Commercial 2450' );
t( 'tolerant match: NordicTrack Commercial 2450 matches 2450 (not 1750)',
	is_array( $raw_comm_2450 )
	&& 22 === ( $raw_comm_2450['speed'] ?? null )
	&& 182 === ( $raw_comm_2450['weight'] ?? null ) );

$raw_sole_f85 = Gear_Engine_Gear_Picker::get_enriched_raw_for_title( 'Sole F-85' );
t( 'tolerant match: Sole F-85 matches sole-f85-tredemolle',
	is_array( $raw_sole_f85 )
	&& 170 === ( $raw_sole_f85['weight'] ?? null )
	&& 22 === ( $raw_sole_f85['speed'] ?? null ) );

$raw_x24_none = Gear_Engine_Gear_Picker::get_enriched_raw_for_title( 'NordicTrack X24' );
$raw_x24_tm   = Gear_Engine_Gear_Picker::get_enriched_raw_for_title( 'NordicTrack X24', 'Tredemøller' );
$raw_x24_bike = Gear_Engine_Gear_Picker::get_enriched_raw_for_title( 'NordicTrack X24', 'Ergometersykler' );
t( 'ambiguity guard: NordicTrack X24 without category returns null',
	null === $raw_x24_none );
t( 'ambiguity guard: NordicTrack X24 with Tredemøller returns treadmill specs',
	is_array( $raw_x24_tm ) && 19 === ( $raw_x24_tm['speed'] ?? null ) && ! isset( $raw_x24_tm['spinning'] ) );
t( 'ambiguity guard: NordicTrack X24 with Ergometersykler returns bike specs',
	is_array( $raw_x24_bike ) && true === ( $raw_x24_bike['spinning'] ?? null ) && ! isset( $raw_x24_bike['speed'] ) );

t( 'generic word guard: Tredemølle Pro does not fuzzy-match',
	null === Gear_Engine_Gear_Picker::get_enriched_raw_for_title( 'Tredemølle Pro' ) );

$comm_post               = $make_mock_gear_post( 462, 'NordicTrack Commercial 1750 (2025)', 24999 );
$comm_post->post_excerpt = '';
$comm_post->post_content = '';
$comm_eval               = Gear_Engine_Gear_Picker::evaluate_post( $comm_post, $config, true );
t( 'evaluate_post: scoped NordicTrack Commercial 1750 (2025) resolves canonical group_id and 182 kg',
	null !== $comm_eval['item']
	&& true === ( $comm_eval['item']['enriched'] ?? false )
	&& 'nordictrack-c-1750-tredemolle' === ( $comm_eval['item']['group_id'] ?? '' )
	&& 182.0 === ( $comm_eval['item']['specs']['weight'] ?? null ) );

$comm_tm_post               = $make_mock_gear_post( 463, 'NordicTrack Commercial 1750 Tredemølle (2025)', 24999 );
$comm_tm_post->post_excerpt = '';
$comm_tm_post->post_content = '';
$comm_tm_eval               = Gear_Engine_Gear_Picker::evaluate_post( $comm_tm_post, $config );
t( 'evaluate_post: unscoped NordicTrack Commercial 1750 Tredemølle (2025) resolves canonical group_id and 182 kg',
	null !== $comm_tm_eval['item']
	&& true === ( $comm_tm_eval['item']['enriched'] ?? false )
	&& 'nordictrack-c-1750-tredemolle' === ( $comm_tm_eval['item']['group_id'] ?? '' )
	&& 182.0 === ( $comm_tm_eval['item']['specs']['weight'] ?? null ) );

// Del 1: No "ca." estimated specs displayed in gear-picker UI + EAN verified-spec pooling.
t( 'ui estimates: gear-picker.js hides estimated values instead of showing ca.',
	false === strpos( $picker_js_src, "'ca. '" )
	&& false === strpos( $picker_js_src, "isEst( item, 'speed' )" )
	&& false !== strpos( $picker_js_src, "getFact( item, 'speed' )" ) );

$ean_pool_input = array(
	array(
		'id'       => 201,
		'ean'      => '7099888',
		'name'     => 'Mølle Billig',
		'shop'     => 'Shop A',
		'price'    => 11990.0,
		'enriched' => false,
		'specs'    => array( 'speed' => 16.0, 'weight' => 120.0, 'foldable' => false ),
		'est'      => array( 'speed', 'weight' ),
	),
	array(
		'id'       => 202,
		'ean'      => '7099888',
		'name'     => 'Mølle Dyrere',
		'shop'     => 'Shop B',
		'price'    => 12990.0,
		'enriched' => false,
		'specs'    => array( 'speed' => 20.0, 'weight' => 150.0, 'incline' => 12.0, 'foldable' => true ),
		'est'      => array( 'incline' ),
	),
);
$ean_pool_out = Gear_Engine_Gear_Picker::dedupe_by_ean( $ean_pool_input );
t( 'dedupe_by_ean: pools verified specs from sibling store, never copies sibling estimates',
	count( $ean_pool_out ) === 1
	&& 201 === $ean_pool_out[0]['id']
	&& 20.0 === ( $ean_pool_out[0]['specs']['speed'] ?? null )
	&& 150.0 === ( $ean_pool_out[0]['specs']['weight'] ?? null )
	&& true === ( $ean_pool_out[0]['specs']['foldable'] ?? null )
	&& ! isset( $ean_pool_out[0]['specs']['incline'] )
	&& array() === ( $ean_pool_out[0]['est'] ?? null ) );

$ean_curated_input = array(
	array(
		'id'       => 203,
		'ean'      => '7099889',
		'name'     => 'Abilica Elite T 950 Tredemølle',
		'shop'     => 'Shop A',
		'price'    => 34990.0,
		'enriched' => true,
		'specs'    => array( 'weight' => 180.0, 'incline' => null, 'foldable' => false ),
		'est'      => array(),
	),
	array(
		'id'       => 204,
		'ean'      => '7099889',
		'name'     => 'Abilica Elite T 950 Tredemølle',
		'shop'     => 'Shop B',
		'price'    => 35990.0,
		'enriched' => false,
		'specs'    => array( 'weight' => 150.0, 'incline' => 15.0, 'foldable' => true ),
		'est'      => array(),
	),
);
$ean_curated_out = Gear_Engine_Gear_Picker::dedupe_by_ean( $ean_curated_input );
t( 'dedupe_by_ean: never overwrites curated null/false on enriched winner with sibling specs',
	count( $ean_curated_out ) === 1
	&& 180.0 === ( $ean_curated_out[0]['specs']['weight'] ?? null )
	&& array_key_exists( 'incline', $ean_curated_out[0]['specs'] )
	&& null === $ean_curated_out[0]['specs']['incline']
	&& false === ( $ean_curated_out[0]['specs']['foldable'] ?? null ) );

// Del 2: Missing-specs export & JSON import in Picker Diagnostics.
$diag_p1               = $make_mock_gear_post( 701, 'Eksklusiv Mølle Alpha Tredemølle', 14990 );
$diag_p1->post_excerpt = '';
$diag_p1->post_content = '';
$GLOBALS['_test_post_meta'][701][ Gear_Engine_CPT::META_EAN ] = '7097001';
$GLOBALS['_test_post_types'][701]                             = Gear_Engine_CPT::POST_TYPE;

$diag_p2               = $make_mock_gear_post( 702, 'Eksklusiv Mølle Alpha Tredemølle', 16990 );
$diag_p2->post_excerpt = 'Toppfart 20 km/t.';
$diag_p2->post_content = 'Toppfart 20 km/t.';
$GLOBALS['_test_post_meta'][702][ Gear_Engine_CPT::META_EAN ] = '7097001';
$GLOBALS['_test_post_types'][702]                             = Gear_Engine_CPT::POST_TYPE;

$diag_p3               = $make_mock_gear_post( 703, 'NordicTrack C 1750 Tredemølle', 24990 );
$diag_p3->post_excerpt = '';
$diag_p3->post_content = '';
$GLOBALS['_test_post_meta'][703][ Gear_Engine_CPT::META_EAN ] = '7097003';
$GLOBALS['_test_post_types'][703]                             = Gear_Engine_CPT::POST_TYPE;

$diag_p4               = $make_mock_gear_post( 704, 'Abilica Elite T 950 Tredemølle', 34990 );
$diag_p4->post_excerpt = '';
$diag_p4->post_content = '';
$GLOBALS['_test_post_meta'][704][ Gear_Engine_CPT::META_EAN ] = '7097004';
$GLOBALS['_test_post_types'][704]                             = Gear_Engine_CPT::POST_TYPE;

$diag_missing = $D::collect_missing_specs( array( $diag_p1, $diag_p2, $diag_p3, $diag_p4 ), 'treadmill', 50 );
t( 'diagnostics export: deduplicates by EAN, pools sibling speed, excludes curated C 1750 and curated null incline',
	count( $diag_missing ) === 1
	&& 701 === $diag_missing[0]['post_id']
	&& ! in_array( 'speed', $diag_missing[0]['missing'], true )
	&& in_array( 'weight', $diag_missing[0]['missing'], true )
	&& in_array( 'incline', $diag_missing[0]['missing'], true ) );

$GLOBALS['_test_post_types'][799] = 'post';
$GLOBALS['_test_update_option_calls'] = 0;
$import_json = json_encode(
	array(
		array(
			'post_id' => 701,
			'ean'     => '7097001',
			'specs'   => array(
				'weight'   => 182,
				'speed'    => '20,5',
				'incline'  => null,
				'foldable' => true,
				'app'      => 'nei',
				'evil_key' => 123,
			),
		),
		array(
			'post_id' => 701,
			'ean'     => '',
			'specs'   => array(
				'weight' => 9999,
			),
		),
		array(
			'post_id' => 799,
			'ean'     => '',
			'specs'   => array(
				'weight' => 150,
			),
		),
	)
);
$import_res = $D::import_specs_from_json( (string) $import_json, array( $diag_p1, $diag_p2 ) );
t( 'diagnostics import: saves validated specs to post_id and EAN sibling, rejects bad keys/ranges/post types, flushes cache',
	is_array( $import_res )
	&& 2 === $import_res['updated_posts']
	&& 8 === $import_res['updated_fields']
	&& 1 === $import_res['skipped_items']
	&& 2 === $import_res['skipped_fields']
	&& 182.0 === ( $GLOBALS['_test_post_meta'][701]['_gear_engine_spec_weight'] ?? null )
	&& 182.0 === ( $GLOBALS['_test_post_meta'][702]['_gear_engine_spec_weight'] ?? null )
	&& 20.5 === ( $GLOBALS['_test_post_meta'][701]['_gear_engine_spec_speed'] ?? null )
	&& '1' === ( $GLOBALS['_test_post_meta'][701]['_gear_engine_spec_foldable'] ?? null )
	&& '0' === ( $GLOBALS['_test_post_meta'][701]['_gear_engine_spec_app'] ?? null )
	&& ! isset( $GLOBALS['_test_post_meta'][701]['_gear_engine_spec_evil_key'] )
	&& ! isset( $GLOBALS['_test_post_meta'][799]['_gear_engine_spec_weight'] )
	&& $GLOBALS['_test_update_option_calls'] >= 1 );

$map_import = $D::import_specs_from_json( json_encode( array( '701' => array( 'weight' => 175 ) ) ) );
t( 'diagnostics import: supports keyed map format',
	is_array( $map_import ) && 1 === $map_import['updated_posts'] && 175.0 === ( $GLOBALS['_test_post_meta'][701]['_gear_engine_spec_weight'] ?? null ) );

t( 'diagnostics import: invalid JSON returns WP_Error',
	$D::import_specs_from_json( '{not valid json' ) instanceof WP_Error );

// Multigym match rules: include Treningspartner functional trainers/cable towers/Smith machines, exclude attachments & add-ons.
$mg_cfg = Gear_Engine_Gear_Picker::get_config( 'multigym' );
t( 'multigym: includes Inspire FT1 PRO Functional Trainer',
	'' === Gear_Engine_Gear_Picker::match_reason( 'Inspire fitness - FT1 PRO Functional Trainer', array( 'Styrkeapparater', 'Kabelmaskin' ), $mg_cfg['match'] ) );
t( 'multigym: includes Inspire FT2 Pro Functional Trainer Komplett med benk',
	'' === Gear_Engine_Gear_Picker::match_reason( 'Inspire fitness - FT2 Pro Functional Trainer Komplett med benk', array( 'Kabelmaskin' ), $mg_cfg['match'] ) );
t( 'multigym: includes Abilica CableTower 500',
	'' === Gear_Engine_Gear_Picker::match_reason( 'Abilica - CableTower 500 - 100 kg vektmagasin', array( 'Kabelmaskin' ), $mg_cfg['match'] ) );
t( 'multigym: includes Spirit Smith Machine',
	'' === Gear_Engine_Gear_Picker::match_reason( 'Spirit - Smith Machine', array( 'Styrkeapparater' ), $mg_cfg['match'] ) );
t( 'multigym: includes Kabelmaskin 100 kg (kabel no longer self-excludes)',
	'' === Gear_Engine_Gear_Picker::match_reason( 'Kabelmaskin 100 kg', array(), $mg_cfg['match'] ) );
t( 'multigym: excludes Inspire Leg Press Attachment',
	'excluded' === Gear_Engine_Gear_Picker::match_reason( 'Inspire fitness - Leg Press Attachment', array( 'Multigym' ), $mg_cfg['match'] ) );
t( 'multigym: excludes Abilica Vaiersett til Multipower multigym',
	'excluded' === Gear_Engine_Gear_Picker::match_reason( 'Abilica - Vaiersett til Multipower multigym', array( 'Multigym' ), $mg_cfg['match'] ) );
t( 'multigym: excludes Beinpress til Multigym Autark 1500',
	'excluded' === Gear_Engine_Gear_Picker::match_reason( 'Beinpress til Multigym Autark 1500', array( 'Multigym' ), $mg_cfg['match'] ) );
t( 'multigym: excludes Keiser Base Floor Mount',
	'excluded' === Gear_Engine_Gear_Picker::match_reason( 'Keiser - Base Floor Mount, Black - Functional Trainer', array( 'Kabelmaskin' ), $mg_cfg['match'] ) );
t( 'multigym: excludes Inspire Ekstra vektmagasin',
	'excluded' === Gear_Engine_Gear_Picker::match_reason( 'Inspire fitness - Ekstra vektmagasin 2 x 22,6 kg', array( 'Multigym' ), $mg_cfg['match'] ) );

// Regression (WP1): evaluate_post() uses primed get_the_terms() and flush_cache() clears $enriched_norm_index_cache.
$GLOBALS['_test_get_the_terms'][705] = array( (object) array( 'name' => 'Tredemølle' ) );
$term_eval_post = $make_mock_gear_post( 705, 'Abilica Stream Tredemølle', 12990 );
$eval_res = Gear_Engine_Gear_Picker::evaluate_post( $term_eval_post, Gear_Engine_Gear_Picker::get_config( 'treadmill' ) );
t( 'evaluate_post: reads category via primed get_the_terms()',
	null !== $eval_res['item'] && 'Tredemølle' === ( $eval_res['item']['category'] ?? '' ) );
unset( $GLOBALS['_test_get_the_terms'][705] );

$norm_prop = new ReflectionProperty( 'Gear_Engine_Gear_Picker', 'enriched_norm_index_cache' );
$norm_prop->setValue( null, array( 'treadmill' => array( 'abc' => array( 'weight' => 150 ) ) ) );
Gear_Engine_Gear_Picker::flush_cache();
t( 'flush_cache: clears enriched_norm_index_cache', array() === $norm_prop->getValue() );

$rehab_cfg = Gear_Engine_Gear_Picker::get_config( 'rehab-guide' );
t( 'rehab-guide: dedupe_variants is enabled', ! empty( $rehab_cfg['match']['dedupe_variants'] ) );

$merged_row = array( 'id' => 811, 'ean' => '7051943736085', 'stores' => array( array( 'shop' => 'A' ), array( 'shop' => 'B' ) ) );
$picker_deduped = Gear_Engine_Gear_Picker::dedupe_by_ean(
	array(
		array( 'id' => 811, 'ean' => '373608', 'price' => 6999 ),
		array( 'id' => 812, 'ean' => '07051943736085', 'price' => 6790 ),
	),
	array(
		'by_id' => array(
			811 => $merged_row,
			812 => $merged_row,
		),
	)
);
t( 'dedupe_by_ean: collapses distinct SKU/GTIN posts via merged feed_lookup altIds',
	count( $picker_deduped ) === 1 && 812 === $picker_deduped[0]['id'] );

$attach_rm = new ReflectionMethod( 'Gear_Engine_Gear_Picker', 'attach_price_comparison_meta' );
$attached  = $attach_rm->invoke(
	null,
	array( array( 'id' => 811, 'ean' => '373608', 'price' => 6999 ) ),
	array(
		'by_id' => array(
			811 => array(
				'id'     => 812,
				'altIds' => array( 811, 813 ),
				'ean'    => '7051943736085',
				'stores' => array( array( 'shop' => 'A' ), array( 'shop' => 'B' ) ),
			),
		),
	)
);
t( 'attach_price_comparison_meta: propagates alt_ids and upgrades SKU to canonical GTIN for product score',
	array( 812, 813 ) === ( $attached[0]['alt_ids'] ?? array() )
	&& '7051943736085' === ( $attached[0]['ean'] ?? '' ) );

exit( $failures ? 1 : 0 );
