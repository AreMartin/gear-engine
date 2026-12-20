<?php
/**
 * Picker coverage diagnostic.
 *
 * Runs the real picker pipeline (extract -> match -> specs -> dedupe -> rank)
 * for one picker config against a saved affiliate feed XML, and prints how
 * many products survive each stage plus the pool and shown items per preset.
 * Use when creating or tuning a picker config to see what the feed wording
 * actually yields before shipping.
 *
 * Usage: php tools/picker-coverage.php <config-id> <feed.xml> [source-label] [network]
 * Requires: PHP 8.2+ and Node (for the real client-side scoring module).
 *
 * @package GearEngine
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

if ( ! defined( 'ABSPATH' ) ) {
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- CLI bootstrap.
	$gae_cli_root = dirname( __DIR__ ) . '/';
	define( 'ABSPATH', $gae_cli_root );
}
define( 'GEAR_ENGINE_PATH', dirname( __DIR__ ) . '/' );

if ( $argc < 3 ) {
	fwrite( STDERR, "Usage: php tools/picker-coverage.php <config-id> <feed.xml> [source-label] [network]\n" );
	exit( 1 );
}

$gae_config_id = $argv[1];
$gae_feed_path = $argv[2];
$gae_source    = $argv[3] ?? 'addrevenue';
$gae_network   = $argv[4] ?? 'Addrevenue';

function add_action( ...$gae_args ) {}
function add_filter( ...$gae_args ) {}
function apply_filters( $gae_tag, $gae_value, ...$gae_args ) { return $gae_value; }
function __( $gae_text, $gae_domain = null ) { return $gae_text; }
function _n( $gae_single, $gae_plural, $gae_count ) { return $gae_single; }
function number_format_i18n( $gae_number ) { return (string) $gae_number; }
function wp_strip_all_tags( $gae_html ) { return strip_tags( (string) $gae_html ); }
function wp_unslash( $gae_value ) { return $gae_value; }
function sanitize_key( $gae_key ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $gae_key ) ); }
function esc_url_raw( $gae_url ) { return (string) $gae_url; }
function esc_html( $gae_text ) { return htmlspecialchars( (string) $gae_text, ENT_QUOTES, 'UTF-8' ); }
function get_option( $gae_name, $gae_default = false ) { return $gae_default; }
function has_post_thumbnail( $gae_post_id ) { return false; }
function get_the_title( $gae_post ) { return $gae_post->post_title ?? ''; }
$GLOBALS['_gae_post_meta'] = array();
function get_post_meta( $gae_post_id, $gae_key, $gae_single = false ) { return $GLOBALS['_gae_post_meta'][ $gae_post_id ][ $gae_key ] ?? ''; }
function wp_get_post_terms( $gae_post_id, $gae_taxonomy, $gae_args = array() ) { return array(); }
class WP_Error {}
function is_wp_error( $gae_thing ) { return $gae_thing instanceof WP_Error; }
class WP_Post {
	public $ID = 0;
	public $post_title = '';
	public $post_excerpt = '';
	public $post_content = '';
}

class Gear_Engine_CPT {
	const POST_TYPE            = 'exercise_gear';
	const TAXONOMY             = 'gear_category';
	const META_EAN             = '_product_ean';
	const META_PRICE           = '_affiliate_price';
	const META_REGULAR_PRICE   = '_regular_price';
	const META_IN_STOCK        = '_in_stock';
	const META_AFFILIATE_URL   = '_affiliate_url';
	const META_MERCHANT        = '_merchant_name';
	const META_IMAGE_URL       = '_product_image_url';
	const META_CURRENCY        = '_currency';
	const META_LAST_SYNCED     = '_last_synced';
	const META_SPEC_PREFIX     = '_gear_engine_spec_';
	const META_LOCK_CATEGORIES = '_gear_engine_lock_categories';
	const META_DEPARTMENT      = '_gear_engine_department';
	const META_SPECS           = '_gear_engine_specs';
}

require_once GEAR_ENGINE_PATH . 'includes/class-gear-engine-config-loader.php';
require_once GEAR_ENGINE_PATH . 'includes/class-gear-engine-sync-rules.php';
require_once GEAR_ENGINE_PATH . 'includes/class-gear-engine-sync-engine.php';
require_once GEAR_ENGINE_PATH . 'modules/gear-picker/class-gear-engine-gear-picker.php';

$gae_config = Gear_Engine_Gear_Picker::get_config( $gae_config_id );
if ( empty( $gae_config ) ) {
	fwrite( STDERR, "Unknown picker config: {$gae_config_id}\n" );
	exit( 1 );
}

$gae_feed = simplexml_load_file( $gae_feed_path );
if ( ! $gae_feed ) {
	fwrite( STDERR, "Could not parse feed XML: {$gae_feed_path}\n" );
	exit( 1 );
}

$gae_sync   = new Gear_Engine_Sync_Engine();
$gae_reason = array();
$gae_items  = array();
$gae_posts  = array();
$gae_n      = 0;

foreach ( $gae_feed->channel->item as $gae_node ) {
	$gae_n++;
	$gae_data = $gae_sync->extract_item_data( $gae_node, $gae_source, $gae_network );

	$gae_post            = new WP_Post();
	$gae_post->ID        = 900000 + $gae_n;
	$gae_post->post_title  = wp_strip_all_tags( $gae_data['title'] );
	$gae_post->post_excerpt = wp_strip_all_tags( $gae_data['description'] );
	$gae_post->post_content = $gae_data['description'];

	$GLOBALS['_gae_post_meta'][ $gae_post->ID ] = array(
		Gear_Engine_CPT::META_IN_STOCK      => $gae_data['in_stock'] ? '1' : '0',
		Gear_Engine_CPT::META_PRICE         => $gae_data['price'],
		Gear_Engine_CPT::META_REGULAR_PRICE => $gae_data['regular_price'],
		Gear_Engine_CPT::META_AFFILIATE_URL => $gae_data['affiliate_url'],
		Gear_Engine_CPT::META_MERCHANT      => $gae_data['merchant'],
		Gear_Engine_CPT::META_IMAGE_URL     => $gae_data['image_url'],
		Gear_Engine_CPT::META_CURRENCY      => $gae_data['currency'],
	);

	$gae_eval = Gear_Engine_Gear_Picker::evaluate_post( $gae_post, $gae_config );
	if ( null === $gae_eval['item'] ) {
		$gae_reason[ $gae_eval['reason'] ] = ( $gae_reason[ $gae_eval['reason'] ] ?? 0 ) + 1;
		continue;
	}
	$gae_items[] = $gae_eval['item'];
}

$gae_deduped = Gear_Engine_Gear_Picker::dedupe_variants( $gae_items );

echo '=== ' . $gae_config_id . ' ===' . "\n";
echo 'feed items: ' . $gae_n . ' | qualifying variants: ' . count( $gae_items ) . ' | after dedupe: ' . count( $gae_deduped ) . "\n";
if ( $gae_reason ) {
	echo "rejected by match/evaluate:\n";
	arsort( $gae_reason );
	foreach ( $gae_reason as $gae_r => $gae_c ) {
		echo '  ' . $gae_c . ' x ' . ( '' === $gae_r ? '(no reason)' : $gae_r ) . "\n";
	}
}

$gae_items_file = tempnam( sys_get_temp_dir(), 'gae-pc-' ) . '.json';
$gae_conf_file  = tempnam( sys_get_temp_dir(), 'gae-pc-' ) . '.json';
file_put_contents( $gae_items_file, json_encode( $gae_deduped, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
file_put_contents( $gae_conf_file, json_encode( $gae_config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );

$gae_node = sprintf(
	'%s %s %s %s',
	escapeshellcmd( 'node' ),
	escapeshellarg( GEAR_ENGINE_PATH . 'tools/picker-rank.js' ),
	escapeshellarg( $gae_conf_file ),
	escapeshellarg( $gae_items_file )
);
echo "\n";
passthru( $gae_node );

unlink( $gae_items_file );
unlink( $gae_conf_file );
