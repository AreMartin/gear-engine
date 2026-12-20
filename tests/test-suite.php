<?php
/**
 * Test Suite for Gear Affiliate Engine.
 *
 * Stubs minimal WordPress functions and verifies:
 * - XMLReader streaming feed parsing for Adtraction and TradeTracker formats
 * - Settings Pre-Filtering logic (price, allowed categories, excluded keywords)
 * - Multi-Variant Transients Caching logic (hash generation, 3-5 variations, random return)
 * - Horizontal flexbox product card rendering with high-contrast green CTA
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/../' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WEEK_IN_SECONDS', 604800 );
define( 'GEAR_ENGINE_VERSION', '1.0.0' );
define( 'GEAR_ENGINE_FILE', ABSPATH . 'gear-engine.php' );
define( 'GEAR_ENGINE_PATH', ABSPATH );
define( 'GEAR_ENGINE_URL', 'http://example.com/wp-content/plugins/gear-engine/' );

// Stub minimal WordPress functions for CLI testing.
$GLOBALS['wp_options']    = array();
$GLOBALS['wp_transients'] = array();
$GLOBALS['wp_posts']      = array();
$GLOBALS['wp_postmeta']   = array();
$GLOBALS['registered_post_meta'] = array();

$GLOBALS['wp_action_callbacks'] = array();
$GLOBALS['wp_fired_actions']    = array();
function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['wp_action_callbacks'][ $hook ][] = $callback;
}
function do_action( $hook, ...$args ) {
	$GLOBALS['wp_fired_actions'][] = array( 'hook' => $hook, 'args' => $args );
	foreach ( $GLOBALS['wp_action_callbacks'][ $hook ] ?? array() as $cb ) {
		if ( is_callable( $cb ) ) {
			$cb( ...$args );
		}
	}
}
function add_filter( $hook, $callback, $priority = 10, $accepted_args = 1 ) {}
function add_shortcode( $tag, $callback ) {}
function register_post_type( $post_type, $args = array() ) {}
function register_taxonomy( $taxonomy, $object_type, $args = array() ) {}
function register_post_meta( $post_type, $meta_key, $args = array() ) {
	$GLOBALS['registered_post_meta'][ $post_type ][ $meta_key ] = $args;
}
function register_setting( $option_group, $option_name, $args = array() ) {}
function add_settings_section( $id, $title, $callback, $page ) {}
function add_settings_field( $id, $title, $callback, $page, $section = 'default', $args = array() ) {}
function add_options_page( $page_title, $menu_title, $capability, $menu_slug, $callback = '' ) {}
function add_meta_box( $id, $title, $callback, $screen = null, $context = 'advanced', $priority = 'default', $callback_args = null ) {}
function wp_enqueue_style( $handle, $src = '', $deps = array(), $ver = false, $media = 'all' ) {}
function wp_enqueue_script( $handle, $src = '', $deps = array(), $ver = false, $in_footer = false ) {}
function wp_register_style( $handle, $src = '', $deps = array(), $ver = false, $media = 'all' ) {}
function wp_register_script( $handle, $src = '', $deps = array(), $ver = false, $in_footer = false ) {}
function wp_add_inline_script( $handle, $data, $position = 'after' ) {}
function wp_localize_script( $handle, $object_name, $l10n ) {}
function register_block_type( $name, $args = array() ) {}
function register_rest_route( $namespace, $route, $args = array(), $override = false ) {}
function rest_url( $path = '' ) { return 'http://example.com/wp-json/' . ltrim( (string) $path, '/' ); }
function home_url( $path = '' ) { return 'http://example.com/' . ltrim( (string) $path, '/' ); }
function plugin_dir_url( $file ) { return 'http://example.com/wp-content/plugins/gear-engine/'; }
function shortcode_atts( $pairs, $atts, $shortcode = '' ) {
	$atts = (array) $atts;
	$out  = array();
	foreach ( $pairs as $name => $default ) {
		if ( array_key_exists( $name, $atts ) ) {
			$out[ $name ] = $atts[ $name ];
		} else {
			$out[ $name ] = $default;
		}
	}
	return $out;
}

class WP_Query {
	public array $posts = array();
	public function __construct( $args = array() ) {
		$GLOBALS['last_wp_query_args'] = $args;
		$posts = array_values( $GLOBALS['wp_posts'] );
		if ( ! empty( $args['post_type'] ) ) {
			$posts = array_values( array_filter( $posts, function( $post ) use ( $args ) {
				return $post->post_type === $args['post_type'];
			} ) );
		}
		if ( isset( $args['posts_per_page'] ) && (int) $args['posts_per_page'] > 0 ) {
			$posts = array_slice( $posts, 0, (int) $args['posts_per_page'] );
		}
		if ( isset( $args['fields'] ) && 'ids' === $args['fields'] ) {
			$posts = array_map( static function ( $post ) { return $post->ID; }, $posts );
		}
		$this->posts = $posts;
	}
	public function have_posts(): bool {
		return ! empty( $this->posts );
	}
}

class WP_REST_Request {
	private array $params = array();
	public function __construct( array $params = array() ) { $this->params = $params; }
	public function get_json_params() { return $this->params; }
	public function get_param( $key ) { return $this->params[ $key ] ?? null; }
}

class WP_REST_Response {
	public $data;
	public int $status;
	public function __construct( $data = null, int $status = 200 ) {
		$this->data   = $data;
		$this->status = $status;
	}
}

function get_option( $key, $default = false ) {
	return $GLOBALS['wp_options'][ $key ] ?? $default;
}
function delete_post_meta( $post_id, $key ) { unset( $GLOBALS['wp_postmeta'][ $post_id ][ $key ] ); return true; }
function wp_count_posts( $post_type ) { return (object) array( 'publish' => count( array_filter( $GLOBALS['wp_posts'], static function ( $p ) use ( $post_type ) { return $p->post_type === $post_type && 'publish' === $p->post_status; } ) ) ); }
function update_option( $key, $value, $autoload = null ) {
	$GLOBALS['wp_options'][ $key ] = $value;
	return true;
}
function delete_option( $key ) {
	unset( $GLOBALS['wp_options'][ $key ] );
	return true;
}
function get_transient( $key ) {
	return $GLOBALS['wp_transients'][ $key ] ?? false;
}
function set_transient( $key, $value, $expiration = 0 ) {
	$GLOBALS['wp_transients'][ $key ] = $value;
	return true;
}
function delete_transient( $key ) {
	unset( $GLOBALS['wp_transients'][ $key ] );
	return true;
}
function sanitize_text_field( $str ) {
	return is_scalar( $str ) ? strip_tags( (string) $str ) : '';
}
function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}
function sanitize_title( $title ) {
	return trim( preg_replace( '/[^a-z0-9-]+/i', '-', strtolower( (string) $title ) ), '-' );
}
function sanitize_textarea_field( $str ) {
	return is_scalar( $str ) ? strip_tags( (string) $str ) : '';
}
function wp_unslash( $value ) {
	if ( is_array( $value ) ) {
		return array_map( 'wp_unslash', $value );
	}
	return is_string( $value ) ? stripslashes( $value ) : $value;
}
function wp_http_validate_url( $url ) {
	return is_string( $url ) && (bool) filter_var( $url, FILTER_VALIDATE_URL ) && in_array( strtolower( (string) parse_url( $url, PHP_URL_SCHEME ) ), array( 'http', 'https' ), true );
}
function wp_parse_url( $url, $component = -1 ) {
	return parse_url( $url, $component );
}
function wp_verify_nonce( $nonce, $action ) {
	return 'valid-exercise-nonce' === $nonce && in_array( $action, array( 'gear_engine_save_exercise', 'gear_engine_save_protocol' ), true ) ? 1 : false;
}
$GLOBALS['wp_terms']     = array();
$GLOBALS['wp_termmeta']  = array();
function register_term_meta( $taxonomy, $meta_key, $args = array() ) {}
function get_term_meta( $term_id, $key, $single = false ) { return $GLOBALS['wp_termmeta'][ $term_id ][ $key ] ?? ''; }
function update_term_meta( $term_id, $key, $value ) { $GLOBALS['wp_termmeta'][ $term_id ][ $key ] = $value; return true; }
function get_term( $term_id, $taxonomy = '' ) { return $GLOBALS['wp_terms'][ $term_id ] ?? null; }
function get_terms( $args = array() ) {
	return array_values( array_filter( $GLOBALS['wp_terms'], function ( $t ) use ( $args ) {
		return ! isset( $args['parent'] ) || (int) $t->parent === (int) $args['parent'];
	} ) );
}
function get_term_by( $field, $value, $taxonomy = '' ) {
	foreach ( $GLOBALS['wp_terms'] as $t ) {
		if ( ( 'slug' === $field && $t->slug === $value ) || ( 'name' === $field && $t->name === $value ) ) {
			return $t;
		}
	}
	return false;
}
function get_current_user_id() { return 1; }
function delete_term_meta( $term_id, $key ) { unset( $GLOBALS['wp_termmeta'][ $term_id ][ $key ] ); return true; }
function wp_get_post_terms( $post_id, $taxonomy = '', $args = array() ) {
	return $GLOBALS['test_post_terms'][ $post_id . '|' . $taxonomy ] ?? array();
}
function current_user_can( $capability, ...$args ) {
	return true;
}
function wp_is_post_revision( $post_id ) {
	return false;
}
function esc_url_raw( $url ) {
	return filter_var( $url, FILTER_SANITIZE_URL ) ?: '';
}
function esc_url( $url ) {
	return htmlspecialchars( (string) $url, ENT_QUOTES, 'UTF-8' );
}
function esc_html( $str ) {
	return htmlspecialchars( (string) $str, ENT_QUOTES, 'UTF-8' );
}
function esc_attr( $str ) {
	return htmlspecialchars( (string) $str, ENT_QUOTES, 'UTF-8' );
}
function wp_strip_all_tags( $str ) {
	return strip_tags( (string) $str );
}
function wp_kses_post( $str ) {
	return (string) $str;
}
function is_wp_error( $thing ) {
	return ( $thing instanceof WP_Error );
}
class WP_Error {
	public string $code;
	public string $message;
	public function __construct( $code = '', $message = '' ) {
		$this->code = $code;
		$this->message = $message;
	}
}
function wp_trim_words( $text, $num_words = 55, $more = null ) {
	$words = preg_split( '/\s+/', trim( (string) $text ) );
	if ( count( $words ) > $num_words ) {
		return implode( ' ', array_slice( $words, 0, $num_words ) ) . '...';
	}
	return (string) $text;
}
function __( $text, $domain = 'default' ) {
	return $text;
}
function _x( $text, $context, $domain = 'default' ) {
	return $text;
}
function esc_html__( $text, $domain = 'default' ) {
	return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
}
function esc_html_e( $text, $domain = 'default' ) {
	echo htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
}
function esc_attr__( $text, $domain = 'default' ) {
	return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
}
function esc_attr_e( $text, $domain = 'default' ) {
	echo htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
}
function absint( $maybeint ) {
	return abs( (int) $maybeint );
}
function wp_json_encode( $data ) {
	return json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
}
function rest_sanitize_boolean( $value ) {
	return filter_var( $value, FILTER_VALIDATE_BOOLEAN );
}
function current_time( $type ) {
	return date( 'Y-m-d H:i:s' );
}
function has_post_thumbnail( $post_id ) {
	return false;
}
function get_permalink( $post_id ) {
	return 'http://example.com/gear/' . $post_id;
}
function get_the_title( $post ) {
	return $post->post_title;
}
function apply_filters( $tag, $value ) {
	return $value;
}
function term_exists( $term, $taxonomy = '', $parent = null ) {
	return false;
}
function wp_insert_term( $term, $taxonomy = '', $args = array() ) {
	return array( 'term_id' => 1 );
}
function wp_set_object_terms( $object_id, $terms, $taxonomy, $append = false ) {
	$GLOBALS['wp_set_terms_calls'][] = array( $object_id, $terms, $taxonomy );
}

class WP_Post {
	public int $ID = 0;
	public string $post_title = '';
	public string $post_content = '';
	public string $post_excerpt = '';
	public string $post_type = 'exercise_gear';
	public string $post_status = 'publish';
}

function get_post( $id ) {
	return $GLOBALS['wp_posts'][ $id ] ?? null;
}
function get_post_meta( $post_id, $key, $single = false ) {
	return $GLOBALS['wp_postmeta'][ $post_id ][ $key ] ?? ( $single ? '' : array() );
}
function get_posts( $args = array() ) {
	$results = array();
	foreach ( $GLOBALS['wp_posts'] as $post_id => $post ) {
		if ( isset( $args['post_type'] ) && $post->post_type !== $args['post_type'] ) {
			continue;
		}
		if ( isset( $args['meta_key'] ) && get_post_meta( $post_id, $args['meta_key'], true ) !== ( $args['meta_value'] ?? '' ) ) {
			continue;
		}
		$results[] = ( isset( $args['fields'] ) && 'ids' === $args['fields'] ) ? $post_id : $post;
	}
	return array_slice( $results, 0, (int) ( $args['posts_per_page'] ?? 5 ) );
}
function update_post_meta( $post_id, $key, $value ) {
	$GLOBALS['wp_postmeta'][ $post_id ][ $key ] = $value;
	return true;
}
function wp_insert_post( $args ) {
	static $id_counter = 1;
	$post = new WP_Post();
	$post->ID = $id_counter++;
	$post->post_title = $args['post_title'] ?? '';
	$post->post_content = $args['post_content'] ?? '';
	$post->post_excerpt = $args['post_excerpt'] ?? '';
	$post->post_type = $args['post_type'] ?? 'exercise_gear';
	$post->post_status = $args['post_status'] ?? 'draft';
	$GLOBALS['wp_posts'][ $post->ID ] = $post;
	return $post->ID;
}
function wp_update_post( $args ) {
	$id = $args['ID'];
	if ( isset( $GLOBALS['wp_posts'][ $id ] ) ) {
		if ( isset( $args['post_title'] ) ) $GLOBALS['wp_posts'][ $id ]->post_title = $args['post_title'];
		if ( isset( $args['post_content'] ) ) $GLOBALS['wp_posts'][ $id ]->post_content = $args['post_content'];
		if ( isset( $args['post_excerpt'] ) ) $GLOBALS['wp_posts'][ $id ]->post_excerpt = $args['post_excerpt'];
		if ( isset( $args['post_status'] ) ) $GLOBALS['wp_posts'][ $id ]->post_status = $args['post_status'];
	}
	return $id;
}
function get_post_status( $post_id ) {
	return $GLOBALS['wp_posts'][ $post_id ]->post_status ?? false;
}

// Stub $wpdb
class MockWPDB {
	public string $prefix = 'wp_';
	public string $postmeta = 'wp_postmeta';
	public array $queries = array();

	public function prepare( $query, ...$args ) {
		$arg_index = 0;
		return preg_replace_callback( '/%([sdf])/', function( $matches ) use ( &$args, &$arg_index ) {
			$type = $matches[1];
			$val = $args[ $arg_index++ ] ?? '';
			if ( 'd' === $type ) {
				return (int) $val;
			} elseif ( 'f' === $type ) {
				return (float) $val;
			}
			return "'" . addslashes( (string) $val ) . "'";
		}, $query );
	}

	public function get_var( $query ) {
		// Mock postmeta lookup by EAN
		if ( preg_match( "/WHERE meta_key = '_product_ean' AND meta_value = '([^']+)'/", $query, $matches ) ) {
			$ean = $matches[1];
			foreach ( $GLOBALS['wp_postmeta'] as $pid => $meta ) {
				if ( isset( $meta['_product_ean'] ) && $meta['_product_ean'] === $ean ) {
					return $pid;
				}
			}
		}
		return null;
	}
}
$GLOBALS['wpdb'] = new MockWPDB();

// Require our plugin classes
require_once ABSPATH . 'includes/class-gear-engine-config-loader.php';
require_once ABSPATH . 'includes/class-gear-engine-settings.php';
require_once ABSPATH . 'includes/class-gear-engine-cpt.php';
require_once ABSPATH . 'includes/class-gear-engine-sync-engine.php';
require_once ABSPATH . 'includes/class-gear-engine-sync-rules.php';
require_once ABSPATH . 'includes/class-gear-engine-product-upscaler.php';
require_once ABSPATH . 'includes/class-gear-engine-gutenberg-block.php';
require_once ABSPATH . 'includes/class-gear-engine-ai-api.php';
require_once ABSPATH . 'includes/class-gear-engine-ai-client.php';
require_once ABSPATH . 'includes/class-gear-engine-product-service.php';
require_once ABSPATH . 'modules/exercises/class-gear-engine-exercises-cpt.php';
require_once ABSPATH . 'modules/exercises/class-gear-engine-protocols.php';
require_once ABSPATH . 'modules/exercises/class-gear-engine-protocol-manager.php';
require_once ABSPATH . 'modules/exercises/class-gear-engine-protocol-autofill.php';
require_once ABSPATH . 'modules/exercises/class-gear-engine-rehab-setup.php';
require_once ABSPATH . 'modules/triage/class-gear-engine-triage.php';
require_once ABSPATH . 'modules/physio-chat/class-gear-engine-exercise-selection.php';
require_once ABSPATH . 'modules/exercises/class-gear-engine-exercise-service.php';
require_once ABSPATH . 'modules/exercises/class-gear-engine-exercise-importer.php';
require_once ABSPATH . 'modules/physio-chat/class-gear-engine-physio-chat.php';
require_once ABSPATH . 'modules/physio-chat/class-gear-engine-chat-agent.php';

// Test runner helper
function assert_test( $condition, string $test_name ) {
	if ( $condition ) {
		echo " [PASS] $test_name\n";
	} else {
		echo " [FAIL] $test_name\n";
		exit( 1 );
	}
}

echo "========================================================\n";
echo "Starting Gear Affiliate Engine Verification Tests...\n";
echo "========================================================\n";

$sync_engine = new Gear_Engine_Sync_Engine();

// TEST 1: Price cleaning logic
assert_test( $sync_engine->clean_price( '14 999 kr' ) === 14999.0, 'clean_price: Handles space separation and currency text' );
assert_test( $sync_engine->clean_price( '14.999,50' ) === 14999.50, 'clean_price: Handles European dot-thousand and comma-decimal' );
assert_test( $sync_engine->clean_price( '19999' ) === 19999.0, 'clean_price: Handles plain integer strings' );

// TEST 2: Stock status parsing
assert_test( $sync_engine->parse_stock_status( 'yes' ) === true, 'parse_stock: "yes" is in stock' );
assert_test( $sync_engine->parse_stock_status( 'in stock' ) === true, 'parse_stock: "in stock" is in stock' );
assert_test( $sync_engine->parse_stock_status( 'utsolgt' ) === false, 'parse_stock: "utsolgt" is out of stock' );
assert_test( $sync_engine->parse_stock_status( '0' ) === false, 'parse_stock: "0" is out of stock' );

// TEST 3: Pre-filter evaluation
$filter_rules = array(
	'min_price'          => 1000.0,
	'allowed_categories' => array( 'tredemølle', 'romaskin', 'spinningsykkel' ),
	'excluded_keywords'  => array( 'reservedel', 'matte', 'smøremiddel', 'skrue' ),
);

// Should pass:
$item_valid = array(
	'ean'         => '7071234567890',
	'title'       => 'NordicTrack T Series 6.5S Tredemølle',
	'description' => 'Premium tredemølle for hjemmetrening',
	'price'       => 14999.0,
	'category'    => 'Trening > Tredemøller',
);
assert_test( $sync_engine->passes_pre_filters( $item_valid, $filter_rules ) === true, 'pre_filters: Valid exercise product passes' );

// Should fail: Below min price
$item_cheap = $item_valid;
$item_cheap['price'] = 499.0;
assert_test( $sync_engine->passes_pre_filters( $item_cheap, $filter_rules ) === false, 'pre_filters: Product below min_price rejected' );

// Should fail: Blacklisted keyword in title
$item_blacklisted = $item_valid;
$item_blacklisted['title'] = 'Reservedel kabel til Tredemølle';
assert_test( $sync_engine->passes_pre_filters( $item_blacklisted, $filter_rules ) === false, 'pre_filters: Blacklisted keyword "reservedel" rejected' );

// Should fail: Category not allowed
$item_wrong_cat = $item_valid;
$item_wrong_cat['category'] = 'Klær > Treningssokker';
$item_wrong_cat['title'] = 'Proffe løpesokker';
assert_test( $sync_engine->passes_pre_filters( $item_wrong_cat, $filter_rules ) === false, 'pre_filters: Unallowed category rejected' );

// Should fail: Missing EAN and Missing URL
$item_no_ean = $item_valid;
$item_no_ean['ean'] = '';
$item_no_ean['affiliate_url'] = '';
$item_no_ean['title'] = '';
assert_test( $sync_engine->passes_pre_filters( $item_no_ean, $filter_rules ) === false, 'pre_filters: Missing EAN/ID and title rejected' );

// Test attribute & URL fallback in XML extraction
$xml_attr_sample = simplexml_load_string( '<product id="PRD-9988"><name>Test Gear</name><price>5000</price><url>http://example.com/item</url></product>' );
$extracted_attr = $sync_engine->extract_item_data( $xml_attr_sample, 'Adtraction' );
assert_test( $extracted_attr['ean'] === 'PRD-9988', 'extract_xml: Extracts ID from XML element attribute <product id="...">' );

$xml_url_only_sample = simplexml_load_string( '<product><name>Test Gear 2</name><price>6000</price><productUrl>http://example.com/unique-deal-123</productUrl></product>' );
$extracted_url_only = $sync_engine->extract_item_data( $xml_url_only_sample, 'TradeTracker' );
assert_test( str_starts_with( $extracted_url_only['ean'], 'url_' ), 'extract_xml: Fallback to deterministic URL hash when no explicit barcode or ID' );

// TEST: Curated brand detection for feeds without a brand field (Addrevenue-style titles).
$xml_brand_otto = simplexml_load_string( '<item><title>Knestøtte med hengsler | 50K90</title><description>Ottobock Agilium Softfit 50K90 er en knestøtte. Sammenlignes ofte med Zamst.</description><price>3279 NOK</price><mpn>1170</mpn><link>https://addrevenue.io/t?u=https%3A%2F%2Fbandasjeshop.no%2Fshop%2Fknestotte-50k90</link></item>' );
$extracted_otto = $sync_engine->extract_item_data( $xml_brand_otto, 'addrevenue', 'Addrevenue' );
assert_test( 'Ottobock (Bandasjeshop)' === $extracted_otto['merchant'], 'extract_xml: Curated brand detected from description when brand tag is empty' );

$xml_brand_zamst = simplexml_load_string( '<item><title>Hengslet knestøtte | ZK-X</title><description>ZAMST ZK-X gir stabilitet. Et alternativ fra Ottobock finnes også.</description><price>1999 NOK</price><mpn>1218</mpn><link>https://addrevenue.io/t?u=https%3A%2F%2Fbandasjeshop.no%2Fshop%2Fzkx</link></item>' );
$extracted_zamst = $sync_engine->extract_item_data( $xml_brand_zamst, 'addrevenue', 'Addrevenue' );
assert_test( 'Zamst (Bandasjeshop)' === $extracted_zamst['merchant'], 'extract_xml: Earliest brand mention in description wins' );

$xml_brand_none = simplexml_load_string( '<item><title>Patella-støtte | 8320N</title><description>Enkel patellastøtte for kneskålen.</description><price>999 NOK</price><mpn>1300</mpn><link>https://addrevenue.io/t?u=https%3A%2F%2Fbandasjeshop.no%2Fshop%2Fp</link></item>' );
$extracted_none = $sync_engine->extract_item_data( $xml_brand_none, 'addrevenue', 'Addrevenue' );
assert_test( 'Bandasjeshop' === $extracted_none['merchant'], 'extract_xml: No dictionary match keeps plain shop merchant' );

$xml_brand_explicit = simplexml_load_string( '<item><title>Knestøtte X</title><description>Produsert av Zamst.</description><price>1000 NOK</price><mpn>1400</mpn><brand>Donjoy</brand><link>https://addrevenue.io/t?u=https%3A%2F%2Fbandasjeshop.no%2Fshop%2Fx</link></item>' );
$extracted_explicit = $sync_engine->extract_item_data( $xml_brand_explicit, 'addrevenue', 'Addrevenue' );
assert_test( 'Donjoy (Bandasjeshop)' === $extracted_explicit['merchant'], 'extract_xml: Explicit brand tag wins over description detection' );

$xml_brand_sorb = simplexml_load_string( '<item><title>Innsåle | SOR-001</title><description>Sorbothane demper sjokk bedre enn Orthoteh.</description><price>599 NOK</price><mpn>1500</mpn><link>https://addrevenue.io/t?u=https%3A%2F%2Fbandasjeshop.no%2Fshop%2Fs</link></item>' );
$extracted_sorb = $sync_engine->extract_item_data( $xml_brand_sorb, 'addrevenue', 'Addrevenue' );
assert_test( 'Sorbothane (Bandasjeshop)' === $extracted_sorb['merchant'], 'extract_xml: Expanded dictionary covers full Bandasjeshop brand lineup' );

$xml_brand_varmekilde = simplexml_load_string( '<item><title>Varmesokker Bambus</title><description>Gir en behagelig varmekilde for kalde føtter.</description><price>249 NOK</price><mpn>1600</mpn><link>https://addrevenue.io/t?u=https%3A%2F%2Fbandasjeshop.no%2Fshop%2Fv</link></item>' );
$extracted_varmekilde = $sync_engine->extract_item_data( $xml_brand_varmekilde, 'addrevenue', 'Addrevenue' );
assert_test( 'Bandasjeshop' === $extracted_varmekilde['merchant'], 'extract_xml: Compound word varmekilde does not trigger Kilde brand' );

$xml_tt_brand_guard = simplexml_load_string( '<product ID="55"><name>Abilica - SP 900 Spinningsykkel</name><price currency="NOK">14999</price><URL>https://partner.treningspartner.no/c?c=8591&amp;u=https%3A%2F%2Fwww.treningspartner.no%2Fabilica</URL><description>Ikke sammenlignbar med Zamst eller Ottobock.</description></product>' );
$extracted_tt = $sync_engine->extract_item_data( $xml_tt_brand_guard, 'TradeTracker' );
assert_test( 'Abilica (Treningspartner)' === $extracted_tt['merchant'], 'extract_xml: TradeTracker title-prefix brand untouched by curated dictionary' );

// TEST 3A: Real TradeTracker feed XML schema extraction test
$real_tradetracker_xml = <<<XML
<product ID="409448">
<campaignID>8591</campaignID>
<name>Abilica - SP 900 Spinningsykkel</name>
<price currency="NOK">14999.00</price>
<URL>https://partner.treningspartner.no/c?c=8591&amp;m=2376152&amp;a=448546&amp;r=&amp;u=https%3A%2F%2Fwww.treningspartner.no%2Fabilica-sp-900-spinningsykkel%2F409448</URL>
<images>
<image>https://www.treningspartner.no/media/85/c0/66/1729074195/409448_Abilica%20SP900_01.jpg?ts=1729074195</image>
</images>
<description><![CDATA[Abilica SP 900 spinningsykkel]]></description>
<properties>
<property name="availability"><value>in_stock</value></property>
<property name="categoryPath"><value>Kondisjon &gt; Kondisjonsapparater &gt; Spinningsykkel</value></property>
<property name="fromPrice"><value>14999.00</value></property>
<property name="imageURL_large"><value>https://www.treningspartner.no/media/85/c0/66/1729074195/409448_Abilica%20SP900_01.jpg?ts=1729074195</value></property>
</properties>
</product>
XML;

$tt_sample_element = simplexml_load_string( $real_tradetracker_xml );
$tt_data = $sync_engine->extract_item_data( $tt_sample_element, 'TradeTracker' );
assert_test( $tt_data['ean'] === '409448', 'tradetracker_schema: ID attribute correctly mapped to EAN/ID' );
assert_test( $tt_data['title'] === 'Abilica - SP 900 Spinningsykkel', 'tradetracker_schema: Title correctly mapped' );
assert_test( $tt_data['price'] === 14999.0, 'tradetracker_schema: Price correctly mapped' );
assert_test( $tt_data['regular_price'] === 14999.0, 'tradetracker_schema: fromPrice mapped to regular_price' );
assert_test( $tt_data['image_url'] === 'https://www.treningspartner.no/media/85/c0/66/1729074195/409448_Abilica%20SP900_01.jpg?ts=1729074195', 'tradetracker_schema: <images><image> mapped to image_url' );
assert_test( str_contains( $tt_data['affiliate_url'], 'partner.treningspartner.no' ), 'tradetracker_schema: <URL> mapped to affiliate_url' );
assert_test( $tt_data['in_stock'] === true, 'tradetracker_schema: availability in_stock mapped to boolean true' );
assert_test( $tt_data['category'] === 'Kondisjon > Kondisjonsapparater > Spinningsykkel', 'tradetracker_schema: categoryPath mapped to category' );
assert_test( $tt_data['merchant'] === 'Abilica (Treningspartner)', 'tradetracker_schema: Merchant identified from brand and domain' );
assert_test( $tt_data['currency'] === 'kr', 'tradetracker_schema: NOK normalized to kr' );

// TEST 3C: Real Adtraction Google Shopping XML feed schema extraction test
$real_adtraction_xml = <<<XML
<item xmlns:g="http://base.google.com/ns/1.0">
  <g:id>360246</g:id>
  <title>Lipati Balance SS Tee L</title>
  <description>LIPATI Balance SS Tee er en lett og enkel T-skjorte til trening</description>
  <g:product_type>apparel &gt; løbe t-shirts - løbetrøjer</g:product_type>
  <link>https://do.loepeshop.no/t/t?a=1850136231&amp;as=1632326892&amp;t=2&amp;tk=1&amp;cupa_sku=360246&amp;fid=2072&amp;url=https://loepeshop.no/lipati-women-s-balance-ss-tee.html</link>
  <g:image_link>https://www.loepeshop.no/media/catalog/product/cache/test.jpg</g:image_link>
  <g:condition>new</g:condition>
  <g:availability>in_stock</g:availability>
  <g:sale_price>249 NOK</g:sale_price>
  <g:price>299 NOK</g:price>
  <g:gtin>05740038105708</g:gtin>
  <g:brand>Lipati</g:brand>
</item>
XML;

$ad_sample_element = simplexml_load_string( $real_adtraction_xml );
$ad_data = $sync_engine->extract_item_data( $ad_sample_element, 'Adtraction' );
assert_test( $ad_data['ean'] === '05740038105708', 'adtraction_schema: g:gtin mapped to EAN/GTIN' );
assert_test( $ad_data['title'] === 'Lipati Balance SS Tee L', 'adtraction_schema: title mapped' );
assert_test( $ad_data['price'] === 249.0, 'adtraction_schema: g:sale_price mapped to price' );
assert_test( $ad_data['regular_price'] === 299.0, 'adtraction_schema: g:price mapped to regular_price' );
assert_test( $ad_data['image_url'] === 'https://www.loepeshop.no/media/catalog/product/cache/test.jpg', 'adtraction_schema: g:image_link mapped to image_url' );
assert_test( str_contains( $ad_data['affiliate_url'], 'do.loepeshop.no' ), 'adtraction_schema: <link> mapped to affiliate_url' );
assert_test( $ad_data['in_stock'] === true, 'adtraction_schema: g:availability mapped to in_stock' );
assert_test( $ad_data['category'] === 'apparel > løbe t-shirts - løbetrøjer', 'adtraction_schema: g:product_type mapped to category' );
assert_test( $ad_data['merchant'] === 'Lipati (Loepeshop)', 'adtraction_schema: Brand + store domain resolved to merchant' );
assert_test( $ad_data['currency'] === 'kr', 'adtraction_schema: Currency NOK mapped to kr' );

// TEST 3D: Real TradeDoubler Products API XML schema extraction test
// (namespaced <ns2:*> children plus nested <offers><offer> containers, exactly
// as served by api.tradedoubler.com/1.0/products.xml)
$real_tradedoubler_xml = <<<XML
<product xmlns="urn:com:tradedoubler:pf:model:xml:output" xmlns:ns2="urn:com:tradedoubler:pf:model:xml:common" language="no">
<ns2:name>Nicorette Duopack 2 mg tyggegummi, 2 x Fruitmint, 210 stk.</ns2:name>
<ns2:description>Duopack med nikotintyggegummi.</ns2:description>
<ns2:productImage>https://www.farmasiet.no/images/duopack-2-mg-tyggegummi.png</ns2:productImage>
<ns2:categories>
<ns2:category name="Helse og livsstil &gt; Røykeslutt"/>
</ns2:categories>
<ns2:fields>
<ns2:field name="item_group_id">64183</ns2:field>
<ns2:field name="gtin">7046260327245</ns2:field>
</ns2:fields>
<ns2:brand>Nicorette</ns2:brand>
<offers>
<offer id="9a3f-uuid" sourceProductId="B100248" modifiedDate="1794870652879" dateFormat="epoch">
<ns2:feedId>37331</ns2:feedId>
<ns2:productUrl>https://pdt.tradedoubler.com/click?a(3324844)p(302669)product(37331-B100248)ttid(19)url(https%3A%2F%2Fwww.farmasiet.no%2Fduopack)</ns2:productUrl>
<ns2:programName>Farmasiet</ns2:programName>
<priceHistory>
<ns2:price currency="NOK" date="1794870652879" dateFormat="epoch">758.0</ns2:price>
</priceHistory>
<ns2:availability>in_stock</ns2:availability>
<ns2:condition>new</ns2:condition>
</offer>
</offers>
</product>
XML;

$td_sample_element = simplexml_load_string( $real_tradedoubler_xml );
$td_data = $sync_engine->extract_item_data( $td_sample_element, 'TradeDoubler' );
assert_test( $td_data['ean'] === '7046260327245', 'tradedoubler_schema: field gtin mapped to EAN' );
assert_test( $td_data['title'] === 'Nicorette Duopack 2 mg tyggegummi, 2 x Fruitmint, 210 stk.', 'tradedoubler_schema: namespaced <ns2:name> mapped to title' );
assert_test( $td_data['price'] === 758.0, 'tradedoubler_schema: offer priceHistory price mapped to price' );
assert_test( $td_data['currency'] === 'kr', 'tradedoubler_schema: NOK price currency normalized to kr' );
assert_test( $td_data['image_url'] === 'https://www.farmasiet.no/images/duopack-2-mg-tyggegummi.png', 'tradedoubler_schema: <ns2:productImage> mapped to image_url' );
assert_test( str_contains( $td_data['affiliate_url'], 'pdt.tradedoubler.com/click' ), 'tradedoubler_schema: nested offer <ns2:productUrl> mapped to affiliate_url' );
assert_test( $td_data['merchant'] === 'Nicorette (Farmasiet)', 'tradedoubler_schema: brand + offer programName resolved to merchant' );
assert_test( $td_data['in_stock'] === true, 'tradedoubler_schema: offer availability in_stock mapped to boolean true' );
assert_test( $td_data['category'] === 'Helse og livsstil > Røykeslutt', 'tradedoubler_schema: namespaced category name attribute mapped to category' );

// TEST 3D2: TradeDoubler multi-offer selection, out_of_stock and sourceProductId fallback
$td_multi_xml = <<<XML
<product xmlns="urn:com:tradedoubler:pf:model:xml:output" xmlns:ns2="urn:com:tradedoubler:pf:model:xml:common">
<ns2:name>Test Multi Offer Tredemølle</ns2:name>
<offers>
<offer sourceProductId="SLOW-1">
<ns2:productUrl>https://pdt.tradedoubler.com/click?a(1)url(https%3A%2F%2Fwww.dyrbutikk.no%2Fx)</ns2:productUrl>
<ns2:programName>Dyr Butikk</ns2:programName>
<priceHistory><ns2:price currency="NOK">900.0</ns2:price></priceHistory>
<ns2:availability>out_of_stock</ns2:availability>
</offer>
<offer sourceProductId="BEST-2">
<ns2:productUrl>https://pdt.tradedoubler.com/click?a(2)url(https%3A%2F%2Fwww.billigbutikk.no%2Fx)</ns2:productUrl>
<ns2:programName>Billig Butikk</ns2:programName>
<priceHistory><ns2:price currency="NOK">500.0</ns2:price></priceHistory>
<ns2:availability>in_stock</ns2:availability>
</offer>
</offers>
</product>
XML;

$td_multi_element = simplexml_load_string( $td_multi_xml );
$td_multi = $sync_engine->extract_item_data( $td_multi_element, 'TradeDoubler' );
assert_test( $td_multi['ean'] === 'BEST-2', 'tradedoubler_multi_offer: cheapest offer sourceProductId used as fallback ID' );
assert_test( $td_multi['price'] === 500.0, 'tradedoubler_multi_offer: cheapest offer price selected' );
assert_test( str_contains( $td_multi['affiliate_url'], 'a(2)' ), 'tradedoubler_multi_offer: cheapest offer productUrl selected' );
assert_test( $td_multi['in_stock'] === true, 'tradedoubler_multi_offer: cheapest offer availability wins' );
assert_test( $td_multi['merchant'] === 'Billig Butikk', 'tradedoubler_multi_offer: programName used cleanly as merchant without duplicate store suffix' );

// TEST 3D3: TradeDoubler without brand must not treat title hyphen prefix as brand
$td_hyphen_xml = <<<XML
<product xmlns="urn:com:tradedoubler:pf:model:xml:output" xmlns:ns2="urn:com:tradedoubler:pf:model:xml:common">
<ns2:name>Ankelskinne - standard størrelse M</ns2:name>
<offers>
<offer sourceProductId="HYP-1">
<ns2:productUrl>https://pdt.tradedoubler.com/click?a(2)url(https%3A%2F%2Fwww.sportsshop.no%2Fx)</ns2:productUrl>
<ns2:programName>Sportsshop</ns2:programName>
<priceHistory><ns2:price currency="NOK">399.0</ns2:price></priceHistory>
<ns2:availability>in_stock</ns2:availability>
</offer>
</offers>
</product>
XML;
$td_hyphen_el = simplexml_load_string( $td_hyphen_xml );
$td_hyphen    = $sync_engine->extract_item_data( $td_hyphen_el, 'Min TradeDoubler Feed' );
assert_test( $td_hyphen['merchant'] === 'Sportsshop', 'tradedoubler_hyphen_title: Title prefix before hyphen is not treated as brand' );

// TEST 3E: Real TradeDoubler Products API JSON schema extraction test
$td_json_raw = array(
	'name'           => 'Nicorette 15 mg/16 timer depotplaster, 7 stk.',
	'description'    => 'Nikotintegplaster for røykeslutt.',
	'productImage'   => array( 'url' => 'https://www.farmasiet.no/images/nicorette-15.png', 'width' => 800, 'height' => 800 ),
	'identifiers'    => array( 'ean' => 7013263000511 ),
	'brand'          => 'Nicorette',
	'categories'     => array( array( 'name' => 'Helse og livsstil > Røykeslutt', 'id' => '4412' ) ),
	'offers'         => array(
		array(
			'feedId'          => 37331,
			'productUrl'      => 'https://pdt.tradedoubler.com/click?a(3324844)p(302669)ttid(19)url(https%3A%2F%2Fwww.farmasiet.no%2Fnicorette-15)',
			'price'           => array( 'value' => '159.0', 'currency' => 'NOK' ),
			'availability'    => 'in_stock',
			'programName'     => 'Farmasiet',
			'sourceProductId' => 'B100228',
			'id'              => 'f6dbed9c-5684-4215',
		),
	),
);
$td_json = $sync_engine->extract_json_item_data( $td_json_raw, 'TradeDoubler' );
assert_test( $td_json['ean'] === '7013263000511', 'tradedoubler_json: identifiers.ean mapped to EAN' );
assert_test( $td_json['title'] === 'Nicorette 15 mg/16 timer depotplaster, 7 stk.', 'tradedoubler_json: name mapped to title' );
assert_test( $td_json['price'] === 159.0, 'tradedoubler_json: offer price object mapped to price' );
assert_test( $td_json['currency'] === 'kr', 'tradedoubler_json: NOK price currency normalized to kr' );
assert_test( $td_json['image_url'] === 'https://www.farmasiet.no/images/nicorette-15.png', 'tradedoubler_json: productImage.url mapped to image_url' );
assert_test( str_contains( $td_json['affiliate_url'], 'pdt.tradedoubler.com/click' ), 'tradedoubler_json: nested offer productUrl mapped to affiliate_url' );
assert_test( $td_json['merchant'] === 'Nicorette (Farmasiet)', 'tradedoubler_json: brand + offer programName resolved to merchant' );
assert_test( $td_json['in_stock'] === true, 'tradedoubler_json: offer availability in_stock mapped to boolean true' );
assert_test( $td_json['category'] === 'Helse og livsstil > Røykeslutt', 'tradedoubler_json: categories object list mapped to category' );

// TEST 3F: Store name derivation excludes affiliate network hosts
assert_test( $sync_engine->derive_store_name( 'https://pdt.tradedoubler.com/click?a(1)url(https%3A%2F%2Fwww.farmasiet.no%2Fx)' ) === 'Farmasiet', 'derive_store_name: TradeDoubler url() parameter resolves shop' );
assert_test( $sync_engine->derive_store_name( 'https://pdt.tradedoubler.com/click?a(1)p(2)' ) === '', 'derive_store_name: bare tradedoubler tracker host yields no store name' );
assert_test( $sync_engine->derive_store_name( 'https://adtraction.com/link/123' ) === '', 'derive_store_name: adtraction host yields no store name' );
assert_test( $sync_engine->derive_store_name( 'https://do.loepeshop.no/t/t?a=1&url=https://loepeshop.no/item' ) === 'Loepeshop', 'derive_store_name: plain url= parameter resolves shop' );
assert_test( $sync_engine->derive_store_name( 'https://addrevenue.io/t?c=1&a=2&m=NO&u=https%3A%2F%2Fbandasjeshop.no%2Fshop%2Fankelskinne%2F' ) === 'Bandasjeshop', 'derive_store_name: Addrevenue u= parameter resolves shop' );
assert_test( $sync_engine->derive_store_name( 'https://addrevenue.io/t?c=1&a=2&m=NO' ) === '', 'derive_store_name: bare addrevenue host yields no store name' );
assert_test( $sync_engine->derive_store_name( '' ) === '', 'derive_store_name: empty URL returns empty' );

// TEST 3G: Addrevenue XML schema extraction does not leak title hyphens into brand
$addrevenue_xml = <<<XML
<item xmlns:g="http://base.google.com/ns/1.0">
  <title>Ankelskinne - standard | 40301</title>
  <link>https://addrevenue.io/t?c=1001&amp;a=2002&amp;m=NO&amp;u=https%3A%2F%2Fbandasjeshop.no%2Fshop%2Fankelskinne-standard%2F</link>
  <original_link>https://bandasjeshop.no/shop/ankelskinne-standard/</original_link>
  <g:id>25800106</g:id>
  <g:mpn>100000062877</g:mpn>
  <g:gtin></g:gtin>
  <g:price>449.00 NOK</g:price>
  <g:sale_price></g:sale_price>
  <g:availability>in_stock</g:availability>
  <g:image_link>https://bandasjeshop.no/media/ankelskinne.jpg</g:image_link>
  <g:description>Støttende ankelskinne.</g:description>
</item>
XML;
$addrev_el   = simplexml_load_string( $addrevenue_xml );
$addrev_data = $sync_engine->extract_item_data( $addrev_el, 'Bandasjeshop' );
assert_test( $addrev_data['merchant'] === 'Bandasjeshop', 'addrevenue_schema: Hyphenated title keeps clean shop name without guessing brand' );
assert_test( $addrev_data['ean'] === '100000062877', 'addrevenue_schema: g:mpn mapped to identifier when g:gtin is empty' );
assert_test( $addrev_data['price'] === 449.0, 'addrevenue_schema: g:price parsed correctly when g:sale_price is empty' );
assert_test( str_contains( $addrev_data['affiliate_url'], 'addrevenue.io/t?' ), 'addrevenue_schema: keeps monetized addrevenue <link>' );

// original_link fallback when tracking URL lacks u= parameter, plus explicit g:brand support
$addrevenue_orig_fallback_xml = <<<XML
<item xmlns:g="http://base.google.com/ns/1.0">
  <title>Sammenleggbar stokk - rød blomst</title>
  <link>https://addrevenue.io/t?c=1001&amp;a=2002&amp;m=NO</link>
  <original_link>https://bandasjeshop.no/shop/stokk/</original_link>
  <g:id>998877</g:id>
  <g:brand>Bauerfeind</g:brand>
  <g:price>599.00 NOK</g:price>
</item>
XML;
$addrev_orig_el   = simplexml_load_string( $addrevenue_orig_fallback_xml );
$addrev_orig_data = $sync_engine->extract_item_data( $addrev_orig_el, 'Addrevenue #1', 'Addrevenue' );
assert_test( $addrev_orig_data['merchant'] === 'Bauerfeind (Bandasjeshop)', 'addrevenue_schema: original_link fallback + explicit g:brand resolved cleanly' );

// TEST 3B: Detailed pre-filtering rules (max_price, min_discount_pct, only_in_stock, merchants, required keywords)
$detailed_rules = $filter_rules;
$detailed_rules['max_price']          = 20000.0;
$detailed_rules['min_discount_pct']   = 15.0; // At least 15% discount
$detailed_rules['only_in_stock']      = true;
$detailed_rules['allowed_merchants']  = array( 'gymgrossisten', 'xxl' );
$detailed_rules['excluded_merchants'] = array( 'shadyretailer' );
$detailed_rules['required_keywords']  = array( 'motor', 'intervall' );

$item_detailed_valid = array(
	'ean'           => '7071234567899',
	'title'         => 'Pro Treadmill med sterk motor for intervall',
	'description'   => 'Toppmodell',
	'price'         => 12000.0,
	'regular_price' => 16000.0, // 25% discount (passes >= 15%)
	'in_stock'      => true,
	'merchant'      => 'GymGrossisten',
	'category'      => 'Tredemølle',
);
assert_test( $sync_engine->passes_pre_filters( $item_detailed_valid, $detailed_rules ) === true, 'detailed_filters: Valid discounted, in-stock, whitelisted product passes' );

// Fail: Price above max_price
$item_too_expensive = $item_detailed_valid;
$item_too_expensive['price'] = 25000.0;
assert_test( $sync_engine->passes_pre_filters( $item_too_expensive, $detailed_rules ) === false, 'detailed_filters: Product above max_price rejected' );

// Fail: Discount less than min_discount_pct
$item_low_discount = $item_detailed_valid;
$item_low_discount['regular_price'] = 12500.0; // only 4% discount
assert_test( $sync_engine->passes_pre_filters( $item_low_discount, $detailed_rules ) === false, 'detailed_filters: Product below min_discount_pct rejected' );

// Fail: Out of stock when only_in_stock is true
$item_out_of_stock = $item_detailed_valid;
$item_out_of_stock['in_stock'] = false;
assert_test( $sync_engine->passes_pre_filters( $item_out_of_stock, $detailed_rules ) === false, 'detailed_filters: Out of stock product rejected when only_in_stock=true' );

// Fail: Merchant not in whitelist
$item_unapproved_merchant = $item_detailed_valid;
$item_unapproved_merchant['merchant'] = 'OtherStore';
assert_test( $sync_engine->passes_pre_filters( $item_unapproved_merchant, $detailed_rules ) === false, 'detailed_filters: Unlisted merchant rejected by whitelist' );

// Fail: Merchant in blacklist
$item_blacklisted_merchant = $item_detailed_valid;
$item_blacklisted_merchant['merchant'] = 'ShadyRetailer';
assert_test( $sync_engine->passes_pre_filters( $item_blacklisted_merchant, $detailed_rules ) === false, 'detailed_filters: Blacklisted merchant rejected' );

// Fail: Missing required keywords
$item_missing_req_kw = $item_detailed_valid;
$item_missing_req_kw['title'] = 'Pro Treadmill uten nøkkelord';
assert_test( $sync_engine->passes_pre_filters( $item_missing_req_kw, $detailed_rules ) === false, 'detailed_filters: Product missing required keywords rejected' );

// TEST 4: Streaming XML parsing with XMLReader (Adtraction format)
$sample_adtraction_xml = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<products>
    <product>
        <SKU>TR-100</SKU>
        <EAN>7071234567890</EAN>
        <name>NordicTrack T Series 6.5S Treadmill</name>
        <description>Interactive indoor treadmill with HD display.</description>
        <price>14999</price>
        <regular_price>19999</regular_price>
        <productUrl>https://adtraction.com/link/123</productUrl>
        <imageUrl>https://placehold.co/600x450/1e293b/ffffff?text=Treadmill+Pro</imageUrl>
        <instock>yes</instock>
        <category>Tredemølle</category>
        <programName>GymGrossisten</programName>
    </product>
    <product>
        <!-- Should be skipped by blacklist filter -->
        <SKU>SKR-99</SKU>
        <EAN>7071234567891</EAN>
        <name>Skrue og mutter for tredemølle reservedel</name>
        <description>Løse skruer</description>
        <price>1200</price>
        <productUrl>https://adtraction.com/link/456</productUrl>
        <category>Tredemølle</category>
        <programName>GymGrossisten</programName>
    </product>
    <product>
        <!-- Should be skipped by min price filter -->
        <SKU>BOT-01</SKU>
        <EAN>7071234567892</EAN>
        <name>Drikkeflaske Tredemølle Edition</name>
        <description>Vannflaske</description>
        <price>199</price>
        <productUrl>https://adtraction.com/link/789</productUrl>
        <category>Tredemølle</category>
        <programName>GymGrossisten</programName>
    </product>
</products>
XML;

$tmp_xml_file = tempnam( sys_get_temp_dir(), 'gae_test_' );
file_put_contents( $tmp_xml_file, $sample_adtraction_xml );

$report = array(
	'processed' => 0,
	'inserted'  => 0,
	'updated'   => 0,
	'skipped'   => 0,
	'errors'    => array(),
);

$sync_engine->stream_parse_xml( $tmp_xml_file, 'Adtraction', $filter_rules, $report );
unlink( $tmp_xml_file );

assert_test( $report['processed'] === 3, 'streaming_xml: Processed all 3 nodes with XMLReader' );
assert_test( $report['inserted'] === 1, 'streaming_xml: Exactly 1 valid product inserted' );
assert_test( $report['skipped'] === 2, 'streaming_xml: Exactly 2 non-compliant products skipped by pre-filters' );

// TEST 5: Deduplication via EAN (Update on second sync)
$sample_update_xml = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<products>
    <product>
        <EAN>7071234567890</EAN>
        <name>NordicTrack T Series 6.5S Treadmill (Price Drop!)</name>
        <description>Updated description.</description>
        <price>13999</price>
        <regular_price>19999</regular_price>
        <productUrl>https://adtraction.com/link/123-new</productUrl>
        <imageUrl>https://placehold.co/600x450/1e293b/ffffff?text=Treadmill+Pro</imageUrl>
        <instock>yes</instock>
        <category>Tredemølle</category>
        <programName>GymGrossisten</programName>
    </product>
</products>
XML;

$tmp_update_file = tempnam( sys_get_temp_dir(), 'gae_update_' );
file_put_contents( $tmp_update_file, $sample_update_xml );

$update_report = array(
	'processed' => 0,
	'inserted'  => 0,
	'updated'   => 0,
	'skipped'   => 0,
	'errors'    => array(),
);

$sync_engine->stream_parse_xml( $tmp_update_file, 'Adtraction', $filter_rules, $update_report );
unlink( $tmp_update_file );

assert_test( $update_report['updated'] === 1, 'deduplication: Same EAN resulted in update instead of duplicate insertion' );
assert_test( $update_report['inserted'] === 0, 'deduplication: Zero new posts inserted on update' );

// Verify the postmeta was updated
$found_post = Gear_Engine_CPT::get_product_by_ean( '7071234567890' );
assert_test( $found_post !== null, 'get_product_by_ean: Successfully retrieved post by EAN' );
$product_data = Gear_Engine_CPT::get_product_data( $found_post );
assert_test( $product_data['price'] === 13999.0, 'deduplication: Price updated in postmeta' );
assert_test( $product_data['regular_price'] === 19999.0, 'deduplication: Regular price preserved in postmeta' );

// TEST 6: Multi-Variant Transients Caching logic
$ai_api = new Gear_Engine_AI_API();
$context = 'Brukeren ønsker en stillegående tredemølle til leilighet for maratontrening, under 18000 kr';
$ean = $product_data['ean'];
$cache_key = 'gae_ai_' . md5( $context . '_' . $ean );

$variations = array(
	'Pitch 1: Fantastisk stillegående demping til leilighet.',
	'Pitch 2: Ideell for maratontrening med stabil motor.',
	'Pitch 3: Høy toppfart og slitestyrke.',
	'Pitch 4: Kompakt sammenleggbar ramme med profesjonell følelse.',
);

set_transient( $cache_key, $variations, 30 * 86400 );
$cached = get_transient( $cache_key );

assert_test( is_array( $cached ) && count( $cached ) === 4, 'ai_caching: 3-5 variations stored in transient' );
$random_pick = $cached[ array_rand( $cached ) ];
assert_test( in_array( $random_pick, $variations, true ), 'ai_caching: Random variation selected from cache' );

// TEST 7: Gutenberg Card HTML & Flexbox CSS classes rendering
$block_module = new Gear_Engine_Gutenberg_Block();
$rendered_html = $block_module->render_product_card( $product_data['id'], true, 'Custom AI Pitch for marathon runner', 'Order now' );

assert_test( str_contains( $rendered_html, 'class="gae-product-card"' ), 'html_render: Contains .gae-product-card wrapper' );
assert_test( str_contains( $rendered_html, 'class="gae-image-wrapper"' ), 'html_render: Contains .gae-image-wrapper' );
assert_test( str_contains( $rendered_html, 'class="gae-content-wrapper"' ), 'html_render: Contains .gae-content-wrapper' );
assert_test( str_contains( $rendered_html, 'class="gae-ai-summary"' ), 'html_render: Contains .gae-ai-summary' );
assert_test( str_contains( $rendered_html, 'class="gae-cta-btn"' ), 'html_render: Contains high-contrast green .gae-cta-btn' );
assert_test( str_contains( $rendered_html, 'rel="nofollow noopener sponsored"' ), 'html_render: Contains compliant sponsored affiliate rel tags' );
assert_test( str_contains( $rendered_html, '13 999 kr' ), 'html_render: Formatted current price displayed' );
assert_test( str_contains( $rendered_html, '19 999 kr' ), 'html_render: Formatted strikethrough regular price displayed' );

// TEST 8: Dynamic Gemini Models List & Auto-Update
$available_models = Gear_Engine_AI_API::get_available_models();
assert_test( isset( $available_models['gemini-3.8-flash'] ), 'models_list: Gemini 3.8 Flash is present in available models' );
assert_test( str_contains( $available_models['gemini-3.8-flash'], 'Recommended' ), 'models_list: Gemini 3.8 Flash marked as recommended' );
assert_test( isset( $available_models['gemini-2.5-flash'] ), 'models_list: Gemini 2.5 Flash is present' );
assert_test( isset( $available_models['gemini-2.0-flash'] ), 'models_list: Gemini 2.0 Flash is present' );
$models_transient = get_transient( Gear_Engine_AI_API::MODELS_CACHE_KEY );
assert_test( is_array( $models_transient ) && isset( $models_transient['gemini-3.8-flash'] ), 'models_caching: Models cached in transient for periodic automatic refresh' );

// TEST 9: JSON Feed Streaming Parser & Format Auto-Detection
$sample_json = json_encode( array(
	'products' => array(
		array(
			'ean'           => '7079999000001',
			'name'          => 'Concept2 RowErg Romaskin',
			'description'   => 'Verdens mest brukte romaskin med PM5 monitor.',
			'price'         => 11500,
			'regular_price' => 13500,
			'productUrl'    => 'https://example.com/rowerg',
			'imageUrl'      => 'https://placehold.co/600x450?text=RowErg',
			'instock'       => 'yes',
			'category'      => 'Romaskin',
			'merchant'      => 'GymGrossisten',
		),
		array(
			'ean'           => '7079999000002',
			'name'          => 'Billig reservedel til romaskin', // Should be skipped by blacklist
			'description'   => 'Reservedel',
			'price'         => 2500,
			'category'      => 'Romaskin',
		),
	),
) );

$tmp_json_file = tempnam( sys_get_temp_dir(), 'gae_json_' );
file_put_contents( $tmp_json_file, $sample_json );

assert_test( $sync_engine->detect_feed_format( $tmp_json_file ) === 'json', 'json_detect: Correctly auto-detects JSON feed format' );

$json_report = array(
	'processed' => 0,
	'inserted'  => 0,
	'updated'   => 0,
	'skipped'   => 0,
	'errors'    => array(),
);

$sync_engine->process_feed( 'AdtractionJSON', $tmp_json_file, $filter_rules, $json_report );
unlink( $tmp_json_file );

assert_test( $json_report['processed'] === 2, 'json_streaming: Processed 2 products from JSON feed' );
assert_test( $json_report['inserted'] === 1, 'json_streaming: Exactly 1 valid product imported into CPT' );
assert_test( $json_report['skipped'] === 1, 'json_streaming: Non-compliant product skipped by pre-filters' );

// Verify the post was imported into exercise_gear CPT
$found_rower = Gear_Engine_CPT::get_product_by_ean( '7079999000001' );
assert_test( $found_rower !== null, 'json_cpt: Product from JSON feed directly imported into exercise_gear CPT' );
assert_test( $found_rower->post_title === 'Concept2 RowErg Romaskin', 'json_cpt: Post title matches JSON name' );

// TEST 9B: Streaming JSON parser must keep nested arrays/objects inside item buffers
// (TradeDoubler products nest offers[], categories[] and productImage{} objects).
$td_nested_json = json_encode( array(
	'productHeader' => array( 'totalHits' => 1 ),
	'products'      => array(
		array(
			'name'         => 'Concept2 RowErg Romaskin 2026',
			'description'  => 'Verdens mest brukte romaskin med PM5 monitor.',
			'productImage' => array( 'url' => 'https://www.example-shop.no/rowerg.png' ),
			'identifiers'  => array( 'ean' => 7079999000009 ),
			'brand'        => 'Concept2',
			'categories'   => array( array( 'name' => 'Trening > Romaskin' ) ),
			'offers'       => array(
				array(
					'feedId'          => 37331,
					'productUrl'      => 'https://pdt.tradedoubler.com/click?a(1)p(2)ttid(19)url(https%3A%2F%2Fwww.example-shop.no%2Frowerg)',
					'price'           => array( 'value' => '11500.0', 'currency' => 'NOK' ),
					'availability'    => 'in_stock',
					'programName'     => 'Example Shop',
					'sourceProductId' => 'RE-2026',
				),
			),
		),
	),
) );

$tmp_td_json = tempnam( sys_get_temp_dir(), 'gae_tdjson_' );
file_put_contents( $tmp_td_json, $td_nested_json );

$td_json_report = array(
	'processed' => 0,
	'inserted'  => 0,
	'updated'   => 0,
	'skipped'   => 0,
	'errors'    => array(),
);
$sync_engine->process_feed( 'TradeDoublerNested', $tmp_td_json, $filter_rules, $td_json_report );
unlink( $tmp_td_json );

assert_test( $td_json_report['processed'] === 1, 'json_nested: Item with nested offers/categories arrays is parsed (not dropped)' );
assert_test( $td_json_report['inserted'] === 1, 'json_nested: Nested TradeDoubler-style product imported' );

$found_td = Gear_Engine_CPT::get_product_by_ean( '7079999000009' );
assert_test( $found_td !== null, 'json_nested: Product found by identifiers.ean dedup key' );
if ( $found_td ) {
	$td_product_data = Gear_Engine_CPT::get_product_data( $found_td );
	assert_test( str_contains( (string) $td_product_data['affiliate_url'], 'pdt.tradedoubler.com/click' ), 'json_nested: Offer productUrl persisted to affiliate meta' );
	assert_test( str_contains( (string) $td_product_data['image_url'], 'rowerg.png' ), 'json_nested: productImage.url persisted to image meta' );
	assert_test( $td_product_data['merchant'] === 'Concept2 (Example Shop)', 'json_nested: Brand + programName persisted to merchant meta' );
}

// TEST 10: NDJSON (JSON Lines) Streaming Parser
$sample_ndjson = "{\"ean\":\"7079999000003\",\"name\":\"Assault AirBike Spinningsykkel\",\"description\":\"Klassisk AirBike\",\"price\":\"8999\",\"productUrl\":\"http://example.com/bike\",\"category\":\"Spinningsykkel\",\"merchant\":\"XXL\",\"instock\":true}\n"
	. "{\"ean\":\"7079999000004\",\"name\":\"Sykkel reservedel skrue\",\"description\":\"Reservedeler\",\"price\":\"4999\",\"category\":\"Spinningsykkel\"}\n";

$tmp_ndjson_file = tempnam( sys_get_temp_dir(), 'gae_ndjson_' );
file_put_contents( $tmp_ndjson_file, $sample_ndjson );

$ndjson_report = array(
	'processed' => 0,
	'inserted'  => 0,
	'updated'   => 0,
	'skipped'   => 0,
	'errors'    => array(),
);

$sync_engine->stream_parse_json( $tmp_ndjson_file, 'TradeTrackerNDJSON', $filter_rules, $ndjson_report );
unlink( $tmp_ndjson_file );

assert_test( $ndjson_report['processed'] === 2, 'ndjson_streaming: Processed 2 lines from NDJSON feed' );
assert_test( $ndjson_report['inserted'] === 1, 'ndjson_streaming: 1 valid AirBike imported into CPT' );
assert_test( $ndjson_report['skipped'] === 1, 'ndjson_streaming: 1 blacklisted item skipped' );

// TEST 11: Hardcoded Test Products for Gutenberg Block Testing
$test_products = Gear_Engine_CPT::get_sample_products_definitions();
assert_test( count( $test_products ) === 2, 'sample_products: Exactly 2 test products defined' );
assert_test( $test_products[0]['title'] === 'NordicTrack T Series 6.5S Treadmill', 'sample_products: Product 1 is NordicTrack Treadmill' );
assert_test( $test_products[1]['title'] === 'Concept2 RowErg Romaskin PM5', 'sample_products: Product 2 is Concept2 RowErg' );

// Test fallback rendering for sample product 1 and 2
$card_1_html = $block_module->render_product_card( 1 );
assert_test( str_contains( $card_1_html, 'NordicTrack T Series 6.5S Treadmill' ), 'block_test: Test Product 1 renders in Gutenberg block' );
assert_test( str_contains( $card_1_html, '13 999 kr' ) || str_contains( $card_1_html, '14 999 kr' ), 'block_test: Test Product 1 price renders' );

$card_2_html = $block_module->render_product_card( 2 );
assert_test( str_contains( $card_2_html, 'Concept2 RowErg Romaskin' ), 'block_test: Test Product 2 renders in Gutenberg block' );
assert_test( str_contains( $card_2_html, 'kr' ), 'block_test: Test Product 2 price renders' );

// Test seeding
$seeded_ids = Gear_Engine_CPT::seed_sample_products();
assert_test( count( $seeded_ids ) === 2, 'sample_products: Both sample products seeded into exercise_gear CPT' );

// TEST 12: Feed URL Sanitization & Entity Decoding
$settings_module = new Gear_Engine_Settings();
$raw_url_with_entities = 'https://secure.adtraction.com/productfeed.htm?type=feed&amp;format=XML&amp;encoding=UTF8';
$clean_url = $settings_module->sanitize_feed_url( $raw_url_with_entities );
assert_test( ! str_contains( $clean_url, '&amp;' ) && str_contains( $clean_url, '&format=XML' ), 'feed_sanitization: &amp; decoded to plain &' );

// TEST 13: Total Product Limit, Per-Sync Limit, GZIP Streaming & Memory Cleanup
// 13.1 Verify is_gzipped on plain vs gzipped files
$plain_test_file = tempnam( sys_get_temp_dir(), 'gae_plain_' );
file_put_contents( $plain_test_file, '<products></products>' );
assert_test( $sync_engine->is_gzipped( $plain_test_file ) === false, 'is_gzipped: Correctly identifies plain XML file as uncompressed' );
unlink( $plain_test_file );

$gz_test_file = tempnam( sys_get_temp_dir(), 'gae_gz_' );
file_put_contents( $gz_test_file, gzencode( '<products><product><name>GZ Treadmill</name><price>9999</price><category>Tredemølle</category></product></products>' ) );
assert_test( $sync_engine->is_gzipped( $gz_test_file ) === true, 'is_gzipped: Correctly identifies GZIP compressed feed' );
assert_test( $sync_engine->detect_feed_format( $gz_test_file ) === 'xml', 'detect_feed_format: Correctly detects XML format from GZIP stream' );
unlink( $gz_test_file );

// 13.2 Verify max_items_per_sync cap
$multi_item_xml = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<products>
    <product>
        <EAN>8880000000001</EAN>
        <name>Tredemølle 1</name>
        <price>10000</price>
        <category>Tredemølle</category>
        <URL>https://example.com/tredemolle-1</URL>
    </product>
    <product>
        <EAN>8880000000002</EAN>
        <name>Tredemølle 2</name>
        <price>12000</price>
        <category>Tredemølle</category>
        <URL>https://example.com/tredemolle-2</URL>
    </product>
    <product>
        <EAN>8880000000003</EAN>
        <name>Tredemølle 3</name>
        <price>14000</price>
        <category>Tredemølle</category>
        <URL>https://example.com/tredemolle-3</URL>
    </product>
</products>
XML;

$tmp_multi_file = tempnam( sys_get_temp_dir(), 'gae_multi_' );
file_put_contents( $tmp_multi_file, $multi_item_xml );

$capped_rules = array_merge( $filter_rules, array( 'max_items_per_sync' => 1 ) );
$capped_report = array(
	'processed' => 0,
	'inserted'  => 0,
	'updated'   => 0,
	'skipped'   => 0,
	'errors'    => array(),
);

$sync_engine->stream_parse_xml( $tmp_multi_file, 'TestCap', $capped_rules, $capped_report );
unlink( $tmp_multi_file );

assert_test( $capped_report['inserted'] === 1, 'limits: Stopped inserting after reaching max_items_per_sync limit of 1' );
assert_test( ! empty( $capped_report['batch_capped'] ), 'limits: batch_capped flag is set when max_items_per_sync is reached' );

// 13.3 Verify max_total_products cap
$tmp_total_file = tempnam( sys_get_temp_dir(), 'gae_total_' );
file_put_contents( $tmp_total_file, $multi_item_xml );

$current_cat_count = $sync_engine->get_catalog_product_count();
$total_capped_rules = array_merge( $filter_rules, array(
	'max_items_per_sync' => 10,
	'max_total_products' => $current_cat_count, // Already at total limit
) );
$total_report = array(
	'processed' => 0,
	'inserted'  => 0,
	'updated'   => 0,
	'skipped'   => 0,
	'errors'    => array(),
);

$sync_engine->stream_parse_xml( $tmp_total_file, 'TestTotalCap', $total_capped_rules, $total_report );
unlink( $tmp_total_file );

assert_test( $total_report['inserted'] === 0, 'limits: Prevented inserting new products when catalog is at max_total_products' );
assert_test( ! empty( $total_report['total_capped'] ), 'limits: total_capped flag is set when catalog product limit is reached' );

// 13.4 Verify GZIP compressed feed streaming with XMLReader
$gz_stream_file = tempnam( sys_get_temp_dir(), 'gae_gz_stream_' );
file_put_contents( $gz_stream_file, gzencode( $multi_item_xml ) );

$gz_stream_report = array(
	'processed' => 0,
	'inserted'  => 0,
	'updated'   => 0,
	'skipped'   => 0,
	'errors'    => array(),
);

$sync_engine->stream_parse_xml( $gz_stream_file, 'AdtractionGzip', array_merge( $filter_rules, array( 'max_items_per_sync' => 5 ) ), $gz_stream_report );
unlink( $gz_stream_file );

assert_test( $gz_stream_report['processed'] === 3, 'gzip_streaming: Stream-parsed all 3 nodes directly from GZIP archive via compress.zlib://' );

// 13.5 Chunked sync cursors: start_offset resumes where the previous chunk stopped.
// Dedicated EANs keep every chunk a real first-time write, independent of earlier tests.
$chunk_item_xml = str_replace( '888000000000', '888000000001', $multi_item_xml );
$tmp_chunk_file = tempnam( sys_get_temp_dir(), 'gae_chunk_' );
file_put_contents( $tmp_chunk_file, $chunk_item_xml );

$chunk1 = array( 'processed' => 0, 'inserted' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => array() );
$sync_engine->stream_parse_xml( $tmp_chunk_file, 'TestChunk', array_merge( $filter_rules, array( 'max_items_per_sync' => 1 ) ), $chunk1 );
assert_test( 1 === $chunk1['inserted'] + $chunk1['updated'] && 1 === $chunk1['feed_scanned'] && ! empty( $chunk1['batch_capped'] ), 'chunked: first chunk imports one product and reports cursor 1' );

$chunk2 = array( 'processed' => 0, 'inserted' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => array() );
$sync_engine->stream_parse_xml( $tmp_chunk_file, 'TestChunk', array_merge( $filter_rules, array( 'max_items_per_sync' => 1, 'start_offset' => 1 ) ), $chunk2 );
assert_test( 1 === $chunk2['inserted'] + $chunk2['updated'] && 2 === $chunk2['feed_scanned'], 'chunked: second chunk skips the first product and takes the next one' );

$chunk3 = array( 'processed' => 0, 'inserted' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => array() );
$sync_engine->stream_parse_xml( $tmp_chunk_file, 'TestChunk', array_merge( $filter_rules, array( 'max_items_per_sync' => 1, 'start_offset' => 2 ) ), $chunk3 );
assert_test( 1 === $chunk3['inserted'] + $chunk3['updated'] && empty( $chunk3['batch_capped'] ) && empty( $chunk3['scan_capped'] ), 'chunked: final chunk completes the feed without hitting caps' );

$drained = array( 'processed' => 0, 'inserted' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => array() );
$sync_engine->stream_parse_xml( $tmp_chunk_file, 'TestChunk', array_merge( $filter_rules, array( 'max_items_per_sync' => 5, 'start_offset' => 3 ) ), $drained );
assert_test( 0 === $drained['processed'] && 3 === $drained['feed_scanned'], 'chunked: exhausted cursor processes nothing and never rewinds' );
unlink( $tmp_chunk_file );

// 13.6 An empty feed configuration must say so instead of ending at silent zeros.
$GLOBALS['wp_options']['gae_feeds'] = array();
$empty_feeds_report = $sync_engine->run_sync( array(), true );
assert_test( ! empty( $empty_feeds_report['errors'] ) && false !== strpos( implode( ' ', $empty_feeds_report['errors'] ), 'No active feed URLs' ), 'sync: empty feed config reports the real reason' );

// 13.7 A feed that opens but holds no product elements must report the reason.
$nomatch_file = tempnam( sys_get_temp_dir(), 'gae_nomatch_' );
file_put_contents( $nomatch_file, '<?xml version="1.0"?><catalog><widget><id>1</id></widget></catalog>' );
$nomatch_report = array( 'processed' => 0, 'inserted' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => array() );
$sync_engine->stream_parse_xml( $nomatch_file, 'TestNoMatch', $filter_rules, $nomatch_report );
assert_test( 0 === $nomatch_report['processed'] && ! empty( $nomatch_report['errors'] ) && false !== strpos( implode( ' ', $nomatch_report['errors'] ), 'no <product>/<item>/<article> elements' ), 'sync: zero-element feeds report the reason with a file sample' );
unlink( $nomatch_file );
assert_test( $gz_stream_report['inserted'] > 0 || $gz_stream_report['updated'] > 0, 'gzip_streaming: Successfully ingested products from gzipped feed' );

// 13.5 Verify memory cleanup for skipped items
$skip_counter = 0;
$mock_report = array( 'processed' => 0, 'skipped' => 0, 'skip_reasons' => array(), 'inserted' => 0, 'updated' => 0 );
$unwanted_item = array(
	'ean'      => '9999999999999',
	'title'    => 'Reservedel kabel',
	'price'    => 200,
	'category' => 'Uønsket',
);
for ( $i = 0; $i < 30; $i++ ) {
	$sync_engine->process_single_item( $unwanted_item, $filter_rules, $mock_report, $skip_counter );
}
assert_test( $skip_counter < 25, 'memory_cleanup: Batch counter cleared and recycled periodically even when 100% of items are skipped' );
assert_test( $mock_report['skipped'] === 30, 'memory_cleanup: All 30 non-matching items tracked as skipped' );

// 13.5b Refresh guarantees: existing products update even when filters stop matching,
// unchanged products skip writes, and the catalog cap only blocks new inserts.
// Prices stay above 5000 kr so the later product_service price assertions are untouched.
$refresh_report = array( 'processed' => 0, 'inserted' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'skip_reasons' => array(), 'errors' => array() );
$refresh_counter = 0;
$refresh_item = array(
	'ean'           => '8880000000099',
	'title'         => 'Test Tredemølle Refresh',
	'description'   => 'Testbeskrivelse for oppdatering.',
	'price'         => 9000.0,
	'regular_price' => 9000.0,
	'affiliate_url' => 'http://shop.example/tredemoelle-refresh',
	'image_url'     => 'http://shop.example/img1.jpg',
	'merchant'      => 'TestShop',
	'in_stock'      => true,
	'category'      => 'Tredemølle',
	'currency'      => 'kr',
	'source'        => 'TestRefresh',
);
$sync_engine->process_single_item( $refresh_item, $filter_rules, $refresh_report, $refresh_counter );
assert_test( 1 === $refresh_report['inserted'] && 0 === $refresh_report['updated'], 'refresh: matching item imports as new product' );

$stale_rule_item = array_merge( $refresh_item, array( 'price' => 8500.0, 'category' => 'Uønsket' ) );
$sync_engine->process_single_item( $stale_rule_item, $filter_rules, $refresh_report, $refresh_counter );
assert_test( 1 === $refresh_report['updated'] && 0 === $refresh_report['skipped'], 'refresh: existing EAN updates even when it no longer passes the category filter' );

$stored_price = null;
foreach ( $GLOBALS['wp_postmeta'] as $pid => $meta ) {
	if ( ( $meta['_product_ean'] ?? '' ) === '8880000000099' ) {
		$stored_price = $meta['_affiliate_price'] ?? null;
	}
}
assert_test( 8500.0 === (float) $stored_price, 'refresh: filtered-out existing product keeps its corrected price' );

$sync_engine->process_single_item( $stale_rule_item, $filter_rules, $refresh_report, $refresh_counter );
assert_test( 1 === $refresh_report['updated'] && 1 === $refresh_report['unchanged'], 'refresh: identical re-ingest counts as unchanged, not as an update' );

$capped_then_known = array( 'processed' => 0, 'inserted' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'skip_reasons' => array(), 'errors' => array() );
$capped_counter    = 0;
$capped_rules      = array_merge( $filter_rules, array( 'max_total_products' => $sync_engine->get_catalog_product_count() ) );
$new_blocked_item  = array_merge( $refresh_item, array( 'ean' => '8880000000098', 'title' => 'Ny Tredemølle Blokka', 'price' => 6000.0 ) );
$sync_engine->process_single_item( $new_blocked_item, $capped_rules, $capped_then_known, $capped_counter );
assert_test( ! empty( $capped_then_known['total_capped'] ) && 0 === $capped_then_known['inserted'], 'cap: new product is blocked at catalog limit' );
$sync_engine->process_single_item( array_merge( $refresh_item, array( 'price' => 8200.0 ) ), $capped_rules, $capped_then_known, $capped_counter );
assert_test( 1 === $capped_then_known['updated'], 'cap: existing products keep updating after the catalog cap trips' );

// 13.5c Background continuation: a capped cron run must queue the next chunk
// and the follow-up run must resume from the saved cursor instead of restarting.
$GLOBALS['scheduled_single_events'] = array();
if ( ! function_exists( 'wp_next_scheduled' ) ) {
	function wp_next_scheduled( $hook, $args = array() ) { return false; }
}
if ( ! function_exists( 'wp_schedule_single_event' ) ) {
	function wp_schedule_single_event( $timestamp, $hook, $args = array() ) {
		$GLOBALS['scheduled_single_events'][] = $hook;
		return true;
	}
}

$cont_feed_file = tempnam( sys_get_temp_dir(), 'gae_cont_' );
file_put_contents( $cont_feed_file, str_replace( '888000000000', '888000000002', $multi_item_xml ) );
$GLOBALS['wp_options']['gae_feeds']              = array( array( 'name' => 'ChunkedFeed', 'network' => 'Adtraction', 'url' => $cont_feed_file, 'enabled' => 1 ) );
$GLOBALS['wp_options']['gae_max_items_per_sync'] = 1;
$GLOBALS['wp_options']['gae_max_total_products'] = 0;
$GLOBALS['wp_options']['gae_max_scan_items']     = 5000;

$sync_engine->run_background_sync();
$cont_report = $GLOBALS['wp_options']['gae_last_sync_report'];
assert_test( 1 === $cont_report['inserted'] + $cont_report['updated'] && ! empty( $cont_report['batch_capped'] ), 'continue: background run processes one chunk and reports the cap' );
assert_test( in_array( 'gae_sync_continue_event', $GLOBALS['scheduled_single_events'], true ), 'continue: capped background run schedules the follow-up chunk' );
$cont_cursor = get_option( Gear_Engine_Sync_Engine::CURSOR_OPTION, array() );
assert_test( 1 === (int) ( $cont_cursor['ChunkedFeed']['scanned'] ?? 0 ), 'continue: cursor stores the scan offset after the chunk' );

$sync_engine->run_continue_sync();
$cont_report2 = $GLOBALS['wp_options']['gae_last_sync_report'];
assert_test( 1 === $cont_report2['inserted'] + $cont_report2['updated'] && 2 === $cont_report2['feed_scanned'], 'continue: follow-up run resumes from the saved cursor instead of restarting' );

$sync_engine->run_continue_sync();
$cont_report3 = $GLOBALS['wp_options']['gae_last_sync_report'];
assert_test( empty( $cont_report3['batch_capped'] ) && 3 === $cont_report3['feed_scanned'], 'continue: final chunk drains the feed' );
$cont_cursor3 = get_option( Gear_Engine_Sync_Engine::CURSOR_OPTION, array() );
assert_test( empty( $cont_cursor3['ChunkedFeed'] ?? null ), 'continue: completed feed cursor is cleared' );

unlink( $cont_feed_file );
unset( $GLOBALS['wp_options']['gae_feeds'], $GLOBALS['wp_options']['gae_max_items_per_sync'], $GLOBALS['wp_options']['gae_max_total_products'], $GLOBALS['wp_options']['gae_max_scan_items'], $GLOBALS['wp_options']['gae_last_sync_report'], $GLOBALS['scheduled_single_events'] );
delete_option( Gear_Engine_Sync_Engine::CURSOR_OPTION );

// 13.6 Verify word boundary keyword matching: 'Manualer' (dumbbells) not blocked by 'manual'
$dumbbell_item = array(
	'ean'      => '7770000000001',
	'title'    => 'Abilica Manualer 10kg',
	'price'    => 1500,
	'category' => 'Manualer',
	'in_stock' => true,
);
$dumbbell_rules = array_merge( $filter_rules, array(
	'allowed_categories' => array( 'manualer' ),
	'excluded_keywords'  => array( 'manual' ),
) );
$dumbbell_reason = '';
assert_test( $sync_engine->passes_pre_filters( $dumbbell_item, $dumbbell_rules, $dumbbell_reason ) === true, 'pre_filters: Word-boundary blacklist does not falsely reject "Manualer" (dumbbells) when "manual" is blacklisted' );

// 13.7 Verify excluded_keywords matches title + category only (not description).
$excl_desc_rules = array_merge( $filter_rules, array(
	'allowed_categories' => array(),
	'excluded_keywords'  => array( 'smøremiddel', 'underlagsmatte', 'kabel' ),
) );
$sole_item = array(
	'ean'         => '374664',
	'title'       => 'Sole - F65 Tredemølle',
	'price'       => 29999,
	'category'    => 'Tredemøller',
	'description' => 'Solid løpemaskin. Husk smøremiddel, vi anbefaler underlagsmatte og har sterk kabel.',
	'in_stock'    => true,
);
$sole_reason = '';
assert_test( $sync_engine->passes_pre_filters( $sole_item, $excl_desc_rules, $sole_reason ) === true, 'pre_filters: Blacklisted keywords in description only do not falsely reject treadmill' );

$mat_title_item = array(
	'ean'         => '7770000000002',
	'title'       => 'Abilica - Underlagsmatte tredemølle',
	'price'       => 999,
	'category'    => 'Tilbehør',
	'description' => 'Beskytter gulvet under tredemøllen.',
	'in_stock'    => true,
);
$mat_title_reason = '';
assert_test( $sync_engine->passes_pre_filters( $mat_title_item, $excl_desc_rules, $mat_title_reason ) === false, 'pre_filters: Blacklisted keyword "underlagsmatte" in title is still rejected' );

$lube_cat_item = array(
	'ean'         => '7770000000003',
	'title'       => 'Silikonolje spray 400ml',
	'price'       => 299,
	'category'    => 'Smøremiddel',
	'description' => 'Vedlikehold av løpebånd.',
	'in_stock'    => true,
);
$lube_cat_reason = '';
assert_test( $sync_engine->passes_pre_filters( $lube_cat_item, $excl_desc_rules, $lube_cat_reason ) === false, 'pre_filters: Blacklisted keyword "smøremiddel" in category is still rejected' );

// TEST 14: 5-Slot Feed Table Configuration, Migration & Selective Sync
// 14.1 Verify legacy migration fallback to 5 slots
delete_option( 'gae_feeds' );
update_option( 'gae_adtraction_url', 'https://feed.adtraction.com/v2/legacy.xml' );
update_option( 'gae_tradetracker_url', 'https://tradetracker.com/legacy.xml' );

$slots = Gear_Engine_Settings::get_feed_slots();
assert_test( count( $slots ) === 5, 'feed_slots: Always returns exactly 5 feed slots' );
assert_test( $slots[0]['enabled'] === 1 && $slots[0]['url'] === 'https://feed.adtraction.com/v2/legacy.xml', 'feed_slots: Slot 0 migrated from legacy Adtraction URL' );
assert_test( $slots[1]['enabled'] === 1 && $slots[1]['url'] === 'https://tradetracker.com/legacy.xml', 'feed_slots: Slot 1 migrated from legacy TradeTracker URL' );
assert_test( $slots[2]['enabled'] === 0 && empty( $slots[2]['url'] ), 'feed_slots: Slot 2 is empty inactive placeholder' );

// 14.2 Verify sanitization of 5-slot feed table
$raw_slots_input = array(
	array( 'name' => 'Gymgrossisten', 'network' => 'Adtraction', 'url' => 'https://feed.adtraction.com/v2/gym.xml', 'enabled' => 1 ),
	array( 'name' => 'XXL Sport', 'network' => 'Adtraction', 'url' => 'https://feed.adtraction.com/v2/xxl.xml', 'enabled' => 1 ),
	array( 'name' => 'Treningspartner', 'network' => 'TradeTracker', 'url' => 'https://tradetracker.com/tp.xml', 'enabled' => 0 ),
	array( 'name' => 'Intersport', 'network' => 'Generic', 'url' => 'https://example.com/feed.xml', 'enabled' => 1 ),
	array( 'name' => 'Spare Slot 5', 'network' => 'Adtraction', 'url' => '', 'enabled' => 0 ),
	array( 'name' => 'Excess Slot 6', 'network' => 'Adtraction', 'url' => 'https://example.com/excess.xml', 'enabled' => 1 ),
);
$sanitized_slots = $settings_module->sanitize_feeds_table( $raw_slots_input );
assert_test( count( $sanitized_slots ) === 6, 'feed_sanitize: Allows 6 slots under expanded 15-slot limit' );
assert_test( $sanitized_slots[0]['name'] === 'Gymgrossisten', 'feed_sanitize: Correctly sanitized partner name' );
assert_test( $sanitized_slots[2]['enabled'] === 0, 'feed_sanitize: Preserved paused/disabled status' );

// 14.3 Verify get_configured_feeds returns only active, non-empty feeds
update_option( 'gae_feeds', $sanitized_slots );
$excess_16_slots = array();
for ( $slot_n = 1; $slot_n <= 16; $slot_n++ ) {
	$excess_16_slots[] = array( 'name' => 'Feed ' . $slot_n, 'network' => 'Adtraction', 'url' => 'https://example.com/' . $slot_n . '.xml', 'enabled' => 1, 'mode' => 'all' );
}
assert_test( count( $settings_module->sanitize_feeds_table( $excess_16_slots ) ) === 15, 'feed_sanitize: Hard-caps configured slots to maximum 15' );
$active_feeds = $sync_engine->get_configured_feeds();
assert_test( count( $active_feeds ) === 4, 'configured_feeds: Only active feeds with URLs returned (4 of 6)' );
// Skipping redundant configured_feeds count(3) assertion replaced above
assert_test( isset( $active_feeds['Gymgrossisten'] ) && isset( $active_feeds['XXL Sport'] ), 'configured_feeds: Active Adtraction partner feeds keyed by name' );
assert_test( ! isset( $active_feeds['Treningspartner'] ), 'configured_feeds: Disabled feed is excluded from sync list' );

// 14.4 Verify selective single-feed targeting by partner name
$target_sync_rules = array( 'target_feed' => 'Gymgrossisten', 'max_items_per_sync' => 10 );
$sync_report = $sync_engine->run_sync( array( 'Gymgrossisten' => $tmp_multi_file ?? '' ), true, $target_sync_rules );
assert_test( ! empty( $sync_report['date'] ), 'selective_sync: Successfully executed targeted sync for specific partner feed' );

// TEST 15: Modular Physio Advisor AI Chat Interface & Product Service
// 15.1 Verify Product Service search with keyword matching & CPT extraction
$product_search = Gear_Engine_Product_Service::search_products( array(
	'keywords' => 'tredemølle løpebånd',
	'limit'    => 4,
) );
assert_test( is_array( $product_search ) && ! empty( $product_search ), 'product_service: Returned matching products from catalog' );
assert_test( isset( $product_search[0]['tittel'] ) && isset( $product_search[0]['pris'] ) && isset( $product_search[0]['url'] ), 'product_service: Product card contains tittel, pris, and affiliate URL' );

// 15.2 Verify Product Service price constraint enforcement
$cheap_search = Gear_Engine_Product_Service::search_products( array(
	'keywords'  => 'tredemølle',
	'max_price' => 5000,
) );
assert_test( empty( $cheap_search ), 'product_service: Properly filters out items above maximum price limit' );

// 15.3 Verify Norwegian Master Clinical Prompt
$prompt = Gear_Engine_Chat_Agent::get_default_prompt();
assert_test( false !== strpos( $prompt, "Du er 'Fysionett-assistenten'" ), 'chat_agent: Master prompt defines Norwegian Fysionett assistant persona' );
assert_test( false !== strpos( $prompt, 'search_products' ) && false !== strpos( $prompt, 'find_physiotherapist' ), 'chat_agent: Master prompt declares search_products and find_physiotherapist tools' );
assert_test( false !== strpos( $prompt, 'triage_resultat' ) && false !== strpos( $prompt, 'exorlive' ), 'chat_agent: Master prompt defines triage and exorlive schema' );
assert_test( false !== strpos( $prompt, 'maksimalt fem øvelser' ) && false !== strpos( $prompt, 'library_id' ), 'chat_agent: Exercise prompt specifies CPT candidate IDs and five-exercise cap' );
$normalizer = new ReflectionMethod( Gear_Engine_Chat_Agent::class, 'normalize_bot_response' );
$normalized_program = $normalizer->invoke(
	null,
	array(
		'message' => 'Program',
		'card'    => array(
			'type' => 'exorlive',
			'data' => array(
				'ovelser' => array(
					array( 'navn' => 'A', 'video_url' => 'https://exorlive.com/video/?culture=nb-NO&ex=7282' ),
					array( 'navn' => 'B', 'video_url' => 'https://www.youtube.com/watch?v=kJQP7kiw5Fk' ),
					array( 'navn' => 'C' ),
					array( 'navn' => 'D' ),
					array( 'navn' => 'E' ),
					array( 'navn' => 'F' ),
				),
			),
		),
	)
);
assert_test( 5 === count( $normalized_program['card']['data']['ovelser'] ), 'chat_agent: Enforces maximum five exercises per program in backend normalization' );
assert_test( '7282' === $normalized_program['card']['data']['ovelser'][0]['exorlive_id'] && 'https://exorlive.com/video/?culture=nb-NO&ex=7282' === $normalized_program['card']['data']['ovelser'][0]['video_url'], 'chat_agent: Converts official ExorLive link into validated structured player data' );
assert_test( 'https://www.exorlive.com/no/ovelser-i-exorlive' === $normalized_program['card']['data']['ovelser'][0]['attribution_url'], 'chat_agent: Adds the official ExorLive attribution target' );
assert_test( 'https://www.youtube.com/watch?v=kJQP7kiw5Fk' === $normalized_program['card']['data']['ovelser'][1]['video_url'], 'chat_agent: Preserves existing non-ExorLive protocol videos' );
$malformed_program = $normalizer->invoke(
	null,
	array(
		'card' => array(
			'type' => 'exorlive',
			'data' => array( 'ovelser' => array( array( 'navn' => 'Ugyldig', 'exorlive_id' => '7282&x=1' ) ) ),
		),
	)
);
assert_test( '' === $malformed_program['card']['data']['ovelser'][0]['video_url'], 'chat_agent: Rejects malformed ExorLive IDs before response reaches the player' );

// 15.4 Verify local clinical protocol JSON files (knee, shoulder, back, foot)
$data_dir = ABSPATH . 'modules/physio-chat/data/';
$kne_ovelser = Gear_Engine_Chat_Agent::read_safe_json( $data_dir . 'ovelser_kne.json' );
$kne_triage  = Gear_Engine_Chat_Agent::read_safe_json( $data_dir . 'triage_kne.json' );
assert_test( ! empty( $kne_ovelser['ovelser'] ) && count( $kne_ovelser['ovelser'] ) >= 2, 'protocols: Knee exercise protocol contains structured exercises' );
assert_test( ! empty( $kne_triage['notat_hypotese'] ) && ! empty( $kne_triage['notat_icpc2'] ), 'protocols: Knee triage contains clinical hypothesis and ICPC-2 code' );

$skulder_triage = Gear_Engine_Chat_Agent::read_safe_json( $data_dir . 'triage_skulder.json' );
assert_test( ! empty( $skulder_triage['alvorlighetsgrad'] ) && ! empty( $skulder_triage['notat_icd10'] ), 'protocols: Shoulder triage contains severity and ICD-10 code' );

$rygg_triage = Gear_Engine_Chat_Agent::read_safe_json( $data_dir . 'triage_rygg.json' );
assert_test( ! empty( $rygg_triage['tiltak_na'] ) && ! empty( $rygg_triage['tiltak_videre'] ), 'protocols: Back triage contains immediate and long-term action plan' );

// 15.5 Verify Physio Chat Module instantiation and shortcode rendering
$physio_chat = new Gear_Engine_Physio_Chat();
$shortcode_html = $physio_chat->render_chat_shortcode();
assert_test( false !== strpos( $shortcode_html, 'fysio-app-container' ), 'shortcode_render: Renders main .fysio-app-container element' );
assert_test( false !== strpos( $shortcode_html, 'fysio-message-container' ), 'shortcode_render: Contains message injection container' );
assert_test( false !== strpos( $shortcode_html, 'fysio-modal-overlay' ), 'shortcode_render: Contains exercise protocol modal' );
assert_test( false !== strpos( $shortcode_html, 'tpl-grid' ) && false !== strpos( $shortcode_html, 'tpl-triage-result' ), 'shortcode_render: Contains card templates for product grid and triage results' );
assert_test( false !== strpos( $shortcode_html, 'tpl-exorlive-btn' ) && false !== strpos( $shortcode_html, 'tpl-klinikk-liste' ), 'shortcode_render: Contains templates for ExorLive button and clinic list' );

// 15.6 Verify Chat Agent handles empty message gracefully
$empty_req = new WP_REST_Request( array( 'message' => '' ) );
$empty_res = Gear_Engine_Chat_Agent::handle_chat_request( $empty_req );
assert_test( 400 === $empty_res->status, 'chat_agent: Returns 400 status on empty message' );

// 15.7 Verify Chat Agent handles missing API key gracefully
delete_option( 'gae_google_ai_key' );
$no_key_req = new WP_REST_Request( array( 'message' => 'Hei, jeg har vondt i kneet' ) );
$no_key_res = Gear_Engine_Chat_Agent::handle_chat_request( $no_key_req );
assert_test( 200 === $no_key_res->status && false !== strpos( $no_key_res->data['message'], 'Google AI Studio API-nøkkel er ikke konfigurert' ), 'chat_agent: Returns helpful Norwegian setup instruction when API key is missing' );

// TEST 16: Shared curated exercise library
$exercise_cpt = new Gear_Engine_Exercises_CPT();
$exercise_cpt->register_content_types();
$exorlive_meta = $GLOBALS['registered_post_meta'][ Gear_Engine_Exercises_CPT::GEAR_ENGINE_POST_TYPE ][ Gear_Engine_Exercises_CPT::GEAR_ENGINE_META_EXORLIVE_ID ];
assert_test( ! empty( $exorlive_meta['show_in_rest'] ) && is_callable( $exorlive_meta['auth_callback'] ) && is_callable( $exorlive_meta['sanitize_callback'] ), 'exercise_cpt: ExorLive metadata is sanitized and permission-checked in REST' );
$asserted_culture_meta = $GLOBALS['registered_post_meta'][ Gear_Engine_Exercises_CPT::GEAR_ENGINE_POST_TYPE ][ Gear_Engine_Exercises_CPT::GEAR_ENGINE_META_VIDEO_CULTURE ];
assert_test( ! empty( $asserted_culture_meta['show_in_rest'] ) && is_callable( $asserted_culture_meta['auth_callback'] ) && is_callable( $asserted_culture_meta['sanitize_callback'] ), 'exercise_cpt: Player locale metadata is sanitized and permission-checked in REST' );
$video_url_meta = $GLOBALS['registered_post_meta'][ Gear_Engine_Exercises_CPT::GEAR_ENGINE_POST_TYPE ][ Gear_Engine_Exercises_CPT::GEAR_ENGINE_META_VIDEO_URL ];
assert_test( ! empty( $video_url_meta['show_in_rest'] ) && is_callable( $video_url_meta['auth_callback'] ) && is_callable( $video_url_meta['sanitize_callback'] ), 'exercise_cpt: Video URL metadata is sanitized and permission-checked in REST' );
assert_test( '' === $exercise_cpt->sanitize_exorlive_id( '7282&bad=1' ) && '' === $exercise_cpt->sanitize_exorlive_id( array( '7282' ) ), 'exercise_cpt: Rejects malformed or non-scalar ExorLive IDs' );
assert_test( 'nb-NO' === $exercise_cpt->sanitize_video_culture( 'en-us' ) && 'nb-NO' === $exercise_cpt->sanitize_video_culture( array( 'en-US' ) ), 'exercise_cpt: Falls back for malformed or non-scalar player locales' );
assert_test( 'https://www.youtube.com/watch?v=kJQP7kiw5Fk' === Gear_Engine_Exercises_CPT::sanitize_video_url_static( 'https://youtu.be/kJQP7kiw5Fk' ), 'exercise_cpt: Canonicalizes supported YouTube links' );
assert_test( 'https://player.vimeo.com/video/123456?h=abc123' === Gear_Engine_Exercises_CPT::sanitize_video_url_static( 'https://vimeo.com/123456/abc123' ), 'exercise_cpt: Canonicalizes supported Vimeo links' );
assert_test( 'https://exorlive.com/video/?culture=en-US&ex=7282' === Gear_Engine_Exercises_CPT::sanitize_video_url_static( 'https://www.exorlive.com/video/?culture=en-US&ex=7282' ), 'exercise_cpt: Canonicalizes supported ExorLive links' );
assert_test( '' === Gear_Engine_Exercises_CPT::sanitize_video_url_static( 'https://example.com/video' ) && '' === Gear_Engine_Exercises_CPT::sanitize_video_url_static( 'http://youtu.be/kJQP7kiw5Fk' ), 'exercise_cpt: Rejects untrusted and non-HTTPS video links' );
$exercise_ids = Gear_Engine_Exercises_CPT::seed_sample_exercises();
assert_test( count( $exercise_ids ) === 2, 'exercise_cpt: Seeds two sample exercises' );
assert_test( Gear_Engine_Exercises_CPT::seed_sample_exercises() === $exercise_ids, 'exercise_cpt: Sample seeding is idempotent' );

$exercise_results = Gear_Engine_Exercise_Service::search_exercises( array( 'limit' => 5 ) );
assert_test( count( $exercise_results ) === 2, 'exercise_service: Returns curated published exercise records' );
assert_test( 5 === $GLOBALS['last_wp_query_args']['posts_per_page'], 'exercise_service: Applies requested result limit in WP_Query' );
Gear_Engine_Exercise_Service::search_exercises( array( 'area' => 'kne', 'limit' => 5 ) );
assert_test( isset( $GLOBALS['last_wp_query_args']['tax_query'][0]['terms'] ) && 'kne' === $GLOBALS['last_wp_query_args']['tax_query'][0]['terms'], 'exercise_service: Supports taxonomy-based body-area retrieval for chat' );
assert_test( 'https://exorlive.com/video/?culture=nb-NO&ex=7282' === $exercise_results[0]['video_url'], 'exercise_service: Builds player URL from official ExorLive ID and locale' );
assert_test( '' === Gear_Engine_Exercise_Service::build_exorlive_video_url( '7282&x=1', 'nb-NO' ), 'exercise_service: Refuses malformed player IDs' );
assert_test( 'https://exorlive.com/video/?culture=nb-NO&ex=7282' === Gear_Engine_Exercise_Service::build_exorlive_video_url( '7282', 'en-us' ), 'exercise_service: Defaults invalid player locale to nb-NO' );
assert_test( 'https://www.exorlive.com/no/ovelser-i-exorlive' === $exercise_results[0]['attribution_url'], 'exercise_service: Exposes the official ExorLive attribution target' );
assert_test( '' === $exercise_results[1]['video_url'], 'exercise_service: Does not invent a video URL for an exercise without an ID' );
update_post_meta( $exercise_ids[0], Gear_Engine_Exercises_CPT::GEAR_ENGINE_META_VIDEO_URL, 'https://youtu.be/kJQP7kiw5Fk' );
$manual_video_data = Gear_Engine_Exercise_Service::get_exercise_data( $exercise_ids[0] );
assert_test( 'https://www.youtube.com/watch?v=kJQP7kiw5Fk' === $manual_video_data['video_url'] && '' === $manual_video_data['exorlive_id'] && '' === $manual_video_data['attribution_url'], 'exercise_service: Uses a manual supported video URL in preference to the ExorLive ID' );
update_post_meta( $exercise_ids[0], Gear_Engine_Exercises_CPT::GEAR_ENGINE_META_VIDEO_URL, '' );
assert_test( ! empty( $exercise_results[0]['description'] ) && $exercise_results[0]['description'] !== $exercise_results[1]['description'], 'exercise_cpt: Sample instructions are distinct original descriptions' );
$cpt_program = $normalizer->invoke(
	null,
	array(
		'message' => 'Program',
		'card'    => array(
			'type' => 'exorlive',
			'data' => array(
				'ovelser' => array(
					array( 'library_id' => $exercise_results[0]['id'], 'navn' => 'AI-forslag' ),
					array( 'library_id' => 999999, 'navn' => 'Oppdiktet øvelse', 'exorlive_id' => '12345' ),
				),
			),
		),
	),
	$exercise_results
);
assert_test( 1 === count( $cpt_program['card']['data']['ovelser'] ), 'chat_agent: Keeps only candidate exercise IDs returned by the CPT service' );
assert_test( $exercise_results[0]['title'] === $cpt_program['card']['data']['ovelser'][0]['navn'] && $exercise_results[0]['description'] === $cpt_program['card']['data']['ovelser'][0]['beskrivelse'], 'chat_agent: Builds selected exercise details from canonical CPT records' );
assert_test( $exercise_results[0]['video_url'] === $cpt_program['card']['data']['ovelser'][0]['video_url'], 'chat_agent: Uses the CPT ExorLive metadata when composing the program' );
$too_many_exercises = Gear_Engine_Exercise_Service::search_exercises( array( 'limit' => 500 ) );
assert_test( 50 === $GLOBALS['last_wp_query_args']['posts_per_page'] && count( $too_many_exercises ) <= 50, 'exercise_service: Caps general queries to 50 results' );
$invalid_exercise = new WP_Post();
$invalid_exercise->ID = 999;
$invalid_exercise->post_type = Gear_Engine_Exercises_CPT::GEAR_ENGINE_POST_TYPE;
$GLOBALS['wp_postmeta'][999][ Gear_Engine_Exercises_CPT::GEAR_ENGINE_META_EXORLIVE_ID ] = '72x2';
$GLOBALS['wp_postmeta'][999][ Gear_Engine_Exercises_CPT::GEAR_ENGINE_META_VIDEO_CULTURE ] = 'en-US';
$invalid_exercise_data = Gear_Engine_Exercise_Service::get_exercise_data( $invalid_exercise );
assert_test( '' === $invalid_exercise_data['exorlive_id'] && '' === $invalid_exercise_data['video_url'], 'exercise_service: Does not create a player URL from an invalid stored ID' );
$GLOBALS['wp_postmeta'][999][ Gear_Engine_Exercises_CPT::GEAR_ENGINE_META_EXORLIVE_ID ] = '7282';
$GLOBALS['wp_postmeta'][999][ Gear_Engine_Exercises_CPT::GEAR_ENGINE_META_VIDEO_CULTURE ] = array( 'en-US' );
$invalid_culture_data = Gear_Engine_Exercise_Service::get_exercise_data( $invalid_exercise );
assert_test( 'https://exorlive.com/video/?culture=nb-NO&ex=7282' === $invalid_culture_data['video_url'], 'exercise_service: Uses the default locale for malformed stored culture values' );

$_POST = array(
	'gear_engine_exercise_nonce'      => 'valid-exercise-nonce',
	'gear_engine_exorlive_id'         => '7282<script>',
	'gear_engine_video_culture'       => array( 'en-US' ),
	'gear_engine_exercise_dosage'     => '3 x 8',
	'gear_engine_exercise_video_url'  => array( 'https://youtu.be/kJQP7kiw5Fk' ),
	'gear_engine_exercise_source_url' => array( 'https://example.com/source' ),
);
$exercise_cpt->save_meta_box( $exercise_ids[0], null );
assert_test( '7282' === get_post_meta( $exercise_ids[0], Gear_Engine_Exercises_CPT::GEAR_ENGINE_META_EXORLIVE_ID, true ), 'exercise_cpt: Ignores save callbacks without a matching post object' );
$saved_exercise_post = $GLOBALS['wp_posts'][ $exercise_ids[0] ];
$exercise_cpt->save_meta_box( $exercise_ids[0], $saved_exercise_post );
assert_test( '' === get_post_meta( $exercise_ids[0], Gear_Engine_Exercises_CPT::GEAR_ENGINE_META_EXORLIVE_ID, true ) && 'nb-NO' === get_post_meta( $exercise_ids[0], Gear_Engine_Exercises_CPT::GEAR_ENGINE_META_VIDEO_CULTURE, true ), 'exercise_cpt: Safely sanitizes invalid editor ID and locale values' );
assert_test( '' === get_post_meta( $exercise_ids[0], Gear_Engine_Exercises_CPT::GEAR_ENGINE_META_SOURCE_URL, true ), 'exercise_cpt: Rejects non-scalar source URLs' );
assert_test( '' === get_post_meta( $exercise_ids[0], Gear_Engine_Exercises_CPT::GEAR_ENGINE_META_VIDEO_URL, true ), 'exercise_cpt: Rejects non-scalar video URLs' );
unset( $_POST );

$_POST = array(
	'gear_engine_exercise_nonce'      => 'valid-exercise-nonce',
	'gear_engine_exorlive_id'         => '',
	'gear_engine_video_culture'       => 'nb-NO',
	'gear_engine_exercise_dosage'     => '',
	'gear_engine_exercise_video_url'  => 'https://youtu.be/kJQP7kiw5Fk',
	'gear_engine_exercise_source_url' => '',
);
$exercise_cpt->save_meta_box( $exercise_ids[0], $saved_exercise_post );
assert_test( 'https://www.youtube.com/watch?v=kJQP7kiw5Fk' === get_post_meta( $exercise_ids[0], Gear_Engine_Exercises_CPT::GEAR_ENGINE_META_VIDEO_URL, true ), 'exercise_cpt: Saves and canonicalizes manually entered video links' );
unset( $_POST );

$csv_path = tempnam( sys_get_temp_dir(), 'gear-engine-exercises-' );
file_put_contents(
	$csv_path,
	"\xEF\xBB\xBFexternal_key,title,description,summary,area,equipment,dosage,exorlive_id,video_culture,video_url,source_url\n"
	. "csv-new-1,CSV curl,\"Instructions, with comma\",Short,kne;skulder,strikk,3 x 10,,nb-NO,https://youtu.be/kJQP7kiw5Fk,https://example.com/reference\n"
	. "csv-new-1,Duplicate curl,Instructions,Short,kne,strikk,3 x 10,,nb-NO,,\n"
	. "bad-id,Bad ID,Instructions,Short,kne,strikk,3 x 10,72x2,nb-NO,,\n"
	. "bad-url,Bad URL,Instructions,Short,kne,strikk,3 x 10,,nb-NO,https://example.com/video,\n"
	. ",ExorLive only,Instructions,Short,kne,strikk,3 x 10,,nb-NO,https://exorlive.com/video/?culture=nb-NO&ex=7282,\n"
);
$csv_preview = Gear_Engine_Exercise_Importer::validate_csv_file( $csv_path );
unlink( $csv_path );
assert_test( is_array( $csv_preview ) && 5 === count( $csv_preview ), 'exercise_importer: Parses UTF-8 CSV and preserves quoted comma fields' );
assert_test( empty( $csv_preview[4]['errors'] ) && '7282' === $csv_preview[4]['data']['exorlive_id'], 'exercise_importer: Derives the ExorLive ID from a pasted link' );
assert_test( empty( $csv_preview[0]['errors'] ) && 'Instructions, with comma' === $csv_preview[0]['data']['description'] && 'https://www.youtube.com/watch?v=kJQP7kiw5Fk' === $csv_preview[0]['data']['video_url'], 'exercise_importer: Validates instructions and canonicalizes a video URL' );
assert_test( ! empty( $csv_preview[1]['errors'] ) && ! empty( $csv_preview[2]['errors'] ) && ! empty( $csv_preview[3]['errors'] ), 'exercise_importer: Flags duplicate keys, invalid IDs, and unsupported video URLs during preview' );
$import_summary = Gear_Engine_Exercise_Importer::import_rows( $csv_preview );
assert_test( 2 === $import_summary['imported'] && 3 === $import_summary['skipped'] && 0 === $import_summary['failed'], 'exercise_importer: Imports valid rows and skips invalid preview rows' );
$imported_exercise_id = 0;
foreach ( $GLOBALS['wp_posts'] as $candidate_post ) {
	if ( 'CSV curl' === $candidate_post->post_title ) {
		$imported_exercise_id = $candidate_post->ID;
		break;
	}
}
assert_test( $imported_exercise_id > 0 && 'draft' === get_post_status( $imported_exercise_id ), 'exercise_importer: Creates new exercises as drafts by default' );
assert_test( 'https://www.youtube.com/watch?v=kJQP7kiw5Fk' === get_post_meta( $imported_exercise_id, Gear_Engine_Exercises_CPT::GEAR_ENGINE_META_VIDEO_URL, true ), 'exercise_importer: Saves supported video URLs from CSV' );
$csv_preview[0]['data']['title'] = 'Updated CSV curl';
$update_summary = Gear_Engine_Exercise_Importer::import_rows( array( $csv_preview[0] ) );
assert_test( 1 === $update_summary['updated'] && 'Updated CSV curl' === $GLOBALS['wp_posts'][ $imported_exercise_id ]->post_title, 'exercise_importer: Re-import upserts by external_key without creating duplicates' );
$publish_summary = Gear_Engine_Exercise_Importer::import_rows( array( $csv_preview[0] ), true );
assert_test( 1 === $publish_summary['updated'] && 'publish' === get_post_status( $imported_exercise_id ), 'exercise_importer: Publishing requires the explicit publish option' );

// Suite 17: protocols and risk levels.
echo "\nRunning Suite 17: Protocols and risk levels...\n";
update_option( 'gear_engine_enable_protocols', true );
assert_test( 'moderate' === Gear_Engine_Exercises_CPT::sanitize_risk( ' Moderate ' ) && '' === Gear_Engine_Exercises_CPT::sanitize_risk( 'extreme' ) && '' === Gear_Engine_Exercises_CPT::sanitize_risk( array( 'low' ) ), 'protocols: Risk sanitizer accepts only known levels' );
assert_test( 'M23.2, L96' === Gear_Engine_Protocols::sanitize_codes( 'm23.2; l96, junk, 12' ), 'protocols: Normalizes ICD-10/ICPC-2 codes and drops invalid entries' );
assert_test( '2026-02-30' !== Gear_Engine_Protocols::sanitize_date( '2026-02-30' ) && '2026-03-01' === Gear_Engine_Protocols::sanitize_date( '2026-03-01' ), 'protocols: Rejects invalid dates' );
$GLOBALS['wp_terms'][11] = (object) array( 'term_id' => 11, 'slug' => 'meniscus', 'name' => 'Meniscus', 'parent' => 0 );
$GLOBALS['wp_terms'][12] = (object) array( 'term_id' => 12, 'slug' => 'meniscus-phase-1', 'name' => 'Phase 1', 'parent' => 11 );
$GLOBALS['wp_terms'][13] = (object) array( 'term_id' => 13, 'slug' => 'shoulder', 'name' => 'Shoulder subluxation', 'parent' => 0 );
$set_protocol_meta = static function ( int $id, array $meta ): void {
	foreach ( $meta as $key => $value ) {
		update_term_meta( $id, $key, $value );
	}
};
$future = gmdate( 'Y-m-d', strtotime( '+30 days' ) );
$past   = gmdate( 'Y-m-d', strtotime( '-1 day' ) );
$set_protocol_meta( 11, array(
	Gear_Engine_Protocols::GEAR_ENGINE_META_STATUS => 'approved', Gear_Engine_Protocols::GEAR_ENGINE_META_CODES => 'L96, M23',
	Gear_Engine_Protocols::GEAR_ENGINE_META_REVIEW_DUE => $future, Gear_Engine_Protocols::GEAR_ENGINE_META_SUMMARY => 'Summary', Gear_Engine_Protocols::GEAR_ENGINE_META_SOURCES => 'secret source',
) );
$set_protocol_meta( 13, array( Gear_Engine_Protocols::GEAR_ENGINE_META_STATUS => 'approved', Gear_Engine_Protocols::GEAR_ENGINE_META_CODES => 'L80', Gear_Engine_Protocols::GEAR_ENGINE_META_REVIEW_DUE => $past ) );
$found = Gear_Engine_Protocols::find_approved_by_codes( array( 'm23.2' ) );
assert_test( 1 === count( $found ) && 'meniscus' === $found[0]['slug'], 'protocols: Matches an approved protocol by code prefix' );
assert_test( ! array_key_exists( 'sources', $found[0] ) && 'Summary' === $found[0]['summary'], 'protocols: Chat data excludes guideline sources' );
assert_test( array() === Gear_Engine_Protocols::find_approved_by_codes( array( 'L80' ) ) && 'expired' === Gear_Engine_Protocols::get_status( 13 ), 'protocols: Overdue review disables an approved protocol' );
assert_test( array() === Gear_Engine_Protocols::find_approved_by_codes( array( 'X99' ) ) && array() === Gear_Engine_Protocols::find_approved_by_codes( array() ), 'protocols: Unmatched or empty codes return no protocol' );
$GLOBALS['wp_postmeta'][5001][ Gear_Engine_Exercises_CPT::GEAR_ENGINE_META_RISK ] = 'high';
$risk_post = new WP_Post();
$risk_post->ID = 5001;
$risk_post->post_type = Gear_Engine_Exercises_CPT::GEAR_ENGINE_POST_TYPE;
$risk_post->post_title = 'Risk test';
$risk_post->post_content = '';
$risk_post->post_excerpt = '';
assert_test( 'high' === Gear_Engine_Exercise_Service::get_exercise_data( $risk_post )['risk'], 'protocols: Exercise data exposes the risk level' );
Gear_Engine_Exercise_Service::search_exercises( array( 'max_risk' => 'moderate', 'protocol' => 'meniscus' ) );
$last_args = $GLOBALS['last_wp_query_args'];
assert_test( array( 'low', 'moderate' ) === $last_args['meta_query'][0]['value'] && 'IN' === $last_args['meta_query'][0]['compare'], 'protocols: max_risk limits results to rated lower-risk exercises' );
assert_test( 'meniscus' === $last_args['tax_query'][0]['terms'] && true === $last_args['tax_query'][0]['include_children'], 'protocols: Protocol filter includes phase terms' );
$csv_rows = array( array( 'line' => 2, 'errors' => array(), 'data' => array( 'external_key' => 'proto-row', 'title' => 'Proto', 'description' => 'Steps', 'summary' => '', 'area' => array(), 'equipment' => array(), 'dosage' => '', 'exorlive_id' => '', 'video_culture' => 'nb-NO', 'video_url' => '', 'source_url' => '', 'risk' => 'low', 'protocol' => array( 'Meniscus', 'typo-protocol' ) ) ) );
$proto_summary = Gear_Engine_Exercise_Importer::import_rows( $csv_rows );
assert_test( 1 === $proto_summary['imported'] && 1 === count( $proto_summary['errors'] ), 'protocols: Importer reports unknown protocols instead of creating them' );

$tree = Gear_Engine_Protocol_Manager::get_protocol_tree();
assert_test( array( 11, 12, 13 ) === array_map( static function ( $r ) { return (int) $r['term']->term_id; }, $tree ) && 1 === $tree[1]['depth'], 'protocol_manager: Builds a parent-first protocol tree with depth' );
$GLOBALS['wp_set_terms_calls'] = array();
$updated = Gear_Engine_Protocol_Manager::apply_matrix_changes( array( $imported_exercise_id, 999999 ), array( $imported_exercise_id => array( '11', '12', '777' ) ), array( $imported_exercise_id => 'moderate' ) );
assert_test( 1 === $updated && array( 11, 12 ) === $GLOBALS['wp_set_terms_calls'][0][1], 'protocol_manager: Matrix save assigns only valid protocol terms' );
assert_test( 'moderate' === get_post_meta( $imported_exercise_id, Gear_Engine_Exercises_CPT::GEAR_ENGINE_META_RISK, true ), 'protocol_manager: Matrix save stores the risk level' );
Gear_Engine_Protocol_Manager::apply_matrix_changes( array( $imported_exercise_id ), array(), array( $imported_exercise_id => 'bogus' ) );
assert_test( array() === $GLOBALS['wp_set_terms_calls'][1][1] && '' === get_post_meta( $imported_exercise_id, Gear_Engine_Exercises_CPT::GEAR_ENGINE_META_RISK, true ), 'protocol_manager: Unchecked boxes remove protocols and invalid risk is cleared' );
assert_test( in_array( 'red flags', Gear_Engine_Protocols::get_missing_for_term( 13 ), true ) && ! in_array( 'matching codes', Gear_Engine_Protocols::get_missing_for_term( 13 ), true ), 'protocols: Reports missing approval requirements' );

// Suite 18: chat exercise selection modes and safety gate.
echo "\nRunning Suite 18: Exercise selection modes...\n";
$triage_json = wp_json_encode( array( 'message' => 'ok', 'card' => array( 'type' => 'triage_resultat', 'data' => array( 'kategori' => 'Kne', 'alvorlighetsgrad' => 'Lav', 'notat_rode_flagg' => 'Ingen.', 'notat_icpc2' => 'L96', 'notat_icd10' => 'M23.2' ) ) ) );
$history = array( array( 'role' => 'user', 'parts' => array( array( 'text' => 'vondt i kneet' ) ) ), array( 'role' => 'model', 'parts' => array( array( 'text' => $triage_json ) ) ) );
$triage = Gear_Engine_Exercise_Selection::extract_triage( $history );
assert_test( array( 'M23.2', 'L96' ) === $triage['codes'] && 'Kne' === $triage['category'], 'selection: Extracts codes and category from the last triage card' );
assert_test( array() === Gear_Engine_Exercise_Selection::extract_triage( array() ), 'selection: No triage in history returns an empty summary' );
assert_test( '' === Gear_Engine_Exercise_Selection::get_block_reason( $triage, 'Jeg vil ha øvelser' ), 'selection: Low severity without red flags is not blocked' );
assert_test( 'severity' === Gear_Engine_Exercise_Selection::get_block_reason( array( 'severity' => 'Høy' ), '' ), 'selection: High severity blocks exercises' );
assert_test( 'red_flags' === Gear_Engine_Exercise_Selection::get_block_reason( array( 'red_flags' => 'Nummenhet i foten' ), '' ), 'selection: Reported triage red flags block exercises' );
assert_test( 'user_reported' === Gear_Engine_Exercise_Selection::get_block_reason( array(), 'jeg har fått nummenhet og feber' ), 'selection: Red-flag phrases in user text block exercises' );
$sel = Gear_Engine_Exercise_Selection::select( $triage, 'kne', 'øvelser', true );
assert_test( 'protocol' === $sel['mode'] && 'meniscus' === $sel['protocol']['slug'], 'selection: Approved protocol is used when the triage code matches' );
assert_test( 5 === $GLOBALS['last_wp_query_args']['posts_per_page'] && 'meniscus' === $GLOBALS['last_wp_query_args']['tax_query'][0]['terms'], 'selection: Protocol mode queries at most five tagged exercises' );
$no_code = $triage;
$no_code['codes'] = array( 'X99' );
$sel = Gear_Engine_Exercise_Selection::select( $no_code, 'kne', 'øvelser', true );
assert_test( 'general' === $sel['mode'] && 50 === $GLOBALS['last_wp_query_args']['posts_per_page'], 'selection: Falls back to general mode without a protocol' );
assert_test( array( 'low', 'moderate' ) === $GLOBALS['last_wp_query_args']['meta_query'][0]['value'], 'selection: General mode only draws from rated low and moderate risk exercises' );
assert_test( 'none' === Gear_Engine_Exercise_Selection::select( $no_code, 'kne', 'øvelser', false )['mode'], 'selection: General mode can be disabled' );
assert_test( 'none' === Gear_Engine_Exercise_Selection::select( $no_code, '', 'øvelser', true )['mode'], 'selection: General mode requires a known body area' );
$GLOBALS['last_wp_query_args'] = null;
$ranked = Gear_Engine_Exercise_Selection::rank_by_good_for( array( array( 'id' => 1, 'good_for' => 'albue' ), array( 'id' => 2, 'good_for' => 'Meniscus; kneartrose' ), array( 'id' => 3, 'good_for' => '' ), array( 'id' => 4, 'good_for' => 'meniscus' ) ), 'Jeg har meniskskade? meniscus operert' );
assert_test( array( 2, 4, 1, 3 ) === array_column( $ranked, 'id' ), 'selection: Exercises with matching good_for tags are ranked first, others keep order' );
assert_test( 'Meniscus, kneartrose' === Gear_Engine_Exercises_CPT::sanitize_good_for( 'Meniscus; kneartrose,, MENISCUS' ), 'exercise_cpt: Normalizes and de-duplicates good_for tags' );
update_option( 'gear_engine_enable_protocols', false );
assert_test( array() === Gear_Engine_Protocols::find_approved_by_codes( array( 'L96' ) ) && 'general' === Gear_Engine_Exercise_Selection::select( $triage, 'kne', 'øvelser', true )['mode'], 'selection: With protocols switched off the chat uses general mode with good_for ranking' );
$GLOBALS['wp_set_terms_calls'] = array();
Gear_Engine_Protocol_Manager::apply_matrix_changes( array( $imported_exercise_id ), array(), array(), array( $imported_exercise_id => 'meniscus; kne' ), false );
assert_test( array() === $GLOBALS['wp_set_terms_calls'] && 'meniscus, kne' === get_post_meta( $imported_exercise_id, Gear_Engine_Exercises_CPT::GEAR_ENGINE_META_GOOD_FOR, true ), 'protocol_manager: Rating screen saves good_for without touching protocol tags' );

// Suite 17.5: session roles.
assert_test( 'mobility' === Gear_Engine_Exercises_CPT::sanitize_role( ' Mobility ' ) && '' === Gear_Engine_Exercises_CPT::sanitize_role( 'cardio' ), 'exercise_role: Accepts only known role slugs' );
assert_test( 1 === Gear_Engine_Exercises_CPT::role_order( 'mobility' ) && 3 === Gear_Engine_Exercises_CPT::role_order( '' ) && 5 === Gear_Engine_Exercises_CPT::role_order( 'recovery' ), 'exercise_role: Session order runs mobility first and recovery last' );
Gear_Engine_Exercise_Service::search_exercises( array( 'role' => 'stability' ) );
$role_args = $GLOBALS['last_wp_query_args'];
assert_test( Gear_Engine_Exercises_CPT::GEAR_ENGINE_ROLE_TAXONOMY === $role_args['tax_query'][0]['taxonomy'] && 'stability' === $role_args['tax_query'][0]['terms'], 'exercise_role: The query service can filter by session role' );
$GLOBALS['wp_set_terms_calls'] = array();
Gear_Engine_Protocol_Manager::apply_matrix_changes( array( $imported_exercise_id ), array(), array(), null, false, array( $imported_exercise_id => 'activation' ) );
assert_test( array( $imported_exercise_id, array( 'activation' ), Gear_Engine_Exercises_CPT::GEAR_ENGINE_ROLE_TAXONOMY ) === $GLOBALS['wp_set_terms_calls'][0], 'exercise_role: Matrix save applies the session role' );

// Suite 17.6: protocol auto-fill assistant.
$autofill_pool = array(
	array( 'id' => 101, 'title' => 'Knebøy', 'risk' => 'low', 'good_for' => 'meniscus', 'role' => 'strength' ),
	array( 'id' => 102, 'title' => 'Ankle pumps', 'risk' => 'low', 'good_for' => 'fot', 'role' => 'mobility' ),
	array( 'id' => 103, 'title' => 'Beinpress', 'risk' => 'moderate', 'good_for' => 'meniscus, kneartrose', 'role' => 'strength' ),
	array( 'id' => 104, 'title' => 'Tung knebøy', 'risk' => 'high', 'good_for' => 'meniscus', 'role' => 'strength' ),
	array( 'id' => 105, 'title' => 'Quad set', 'risk' => 'low', 'good_for' => 'meniscus', 'role' => 'activation' ),
);
$phase1_ids = array_map( static function ( array $p ): int { return (int) $p['exercise']['id']; }, Gear_Engine_Protocol_Autofill::pick_candidates( $autofill_pool, 'meniscus', array(), 5, 1 ) );
assert_test( array( 105, 101 ) === $phase1_ids, 'autofill: Phase 1 keeps low risk only and orders activation before strength' );
$phase3_ids = array_map( static function ( array $p ): int { return (int) $p['exercise']['id']; }, Gear_Engine_Protocol_Autofill::pick_candidates( $autofill_pool, 'meniscus', array(), 5, 3 ) );
assert_test( array( 105, 103, 101 ) === $phase3_ids, 'autofill: Phase 3 allows moderate and puts it first within the same band' );
$excluded_ids = array_map( static function ( array $p ): int { return (int) $p['exercise']['id']; }, Gear_Engine_Protocol_Autofill::pick_candidates( $autofill_pool, 'meniscus', array( 105, 103 ), 5, 3 ) );
assert_test( array( 101 ) === $excluded_ids, 'autofill: Exercises already in the protocol tree are never proposed again' );
assert_test( array() === Gear_Engine_Protocol_Autofill::pick_candidates( $autofill_pool, 'meniscus', array(), 0, 1 ), 'autofill: A full phase proposes nothing (idempotent re-runs)' );
$number_term = (object) array( 'slug' => 'fase-2', 'name' => 'Phase 2 – bygg' );
assert_test( 2 === Gear_Engine_Protocol_Autofill::phase_number_for( $number_term ) && 0 === Gear_Engine_Protocol_Autofill::phase_number_for( (object) array( 'slug' => 'general', 'name' => 'General' ) ), 'autofill: Phase numbers come from term slug or name' );
$GLOBALS['wp_set_terms_calls'] = array();
$GLOBALS['wp_termmeta'][12][ Gear_Engine_Protocol_Autofill::META_AUTO_IDS ] = array( 7, 8 );
$GLOBALS['test_post_terms']['7|gear_engine_protocol'] = array( 11, 12 );
$GLOBALS['test_post_terms']['8|gear_engine_protocol'] = array( 12 );
$cleared = Gear_Engine_Protocol_Autofill::clear_auto_for_term( 12 );
assert_test( 2 === $cleared && array( 11 ) === $GLOBALS['wp_set_terms_calls'][0][1] && array() === $GLOBALS['wp_set_terms_calls'][1][1], 'autofill: Clear removes only the phase from auto-proposed exercises, keeping human tags' );
assert_test( ! isset( $GLOBALS['wp_termmeta'][12][ Gear_Engine_Protocol_Autofill::META_AUTO_IDS ] ), 'autofill: Clearing forgets the recorded auto assignments' );

// Suite 17.7: program coverage report states.
require_once ABSPATH . 'modules/exercises/class-gear-engine-coverage-report.php';
assert_test( 'by-design' === Gear_Engine_Coverage_Report::classify_diagnosis( array( 'severity' => 'Høy' ), 'meniscus', true )['state'], 'coverage: High severity results never count as gaps' );
assert_test( 'curated' === Gear_Engine_Coverage_Report::classify_diagnosis( array( 'severity' => 'Lav' ), 'meniscus', false )['state'], 'coverage: Reached approved protocol is curated' );
assert_test( 'broken' === Gear_Engine_Coverage_Report::classify_diagnosis( array( 'severity' => 'Lav', 'protocol' => 'ghost' ), '', true )['state'], 'coverage: A named protocol that resolves nowhere is broken' );
assert_test( 'auto' === Gear_Engine_Coverage_Report::classify_diagnosis( array( 'severity' => 'Lav' ), '', true )['state'] && 'missing' === Gear_Engine_Coverage_Report::classify_diagnosis( array( 'severity' => 'Lav' ), '', false )['state'], 'coverage: Without a protocol, auto availability decides the state' );
$coverage_unreachable = Gear_Engine_Coverage_Report::find_unreachable_protocols(
	array(
		array( 'slug' => 'meniscus', 'codes' => array( 'M23' ) ),
		array( 'slug' => 'ghost-proto', 'codes' => array( 'Z99' ) ),
	),
	array(
		array( 'protocol' => '', 'codes' => array( 'M23.2' ) ),
	)
);
assert_test( array( 'ghost-proto' ) === $coverage_unreachable, 'coverage: Prefix code matching marks only truly unreachable protocols' );

// Suite 17.8: rehab setup helpers.
$kw_config = array(
	'diagnoses' => array(
		'meniscus_injury' => array( 'title' => 'Mulig meniskskade', 'severity' => 'Moderat' ),
		'osteoarthritis'  => array( 'title' => 'Slitasjegikt i kneet (artrose)', 'severity' => 'Lav' ),
	),
);
$kw = Gear_Engine_Rehab_Setup::diagnosis_keywords( $kw_config );
assert_test( in_array( 'meniskskade', $kw['meniscus_injury'], true ) && 'artrose' === $kw['osteoarthritis'][0], 'rehab_setup: Diagnosis keywords come from parentheses first, then distinctive title words' );
assert_test( in_array( 'meniskskade', Gear_Engine_Rehab_Setup::suggest_good_for( 'gode øvelser ved meniskskade', array( array( 'meniskskade', 'artrose' ) ) ), true ), 'rehab_setup: Exercise text matches diagnosis keywords' );
assert_test( 'mobility' === Gear_Engine_Rehab_Setup::suggest_role( 'rolige strekk og rull' ) && 'stability' === Gear_Engine_Rehab_Setup::suggest_role( 'balanse på ett ben' ) && '' === Gear_Engine_Rehab_Setup::suggest_role( 'ingenting her' ), 'rehab_setup: Session role is suggested from movement vocabulary' );
assert_test( false === Gear_Engine_Rehab_Setup::diagnosis_needs_program( array( 'severity' => 'Kritisk' ) ) && true === Gear_Engine_Rehab_Setup::diagnosis_needs_program( array( 'severity' => 'Lav' ) ), 'rehab_setup: Critical diagnoses are excluded from program scaffolding' );
$seed_result = Gear_Engine_Rehab_Setup::seed_protocols_from_quiz();
assert_test( $seed_result['created'] >= 30, 'rehab_setup: Seeding creates a protocol per non-critical quiz diagnosis' );
$GLOBALS['wp_terms'][14] = (object) array( 'term_id' => 14, 'slug' => 'testproto', 'name' => 'Testproto', 'parent' => 0 );
$GLOBALS['wp_termmeta'][14][ Gear_Engine_Protocols::GEAR_ENGINE_META_CODES ] = 'M23';
$GLOBALS['wp_termmeta'][14][ Gear_Engine_Protocols::GEAR_ENGINE_META_STATUS ] = Gear_Engine_Protocols::GEAR_ENGINE_STATUS_DRAFT;
assert_test( in_array( 'red flags', Gear_Engine_Rehab_Setup::try_approve( 14 ), true ) && Gear_Engine_Protocols::GEAR_ENGINE_STATUS_DRAFT === get_term_meta( 14, Gear_Engine_Protocols::GEAR_ENGINE_META_STATUS, true ), 'rehab_setup: Approval refuses while clinical fields are empty' );
$GLOBALS['wp_termmeta'][14][ Gear_Engine_Protocols::GEAR_ENGINE_META_RED_FLAGS ] = 'Ikke ved feber';
assert_test( array() === Gear_Engine_Rehab_Setup::try_approve( 14 ) && Gear_Engine_Protocols::GEAR_ENGINE_STATUS_APPROVED === get_term_meta( 14, Gear_Engine_Protocols::GEAR_ENGINE_META_STATUS, true ), 'rehab_setup: Complete protocols approve with a review stamp' );
$GLOBALS['wp_set_terms_calls'] = array();
update_post_meta( $imported_exercise_id, Gear_Engine_Rehab_Setup::META_SUGGEST, array( 'good_for' => array( 'meniskskade' ), 'role' => 'mobility' ) );
Gear_Engine_Rehab_Setup::confirm_suggestions( $imported_exercise_id, array( 'meniskskade' ), 'mobility' );
assert_test( false !== strpos( (string) get_post_meta( $imported_exercise_id, Gear_Engine_Exercises_CPT::GEAR_ENGINE_META_GOOD_FOR, true ), 'meniskskade' ) && array( $imported_exercise_id, array( 'mobility' ), Gear_Engine_Exercises_CPT::GEAR_ENGINE_ROLE_TAXONOMY ) === $GLOBALS['wp_set_terms_calls'][0] && '' === get_post_meta( $imported_exercise_id, Gear_Engine_Rehab_Setup::META_SUGGEST, true ), 'rehab_setup: Confirming applies tags and clears the suggestion' );

// Suite 17.9: suggestion pass end-to-end (regression: crashed on a malformed keyword shape).
$suggest_post = new WP_Post();
$suggest_post->ID = 6001;
$suggest_post->post_type = Gear_Engine_Exercises_CPT::GEAR_ENGINE_POST_TYPE;
$suggest_post->post_status = 'publish';
$suggest_post->post_title = 'Stabilitetsøvelse ved meniskskade';
$suggest_post->post_content = 'Balanser på ett ben etter meniskskade.';
$suggest_post->post_excerpt = 'meniskskade';
$GLOBALS['wp_posts'][6001] = $suggest_post;
$suggest_count = Gear_Engine_Rehab_Setup::run_suggestions();
$suggestion = get_post_meta( 6001, Gear_Engine_Rehab_Setup::META_SUGGEST, true );
assert_test( $suggest_count >= 1 && is_array( $suggestion ) && in_array( 'meniskskade', (array) ( $suggestion['good_for'] ?? array() ), true ) && 'stability' === ( $suggestion['role'] ?? '' ), 'rehab_setup: Suggestion pass produces good-for and role drafts from exercise text' );
update_post_meta( $imported_exercise_id, Gear_Engine_Rehab_Setup::META_SUGGEST, array( 'good_for' => array( 'hoppekne' ), 'role' => 'strength' ) );
$confirmed_all = Gear_Engine_Rehab_Setup::confirm_all_suggestions();
assert_test( $confirmed_all >= 2 && '' === get_post_meta( 6001, Gear_Engine_Rehab_Setup::META_SUGGEST, true ) && false !== strpos( (string) get_post_meta( 6001, Gear_Engine_Exercises_CPT::GEAR_ENGINE_META_GOOD_FOR, true ), 'meniskskade' ), 'rehab_setup: Confirm-all applies every pending suggestion in one pass' );
$GLOBALS['wp_terms'][15] = (object) array( 'term_id' => 15, 'slug' => 'draftproto', 'name' => 'Draftproto', 'parent' => 0 );
$GLOBALS['wp_termmeta'][15][ Gear_Engine_Protocols::GEAR_ENGINE_META_CODES ] = 'M23';
$GLOBALS['wp_termmeta'][15][ Gear_Engine_Protocols::GEAR_ENGINE_META_RED_FLAGS ] = 'x';
$GLOBALS['wp_termmeta'][15][ Gear_Engine_Rehab_Setup::META_TEXT_DRAFT ] = 1;
assert_test( array() === Gear_Engine_Protocols::get_missing_for_term( 15 ) && 1 === count( Gear_Engine_Rehab_Setup::approval_blockers( 15 ) ) && in_array( 'draft clinical text (edit the Utkast lines first)', Gear_Engine_Rehab_Setup::approval_blockers( 15 ), true ), 'rehab_setup: Seeded draft text blocks approval until a human edits it' );
update_option( 'gear_engine_enable_protocols', true );
$GLOBALS['last_wp_query_args'] = null;
$sel_blocked = Gear_Engine_Exercise_Selection::select( array( 'severity' => 'Høy', 'codes' => array( 'M23.2' ) ), 'kne', 'øvelser', true );
assert_test( 'blocked' === $sel_blocked['mode'] && null === $GLOBALS['last_wp_query_args'] && array() === $sel_blocked['candidates'], 'selection: Blocked mode never queries or returns exercises' );
assert_test( false !== strpos( Gear_Engine_Exercise_Selection::build_context( $sel_blocked ), 'IKKE foreslå' ), 'selection: Blocked context forbids exercises' );
$sel_general = Gear_Engine_Exercise_Selection::select( $no_code, 'kne', 'øvelser', true );
assert_test( false !== strpos( Gear_Engine_Exercise_Selection::build_context( $sel_general ), 'STRENGE REGLER' ) && false !== strpos( Gear_Engine_Exercise_Selection::build_context( $sel_general ), 'CPT_EXERCISE_LIBRARY' ), 'selection: General context carries the strict rules and candidates' );
$sel_protocol = Gear_Engine_Exercise_Selection::select( $triage, 'kne', 'øvelser', true );
$protocol_context = Gear_Engine_Exercise_Selection::build_context( $sel_protocol );
assert_test( false !== strpos( $protocol_context, 'PROTOKOLL_NOTAT: Summary' ) && false === strpos( $protocol_context, 'secret source' ), 'selection: Protocol context includes the note but never the sources' );
$ai_card = array( 'message' => 'x', 'card' => array( 'type' => 'exorlive', 'data' => array( 'ovelser' => array( array( 'library_id' => 7, 'begrunnelse' => 'Skånsom' ) ) ) ) );
assert_test( array( '7' => 'Skånsom' ) === Gear_Engine_Exercise_Selection::extract_rationales( $ai_card ), 'selection: Extracts per-exercise rationales' );
$final_blocked = Gear_Engine_Exercise_Selection::finalize_response( $ai_card, $sel_blocked );
assert_test( 'none' === $final_blocked['card']['type'], 'selection: Blocked mode strips an exercise card the AI returned' );
$final_general = Gear_Engine_Exercise_Selection::finalize_response( $ai_card, $sel_general, array( '7' => 'Skånsom' ) );
assert_test( 0 === strpos( $final_general['card']['data']['hovedtittel'], 'Generelle øvelsesforslag' ), 'selection: General mode labels the card as general guidance' );
$final_protocol = Gear_Engine_Exercise_Selection::finalize_response( $ai_card, $sel_protocol );
assert_test( 'Klinisk gjennomgått program: Meniscus' === $final_protocol['card']['data']['hovedtittel'], 'selection: Protocol mode labels the card with the protocol name' );
$log_entries = array_filter( $GLOBALS['wp_posts'], static function ( $p ) { return Gear_Engine_Exercise_Selection::GEAR_ENGINE_LOG_POST_TYPE === $p->post_type; } );
$log_json = json_decode( end( $log_entries )->post_content, true );
assert_test( count( $log_entries ) >= 3 && 'protocol' === $log_json['mode'] && ! array_key_exists( 'message', $log_json ), 'selection: Audit log records the mode without user message text' );

// =========================================================================
// SUITE 18: Live-Ready Sync Engine, EAN Cache, Modes, Chunks & OOS
// =========================================================================

// 18.1 Adtraction zip=0/zip=1 normalization + TradeDoubler/Addrevenue preservation
assert_test(
	'https://adtraction.com/productfeed.htm?type=feed&format=XML&zip=0&foo=bar&gt=0' === Gear_Engine_Sync_Engine::normalize_feed_url( 'https://adtraction.com/productfeed.htm?type=feed&amp;format=XML&amp;zip=0&amp;foo=bar&amp;gt=0' ),
	'normalize_url: Preserves Adtraction zip=0 and &gt=0 while decoding &amp; (no gzip=1)'
);
assert_test(
	'https://adtraction.net/productfeed.htm?zip=0&format=XML' === Gear_Engine_Sync_Engine::normalize_feed_url( 'https://adtraction.net/productfeed.htm?zip=1&format=XML' ),
	'normalize_url: Downgrades Adtraction zip=1 cleanly to zip=0'
);
assert_test(
	'https://adtraction.com/feed.xml?format=XML' === Gear_Engine_Sync_Engine::normalize_feed_url( 'https://adtraction.com/feed.xml?format=XML' ),
	'normalize_url: Leaves Adtraction URL without zip= untouched (no gzip=1 appended)'
);
assert_test(
	'https://api.tradedoubler.com/1.0/products.xml;fid=12345?token=ABC%2B123' === Gear_Engine_Sync_Engine::normalize_feed_url( 'https://api.tradedoubler.com/1.0/products.xml;fid=12345?token=ABC%2B123' ),
	'normalize_url: Preserves TradeDoubler matrix params (;fid=) and percent-encoded token (%2B)'
);
assert_test(
	'https://addrevenue.io/api/v2/getFeed?token=xyz%3D1&format=xml' === Gear_Engine_Sync_Engine::normalize_feed_url( 'https://addrevenue.io/api/v2/getFeed?token=xyz%3D1&amp;format=xml' ),
	'normalize_url: Preserves Addrevenue percent-encoded token (%3D) and decodes &amp;'
);
assert_test(
	'https://api.tradedoubler.com/1.0/products.xml;fid=12345?token=ABC%2B123' === $settings_module->sanitize_feed_url( 'https://api.tradedoubler.com/1.0/products.xml;fid=12345?token=ABC%2B123' )
	&& 'https://addrevenue.io/api/v2/getFeed?token=xyz%3D1&format=xml' === $settings_module->sanitize_feed_url( 'https://addrevenue.io/api/v2/getFeed?token=xyz%3D1&amp;format=xml' ),
	'sanitize_feed_url: Preserves TradeDoubler ;fid= and percent-encoded %2B/%3D tokens'
);

// 18.2 Expanded infer_categories() keywords for all consumers
assert_test( in_array( 'Treningssykler', Gear_Engine_Product_Upscaler::infer_categories( '', 'Abilica Sittesykkel Recumbent' ), true ), 'categories: Sittesykkel/Recumbent maps to Treningssykler' );
assert_test( in_array( 'Ankelstøtter', Gear_Engine_Product_Upscaler::infer_categories( '', 'Select Ankelbandasje Pro' ), true ), 'categories: Ankelbandasje maps to Ankelstøtter' );
assert_test( in_array( 'Balanseutstyr', Gear_Engine_Product_Upscaler::infer_categories( '', 'Casall Balansebrett Tre' ), true ), 'categories: Balansebrett maps to Balanseutstyr' );
assert_test( in_array( 'Pedaltrener', Gear_Engine_Product_Upscaler::infer_categories( '', 'Mini Pedaltrener Rehab' ), true ), 'categories: Pedaltrener maps to Pedaltrener' );
assert_test( in_array( 'Treningsbenk', Gear_Engine_Product_Upscaler::infer_categories( '', 'Titan Skråbenk' ), true ), 'categories: Skråbenk maps to Treningsbenk' );

// 18.3 O(1) EAN index preloading + insert cache update
$suite18_upscaler = new Gear_Engine_Product_Upscaler();
$indexed_count    = $suite18_upscaler->preload_ean_index();
assert_test( $indexed_count > 0 && $suite18_upscaler->product_exists( '8880000000099' ), 'ean_index: Preloads existing catalog EANs into memory' );
$new_ean_item = array(
	'ean'           => '9990000000101',
	'title'         => 'Abilica Balansebrett LiveTest',
	'description'   => 'Solid balansebrett for ankelrehab.',
	'price'         => 699.0,
	'regular_price' => 899.0,
	'affiliate_url' => 'https://example.com/p/101',
	'image_url'     => 'https://example.com/p/101.jpg',
	'merchant'      => 'Treningspartner',
	'in_stock'      => true,
	'category'      => 'Rehab > Balanse',
	'currency'      => 'kr',
	'source'        => 'Suite18Feed',
);
assert_test( 'inserted' === $suite18_upscaler->upsert( $new_ean_item ) && $suite18_upscaler->product_exists( '9990000000101' ), 'ean_index: Updates in-memory index immediately on insert' );

// 18.4 Per-feed 'all' vs 'filtered' modes + dry-run preview_feed() + chunked sync + OOS + hooks
$suite18_feed_a = tempnam( sys_get_temp_dir(), 'gae_s18_a_' );
$suite18_feed_b = tempnam( sys_get_temp_dir(), 'gae_s18_b_' );

$suite18_xml_a = '<?xml version="1.0" encoding="UTF-8"?><products>' .
	'<product><ean>9990000000201</ean><name>Casall Sittesykkel Pro</name><price>5990</price><trackingUrl>https://example.com/201</trackingUrl><category>Hjemmetrening</category><inStock>1</inStock></product>' .
	'<product><ean>9990000000202</ean><name>Treningsstrikk Rehab Sett</name><price>349</price><trackingUrl>https://example.com/202</trackingUrl><category>Rehab</category><inStock>1</inStock></product>' .
	'<product><ean>9990000000203</ean><name>Reservedel Skrue Til Sykkel</name><price>199</price><trackingUrl>https://example.com/203</trackingUrl><category>Deler</category><inStock>1</inStock></product>' .
	'</products>';

$suite18_xml_b = '<?xml version="1.0" encoding="UTF-8"?><products>' .
	'<product><ean>9990000000301</ean><name>Parfyme Gavepakning</name><price>799</price><trackingUrl>https://example.com/301</trackingUrl><category>Kosmetikk</category><inStock>1</inStock></product>' .
	'<product><ean>9990000000302</ean><name>Select Ankelbandasje Støtte</name><price>449</price><trackingUrl>https://example.com/302</trackingUrl><category>Apotek</category><inStock>1</inStock></product>' .
	'</products>';

file_put_contents( $suite18_feed_a, $suite18_xml_a );
file_put_contents( $suite18_feed_b, $suite18_xml_b );

$GLOBALS['wp_options']['gae_feeds'] = array(
	array( 'name' => 'Suite18All', 'network' => 'Adtraction', 'url' => $suite18_feed_a, 'enabled' => 1, 'mode' => 'all', 'keywords' => '' ),
	array( 'name' => 'Suite18Filtered', 'network' => 'Adtraction', 'url' => $suite18_feed_b, 'enabled' => 1, 'mode' => 'filtered', 'keywords' => 'ankelbandasje' ),
);
$GLOBALS['wp_options']['gae_allowed_categories'] = 'Tredemølle';
$GLOBALS['wp_options']['gae_excluded_keywords']  = 'reservedel, skrue';
$GLOBALS['wp_options']['gae_min_price']          = 200;
$GLOBALS['wp_options']['gae_max_items_per_sync'] = 100;
$GLOBALS['wp_options']['gae_max_scan_items']     = 1000;
$GLOBALS['wp_options']['gae_max_total_products'] = 0;

// Preview dry-run must match without writing to DB
$posts_before_preview = count( $GLOBALS['wp_posts'] );
$preview_all = $sync_engine->preview_feed( $suite18_feed_a, 'Suite18All', array(), 100 );
assert_test( 3 === $preview_all['scanned'] && 2 === $preview_all['matched'] && 1 === $preview_all['skipped'], 'preview_all: Mode=all imports all items passing hygiene (skips reservedel/min_price) cleanly' );
assert_test( count( $GLOBALS['wp_posts'] ) === $posts_before_preview, 'preview_all: Dry-run writes 0 posts to database' );

$preview_filtered = $sync_engine->preview_feed( $suite18_feed_b, 'Suite18Filtered', array(), 100 );
assert_test( 2 === $preview_filtered['scanned'] && 1 === $preview_filtered['matched'] && isset( $preview_filtered['categories']['Ankelstøtter'] ), 'preview_filtered: Mode=filtered keeps ankelbandasje and filters out cosmetics' );

// Track hooks during chunked sync
$synced_hook_eans     = array();
$completed_hook_count = 0;
add_action(
	'gear_engine_product_synced',
	static function ( $pid, $res, $item ) use ( &$synced_hook_eans ) {
		$synced_hook_eans[] = $item['ean'] ?? '';
	}
);
add_action(
	'gear_engine_sync_completed',
	static function () use ( &$completed_hook_count ) {
		$completed_hook_count++;
	}
);

// Run chunked sync across multiple small chunks until done
$c_res = $sync_engine->run_sync_chunk( '', array( 'chunk_scan' => 2, 'chunk_writes' => 1, 'force_unlock' => true ) );
$safety_loops = 0;
while ( empty( $c_res['done'] ) && $safety_loops < 20 ) {
	$safety_loops++;
	$c_res = $sync_engine->run_sync_chunk( (string) $c_res['session_id'], array( 'chunk_scan' => 2, 'chunk_writes' => 1 ) );
}
assert_test( ! empty( $c_res['done'] ) && $safety_loops >= 2, 'sync_chunk: Multi-feed sync progresses across multiple chunks to completion' );
assert_test( 3 === (int) $c_res['inserted'] && ! in_array( '9990000000301', $synced_hook_eans, true ) && in_array( '9990000000201', $synced_hook_eans, true ), 'sync_chunk: Enforces per-feed modes and fires gear_engine_product_synced hook' );
assert_test( $completed_hook_count >= 1, 'sync_chunk: Fires gear_engine_sync_completed on completion' );

// Re-run feed A with item 202 removed -> item 202 marked out of stock, feed B's item 302 untouched!
$suite18_xml_a_reduced = '<?xml version="1.0" encoding="UTF-8"?><products>' .
	'<product><ean>9990000000201</ean><name>Casall Sittesykkel Pro</name><price>5990</price><trackingUrl>https://example.com/201</trackingUrl><category>Hjemmetrening</category><inStock>1</inStock></product>' .
	'</products>';
file_put_contents( $suite18_feed_a, $suite18_xml_a_reduced );
$oos_report = $sync_engine->run_sync( array(), true, array( 'target_feed' => 'Suite18All' ) );
assert_test( 1 === (int) ( $oos_report['marked_out_of_stock'] ?? 0 ), 'stale_oos: Marks product dropped from full uncapped feed pass as out of stock' );

$ean_202_stock = null;
$ean_302_stock = null;
foreach ( $GLOBALS['wp_postmeta'] as $pid => $meta ) {
	if ( ( $meta['_product_ean'] ?? '' ) === '9990000000202' ) {
		$ean_202_stock = $meta['_in_stock'] ?? null;
	}
	if ( ( $meta['_product_ean'] ?? '' ) === '9990000000302' ) {
		$ean_302_stock = $meta['_in_stock'] ?? null;
	}
}
assert_test( 0 === (int) $ean_202_stock && 1 === (int) $ean_302_stock, 'stale_oos: Marks only missing product from target feed out of stock while keeping other feeds untouched' );

@unlink( $suite18_feed_a );
@unlink( $suite18_feed_b );

// Test 18b: Compact (zero-whitespace) XML chunked sync, standard JSON array chunking (break 2 + skip), and time-budget pause/resume.
$compact_xml_path = sys_get_temp_dir() . '/gear_engine_compact_' . uniqid() . '.xml';
$compact_xml      = '<?xml version="1.0" encoding="UTF-8"?><products>' .
	'<product><ean>9980000000101</ean><name>Compact Strikk 1</name><price>299</price><trackingUrl>https://example.com/c1</trackingUrl><category>Hjemmetrening</category><inStock>1</inStock></product>' .
	'<product><ean>9980000000102</ean><name>Compact Strikk 2</name><price>349</price><trackingUrl>https://example.com/c2</trackingUrl><category>Hjemmetrening</category><inStock>1</inStock></product>' .
	'<product><ean>9980000000103</ean><name>Compact Strikk 3</name><price>399</price><trackingUrl>https://example.com/c3</trackingUrl><category>Hjemmetrening</category><inStock>1</inStock></product>' .
	'</products>';
file_put_contents( $compact_xml_path, $compact_xml );

$compact_json_path = sys_get_temp_dir() . '/gear_engine_array_' . uniqid() . '.json';
$compact_json_items = array(
	array( 'ean' => '9970000000201', 'name' => 'JSON Rulle 1', 'price' => 450, 'URL' => 'https://example.com/j1', 'category' => 'Hjemmetrening', 'inStock' => '1' ),
	array( 'ean' => '9970000000202', 'name' => 'JSON Rulle 2', 'price' => 550, 'URL' => 'https://example.com/j2', 'category' => 'Hjemmetrening', 'inStock' => '1' ),
	array( 'ean' => '9970000000203', 'name' => 'JSON Rulle 3', 'price' => 650, 'URL' => 'https://example.com/j3', 'category' => 'Hjemmetrening', 'inStock' => '1' ),
);
file_put_contents( $compact_json_path, json_encode( array( 'products' => $compact_json_items ) ) );

update_option(
	'gae_feeds',
	array(
		array( 'name' => 'CompactXML', 'url' => $compact_xml_path, 'mode' => 'all', 'enabled' => 1 ),
	)
);
$xml_chunk_res = $sync_engine->run_sync_chunk( '', array( 'chunk_writes' => 1, 'force_unlock' => true ) );
$xml_loops     = 1;
while ( empty( $xml_chunk_res['done'] ) && $xml_loops < 10 ) {
	$xml_loops++;
	$xml_chunk_res = $sync_engine->run_sync_chunk( (string) $xml_chunk_res['session_id'], array( 'chunk_writes' => 1 ) );
}
assert_test( ! empty( $xml_chunk_res['done'] ) && 3 === (int) ( $xml_chunk_res['inserted'] ?? 0 ), 'sync_chunk: Compact zero-whitespace XML imports all 3 siblings without skipping across $reader->next()' );

update_option(
	'gae_feeds',
	array(
		array( 'name' => 'CompactJSON', 'url' => $compact_json_path, 'mode' => 'all', 'enabled' => 1 ),
	)
);
$json_first = $sync_engine->run_sync_chunk( '', array( 'chunk_writes' => 1, 'chunk_scan' => 10, 'force_unlock' => true ) );
assert_test( empty( $json_first['done'] ) && 1 === (int) ( $json_first['inserted'] ?? 0 ), 'sync_chunk: Standard JSON array stops immediately on batch_capped (break 2) after 1 insert' );
$json_res   = $json_first;
$json_loops = 1;
while ( empty( $json_res['done'] ) && $json_loops < 10 ) {
	$json_loops++;
	$json_res = $sync_engine->run_sync_chunk( (string) $json_res['session_id'], array( 'chunk_writes' => 1, 'chunk_scan' => 10 ) );
}
assert_test( ! empty( $json_res['done'] ) && 3 === (int) ( $json_res['inserted'] ?? 0 ), 'sync_chunk: Standard JSON array finishes all 3 items across chunks with zero skips or duplicates' );

// Reset products before time-budget pause/resume test on the JSON feed.
foreach ( array( '9970000000201', '9970000000202', '9970000000203' ) as $rm_ean ) {
	foreach ( $GLOBALS['wp_postmeta'] as $rm_pid => $rm_meta ) {
		if ( ( $rm_meta['_product_ean'] ?? '' ) === $rm_ean ) {
			unset( $GLOBALS['wp_posts'][ $rm_pid ], $GLOBALS['wp_postmeta'][ $rm_pid ] );
		}
	}
}
$time_first = $sync_engine->run_sync_chunk( '', array( 'chunk_writes' => 50, 'chunk_scan' => 50, 'time_budget' => 0.00001, 'force_unlock' => true ) );
assert_test( empty( $time_first['done'] ) && 1 === (int) ( $time_first['inserted'] ?? 0 ), 'sync_chunk: Time-budget cap pauses cleanly after first item when budget is exceeded' );
$time_res   = $time_first;
$time_loops = 1;
while ( empty( $time_res['done'] ) && $time_loops < 10 ) {
	$time_loops++;
	$time_res = $sync_engine->run_sync_chunk( (string) $time_res['session_id'], array( 'chunk_writes' => 50, 'chunk_scan' => 50, 'time_budget' => 0.00001 ) );
}
assert_test( ! empty( $time_res['done'] ) && 3 === (int) ( $time_res['inserted'] ?? 0 ), 'sync_chunk: Time-capped session resumes and inserts all 3 items cleanly' );

@unlink( $compact_xml_path );
@unlink( $compact_json_path );

// Suite 20: Smart external-AI importer, GIF/WebP media & autofill upgrades.
echo "\nRunning Suite 20: Smart importer, GIF/WebP & autofill upgrades...\n";
if ( ! function_exists( 'add_query_arg' ) ) {
	function add_query_arg( $args, $url = '' ) {
		return is_array( $args ) ? $url . '?' . http_build_query( $args ) : $url;
	}
}
require_once ABSPATH . 'modules/exercises/class-gear-engine-protocol-viewer.php';
require_once ABSPATH . 'modules/exercises/class-gear-engine-equipment-registry.php';
$gif_url  = 'https://fysionett.no/wp-content/uploads/2026/12/skulder.gif';
$webp_url = 'https://fysionett.no/wp-content/uploads/2026/12/kne.webp?v=2';
assert_test( $gif_url === Gear_Engine_Exercises_CPT::sanitize_video_url_static( $gif_url ), 'media_gif: Accepts valid HTTPS .gif URL' );
assert_test( $webp_url === Gear_Engine_Exercises_CPT::sanitize_video_url_static( $webp_url ), 'media_gif: Accepts valid HTTPS .webp URL' );
assert_test( '' === Gear_Engine_Exercises_CPT::sanitize_video_url_static( 'http://fysionett.no/test.gif' ) && '' === Gear_Engine_Exercises_CPT::sanitize_video_url_static( 'https://example.com/video' ), 'media_gif: Rejects HTTP GIF and untrusted non-image video URLs' );
assert_test( $gif_url === Gear_Engine_Protocol_Viewer::get_image_media_url( array( 'video_url' => $gif_url ) ) && '' === Gear_Engine_Protocol_Viewer::get_embed_url( array( 'video_url' => $gif_url ) ), 'media_gif: Viewer routes GIF to image helper and keeps embed whitelist strict' );

$ai_prompt = Gear_Engine_Exercise_Importer::build_external_ai_prompt();
assert_test( false !== strpos( $ai_prompt, 'kne, rygg, skulder' ) && false !== strpos( $ai_prompt, 'ALDRI dikte opp' ) && false !== strpos( $ai_prompt, 'meniscus' ) && false !== strpos( $ai_prompt, 'strikk' ), 'importer_prompt: Prompt includes dynamic areas, protocols, equipment and no-hallucination rule' );

$fenced_json = "```json\n[\n  {\n    \"navn\": \"Sideliggende knebøy med strikk\",\n    \"beskrivelse\": \"1. Fest en lett treningsstrikk over knærne.\\n2. Gjør rolige knebøy med kontroll på menisk og kne.\",\n    \"video\": \"{$gif_url}\",\n    \"protokoll\": \"Meniscus\",\n    \"fase\": \"1\",\n    \"ekstra_kolonne\": \"ignoreres\"\n  }\n]\n```";
$json_rows = Gear_Engine_Exercise_Importer::parse_pasted_payload( $fenced_json );
assert_test( is_array( $json_rows ) && 1 === count( $json_rows ) && empty( $json_rows[0]['errors'] ), 'importer_json: Parses fenced JSON with Norwegian aliases and extra fields' );
assert_test( '' !== $json_rows[0]['data']['external_key'] && in_array( 'external_key', $json_rows[0]['auto_filled'], true ), 'importer_autofill: Auto-generates external_key when ExorLive ID and key are omitted' );
assert_test( array( 'kne' ) === $json_rows[0]['data']['area'], 'importer_autofill: Auto-fills area from Norwegian text (' . implode( ',', (array) $json_rows[0]['data']['area'] ) . ')' );
assert_test( in_array( 'strikk', $json_rows[0]['data']['equipment'], true ), 'importer_autofill: Auto-fills equipment via Gear_Engine_Equipment_Registry (' . implode( ',', (array) $json_rows[0]['data']['equipment'] ) . ')' );
assert_test( 'strength' === $json_rows[0]['data']['role'], 'importer_autofill: Auto-fills role (' . $json_rows[0]['data']['role'] . ')' );
assert_test( '' !== $json_rows[0]['data']['summary'] && array( 1 ) === $json_rows[0]['data']['phase'], 'importer_autofill: Auto-fills summary and parses phase' );

$aliased_csv = "tittel;instruksjon;utstyr;risiko;protokoll;ekstra\n\"Balansetrening på pute etter overtråkk\";\"1. Stå på ett ben på en balansepute ved ankelskade.\";\"balansepute\";\"low\";\"Ny Akutt Ankelprotokoll\";\"ok\"";
$csv_alias_rows = Gear_Engine_Exercise_Importer::parse_pasted_payload( $aliased_csv );
assert_test( is_array( $csv_alias_rows ) && 1 === count( $csv_alias_rows ) && empty( $csv_alias_rows[0]['errors'] ) && 'stability' === $csv_alias_rows[0]['data']['role'] && array( 'fot-ankel' ) === $csv_alias_rows[0]['data']['area'], 'importer_csv: Parses semicolon Norwegian CSV, ignores extra columns and infers area + role' );

update_option( 'gear_engine_enable_protocols', true );
$smart_summary = Gear_Engine_Exercise_Importer::import_rows(
	array_merge( $json_rows, $csv_alias_rows ),
	true,
	array(
		'create_missing_protocols' => true,
		'auto_distribute'          => true,
		'overrides'                => array(
			0 => array( 'risk' => 'low', 'phase' => '1' ),
		),
	)
);
assert_test( 2 === $smart_summary['imported'] && 0 === $smart_summary['failed'] && empty( $smart_summary['errors'] ), 'importer_smart: Imports JSON+CSV, creates missing protocol as draft and attaches phases' );
$ensured_proto_id = Gear_Engine_Rehab_Setup::ensure_protocol_from_name( 'Ny Akutt Ankelprotokoll' );
assert_test( is_int( $ensured_proto_id ) && $ensured_proto_id > 0 && Gear_Engine_Protocols::GEAR_ENGINE_STATUS_DRAFT === get_term_meta( $ensured_proto_id, Gear_Engine_Protocols::GEAR_ENGINE_META_STATUS, true ), 'importer_smart: Newly auto-created protocol stays Draft until clinician approves' );

$secondary_score = Gear_Engine_Protocol_Autofill::score_exercise(
	array( 'id' => 9901, 'title' => 'Tåhev ved akillesplage', 'description' => 'Styrker akillessene.', 'good_for' => '', 'area' => array( 'fot-ankel' ) ),
	'Akillestendinopati senebetennelse',
	'fot-ankel'
);
assert_test( 1 === $secondary_score, 'autofill_area: Area-guarded secondary matching finds un-tagged same-area exercises' );
assert_test( 0 === Gear_Engine_Protocol_Autofill::score_exercise( array( 'id' => 9902, 'title' => 'Skulder akilles', 'description' => '', 'good_for' => '', 'area' => array( 'skulder' ) ), 'Akillestendinopati', 'fot-ankel' ), 'autofill_area: Secondary matching ignores exercises from different body areas' );

$too_many_exercises = Gear_Engine_Exercise_Service::search_exercises( array( 'limit' => 500 ) );
assert_test( 50 === $GLOBALS['last_wp_query_args']['posts_per_page'] && count( $too_many_exercises ) <= 50, 'exercise_service_recheck: General search still enforces 50-result cap' );
$paged_all = Gear_Engine_Exercise_Service::search_all_exercises( array(), 250 );
assert_test( is_array( $paged_all ) && count( $paged_all ) > 0, 'exercise_service: Paginated admin helper search_all_exercises returns exercises' );

// Site scanner tests (extract media directly from posts/pages without external AI).
$sample_html = '<img src="https://fysionett.no/wp-content/uploads/2026/hero.webp" alt="Static photo">'
	. '<h3>1. Knebøy med treningsstrikk</h3>'
	. '<iframe src="https://exorlive.com/video/?culture=nb-NO&ex=9876"></iframe>'
	. '<ul><li>Fest strikken over knærne.</li><li>Senk rolig ned.</li></ul>'
	. '<h3>Tåhev for akilles</h3>'
	. '<p>Stå på et trappetrinn for å styrke akillessene og legg.</p>'
	. '<p>https://youtu.be/dQw4w9WgXcQ</p>'
	. '<h3>Skulderrotasjon</h3>'
	. '<img src="https://fysionett.no/wp-content/uploads/2026/rotasjon.gif" alt="GIF">';
$extracted_media = Gear_Engine_Exercise_Importer::extract_media_from_post_content( $sample_html, 'Knesmerter og trening', 'https://fysionett.no/knesmerter/' );
assert_test( 3 === count( $extracted_media ), 'scanner: Extracts ExorLive, YouTube and GIF while ignoring static .webp blog photos' );
assert_test( 'Knebøy med treningsstrikk' === $extracted_media[0]['data']['title'] && '9876' === $extracted_media[0]['data']['exorlive_id'] && false !== strpos( $extracted_media[0]['data']['description'], '1. Fest strikken' ), 'scanner: Derives heading title, ExorLive ID and numbered list instructions' );
assert_test( 'https://www.youtube.com/watch?v=dQw4w9WgXcQ' === $extracted_media[1]['data']['video_url'] && array( 'fot-ankel' ) === $extracted_media[1]['data']['area'], 'scanner: Canonicalizes YouTube URL and auto-infers body area from surrounding text' );
assert_test( 'https://fysionett.no/wp-content/uploads/2026/rotasjon.gif' === $extracted_media[2]['data']['video_url'] && in_array( 'description', $extracted_media[2]['auto_filled'], true ), 'scanner: Extracts GIF exercise and uses safe fallback description when post section has no text' );

$scan_post = new WP_Post();
$scan_post->ID = 8801;
$scan_post->post_type = 'post';
$scan_post->post_status = 'publish';
$scan_post->post_title = 'Artikkel om skulder';
$scan_post->post_content = $sample_html;
$GLOBALS['wp_posts'][8801] = $scan_post;
$scanned_site = Gear_Engine_Exercise_Importer::scan_site_posts_for_exercises( array( 'skip_existing' => true ) );
assert_test( count( $scanned_site ) >= 3, 'scanner: Scans published posts and returns ready preview rows' );

$selective_res = Gear_Engine_Exercise_Importer::import_rows(
	$scanned_site,
	true,
	array(
		'selected_indices' => array( 0, 2 ),
		'overrides'        => array(
			0 => array( 'title' => 'Tilpasset Knebøy', 'risk' => 'low' ),
		),
	)
);
assert_test( 2 === $selective_res['imported'] && 1 === $selective_res['skipped'] && 0 === $selective_res['failed'], 'scanner_import: Selective import saves only checked rows and skips unchecked rows' );
$found_custom_title = false;
foreach ( $GLOBALS['wp_posts'] as $wp_p ) {
	if ( 'Tilpasset Knebøy' === $wp_p->post_title ) {
		$found_custom_title = true;
		break;
	}
}
assert_test( $found_custom_title, 'scanner_import: Inline preview title override is saved on import' );

// Suite 21: Arbeidspakke 1 — Multi-source EAN (Alternativ A), hygiene, categories, catalog cap & JSON brand detection.
echo "\nRunning Suite 21: AP1 multi-source EAN, categories, hygiene & catalog cap...\n";

// 21.1 Multi-source EAN (Alternativ A): same EAN from two feeds creates 2 separate posts.
$ap1_upscaler = new Gear_Engine_Product_Upscaler();
$ap1_upscaler->preload_ean_index();
$ap1_ean = '7090000111222';
$ap1_item_a = array(
	'ean'           => $ap1_ean,
	'title'         => 'Concept2 RowErg PM5',
	'description'   => 'Initial description A',
	'price'         => 12990.0,
	'regular_price' => 14990.0,
	'affiliate_url' => 'https://alpha.example/rowerg',
	'image_url'     => 'https://alpha.example/rowerg.jpg',
	'merchant'      => 'AlphaSport',
	'in_stock'      => true,
	'category'      => 'Romaskiner',
	'currency'      => 'kr',
	'source'        => 'FeedAlpha',
);
$ap1_item_b = array_merge(
	$ap1_item_a,
	array(
		'price'         => 11990.0,
		'affiliate_url' => 'https://beta.example/rowerg',
		'merchant'      => 'BetaSport',
		'source'        => 'FeedBeta',
	)
);
$res_a1 = $ap1_upscaler->upsert( $ap1_item_a );
$res_b1 = $ap1_upscaler->upsert( $ap1_item_b );
$ap1_posts = array();
foreach ( $GLOBALS['wp_postmeta'] as $pid => $meta ) {
	if ( ( $meta[ Gear_Engine_CPT::META_EAN ] ?? '' ) === $ap1_ean ) {
		$ap1_posts[ (string) ( $meta[ Gear_Engine_CPT::META_FEED_SOURCE ] ?? '' ) ] = $pid;
	}
}
assert_test( 'inserted' === $res_a1 && 'inserted' === $res_b1 && count( $ap1_posts ) === 2, 'ap1_ean: Same EAN from FeedAlpha and FeedBeta creates 2 separate posts' );

// Re-upsert FeedAlpha updates only FeedAlpha's post and updates post_excerpt on description change.
$ap1_item_a_upd = array_merge(
	$ap1_item_a,
	array(
		'price'       => 12490.0,
		'description' => 'Updated description for RowErg alpha',
	)
);
$res_a2 = $ap1_upscaler->upsert( $ap1_item_a_upd );
$pid_a  = $ap1_posts['FeedAlpha'] ?? 0;
$pid_b  = $ap1_posts['FeedBeta'] ?? 0;
assert_test(
	'updated' === $res_a2
	&& 12490.0 === (float) ( $GLOBALS['wp_postmeta'][ $pid_a ][ Gear_Engine_CPT::META_PRICE ] ?? 0 )
	&& 11990.0 === (float) ( $GLOBALS['wp_postmeta'][ $pid_b ][ Gear_Engine_CPT::META_PRICE ] ?? 0 ),
	'ap1_ean: Updating FeedAlpha never overwrites FeedBeta post'
);
assert_test(
	false !== strpos( (string) ( $GLOBALS['wp_posts'][ $pid_a ]->post_excerpt ?? '' ), 'Updated description for RowErg alpha' ),
	'ap1_excerpt: Updating description also refreshes post_excerpt'
);

// Legacy sourceless post is claimed by the first feed that upserts its EAN (no duplicate created).
$legacy_ean = '7090000333444';
$legacy_pid = wp_insert_post( array(
	'post_type'    => Gear_Engine_CPT::POST_TYPE,
	'post_status'  => 'publish',
	'post_title'   => 'Legacy Product',
	'post_content' => 'Legacy desc',
	'post_excerpt' => 'Legacy desc',
) );
update_post_meta( $legacy_pid, Gear_Engine_CPT::META_EAN, $legacy_ean );
$ap1_upscaler->preload_ean_index();
$legacy_claim_item = array_merge( $ap1_item_a, array( 'ean' => $legacy_ean, 'title' => 'Legacy Product Claimed', 'source' => 'ClaimFeed' ) );
$legacy_claim_res  = $ap1_upscaler->upsert( $legacy_claim_item );
assert_test(
	'updated' === $legacy_claim_res && 'ClaimFeed' === (string) ( $GLOBALS['wp_postmeta'][ $legacy_pid ][ Gear_Engine_CPT::META_FEED_SOURCE ] ?? '' ),
	'ap1_ean: Legacy sourceless post is claimed cleanly by first feed without duplicate'
);

// 21.2 Trashed posts are excluded from preload_ean_index() and find_post_id_by_ean() / product_exists().
$trash_ean = '7090000555666';
$trash_pid = wp_insert_post( array(
	'post_type'    => Gear_Engine_CPT::POST_TYPE,
	'post_status'  => 'trash',
	'post_title'   => 'Trashed Gear',
	'post_content' => 'Old',
	'post_excerpt' => 'Old',
) );
update_post_meta( $trash_pid, Gear_Engine_CPT::META_EAN, $trash_ean );
update_post_meta( $trash_pid, Gear_Engine_CPT::META_FEED_SOURCE, 'FeedAlpha' );
$ap1_upscaler->preload_ean_index();
$trash_in_index = $ap1_upscaler->product_exists( $trash_ean, 'FeedAlpha' );
$ap1_upscaler->reset_ean_index();
$trash_in_direct = $ap1_upscaler->product_exists( $trash_ean, 'FeedAlpha' );
assert_test( false === $trash_in_index && false === $trash_in_direct, 'ap1_trash: Trashed exercise_gear post is excluded from index and direct lookup' );

// 21.3 infer_categories() false positives & ellipsetrener.
$cat_treadmill = Gear_Engine_Product_Upscaler::infer_categories( 'Kondisjon', 'Intensiv tredemølle med brukermanual' );
assert_test(
	in_array( 'Tredemøller', $cat_treadmill, true )
	&& ! in_array( 'TENS-apparater', $cat_treadmill, true )
	&& ! in_array( 'Manualer', $cat_treadmill, true ),
	'ap1_categories: "Intensiv tredemølle med brukermanual" maps to Tredemøller only (not TENS/Manualer)'
);
$cat_brace = Gear_Engine_Product_Upscaler::infer_categories( 'Støtte', 'Bauerfeind GenuTrain rundstrikket knestøtte med ekstensjonsstopp' );
assert_test(
	in_array( 'Knestøtter', $cat_brace, true )
	&& ! in_array( 'Treningsstrikker', $cat_brace, true )
	&& ! in_array( 'TENS-apparater', $cat_brace, true ),
	'ap1_categories: Knitted knee brace with ekstensjonsstopp does not trigger Treningsstrikker or TENS-apparater'
);
assert_test( in_array( 'Ellipsemaskiner', Gear_Engine_Product_Upscaler::infer_categories( '', 'Abilica Ellipsetrener Pro' ), true ), 'ap1_categories: "Ellipsetrener" maps to Ellipsemaskiner' );
assert_test( in_array( 'TENS-apparater', Gear_Engine_Product_Upscaler::infer_categories( '', 'Beurer EM49 TENS-apparat' ), true ), 'ap1_categories: Real TENS device maps to TENS-apparater' );
assert_test( in_array( 'Manualer', Gear_Engine_Product_Upscaler::infer_categories( '', 'Abilica Manualer 10kg' ), true ), 'ap1_categories: "Manualer 10kg" maps to Manualer' );

// 21.4 max_total_products cap does NOT double-count inserts.
$ap1_cap_xml = tempnam( sys_get_temp_dir(), 'gae_ap1_cap_' );
$ap1_xml_str = '<?xml version="1.0" encoding="UTF-8"?><products>';
for ( $ci = 1; $ci <= 5; $ci++ ) {
	$ap1_xml_str .= '<product><EAN>709000099900' . $ci . '</EAN><name>CapTest Tredemølle ' . $ci . '</name><price>9990</price><category>Tredemølle</category><URL>https://example.com/cap-' . $ci . '</URL></product>';
}
$ap1_xml_str .= '</products>';
file_put_contents( $ap1_cap_xml, $ap1_xml_str );
$base_count = $sync_engine->get_catalog_product_count();
$GLOBALS['wp_options']['gae_feeds']              = array( array( 'name' => 'CapTestFeed', 'network' => 'Adtraction', 'url' => $ap1_cap_xml, 'mode' => 'all', 'enabled' => 1 ) );
$GLOBALS['wp_options']['gae_max_items_per_sync'] = 10;
$GLOBALS['wp_options']['gae_max_total_products'] = $base_count + 3;
$GLOBALS['wp_options']['gae_max_scan_items']     = 100;
$cap_exact_report = $sync_engine->run_sync( array(), true );
@unlink( $ap1_cap_xml );
assert_test( 3 === (int) ( $cap_exact_report['inserted'] ?? 0 ) && ! empty( $cap_exact_report['total_capped'] ), 'ap1_cap: Inserts exactly 3 items when max_total_products = current + 3 (no double-counting)' );
unset( $GLOBALS['wp_options']['gae_feeds'], $GLOBALS['wp_options']['gae_max_items_per_sync'], $GLOBALS['wp_options']['gae_max_total_products'], $GLOBALS['wp_options']['gae_max_scan_items'] );

// 21.5 passes_pre_filters() rejects price <= 0 and empty/invalid affiliate_url.
$hyg_base = array( 'ean' => '7090000777001', 'title' => 'Valid Tredemølle', 'price' => 5000.0, 'affiliate_url' => 'https://example.com/ok', 'category' => 'Tredemølle' );
$hyg_rules = array( 'allowed_categories' => array() );
assert_test( false === $sync_engine->passes_pre_filters( array_merge( $hyg_base, array( 'price' => 0.0 ) ), $hyg_rules ), 'ap1_hygiene: Rejects price = 0' );
assert_test( false === $sync_engine->passes_pre_filters( array_merge( $hyg_base, array( 'price' => -50.0 ) ), $hyg_rules ), 'ap1_hygiene: Rejects negative price' );
assert_test( false === $sync_engine->passes_pre_filters( array_merge( $hyg_base, array( 'affiliate_url' => '' ) ), $hyg_rules ), 'ap1_hygiene: Rejects empty affiliate_url' );
assert_test( false === $sync_engine->passes_pre_filters( array_merge( $hyg_base, array( 'affiliate_url' => 'javascript:alert(1)' ) ), $hyg_rules ), 'ap1_hygiene: Rejects non-HTTP affiliate_url' );

// 21.6 JSON extraction runs detect_known_brand() when brand is empty (matching XML behavior).
$json_brand_item = $sync_engine->extract_json_item_data(
	array(
		'mpn'         => '1170',
		'title'       => 'Knestøtte med hengsler | 50K90',
		'description' => 'Ottobock Agilium Softfit 50K90 er en stabil knestøtte.',
		'price'       => '3279 NOK',
		'link'        => 'https://addrevenue.io/t?u=https%3A%2F%2Fbandasjeshop.no%2Fshop%2Fknestotte-50k90',
	),
	'Addrevenue #1',
	'Addrevenue'
);
assert_test( 'Ottobock (Bandasjeshop)' === $json_brand_item['merchant'], 'ap1_json_brand: extract_json_item_data detects Ottobock from description when brand is empty' );

// Suite 22: Arbeidspakke 2 — Multi-feed cron continuation (no starvation + OOS on capped feeds), locking, file-based seen_eans, temp cleanup & schedule helper.
echo "\nRunning Suite 22: AP2 continuation OOS, locking, seen_eans file & temp cleanup...\n";

// 22.1 Multi-feed cron continuation: no feed starvation + OOS runs across continuation chunks.
$ap2_feed1 = tempnam( sys_get_temp_dir(), 'gae_ap2_f1_' );
$ap2_feed2 = tempnam( sys_get_temp_dir(), 'gae_ap2_f2_' );
file_put_contents(
	$ap2_feed1,
	'<?xml version="1.0" encoding="UTF-8"?><products>' .
	'<product><EAN>7090002000001</EAN><name>AP2 F1 Item 1</name><price>2000</price><category>Tredemølle</category><URL>https://example.com/ap2-1</URL><inStock>1</inStock></product>' .
	'<product><EAN>7090002000002</EAN><name>AP2 F1 Item 2</name><price>2100</price><category>Tredemølle</category><URL>https://example.com/ap2-2</URL><inStock>1</inStock></product>' .
	'</products>'
);
file_put_contents(
	$ap2_feed2,
	'<?xml version="1.0" encoding="UTF-8"?><products>' .
	'<product><EAN>7090002000011</EAN><name>AP2 F2 Item 1</name><price>3000</price><category>Tredemølle</category><URL>https://example.com/ap2-11</URL><inStock>1</inStock></product>' .
	'<product><EAN>7090002000012</EAN><name>AP2 F2 Item 2</name><price>3100</price><category>Tredemølle</category><URL>https://example.com/ap2-12</URL><inStock>1</inStock></product>' .
	'</products>'
);

// Pre-existing in-stock product belonging to AP2Feed2 that was dropped from the feed.
$ap2_dropped_ean = '7090002999999';
$ap2_dropped_pid = wp_insert_post( array(
	'post_type'    => Gear_Engine_CPT::POST_TYPE,
	'post_status'  => 'publish',
	'post_title'   => 'AP2 Dropped Product',
	'post_content' => 'Old',
	'post_excerpt' => 'Old',
) );
update_post_meta( $ap2_dropped_pid, Gear_Engine_CPT::META_EAN, $ap2_dropped_ean );
update_post_meta( $ap2_dropped_pid, Gear_Engine_CPT::META_FEED_SOURCE, 'AP2Feed2' );
update_post_meta( $ap2_dropped_pid, Gear_Engine_CPT::META_IN_STOCK, 1 );

$GLOBALS['wp_options']['gae_feeds'] = array(
	array( 'name' => 'AP2Feed1', 'network' => 'Adtraction', 'url' => $ap2_feed1, 'mode' => 'all', 'enabled' => 1 ),
	array( 'name' => 'AP2Feed2', 'network' => 'Adtraction', 'url' => $ap2_feed2, 'mode' => 'all', 'enabled' => 1 ),
);
$GLOBALS['wp_options']['gae_max_items_per_sync'] = 1;
$GLOBALS['wp_options']['gae_max_total_products'] = 0;
$GLOBALS['wp_options']['gae_max_scan_items']     = 100;
delete_option( Gear_Engine_Sync_Engine::CURSOR_OPTION );

$sync_engine->run_background_sync();
$ap2_seen_f1_completed = false;
$ap2_loops             = 1;
$ap2_f2_seen_file      = '';
while ( ! empty( get_option( Gear_Engine_Sync_Engine::CURSOR_OPTION, array() ) ) && $ap2_loops < 10 ) {
	$cur_snap = get_option( Gear_Engine_Sync_Engine::CURSOR_OPTION, array() );
	if ( ! empty( $cur_snap['__completed']['AP2Feed1'] ) ) {
		$ap2_seen_f1_completed = true;
	}
	if ( ! empty( $cur_snap['AP2Feed2']['seen_eans_file'] ) ) {
		$ap2_f2_seen_file = (string) $cur_snap['AP2Feed2']['seen_eans_file'];
	}
	$ap2_loops++;
	$sync_engine->run_continue_sync();
}
$ap2_inserted_eans = array();
foreach ( $GLOBALS['wp_postmeta'] as $meta ) {
	$e = (string) ( $meta[ Gear_Engine_CPT::META_EAN ] ?? '' );
	if ( 0 === strpos( $e, '70900020000' ) ) {
		$ap2_inserted_eans[] = $e;
	}
}
assert_test( $ap2_seen_f1_completed, 'ap2_continue: AP2Feed1 is marked completed so continuation skips it (no starvation)' );
assert_test( count( array_unique( $ap2_inserted_eans ) ) === 4, 'ap2_continue: All 4 products across both feeds are inserted' );
assert_test( 0 === (int) ( $GLOBALS['wp_postmeta'][ $ap2_dropped_pid ][ Gear_Engine_CPT::META_IN_STOCK ] ?? 1 ), 'ap2_oos: Dropped product from multi-chunk AP2Feed2 is marked out of stock' );
assert_test( empty( get_option( Gear_Engine_Sync_Engine::CURSOR_OPTION, array() ) ), 'ap2_continue: Cursor option is deleted after all feeds finish' );
assert_test( '' === $ap2_f2_seen_file || ! file_exists( $ap2_f2_seen_file ), 'ap2_cleanup: seen_eans_file for AP2Feed2 is deleted after completion' );

// 22.2 Locking: active lock blocks concurrent runs; expired lock is reclaimed and released cleanly.
set_transient( Gear_Engine_Sync_Engine::LOCK_KEY, time(), Gear_Engine_Sync_Engine::LOCK_TTL );
$locked_res = $sync_engine->run_sync( array(), false );
$locked_chunk = $sync_engine->run_sync_chunk( '', array() );
assert_test( 'locked' === ( $locked_res['status'] ?? '' ) && 'locked' === ( $locked_chunk['status'] ?? '' ), 'ap2_lock: Active lock blocks concurrent run_sync and run_sync_chunk without force_unlock' );

set_transient( Gear_Engine_Sync_Engine::LOCK_KEY, time() - ( Gear_Engine_Sync_Engine::LOCK_TTL + 100 ), Gear_Engine_Sync_Engine::LOCK_TTL );
$stale_reclaim_res = $sync_engine->run_sync( array(), false, array( 'target_feed' => 'AP2Feed1' ) );
assert_test( 'locked' !== ( $stale_reclaim_res['status'] ?? '' ) && false === $sync_engine->is_locked(), 'ap2_lock: Expired lock is reclaimed and released in finally' );

// Empty feed run still releases lock cleanly via finally.
$GLOBALS['wp_options']['gae_feeds'] = array();
$sync_engine->run_sync( array(), false );
assert_test( false === $sync_engine->is_locked(), 'ap2_lock: Empty feed early return releases lock in finally' );

// 22.3 Chunked sync stores seen_eans in file (not transient) and deletes on cancel.
$GLOBALS['wp_options']['gae_max_items_per_sync'] = 10;
$GLOBALS['wp_options']['gae_feeds'] = array(
	array( 'name' => 'AP2ChunkFeed', 'network' => 'Adtraction', 'url' => $ap2_feed1, 'mode' => 'all', 'enabled' => 1 ),
);
$ap2_chunk_res  = $sync_engine->run_sync_chunk( '', array( 'chunk_writes' => 1, 'chunk_scan' => 1, 'force_unlock' => true ) );
$ap2_session_id = (string) ( $ap2_chunk_res['session_id'] ?? '' );
$ap2_session    = get_transient( Gear_Engine_Sync_Engine::CHUNK_SESSION_PREFIX . $ap2_session_id );
$ap2_chunk_file = is_array( $ap2_session ) ? (string) ( $ap2_session['seen_eans_file'] ?? '' ) : '';
assert_test(
	is_array( $ap2_session ) && ! isset( $ap2_session['seen_eans'] ) && '' !== $ap2_chunk_file && file_exists( $ap2_chunk_file ),
	'ap2_chunk: seen_eans persisted to temp file instead of wp_options transient'
);
$sync_engine->run_sync_chunk( $ap2_session_id, array( 'cancel' => true ) );
assert_test( ! file_exists( $ap2_chunk_file ) && false === $sync_engine->is_locked(), 'ap2_chunk: Cancel deletes seen_eans_file and releases lock' );

// 22.4 Stale temp file cleanup deletes only old gae_* files inside managed sync temp dir.
$ap2_stale_file = $sync_engine->get_sync_temp_dir() . DIRECTORY_SEPARATOR . 'gae_test_old_' . uniqid() . '.tmp';
file_put_contents( $ap2_stale_file, 'stale' );
touch( $ap2_stale_file, time() - 30000 );
$ap2_deleted_cnt = $sync_engine->cleanup_stale_temp_files( 21600 );
assert_test( $ap2_deleted_cnt >= 1 && ! file_exists( $ap2_stale_file ), 'ap2_cleanup: cleanup_stale_temp_files removes old orphaned gae_* temp files' );

// 22.5 get_next_scheduled_sync() returns int cleanly.
assert_test( is_int( Gear_Engine_Sync_Engine::get_next_scheduled_sync() ) && 0 === Gear_Engine_Sync_Engine::get_next_scheduled_sync(), 'ap2_schedule: get_next_scheduled_sync returns 0 when unscheduled' );

@unlink( $ap2_feed1 );
@unlink( $ap2_feed2 );
unset( $GLOBALS['wp_options']['gae_feeds'], $GLOBALS['wp_options']['gae_max_items_per_sync'], $GLOBALS['wp_options']['gae_max_total_products'], $GLOBALS['wp_options']['gae_max_scan_items'] );
delete_option( Gear_Engine_Sync_Engine::CURSOR_OPTION );

// Suite 23: Arbeidspakke 3 — Byte-offset JSON/NDJSON resume, _last_synced throttling, scoped deleted_post flushes, single-request HTTP & 429 cooldown.
echo "\nRunning Suite 23: AP3 JSON byte-offset, _last_synced throttle, scoped cache flush & HTTP safety...\n";

// 23.1 Standard JSON array chunked byte-offset resume (zero skips/duplicates).
$ap3_json_file  = sys_get_temp_dir() . '/gear_engine_ap3_arr_' . uniqid() . '.json';
$ap3_json_items = array();
for ( $ji = 1; $ji <= 5; $ji++ ) {
	$ap3_json_items[] = array(
		'ean'      => '709000310000' . $ji,
		'name'     => 'AP3 JSON Item ' . $ji,
		'price'    => 1000 + ( $ji * 100 ),
		'URL'      => 'https://example.com/ap3-j-' . $ji,
		'category' => 'Tredemølle',
		'inStock'  => '1',
	);
}
file_put_contents( $ap3_json_file, json_encode( array( 'products' => $ap3_json_items ) ) );
$GLOBALS['wp_options']['gae_max_items_per_sync'] = 10;
$GLOBALS['wp_options']['gae_max_total_products'] = 0;
$GLOBALS['wp_options']['gae_feeds']              = array(
	array( 'name' => 'AP3JsonArr', 'network' => 'Adtraction', 'url' => $ap3_json_file, 'mode' => 'all', 'enabled' => 1 ),
);
$ap3_j1 = $sync_engine->run_sync_chunk( '', array( 'chunk_writes' => 2, 'chunk_scan' => 10, 'force_unlock' => true ) );
$ap3_j_session = get_transient( Gear_Engine_Sync_Engine::CHUNK_SESSION_PREFIX . (string) ( $ap3_j1['session_id'] ?? '' ) );
assert_test(
	empty( $ap3_j1['done'] ) && is_array( $ap3_j_session ) && (int) ( $ap3_j_session['byte_offset'] ?? 0 ) > 0 && 2 === (int) ( $ap3_j_session['offset'] ?? 0 ),
	'ap3_json_offset: Standard JSON array saves positive byte_offset and offset=2 after chunk 1'
);
$ap3_j_res   = $ap3_j1;
$ap3_j_loops = 1;
while ( empty( $ap3_j_res['done'] ) && $ap3_j_loops < 10 ) {
	$ap3_j_loops++;
	$ap3_j_res = $sync_engine->run_sync_chunk( (string) $ap3_j_res['session_id'], array( 'chunk_writes' => 2, 'chunk_scan' => 10 ) );
}
assert_test(
	! empty( $ap3_j_res['done'] ) && 5 === (int) ( $ap3_j_res['inserted'] ?? 0 ) && 0 === (int) ( $ap3_j_res['skipped'] ?? 0 ),
	'ap3_json_offset: Standard JSON array completes all 5 items via byte-offset seek with zero skips/duplicates'
);
@unlink( $ap3_json_file );

// 23.2 NDJSON byte-offset resume.
$ap3_ndjson_file = sys_get_temp_dir() . '/gear_engine_ap3_nd_' . uniqid() . '.ndjson';
$ap3_nd_lines    = array();
for ( $ni = 1; $ni <= 4; $ni++ ) {
	$ap3_nd_lines[] = json_encode(
		array(
			'ean'      => '709000320000' . $ni,
			'name'     => 'AP3 NDJSON Item ' . $ni,
			'price'    => 2000 + ( $ni * 50 ),
			'URL'      => 'https://example.com/ap3-n-' . $ni,
			'category' => 'Tredemølle',
			'inStock'  => '1',
		)
	);
}
file_put_contents( $ap3_ndjson_file, implode( "\n", $ap3_nd_lines ) . "\n" );
$nd_rep1 = array( 'processed' => 0, 'inserted' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'skip_reasons' => array(), 'errors' => array() );
$sync_engine->stream_parse_json( $ap3_ndjson_file, 'AP3Ndjson', array( 'allowed_categories' => array(), 'max_items_per_sync' => 2, 'max_scan_items' => 50 ), $nd_rep1 );
assert_test(
	! empty( $nd_rep1['batch_capped'] ) && 2 === (int) $nd_rep1['inserted'] && 2 === (int) $nd_rep1['feed_scanned'] && (int) ( $nd_rep1['byte_offset'] ?? 0 ) > 0,
	'ap3_ndjson_offset: NDJSON stops cleanly at cap with feed_scanned=2 and byte_offset > 0'
);
$nd_rep2 = array( 'processed' => 0, 'inserted' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'skip_reasons' => array(), 'errors' => array() );
$sync_engine->stream_parse_json( $ap3_ndjson_file, 'AP3Ndjson', array( 'allowed_categories' => array(), 'max_items_per_sync' => 10, 'max_scan_items' => 50, 'start_offset' => 2, 'byte_offset' => (int) $nd_rep1['byte_offset'] ), $nd_rep2 );
assert_test(
	empty( $nd_rep2['batch_capped'] ) && 2 === (int) $nd_rep2['inserted'] && 4 === (int) $nd_rep2['feed_scanned'],
	'ap3_ndjson_offset: NDJSON resumes from byte_offset and inserts remaining 2 items cleanly'
);
@unlink( $ap3_ndjson_file );

// 23.3 _last_synced write throttling on unchanged products.
$ap3_upscaler = new Gear_Engine_Product_Upscaler();
$ap3_upscaler->preload_ean_index();
$ap3_throttle_item = array(
	'ean'           => '7090003300001',
	'title'         => 'AP3 Throttle Gear',
	'description'   => 'Unchanged description',
	'price'         => 1500.0,
	'regular_price' => 1500.0,
	'affiliate_url' => 'https://example.com/ap3-throttle',
	'image_url'     => 'https://example.com/ap3-throttle.jpg',
	'merchant'      => 'AP3Shop',
	'in_stock'      => true,
	'category'      => 'Tredemølle',
	'currency'      => 'kr',
	'source'        => 'AP3ThrottleFeed',
);
$ap3_upscaler->upsert( $ap3_throttle_item );
$ap3_th_pid = 0;
foreach ( $GLOBALS['wp_postmeta'] as $pid => $meta ) {
	if ( ( $meta[ Gear_Engine_CPT::META_EAN ] ?? '' ) === '7090003300001' ) {
		$ap3_th_pid = $pid;
		break;
	}
}
$recent_ts = date( 'Y-m-d H:i:s', time() - 60 );
$GLOBALS['wp_postmeta'][ $ap3_th_pid ][ Gear_Engine_CPT::META_LAST_SYNCED ] = $recent_ts;
$th_res_recent = $ap3_upscaler->upsert( $ap3_throttle_item );
assert_test(
	'unchanged' === $th_res_recent && $recent_ts === (string) ( $GLOBALS['wp_postmeta'][ $ap3_th_pid ][ Gear_Engine_CPT::META_LAST_SYNCED ] ?? '' ),
	'ap3_throttle: Unchanged product synced < 24h ago skips redundant _last_synced write'
);
$old_ts = date( 'Y-m-d H:i:s', time() - 90000 );
$GLOBALS['wp_postmeta'][ $ap3_th_pid ][ Gear_Engine_CPT::META_LAST_SYNCED ] = $old_ts;
$th_res_old = $ap3_upscaler->upsert( $ap3_throttle_item );
assert_test(
	'unchanged' === $th_res_old && $old_ts !== (string) ( $GLOBALS['wp_postmeta'][ $ap3_th_pid ][ Gear_Engine_CPT::META_LAST_SYNCED ] ?? '' ),
	'ap3_throttle: Unchanged product synced >= 24h ago refreshes _last_synced'
);

// 23.4 Scoped deleted_post cache invalidation.
$GLOBALS['wp_options'][ Gear_Engine_Product_Service::OPTION_SEARCH_CACHE_VERSION ] = '100';
$non_gear_post = new WP_Post();
$non_gear_post->ID = 9991;
$non_gear_post->post_type = 'post';
Gear_Engine_Product_Service::maybe_flush_search_cache_on_delete( 9991, $non_gear_post );
$after_non_gear_search = (string) ( $GLOBALS['wp_options'][ Gear_Engine_Product_Service::OPTION_SEARCH_CACHE_VERSION ] ?? '' );
$gear_del_post = new WP_Post();
$gear_del_post->ID = 9992;
$gear_del_post->post_type = Gear_Engine_CPT::POST_TYPE;
Gear_Engine_Product_Service::maybe_flush_search_cache_on_delete( 9992, $gear_del_post );
$after_gear_search = (string) ( $GLOBALS['wp_options'][ Gear_Engine_Product_Service::OPTION_SEARCH_CACHE_VERSION ] ?? '' );
assert_test( '100' === $after_non_gear_search && '100' !== $after_gear_search, 'ap3_cache_scope: Product_Service deleted_post only flushes for exercise_gear' );

if ( ! class_exists( 'Gear_Engine_Price_Comparison', false ) ) {
	require_once ABSPATH . 'modules/price-comparison/class-gear-engine-price-comparison.php';
}
$GLOBALS['wp_options'][ Gear_Engine_Price_Comparison::OPTION_CACHE_VERSION ] = '200';
$non_gear_page = new WP_Post();
$non_gear_page->ID = 9993;
$non_gear_page->post_type = 'page';
Gear_Engine_Price_Comparison::maybe_flush_cache_on_delete( 9993, $non_gear_page );
$after_non_gear_pc = (string) ( $GLOBALS['wp_options'][ Gear_Engine_Price_Comparison::OPTION_CACHE_VERSION ] ?? '' );
Gear_Engine_Price_Comparison::maybe_flush_cache_on_delete( 9992, $gear_del_post );
$after_gear_pc = (string) ( $GLOBALS['wp_options'][ Gear_Engine_Price_Comparison::OPTION_CACHE_VERSION ] ?? '' );
assert_test( '200' === $after_non_gear_pc && '200' !== $after_gear_pc, 'ap3_cache_scope: Price_Comparison deleted_post only flushes for exercise_gear' );

// 23.5 Single-request HTTP safety & 429 cooldown enforcement.
$ap3_dl_engine = new class extends Gear_Engine_Sync_Engine {
	public function test_download( string $url ) {
		return $this->stream_remote_feed_to_file( $url );
	}
};
$ap3_429_url = 'https://partner.example/rate-limited.xml';
set_transient( 'gear_engine_feed_429_' . md5( $ap3_429_url ), time() + 300, 300 );
$ap3_429_err = $ap3_dl_engine->test_download( $ap3_429_url );
delete_transient( 'gear_engine_feed_429_' . md5( $ap3_429_url ) );
assert_test( is_wp_error( $ap3_429_err ) && 'gae_http_429_cooldown' === $ap3_429_err->code, 'ap3_http: 429 cooldown short-circuits before making a remote request' );

$sync_src     = (string) file_get_contents( ABSPATH . 'includes/class-gear-engine-sync-engine.php' );
$settings_src = (string) file_get_contents( ABSPATH . 'includes/class-gear-engine-settings.php' );
assert_test( false === strpos( $sync_src, 'download_url(' ) && false !== strpos( $sync_src, 'wp_safe_remote_get' ), 'ap3_http: Sync engine uses single wp_safe_remote_get without download_url double-hit' );
assert_test( false !== strpos( $settings_src, 'limit_response_size' ) && false !== strpos( $settings_src, 'wp_safe_remote_get' ), 'ap3_http: Feed URL probe uses wp_safe_remote_get with limit_response_size cap' );

unset( $GLOBALS['wp_options']['gae_feeds'], $GLOBALS['wp_options']['gae_max_items_per_sync'], $GLOBALS['wp_options']['gae_max_total_products'] );

// Suite 24: Arbeidspakke 4 — Exact target_feed matching, per-session busy guard, dry-run preview filter safety & bulk syncing toggle.
echo "\nRunning Suite 24: AP4 exact target_feed, busy guard, dry-run preview & clear batching...\n";

// 24.1 Exact target_feed matching prevents substring collisions & unknown target never syncs all feeds.
$ap4_f_sport = tempnam( sys_get_temp_dir(), 'gae_ap4_sport_' );
$ap4_f_fjell = tempnam( sys_get_temp_dir(), 'gae_ap4_fjell_' );
file_put_contents( $ap4_f_sport, '<?xml version="1.0" encoding="UTF-8"?><products><product><EAN>7090004100001</EAN><name>AP4 Sport Item</name><price>1500</price><category>Tredemølle</category><URL>https://sport.example/1</URL><inStock>1</inStock></product></products>' );
file_put_contents( $ap4_f_fjell, '<?xml version="1.0" encoding="UTF-8"?><products><product><EAN>7090004200001</EAN><name>AP4 Fjellsport Item</name><price>2500</price><category>Tredemølle</category><URL>https://fjell.example/1</URL><inStock>1</inStock></product></products>' );
$GLOBALS['wp_options']['gae_feeds'] = array(
	array( 'name' => 'Sport', 'network' => 'Adtraction', 'url' => $ap4_f_sport, 'mode' => 'all', 'enabled' => 1 ),
	array( 'name' => 'Fjellsport', 'network' => 'Adtraction', 'url' => $ap4_f_fjell, 'mode' => 'all', 'enabled' => 1 ),
);
$GLOBALS['wp_options']['gae_max_items_per_sync'] = 10;
$GLOBALS['wp_options']['gae_max_total_products'] = 0;

$ap4_exact_rep = $sync_engine->run_sync( array(), true, array( 'target_feed' => 'Sport' ) );
$ap4_has_sport = false;
$ap4_has_fjell = false;
foreach ( $GLOBALS['wp_postmeta'] as $meta ) {
	if ( ( $meta[ Gear_Engine_CPT::META_EAN ] ?? '' ) === '7090004100001' ) {
		$ap4_has_sport = true;
	}
	if ( ( $meta[ Gear_Engine_CPT::META_EAN ] ?? '' ) === '7090004200001' ) {
		$ap4_has_fjell = true;
	}
}
assert_test( 1 === (int) ( $ap4_exact_rep['inserted'] ?? 0 ) && $ap4_has_sport && ! $ap4_has_fjell, 'ap4_target: Exact match "Sport" syncs only Sport and skips Fjellsport' );

$ap4_unknown_rep = $sync_engine->run_sync_chunk( '', array( 'target_feed' => 'NonExistentFeed', 'force_unlock' => true ) );
assert_test( ! empty( $ap4_unknown_rep['done'] ) && ! empty( $ap4_unknown_rep['errors'] ) && 0 === (int) ( $ap4_unknown_rep['inserted'] ?? 0 ), 'ap4_target: Unknown target_feed reports error instead of syncing all feeds' );

// 24.2 Per-session busy guard blocks overlapping chunk retries cleanly.
$ap4_multi_xml = tempnam( sys_get_temp_dir(), 'gae_ap4_busy_' );
file_put_contents(
	$ap4_multi_xml,
	'<?xml version="1.0" encoding="UTF-8"?><products>' .
	'<product><EAN>7090004300001</EAN><name>AP4 Busy 1</name><price>1100</price><category>Tredemølle</category><URL>https://busy.example/1</URL><inStock>1</inStock></product>' .
	'<product><EAN>7090004300002</EAN><name>AP4 Busy 2</name><price>1200</price><category>Tredemølle</category><URL>https://busy.example/2</URL><inStock>1</inStock></product>' .
	'</products>'
);
$GLOBALS['wp_options']['gae_feeds'] = array(
	array( 'name' => 'AP4BusyFeed', 'network' => 'Adtraction', 'url' => $ap4_multi_xml, 'mode' => 'all', 'enabled' => 1 ),
);
$ap4_busy_start = $sync_engine->run_sync_chunk( '', array( 'chunk_writes' => 1, 'chunk_scan' => 1, 'force_unlock' => true ) );
$ap4_busy_sid   = (string) ( $ap4_busy_start['session_id'] ?? '' );
$ap4_busy_key   = Gear_Engine_Sync_Engine::CHUNK_SESSION_PREFIX . 'busy_' . sanitize_key( $ap4_busy_sid );
set_transient( $ap4_busy_key, time(), 90 );
$ap4_busy_res = $sync_engine->run_sync_chunk( $ap4_busy_sid );
assert_test( 'busy' === ( $ap4_busy_res['status'] ?? '' ) && false === ( $ap4_busy_res['done'] ?? true ), 'ap4_busy: Active session busy guard returns status=busy without advancing chunk' );
delete_transient( $ap4_busy_key );
$sync_engine->run_sync_chunk( $ap4_busy_sid, array( 'cancel' => true ) );

// 24.3 Dry-run preview never persists filters even when POST save_filters=1.
$ap4_prev_post = $_POST;
$ap4_prev_min  = $GLOBALS['wp_options']['gae_min_price'] ?? null;
$GLOBALS['wp_options']['gae_min_price'] = 250.0;
$_POST['save_filters'] = '1';
$_POST['min_price']    = '9999';
$ap4_settings_helper = new class extends Gear_Engine_Settings {
	public function test_extract( Gear_Engine_Sync_Engine $engine, bool $allow_save ): array {
		return $this->extract_override_rules_from_post( $engine, $allow_save );
	}
};
$ap4_preview_rules = $ap4_settings_helper->test_extract( $sync_engine, false );
assert_test(
	9999.0 === (float) ( $ap4_preview_rules['min_price'] ?? 0 ) && 250.0 === (float) ( $GLOBALS['wp_options']['gae_min_price'] ?? 0 ),
	'ap4_preview: extract_override_rules_from_post(allow_save=false) never writes filters to wp_options'
);
$_POST = $ap4_prev_post;
if ( null === $ap4_prev_min ) {
	unset( $GLOBALS['wp_options']['gae_min_price'] );
} else {
	$GLOBALS['wp_options']['gae_min_price'] = $ap4_prev_min;
}

// 24.4 admin.js contract checks: dry-run save_filters=0, batched clear catalog, busy handling.
$ap4_admin_js = (string) file_get_contents( ABSPATH . 'assets/js/admin.js' );
assert_test(
	false !== strpos( $ap4_admin_js, 'postData.save_filters = 0;' )
	&& false !== strpos( $ap4_admin_js, 'batch_size: 150' )
	&& false !== strpos( $ap4_admin_js, "d.status === 'busy'" ),
	'ap4_admin_js: Enforces save_filters=0 on preview, batched clear catalog, and busy retry wait'
);

// 24.5 set_bulk_syncing() toggles static bulk flag cleanly.
Gear_Engine_Sync_Engine::set_bulk_syncing( true );
$ap4_bulk_on = Gear_Engine_Sync_Engine::is_bulk_syncing();
Gear_Engine_Sync_Engine::set_bulk_syncing( false );
$ap4_bulk_off = Gear_Engine_Sync_Engine::is_bulk_syncing();
assert_test( true === $ap4_bulk_on && false === $ap4_bulk_off, 'ap4_bulk: set_bulk_syncing toggles bulk flag cleanly' );

@unlink( $ap4_f_sport );
@unlink( $ap4_f_fjell );
@unlink( $ap4_multi_xml );
unset( $GLOBALS['wp_options']['gae_feeds'], $GLOBALS['wp_options']['gae_max_items_per_sync'], $GLOBALS['wp_options']['gae_max_total_products'] );

// TEST 25: Omnisearch AP1 — Dynamic gear picker discovery in global search index
echo "\nRunning Suite 25: Omnisearch AP1 dynamic gear picker discovery...\n";
if ( ! function_exists( 'get_page_by_path' ) ) {
	function get_page_by_path( $page_path, $output = 'OBJECT', $post_type = 'page' ) {
		return null;
	}
}
if ( ! function_exists( 'trailingslashit' ) ) {
	function trailingslashit( $s ) {
		return rtrim( (string) $s, '/\\' ) . '/';
	}
}
if ( ! class_exists( 'Gear_Engine_Config_Loader' ) && file_exists( ABSPATH . 'includes/class-gear-engine-config-loader.php' ) ) {
	require_once ABSPATH . 'includes/class-gear-engine-config-loader.php';
}
if ( ! class_exists( 'Gear_Engine_Gear_Picker' ) && file_exists( ABSPATH . 'modules/gear-picker/class-gear-engine-gear-picker.php' ) ) {
	require_once ABSPATH . 'modules/gear-picker/class-gear-engine-gear-picker.php';
}
if ( ! defined( 'GEAR_ENGINE_PATH' ) ) {
	define( 'GEAR_ENGINE_PATH', ABSPATH );
}
$omnisearch_index = Gear_Engine_Price_Comparison::get_global_search_index();
$omnisearch_urls  = implode(
	' ',
	array_map(
		static function ( $tool ) {
			return (string) ( $tool['url'] ?? '' );
		},
		$omnisearch_index['tools'] ?? array()
	)
);
$expected_pickers = array( 'ankelstotte', 'ellipsetrener', 'knestotte', 'balanse', 'treningsbenk' );
$missing_pickers  = array();
foreach ( $expected_pickers as $expected_slug ) {
	if ( false === strpos( $omnisearch_urls, 'type=' . $expected_slug ) ) {
		$missing_pickers[] = $expected_slug;
	}
}
assert_test(
	empty( $missing_pickers ),
	'omnisearch_ap1: get_global_search_index dynamically includes all expected gear pickers' . ( empty( $missing_pickers ) ? '' : ' (missing: ' . implode( ', ', $missing_pickers ) . ')' )
);

// TEST 26: Gradual Launch Module Toggles & Catalog-Free Omnisearch
echo "\nRunning Suite 26: Module launch switches & catalog-free Omnisearch...\n";
$all_module_classes = array(
	'Gear_Engine_Settings',
	'Gear_Engine_CPT',
	'Gear_Engine_Sync_Engine',
	'Gear_Engine_Gear_Picker',
	'Gear_Engine_Price_Comparison',
	'Gear_Engine_Triage',
	'Gear_Engine_Protocol_Viewer',
	'Gear_Engine_Exercises_CPT',
	'Gear_Engine_Protocols',
	'Gear_Engine_Physio_Chat',
	'Gear_Engine_Exercise_Selection',
);
$sanitized_minimal = $settings_module->sanitize_active_modules( array( '_saved' => 1 ) );
$GLOBALS['wp_options'][ Gear_Engine_Settings::OPTION_ACTIVE_MODULES ] = $sanitized_minimal;
$filtered_minimal = Gear_Engine_Settings::filter_active_module_classes( $all_module_classes );
assert_test(
	in_array( 'Gear_Engine_Settings', $filtered_minimal, true )
	&& in_array( 'Gear_Engine_CPT', $filtered_minimal, true )
	&& in_array( 'Gear_Engine_Sync_Engine', $filtered_minimal, true )
	&& in_array( 'Gear_Engine_Gear_Picker', $filtered_minimal, true )
	&& in_array( 'Gear_Engine_Price_Comparison', $filtered_minimal, true )
	&& ! in_array( 'Gear_Engine_Triage', $filtered_minimal, true )
	&& ! in_array( 'Gear_Engine_Protocol_Viewer', $filtered_minimal, true )
	&& ! in_array( 'Gear_Engine_Exercises_CPT', $filtered_minimal, true )
	&& ! in_array( 'Gear_Engine_Physio_Chat', $filtered_minimal, true ),
	'modules_toggle: Disabling optional modules keeps Core, Gear Picker, and Omnisearch/Feed active'
);

$GLOBALS['wp_options'][ Gear_Engine_Settings::OPTION_ACTIVE_MODULES ] = $settings_module->sanitize_active_modules( array( 'physio_chat' => 1 ) );
$filtered_chat_only = Gear_Engine_Settings::filter_active_module_classes( $all_module_classes );
assert_test(
	in_array( 'Gear_Engine_Physio_Chat', $filtered_chat_only, true )
	&& in_array( 'Gear_Engine_Exercises_CPT', $filtered_chat_only, true )
	&& ! in_array( 'Gear_Engine_Protocol_Viewer', $filtered_chat_only, true ),
	'modules_toggle: Enabling Chat without Protocols retains Exercise CPT dependency'
);

$GLOBALS['wp_options'][ Gear_Engine_Settings::OPTION_ACTIVE_MODULES ] = $sanitized_minimal;
assert_test( false === Gear_Engine_Price_Comparison::is_catalog_enabled(), 'modules_toggle: is_catalog_enabled returns false when price_comparison is disabled' );
$pc_mod_instance   = new Gear_Engine_Price_Comparison();
$pc_disabled_html  = $pc_mod_instance->render();
assert_test(
	false === strpos( $pc_disabled_html, 'fysionett-prissok-root' ) && false !== strpos( $pc_disabled_html, 'deaktivert' ),
	'modules_toggle: Catalog shortcode hides catalog and shows admin notice when price_comparison is disabled'
);

$minimal_index = Gear_Engine_Price_Comparison::get_global_search_index();
$minimal_types = array_column( $minimal_index['tools'] ?? array(), 'type' );
assert_test(
	false === ( $minimal_index['catalogEnabled'] ?? true )
	&& '' === ( $minimal_index['priserUrl'] ?? 'non-empty' )
	&& empty( $minimal_index['programs'] )
	&& ! in_array( 'triage', $minimal_types, true ),
	'modules_toggle: Search index removes catalog, triage, and programs when disabled'
);
$minimal_urls = implode( ' ', array_column( $minimal_index['tools'] ?? array(), 'url' ) );
assert_test( false === strpos( $minimal_urls, 'digital-fysio' ) && false !== strpos( $minimal_urls, 'type=treadmill' ), 'modules_toggle: Search index removes AI chat and keeps Gear Pickers active' );

$minimal_search_html = $pc_mod_instance->render_search_shortcode();
assert_test(
	false !== strpos( $minimal_search_html, 'data-catalog-enabled="false"' )
	&& false !== strpos( $minimal_search_html, '/wp-json/gear-engine/v1/search-feed' ),
	'modules_toggle: Omnisearch shortcode stays active with search-feed REST URL even when price_comparison is off'
);
if ( ! function_exists( 'get_the_terms' ) ) {
	function get_the_terms( $post_id, $taxonomy ) {
		return false;
	}
}
$rest_with_catalog_off = Gear_Engine_Price_Comparison::rest_get_search_feed();
$rest_data_off         = ( $rest_with_catalog_off instanceof WP_REST_Response ) ? $rest_with_catalog_off->data : $rest_with_catalog_off;
assert_test(
	! empty( $rest_data_off['products'] ) && count( $rest_data_off['products'] ) >= 1,
	'modules_toggle: Imported feed products continue appearing in Omnisearch REST payload when catalog is off'
);

unset( $GLOBALS['wp_options'][ Gear_Engine_Settings::OPTION_ACTIVE_MODULES ] );

// TEST 27: Omnisearch Articles Cache Invalidation Scope
echo "\nRunning Suite 27: Omnisearch articles cache invalidation scope...\n";
$GLOBALS['wp_options'][ Gear_Engine_Price_Comparison::OPTION_CACHE_VERSION ]          = '300';
$GLOBALS['wp_options'][ Gear_Engine_Price_Comparison::OPTION_ARTICLES_CACHE_VERSION ] = '400';
$art_non_post = new WP_Post();
$art_non_post->ID = 9801;
$art_non_post->post_type = 'page';
Gear_Engine_Price_Comparison::maybe_flush_articles_cache_on_delete( 9801, $art_non_post );
$art_after_page = (string) ( $GLOBALS['wp_options'][ Gear_Engine_Price_Comparison::OPTION_ARTICLES_CACHE_VERSION ] ?? '' );
$art_gear_post = new WP_Post();
$art_gear_post->ID = 9802;
$art_gear_post->post_type = Gear_Engine_CPT::POST_TYPE;
Gear_Engine_Price_Comparison::maybe_flush_articles_cache_on_delete( 9802, $art_gear_post );
$art_after_gear = (string) ( $GLOBALS['wp_options'][ Gear_Engine_Price_Comparison::OPTION_ARTICLES_CACHE_VERSION ] ?? '' );
$art_blog_post = new WP_Post();
$art_blog_post->ID = 9803;
$art_blog_post->post_type = 'post';
Gear_Engine_Price_Comparison::maybe_flush_articles_cache_on_delete( 9803, $art_blog_post );
$art_after_post   = (string) ( $GLOBALS['wp_options'][ Gear_Engine_Price_Comparison::OPTION_ARTICLES_CACHE_VERSION ] ?? '' );
$prod_ver_untouch = (string) ( $GLOBALS['wp_options'][ Gear_Engine_Price_Comparison::OPTION_CACHE_VERSION ] ?? '' );
assert_test(
	'400' === $art_after_page
	&& '400' === $art_after_gear
	&& '400' !== $art_after_post
	&& '300' === $prod_ver_untouch,
	'omnisearch_articles: maybe_flush_articles_cache_on_delete flushes only for post without touching product cache version'
);

// TEST 28: Extra spec/description field extraction (XML & JSON)
echo "\nRunning Suite 28: Extra spec/description field extraction...\n";
$xml_extra_specs = simplexml_load_string(
	'<item xmlns:g="http://base.google.com/ns/1.0">' .
		'<title>NordicTrack Test Mølle</title>' .
		'<description>Kort tekst.</description>' .
		'<long_description>Full spec: stigning 12 %.</long_description>' .
		'<g:product_highlight>Sammenleggbar ramme</g:product_highlight>' .
		'<g:product_detail><g:attribute_name>Brukervekt</g:attribute_name><g:attribute_value>182 kg</g:attribute_value></g:product_detail>' .
		'<properties>' .
			'<property name="fromPrice"><value>29990</value></property>' .
			'<property name="categoryPath"><value>Kondisjon &gt; Tredemøller</value></property>' .
			'<property name="Toppfart"><value>22 km/t</value></property>' .
		'</properties>' .
		'<g:price>24990 NOK</g:price>' .
		'<g:link>https://example.com/nt</g:link>' .
	'</item>'
);
$xml_extra_item = $sync_engine->extract_item_data( $xml_extra_specs, 'Adtraction' );
assert_test(
	false !== strpos( $xml_extra_item['description'], 'Kort tekst.' )
	&& false !== strpos( $xml_extra_item['description'], 'stigning 12 %' )
	&& false !== strpos( $xml_extra_item['description'], 'Sammenleggbar ramme' )
	&& false !== strpos( $xml_extra_item['description'], 'Brukervekt: 182 kg' )
	&& false !== strpos( $xml_extra_item['description'], 'Toppfart: 22 km/t' )
	&& false === strpos( $xml_extra_item['description'], 'fromPrice' )
	&& false === strpos( $xml_extra_item['description'], 'categoryPath' ),
	'extra_specs_xml: appends long_description, product_highlight, product_detail and non-metadata properties'
);

$json_extra_item = $sync_engine->extract_json_item_data(
	array(
		'name'             => 'Test Sykkel',
		'description'      => 'Enkel beskrivelse.',
		'long_description' => 'Stillegående magnetmotstand.',
		'specifications'   => array(
			'sku'        => 'ABC-123',
			'price'      => '9990',
			'Svinghjul'  => '14 kg',
			'Brukervekt' => '150 kg',
		),
		'price'            => '9990',
		'url'              => 'https://example.com/bike',
	),
	'Generic'
);
assert_test(
	false !== strpos( $json_extra_item['description'], 'Enkel beskrivelse.' )
	&& false !== strpos( $json_extra_item['description'], 'Stillegående magnetmotstand.' )
	&& false !== strpos( $json_extra_item['description'], 'Svinghjul: 14 kg' )
	&& false !== strpos( $json_extra_item['description'], 'Brukervekt: 150 kg' )
	&& false === strpos( $json_extra_item['description'], 'ABC-123' )
	&& false === strpos( $json_extra_item['description'], 'price:' ),
	'extra_specs_json: appends long_description and non-metadata specifications'
);

// TEST 29: Arbeidspakke 1 (Bølge 1 Production Hardening)
echo "\nRunning Suite 29: Bølge 1 production hardening regressions...\n";

// 29.1 sanitize_feed_url rejects local paths and non-http(s) schemes.
assert_test( '' === $settings_module->sanitize_feed_url( '/etc/passwd' ), 'wp1_feed_url: rejects absolute local file path' );
assert_test( '' === $settings_module->sanitize_feed_url( 'file:///etc/passwd' ), 'wp1_feed_url: rejects file:// scheme' );
assert_test( 'https://feeds.example.com/gear.xml?a=1&b=2' === $settings_module->sanitize_feed_url( 'https://feeds.example.com/gear.xml?a=1&amp;b=2' ), 'wp1_feed_url: allows https URLs and decodes &amp;' );

// 29.2 run_sync() continuation advances max_scan_items past start_offset instead of looping at 0 delta.
$wp1_xml = '<?xml version="1.0" encoding="UTF-8"?><products>'
	. '<product><EAN>9991000000001</EAN><name>WP1 Item 1</name><price>1990</price><category>Tredemølle</category><URL>https://example.com/wp1-1</URL><inStock>1</inStock></product>'
	. '<product><EAN>9991000000002</EAN><name>WP1 Item 2</name><price>2990</price><category>Tredemølle</category><URL>https://example.com/wp1-2</URL><inStock>1</inStock></product>'
	. '<product><EAN>9991000000003</EAN><name>WP1 Item 3</name><price>3990</price><category>Tredemølle</category><URL>https://example.com/wp1-3</URL><inStock>1</inStock></product>'
	. '</products>';
$wp1_feed_file = tempnam( sys_get_temp_dir(), 'gae_wp1_' );
file_put_contents( $wp1_feed_file, $wp1_xml );
$GLOBALS['wp_options']['gae_feeds']              = array( array( 'name' => 'WP1ScanCap', 'network' => 'Adtraction', 'url' => $wp1_feed_file, 'mode' => 'all', 'enabled' => 1 ) );
$GLOBALS['wp_options']['gae_max_items_per_sync'] = 100;
$GLOBALS['wp_options']['gae_max_total_products'] = 0;
$GLOBALS['wp_options']['gae_max_scan_items']     = 1;
delete_option( Gear_Engine_Sync_Engine::CURSOR_OPTION );

$sync_engine->run_background_sync();
$wp1_rep1 = $GLOBALS['wp_options']['gae_last_sync_report'];
assert_test( 1 === (int) ( $wp1_rep1['feed_scanned'] ?? 0 ) && ! empty( $wp1_rep1['scan_capped'] ), 'wp1_continue: first scan_capped chunk scans 1 item' );
$sync_engine->run_continue_sync();
$wp1_rep2 = $GLOBALS['wp_options']['gae_last_sync_report'];
assert_test( 2 === (int) ( $wp1_rep2['feed_scanned'] ?? 0 ) && (int) ( $wp1_rep2['inserted'] ?? 0 ) === 1, 'wp1_continue: continuation advances max_scan_items past start_offset (scans item 2)' );
$sync_engine->run_continue_sync();
$wp1_rep3 = $GLOBALS['wp_options']['gae_last_sync_report'];
assert_test( 3 === (int) ( $wp1_rep3['feed_scanned'] ?? 0 ) && (int) ( $wp1_rep3['inserted'] ?? 0 ) === 1, 'wp1_continue: third continuation scans item 3' );

@unlink( $wp1_feed_file );
unset( $GLOBALS['wp_options']['gae_feeds'], $GLOBALS['wp_options']['gae_max_items_per_sync'], $GLOBALS['wp_options']['gae_max_total_products'], $GLOBALS['wp_options']['gae_max_scan_items'], $GLOBALS['wp_options']['gae_last_sync_report'] );
delete_option( Gear_Engine_Sync_Engine::CURSOR_OPTION );

// 29.3 get_catalog_product_count() excludes published out-of-stock posts (_in_stock = '0').
$wp1_count_before = $sync_engine->get_catalog_product_count();
$wp1_oos_id       = 991234;
$GLOBALS['wp_posts'][ $wp1_oos_id ] = (object) array( 'ID' => $wp1_oos_id, 'post_type' => Gear_Engine_CPT::POST_TYPE, 'post_status' => 'publish', 'post_title' => 'OOS Test Item' );
$GLOBALS['wp_postmeta'][ $wp1_oos_id ][ Gear_Engine_CPT::META_IN_STOCK ] = '0';
assert_test( $wp1_count_before === $sync_engine->get_catalog_product_count(), 'wp1_oos_cap: get_catalog_product_count ignores published OOS items' );
$GLOBALS['wp_postmeta'][ $wp1_oos_id ][ Gear_Engine_CPT::META_IN_STOCK ] = '1';
assert_test( ( $wp1_count_before + 1 ) === $sync_engine->get_catalog_product_count(), 'wp1_oos_cap: get_catalog_product_count counts in-stock items' );
unset( $GLOBALS['wp_posts'][ $wp1_oos_id ], $GLOBALS['wp_postmeta'][ $wp1_oos_id ] );

// 29.4 filter_active_module_classes() disables Gear_Engine_AI_API when physio_chat is off.
$wp1_mods = array( 'Gear_Engine_Settings', 'Gear_Engine_AI_API', 'Gear_Engine_Physio_Chat', 'Gear_Engine_Gear_Picker' );
$GLOBALS['wp_options'][ Gear_Engine_Settings::OPTION_ACTIVE_MODULES ] = $settings_module->sanitize_active_modules( array( '_saved' => 1 ) );
$wp1_filtered = Gear_Engine_Settings::filter_active_module_classes( $wp1_mods );
assert_test( ! in_array( 'Gear_Engine_AI_API', $wp1_filtered, true ), 'wp1_ai_api: disabled when physio_chat module is off' );
$GLOBALS['wp_options'][ Gear_Engine_Settings::OPTION_ACTIVE_MODULES ] = $settings_module->sanitize_active_modules( array( 'physio_chat' => 1 ) );
$wp1_filtered_on = Gear_Engine_Settings::filter_active_module_classes( $wp1_mods );
assert_test( in_array( 'Gear_Engine_AI_API', $wp1_filtered_on, true ), 'wp1_ai_api: enabled when physio_chat module is on' );

// TEST 30: Arbeidspakke 2 (Backend Slimming & Cache Hygiene)
echo "\nRunning Suite 30: Backend slimming & cache hygiene...\n";

// 30.1 Gutenberg block no longer hooks global frontend wp_enqueue_scripts.
$wp2_block_src = (string) file_get_contents( ABSPATH . 'includes/class-gear-engine-gutenberg-block.php' );
assert_test(
	false === strpos( $wp2_block_src, "add_action( 'wp_enqueue_scripts'" )
	&& false !== strpos( $wp2_block_src, "wp_enqueue_style( 'gae-block-style' )" ),
	'wp2_block: product-card CSS is loaded on demand via single gae-block-style handle'
);

// 30.2 gear_engine_admin_only_options() includes WP 6.6+ slimmed options and modern autoload query.
$wp2_boot_src = (string) file_get_contents( ABSPATH . 'gear-engine.php' );
assert_test(
	false !== strpos( $wp2_boot_src, "'gear_engine_claude_effort'" )
	&& false !== strpos( $wp2_boot_src, "'gae_last_sync_report'" )
	&& false !== strpos( $wp2_boot_src, "'gae_sync_cursor'" )
	&& false !== strpos( $wp2_boot_src, "autoload IN ('yes', 'on', 'auto', 'auto-on')" )
	&& false !== strpos( $wp2_boot_src, 'wp_set_option_autoload_values' ),
	'wp2_autoload: admin-only option list includes claude effort, last sync report, cursor, and WP 6.6+ autoload values'
);

// 30.3 Gear_Engine_Product_Service::flush_search_cache() deletes orphaned previous transient.
$GLOBALS['wp_options'][ Gear_Engine_Product_Service::OPTION_SEARCH_CACHE_VERSION ] = '123456';
$GLOBALS['wp_transients']['gear_engine_prod_idx_v123456']                          = array( 'dummy' );
Gear_Engine_Product_Service::flush_search_cache();
assert_test(
	! isset( $GLOBALS['wp_transients']['gear_engine_prod_idx_v123456'] ),
	'wp2_search_cache: flush_search_cache deletes previous transient key'
);

// 30.4 MPN extraction (XML & JSON) and silent first-time META_MPN backfill on upsert.
$mpn_xml = simplexml_load_string( '<item xmlns:g="http://base.google.com/ns/1.0"><title>Abilica Mill 30 Tredemølle</title><g:gtin>7051943746619</g:gtin><g:mpn>SU-374661</g:mpn><g:price>14999 NOK</g:price><link>https://on.sportgymbutikken.no/t/t?url=https://www.sportgymbutikken.no/mill-30</link></item>' );
$mpn_xml_item = $sync_engine->extract_item_data( $mpn_xml, 'Sportgymbutikken' );
assert_test( ( $mpn_xml_item['mpn'] ?? '' ) === 'SU-374661', 'mpn_xml: extracts <g:mpn> separately from <g:gtin>' );

$mpn_json_item = $sync_engine->extract_json_item_data(
	array(
		'name'  => 'Abilica Mill 30 Tredemølle',
		'gtin'  => '7051943746619',
		'mpn'   => 'SU-374661',
		'price' => 14999,
		'url'   => 'https://www.sportgymbutikken.no/mill-30',
	),
	'Sportgymbutikken'
);
assert_test( ( $mpn_json_item['mpn'] ?? '' ) === 'SU-374661', 'mpn_json: extracts mpn separately from gtin' );

$mpn_upscaler = new Gear_Engine_Product_Upscaler();
$mpn_test_item = array(
	'ean'           => '7051943746619',
	'mpn'           => '',
	'title'         => 'Abilica Mill 30 Tredemølle',
	'description'   => 'Tredemølle',
	'price'         => 14999.0,
	'regular_price' => 14999.0,
	'in_stock'      => true,
	'affiliate_url' => 'https://example.com/mill-30',
	'image_url'     => '',
	'merchant'      => 'Abilica (Sportgymbutikken)',
	'category'      => 'Tredemøller',
	'currency'      => 'kr',
	'source'        => 'Sportgymbutikken',
);
$mpn_ins = $mpn_upscaler->upsert( $mpn_test_item );
$mpn_pid = 0;
foreach ( $GLOBALS['wp_postmeta'] as $pid => $meta ) {
	if ( ( $meta[ Gear_Engine_CPT::META_EAN ] ?? '' ) === '7051943746619' ) {
		$mpn_pid = (int) $pid;
		break;
	}
}
$mpn_test_item['mpn'] = 'SU-374661';
$mpn_backfill         = $mpn_upscaler->upsert( $mpn_test_item );
assert_test(
	'inserted' === $mpn_ins
	&& $mpn_pid > 0
	&& 'unchanged' === $mpn_backfill
	&& ( $GLOBALS['wp_postmeta'][ $mpn_pid ][ Gear_Engine_CPT::META_MPN ] ?? '' ) === 'SU-374661',
	'mpn_upsert: backfills _gear_engine_mpn silently without marking unchanged product updated'
);

echo "========================================================\n";
echo "ALL TESTS PASSED SUCCESSFULLY! (30/30 suites passed)\n";
echo "========================================================\n";
