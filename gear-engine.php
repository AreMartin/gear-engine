<?php
/**
 * Plugin Name:       Gear Affiliate Engine
 * Plugin URI:        https://github.com/AreMartin/gear-engine
 * Description:       Ultimate affiliate marketing engine for exercise equipment with AI personalization.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            Elite WP Engineer
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       gear-engine
 * Domain Path:       /languages
 *
 * @package GearEngine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

// Define plugin constants.
define( 'GEAR_ENGINE_VERSION', '1.0.0' );
define( 'GEAR_ENGINE_FILE', __FILE__ );
define( 'GEAR_ENGINE_PATH', plugin_dir_path( __FILE__ ) );
define( 'GEAR_ENGINE_URL', plugin_dir_url( __FILE__ ) );

// Deprecated aliases for early third-party integrations.
define( 'GAE_VERSION', GEAR_ENGINE_VERSION );
define( 'GAE_PLUGIN_FILE', GEAR_ENGINE_FILE );
define( 'GAE_PLUGIN_DIR', GEAR_ENGINE_PATH );
define( 'GAE_PLUGIN_URL', GEAR_ENGINE_URL );

// All plugin classes load on demand through this map; no manual requires.
require_once GEAR_ENGINE_PATH . 'includes/class-gear-engine-autoloader.php';
gear_engine_register_autoloader();

/**
 * Register stylesheets shared by several modules.
 *
 * @return void
 */
function gear_engine_register_shared_assets(): void {
	$tokens_path = GEAR_ENGINE_PATH . 'assets/css/gear-engine-tokens.css';
	$tokens_ver  = file_exists( $tokens_path ) ? (string) filemtime( $tokens_path ) : GEAR_ENGINE_VERSION;
	wp_register_style( 'gear-engine-tokens', GEAR_ENGINE_URL . 'assets/css/gear-engine-tokens.css', array(), $tokens_ver );

	$ms_path = GEAR_ENGINE_PATH . 'assets/css/material-symbols.css';
	$ms_ver  = file_exists( $ms_path ) ? (string) filemtime( $ms_path ) : GEAR_ENGINE_VERSION;
	wp_register_style( 'gear-engine-material-symbols', GEAR_ENGINE_URL . 'assets/css/material-symbols.css', array(), $ms_ver );

	$gs_path = GEAR_ENGINE_PATH . 'assets/css/google-sans.css';
	$gs_ver  = file_exists( $gs_path ) ? (string) filemtime( $gs_path ) : GEAR_ENGINE_VERSION;
	wp_register_style( 'gear-engine-google-sans', GEAR_ENGINE_URL . 'assets/css/google-sans.css', array(), $gs_ver );
}

/**
 * Default set of enabled modules, in load order.
 *
 * @return string[] Class names instantiated on init.
 */
function gear_engine_default_modules(): array {
	return array(
		// Core.
		'Gear_Engine_Settings',
		'Gear_Engine_CPT',
		'Gear_Engine_Sync_Engine',
		'Gear_Engine_Gutenberg_Block',
		'Gear_Engine_AI_API',
		// Exercise library.
		'Gear_Engine_Exercises_CPT',
		'Gear_Engine_Protocols',
		'Gear_Engine_Protocol_Manager',
		'Gear_Engine_Protocol_Autofill',
		'Gear_Engine_Coverage_Report',
		'Gear_Engine_Rehab_Setup',
		'Gear_Engine_Exercise_Importer',
		'Gear_Engine_Protocol_Viewer',
		// Feature modules.
		'Gear_Engine_Physio_Chat',
		'Gear_Engine_Triage',
		'Gear_Engine_Gear_Picker',
		'Gear_Engine_Picker_Diagnostics',
		'Gear_Engine_Price_Comparison',
		'Gear_Engine_Shortcode_Guide',
		'Gear_Engine_Exercise_Selection',
		'Gear_Engine_Starter_Rehab',
	);
}

/**
 * Initialize the Gear Affiliate Engine plugin.
 *
 * @return void
 */
function gear_engine_init_plugin(): void {
	// Load textdomain.
	load_plugin_textdomain( 'gear-engine', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );

	// Instantiate enabled modules. Remove entries via the
	// gear_engine_modules filter to disable a module on a per-site basis.
	$modules = apply_filters(
		'gear_engine_modules',
		Gear_Engine_Settings::filter_active_module_classes( gear_engine_default_modules() )
	);
	$is_admin_ctx = function_exists( 'is_admin' ) && is_admin();
	$is_sync_ctx  = $is_admin_ctx
		|| ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() )
		|| ( defined( 'DOING_CRON' ) && DOING_CRON )
		|| ( defined( 'WP_CLI' ) && WP_CLI )
		|| ( defined( 'GEAR_ENGINE_TESTING' ) && GEAR_ENGINE_TESTING );

	$admin_only_modules = array(
		'Gear_Engine_Settings'           => true,
		'Gear_Engine_Picker_Diagnostics' => true,
		'Gear_Engine_Shortcode_Guide'    => true,
		'Gear_Engine_Protocol_Manager'   => true,
		'Gear_Engine_Protocol_Autofill'  => true,
		'Gear_Engine_Coverage_Report'    => true,
		'Gear_Engine_Rehab_Setup'        => true,
		'Gear_Engine_Exercise_Importer'  => true,
	);

	foreach ( (array) $modules as $module ) {
		if ( ! is_string( $module ) ) {
			continue;
		}
		if ( isset( $admin_only_modules[ $module ] ) && ! $is_admin_ctx ) {
			continue;
		}
		if ( 'Gear_Engine_Sync_Engine' === $module && ! $is_sync_ctx ) {
			continue;
		}
		if ( class_exists( $module ) ) {
			new $module();
		}
	}

	add_action( 'wp_enqueue_scripts', 'gear_engine_register_shared_assets', 1 );
}
add_action( 'plugins_loaded', 'gear_engine_init_plugin' );

/**
 * Option names that are only ever read by admin screens, WP-Cron sync runs
 * or on-demand REST requests. Keeping them out of the autoload payload stops
 * WordPress from loading them on every front-end page view.
 *
 * @return string[] Option names.
 */
function gear_engine_admin_only_options(): array {
	return array(
		'gae_feeds',
		'gae_adtraction_url',
		'gae_tradetracker_url',
		'gae_google_ai_key',
		'gae_google_places_key',
		'gae_ai_model',
		'gae_physio_custom_prompt',
		'gear_engine_ai_provider',
		'gear_engine_anthropic_key',
		'gear_engine_anthropic_model',
		'gear_engine_gemini_thinking_level',
		'gear_engine_ai_failover',
		'gae_allowed_categories',
		'gae_allowed_merchants',
		'gae_excluded_keywords',
		'gae_excluded_merchants',
		'gae_required_keywords',
		'gae_max_items_per_sync',
		'gae_max_scan_items',
		'gae_max_total_products',
		'gae_min_price',
		'gae_max_price',
		'gae_min_discount_pct',
		'gae_only_in_stock',
		'gae_feed_stats',
		'gae_last_sync_report',
		'gae_sync_cursor',
		'gear_engine_claude_effort',
		'gear_engine_disable_general_exercises',
		'gear_engine_enable_protocols',
	);
}

/**
 * Keep the admin-only options out of the autoload payload permanently.
 *
 * Rows are flipped with a direct autoload update because update_option()
 * short-circuits when the stored value is unchanged. Runs on every admin
 * screen load but costs one small indexed query once the options are clean.
 *
 * @return void
 */
function gear_engine_optimize_option_autoload(): void {
	if ( function_exists( 'get_transient' ) && get_transient( 'gear_engine_autoload_opt_v2' ) ) {
		return;
	}

	global $wpdb;

	$names     = gear_engine_admin_only_options();
	$in        = implode( ',', array_fill( 0, count( $names ), '%s' ) );
	$still_hot = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE autoload IN ('yes', 'on', 'auto', 'auto-on') AND option_name IN ($in)",
			...$names
		)
	);

	if ( ! empty( $still_hot ) ) {
		if ( function_exists( 'wp_set_option_autoload_values' ) ) {
			wp_set_option_autoload_values( array_fill_keys( $still_hot, false ) );
		} else {
			foreach ( $still_hot as $name ) {
				$wpdb->update(
					$wpdb->options,
					array( 'autoload' => 'no' ),
					array( 'option_name' => $name )
				);
			}
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
	}

	if ( function_exists( 'set_transient' ) ) {
		set_transient( 'gear_engine_autoload_opt_v2', 1, DAY_IN_SECONDS );
	}
}
add_action( 'admin_init', 'gear_engine_optimize_option_autoload', 20 );

/**
 * Plugin activation hook callback.
 *
 * @return void
 */
function gear_engine_activate_plugin(): void {
	// Register post types for initial rewrite rule flush.
	$cpt = new Gear_Engine_CPT();
	$cpt->register_post_type();
	$exercise_cpt = new Gear_Engine_Exercises_CPT();
	$exercise_cpt->register_content_types();
	$protocols = new Gear_Engine_Protocols();
	$protocols->register_taxonomy();
	flush_rewrite_rules();

	// Initialize safe Bølge 1 module toggles on fresh installs (no-op if already configured).
	add_option(
		Gear_Engine_Settings::OPTION_ACTIVE_MODULES,
		array(
			'_saved'           => 1,
			'price_comparison' => 0,
			'triage'           => 0,
			'protocols'        => 0,
			'physio_chat'      => 0,
		),
		'',
		true
	);

	// Schedule daily sync (Action Scheduler preferred, WP-Cron fallback).
	Gear_Engine_Sync_Engine::ensure_daily_schedule();
}
register_activation_hook( __FILE__, 'gear_engine_activate_plugin' );

/**
 * Ensure existing sites migrate to Action Scheduler recurring sync without reactivation.
 *
 * @return void
 */
function gear_engine_maybe_ensure_sync_schedule(): void {
	if ( get_transient( 'gear_engine_sync_schedule_verified' ) ) {
		return;
	}
	Gear_Engine_Sync_Engine::ensure_daily_schedule();
	set_transient( 'gear_engine_sync_schedule_verified', 1, DAY_IN_SECONDS );
}
add_action( 'admin_init', 'gear_engine_maybe_ensure_sync_schedule', 25 );

/**
 * Plugin deactivation hook callback.
 *
 * @return void
 */
function gear_engine_deactivate_plugin(): void {
	// Clear scheduled cron events.
	$timestamp = wp_next_scheduled( 'gae_daily_sync_event' );
	if ( $timestamp ) {
		wp_unschedule_event( $timestamp, 'gae_daily_sync_event' );
	}
	wp_clear_scheduled_hook( 'gae_daily_sync_event' );
	wp_clear_scheduled_hook( 'gae_sync_continue_event' );

	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( 'gae_sync_continue_event' );
		as_unschedule_all_actions( 'gae_daily_sync_event' );
	}

	delete_transient( 'gear_engine_sync_schedule_verified' );

	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'gear_engine_deactivate_plugin' );
