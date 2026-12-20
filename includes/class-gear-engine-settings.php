<?php
/**
 * Settings API Module for Gear Affiliate Engine.
 *
 * @package GearEngine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Class Gear_Engine_Settings
 *
 * Handles the administrative dashboard settings page under Settings > Gear Engine.
 */
class Gear_Engine_Settings {

	/**
	 * Settings page slug.
	 */
	public const PAGE_SLUG = 'gear-affiliate-engine';

	/**
	 * Option name storing enabled/disabled optional modules.
	 */
	public const OPTION_ACTIVE_MODULES = 'gear_engine_active_modules';

	/**
	 * Option group name.
	 */
	public const OPTION_GROUP   = 'gae_settings_group';
	public const MIN_FEED_SLOTS = 5;
	public const MAX_FEED_SLOTS = 15;

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'wp_ajax_gae_trigger_manual_sync', array( $this, 'ajax_manual_sync' ) );
		add_action( 'wp_ajax_gae_refresh_gemini_models', array( $this, 'ajax_refresh_models' ) );
		add_action( 'wp_ajax_gae_clear_all_products', array( $this, 'ajax_clear_products' ) );
		add_action( 'wp_ajax_gae_save_dashboard_filters', array( $this, 'ajax_save_filters' ) );
		add_action( 'wp_ajax_gae_test_feed_url', array( $this, 'ajax_test_feed_url' ) );
		add_action( 'wp_ajax_gae_sync_chunk', array( $this, 'ajax_sync_chunk' ) );
		add_action( 'wp_ajax_gae_preview_feed', array( $this, 'ajax_preview_feed' ) );
		add_action( 'wp_ajax_gae_queue_background_sync', array( $this, 'ajax_queue_background_sync' ) );
	}

	/**
	 * Register the dashboard settings page under Settings > Gear Engine.
	 *
	 * @return void
	 */
	public function register_settings_page(): void {
		add_options_page(
			__( 'Gear Affiliate Engine Settings', 'gear-engine' ),
			__( 'Gear Engine', 'gear-engine' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Register settings, sections, and fields using the WordPress Settings API.
	 *
	 * @return void
	 */
	public function register_settings(): void {
		// 1. Feed URLs section (5-Slot Multi-Partner Card).
		add_settings_section(
			'gae_section_feeds',
			'',
			'__return_empty_string',
			self::PAGE_SLUG
		);

		register_setting(
			self::OPTION_GROUP,
			'gae_feeds',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_feeds_table' ),
				'default'           => array(),
			)
		);

		add_settings_field(
			'gae_feeds_table',
			'',
			array( $this, 'render_feeds_table' ),
			self::PAGE_SLUG,
			'gae_section_feeds',
			array( 'class' => 'gae-feeds-table-row' )
		);

		// Keep legacy single options registered for backward compatibility.
		register_setting(
			self::OPTION_GROUP,
			'gae_adtraction_url',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_feed_url' ),
				'default'           => '',
			)
		);

		register_setting(
			self::OPTION_GROUP,
			'gae_tradetracker_url',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_feed_url' ),
				'default'           => '',
			)
		);

		// 2. Advanced Ingest Rules & Limits section.
		add_settings_section(
			'gae_section_filters',
			__( 'Advanced Ingest Rules & Limits', 'gear-engine' ),
			array( $this, 'render_filters_section_intro' ),
			self::PAGE_SLUG
		);

		// Core filter settings (registered for options persistence; UI is rendered in the interactive filter panel above).
		register_setting( self::OPTION_GROUP, 'gae_min_price', array( 'type' => 'number', 'sanitize_callback' => array( $this, 'sanitize_price' ), 'default' => 0 ) );
		register_setting( self::OPTION_GROUP, 'gae_max_price', array( 'type' => 'number', 'sanitize_callback' => array( $this, 'sanitize_price' ), 'default' => 0 ) );
		register_setting( self::OPTION_GROUP, 'gae_min_discount_pct', array( 'type' => 'number', 'sanitize_callback' => array( $this, 'sanitize_price' ), 'default' => 0 ) );
		register_setting( self::OPTION_GROUP, 'gae_only_in_stock', array( 'type' => 'boolean', 'sanitize_callback' => 'rest_sanitize_boolean', 'default' => false ) );
		register_setting( self::OPTION_GROUP, 'gae_max_items_per_sync', array( 'type' => 'integer', 'sanitize_callback' => 'absint', 'default' => 100 ) );
		register_setting( self::OPTION_GROUP, 'gae_allowed_categories', array( 'type' => 'string', 'sanitize_callback' => 'sanitize_textarea_field', 'default' => 'Tredemølle, Romaskin, Spinningsykkel, Vektstang, Vektvest, Treningsbenk, Crosstrainer, Styrkepakke' ) );
		register_setting( self::OPTION_GROUP, 'gae_excluded_keywords', array( 'type' => 'string', 'sanitize_callback' => 'sanitize_textarea_field', 'default' => 'reservedel, bruksanvisning, brukermanual, reservedeler, kabel, skrue, mutter, smøremiddel, underlagsmatte, sokker, drikkeflaske, plakat' ) );

		// Total Products Limit in Catalog (Catalog Cap).
		register_setting(
			self::OPTION_GROUP,
			'gae_max_total_products',
			array(
				'type'              => 'integer',
				'sanitize_callback' => 'absint',
				'default'           => 2500,
			)
		);

		add_settings_field(
			'gae_max_total_products',
			__( 'Total Products Limit (Catalog Cap)', 'gear-engine' ),
			array( $this, 'render_field_text' ),
			self::PAGE_SLUG,
			'gae_section_filters',
			array(
				'id'          => 'gae_max_total_products',
				'type'        => 'number',
				'step'        => '1',
				'description' => __( 'Maks antall produkter som lagres totalt i katalogen (standard 2500). Eksisterende produkter fortsetter å oppdatere priser. Sett 0 for ubegrenset.', 'gear-engine' ),
			)
		);

		// Max Feed Items to Scan per Run.
		register_setting(
			self::OPTION_GROUP,
			'gae_max_scan_items',
			array(
				'type'              => 'integer',
				'sanitize_callback' => 'absint',
				'default'           => 5000,
			)
		);

		add_settings_field(
			'gae_max_scan_items',
			__( 'Max Feed Items to Scan per Run', 'gear-engine' ),
			array( $this, 'render_field_text' ),
			self::PAGE_SLUG,
			'gae_section_filters',
			array(
				'id'          => 'gae_max_scan_items',
				'type'        => 'number',
				'step'        => '100',
				'description' => __( 'Maximum number of items to scan from each feed per sync run (default 5000). Protects against server timeouts on massive merchant feeds. Set to 0 for unlimited.', 'gear-engine' ),
			)
		);

		// Allowed Merchants Whitelist.
		register_setting(
			self::OPTION_GROUP,
			'gae_allowed_merchants',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_textarea_field',
				'default'           => '',
			)
		);

		add_settings_field(
			'gae_allowed_merchants',
			__( 'Allowed Merchants (Whitelist)', 'gear-engine' ),
			array( $this, 'render_field_textarea' ),
			self::PAGE_SLUG,
			'gae_section_filters',
			array(
				'id'          => 'gae_allowed_merchants',
				'rows'        => 2,
				'description' => __( 'Comma or newline separated merchant/brand names (e.g. GymGrossisten, XXL, Treningspartner). Leave empty to allow all merchants.', 'gear-engine' ),
			)
		);

		// Excluded Merchants Blacklist.
		register_setting(
			self::OPTION_GROUP,
			'gae_excluded_merchants',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_textarea_field',
				'default'           => '',
			)
		);

		add_settings_field(
			'gae_excluded_merchants',
			__( 'Excluded Merchants (Blacklist)', 'gear-engine' ),
			array( $this, 'render_field_textarea' ),
			self::PAGE_SLUG,
			'gae_section_filters',
			array(
				'id'          => 'gae_excluded_merchants',
				'rows'        => 2,
				'description' => __( 'Comma or newline separated merchant names to discard during sync.', 'gear-engine' ),
			)
		);

		// Required Keywords.
		register_setting(
			self::OPTION_GROUP,
			'gae_required_keywords',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_textarea_field',
				'default'           => '',
			)
		);

		add_settings_field(
			'gae_required_keywords',
			__( 'Required Keywords (Must Match At Least One)', 'gear-engine' ),
			array( $this, 'render_field_textarea' ),
			self::PAGE_SLUG,
			'gae_section_filters',
			array(
				'id'          => 'gae_required_keywords',
				'rows'        => 2,
				'description' => __( 'Comma or newline separated keywords. If set, products must contain at least one of these keywords in the title or description. Leave empty to allow all.', 'gear-engine' ),
			)
		);

		// 3. AI Provider & Models configuration (Google Gemini + Anthropic Claude).
		add_settings_section(
			'gae_section_ai',
			__( 'AI Provider & Models Configuration', 'gear-engine' ),
			array( $this, 'render_ai_section_intro' ),
			self::PAGE_SLUG
		);

		register_setting(
			self::OPTION_GROUP,
			'gear_engine_ai_provider',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_ai_provider' ),
				'default'           => 'gemini',
			)
		);

		add_settings_field(
			'gear_engine_ai_provider',
			__( 'Active AI Provider', 'gear-engine' ),
			array( $this, 'render_field_select' ),
			self::PAGE_SLUG,
			'gae_section_ai',
			array(
				'id'          => 'gear_engine_ai_provider',
				'default'     => 'gemini',
				'options'     => array(
					'gemini' => __( 'Google Gemini (AI Studio)', 'gear-engine' ),
					'claude' => __( 'Anthropic Claude', 'gear-engine' ),
				),
				'description' => __( 'Switch between Google Gemini and Anthropic Claude for Digital Fysio chat and equipment pitches.', 'gear-engine' ),
			)
		);

		register_setting(
			self::OPTION_GROUP,
			'gae_google_ai_key',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => '',
			)
		);

		add_settings_field(
			'gae_google_ai_key',
			__( 'Google AI Studio API Key', 'gear-engine' ),
			array( $this, 'render_field_text' ),
			self::PAGE_SLUG,
			'gae_section_ai',
			array(
				'id'          => 'gae_google_ai_key',
				'type'        => 'password',
				'description' => __( 'Your Gemini API key from Google AI Studio (ai.google.dev).', 'gear-engine' ),
			)
		);

		register_setting(
			self::OPTION_GROUP,
			'gae_ai_model',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => 'gemini-3.8-flash',
			)
		);

		add_settings_field(
			'gae_ai_model',
			__( 'Google Gemini Model', 'gear-engine' ),
			array( $this, 'render_field_ai_model' ),
			self::PAGE_SLUG,
			'gae_section_ai',
			array(
				'id'          => 'gae_ai_model',
				'provider'    => 'gemini',
				'default'     => 'gemini-3.8-flash',
				'placeholder' => 'e.g. gemini-3.8-flash',
				'btn_id'      => 'gae-refresh-models-btn',
				'spinner_id'  => 'gae-models-spinner',
				'status_id'   => 'gae-models-status',
				'btn_label'   => __( 'Fetch Latest Gemini Models', 'gear-engine' ),
				'description' => __( 'Select or enter the Gemini model (default: gemini-3.8-flash).', 'gear-engine' ),
			)
		);

		register_setting(
			self::OPTION_GROUP,
			'gear_engine_gemini_thinking_level',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_thinking_level' ),
				'default'           => 'LOW',
			)
		);

		add_settings_field(
			'gear_engine_gemini_thinking_level',
			__( 'Gemini Thinking Level', 'gear-engine' ),
			array( $this, 'render_field_select' ),
			self::PAGE_SLUG,
			'gae_section_ai',
			array(
				'id'          => 'gear_engine_gemini_thinking_level',
				'default'     => 'LOW',
				'options'     => array(
					'LOW'    => __( 'LOW — Fastest response time (Recommended for chat)', 'gear-engine' ),
					'MEDIUM' => __( 'MEDIUM — Balanced reasoning depth', 'gear-engine' ),
					'HIGH'   => __( 'HIGH — Maximum clinical reasoning (Slower)', 'gear-engine' ),
				),
				'description' => __( 'Controls reasoning depth for Gemini 3.x models. LOW is strongly recommended for responsive non-streaming chat.', 'gear-engine' ),
			)
		);

		register_setting(
			self::OPTION_GROUP,
			'gear_engine_anthropic_key',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => '',
			)
		);

		add_settings_field(
			'gear_engine_anthropic_key',
			__( 'Anthropic Claude API Key', 'gear-engine' ),
			array( $this, 'render_field_text' ),
			self::PAGE_SLUG,
			'gae_section_ai',
			array(
				'id'          => 'gear_engine_anthropic_key',
				'type'        => 'password',
				'description' => __( 'Your Anthropic API key from console.anthropic.com (optional unless Claude is selected or used as failover).', 'gear-engine' ),
			)
		);

		register_setting(
			self::OPTION_GROUP,
			'gear_engine_anthropic_model',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => 'claude-haiku-5-5',
			)
		);

		add_settings_field(
			'gear_engine_anthropic_model',
			__( 'Anthropic Claude Model', 'gear-engine' ),
			array( $this, 'render_field_ai_model' ),
			self::PAGE_SLUG,
			'gae_section_ai',
			array(
				'id'          => 'gear_engine_anthropic_model',
				'provider'    => 'claude',
				'default'     => 'claude-haiku-5-5',
				'placeholder' => 'e.g. claude-haiku-5-5',
				'btn_id'      => 'gae-refresh-claude-models-btn',
				'spinner_id'  => 'gae-claude-models-spinner',
				'status_id'   => 'gae-claude-models-status',
				'btn_label'   => __( 'Fetch Latest Claude Models', 'gear-engine' ),
				'description' => __( 'Select or enter the Claude model (default: claude-haiku-5-5 for low-latency chat).', 'gear-engine' ),
			)
		);

		register_setting(
			self::OPTION_GROUP,
			'gear_engine_claude_effort',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_claude_effort' ),
				'default'           => 'low',
			)
		);

		add_settings_field(
			'gear_engine_claude_effort',
			__( 'Claude Effort (Thinking)', 'gear-engine' ),
			array( $this, 'render_field_select' ),
			self::PAGE_SLUG,
			'gae_section_ai',
			array(
				'id'          => 'gear_engine_claude_effort',
				'default'     => 'low',
				'options'     => array(
					'low'    => __( 'low — Fastest & lowest cost (Recommended for chat)', 'gear-engine' ),
					'medium' => __( 'medium — Balanced adaptive thinking', 'gear-engine' ),
					'high'   => __( 'high — Deepest reasoning (Higher latency & cost)', 'gear-engine' ),
				),
				'description' => __( 'Controls adaptive thinking effort for Claude 5.x models (e.g. claude-haiku-5-5) via output_config.effort.', 'gear-engine' ),
			)
		);

		register_setting(
			self::OPTION_GROUP,
			'gear_engine_ai_failover',
			array(
				'type'              => 'boolean',
				'sanitize_callback' => 'rest_sanitize_boolean',
				'default'           => true,
			)
		);

		add_settings_field(
			'gear_engine_ai_failover',
			__( 'Automatic Provider Failover', 'gear-engine' ),
			array( $this, 'render_field_checkbox' ),
			self::PAGE_SLUG,
			'gae_section_ai',
			array(
				'id'          => 'gear_engine_ai_failover',
				'label'       => __( 'Fail over to the backup provider if the active provider times out or returns 429/5xx (requires both API keys).', 'gear-engine' ),
				'description' => __( 'Keeps Digital Fysio online during temporary Google or Anthropic outages.', 'gear-engine' ),
			)
		);

		register_setting(
			self::OPTION_GROUP,
			'gae_google_places_key',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => '',
			)
		);

		add_settings_field(
			'gae_google_places_key',
			__( 'Google Places API Key', 'gear-engine' ),
			array( $this, 'render_field_text' ),
			self::PAGE_SLUG,
			'gae_section_ai',
			array(
				'id'          => 'gae_google_places_key',
				'type'        => 'password',
				'description' => __( 'Required for local clinic and physiotherapist lookups via Google Places API (New).', 'gear-engine' ),
			)
		);

		register_setting(
			self::OPTION_GROUP,
			'gae_physio_custom_prompt',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'wp_kses_post',
				'default'           => '',
			)
		);

		add_settings_field(
			'gae_physio_custom_prompt',
			__( 'Custom Physio Advisor Prompt', 'gear-engine' ),
			array( $this, 'render_field_textarea' ),
			self::PAGE_SLUG,
			'gae_section_ai',
			array(
				'id'          => 'gae_physio_custom_prompt',
				'rows'        => 6,
				'description' => __( 'Optional override for the AI Physio Advisor system instructions. Leave blank to use default clinical protocol prompt.', 'gear-engine' ),
			)
		);

		register_setting(
			self::OPTION_GROUP,
			'gear_engine_disable_general_exercises',
			array(
				'type'              => 'boolean',
				'sanitize_callback' => 'rest_sanitize_boolean',
				'default'           => false,
			)
		);

		register_setting(
			self::OPTION_GROUP,
			'gear_engine_enable_protocols',
			array(
				'type'              => 'boolean',
				'sanitize_callback' => 'rest_sanitize_boolean',
				'default'           => false,
			)
		);

		add_settings_field(
			'gear_engine_enable_protocols',
			__( 'Clinical protocols (advanced)', 'gear-engine' ),
			array( $this, 'render_field_checkbox' ),
			self::PAGE_SLUG,
			'gae_section_ai',
			array(
				'id'          => 'gear_engine_enable_protocols',
				'label'       => __( 'Enable hand-picked protocols', 'gear-engine' ),
				'description' => __( 'Optional. Adds a Protocols screen where you can define fixed exercise sets per condition. Leave off to let the chat choose from rated exercises by body area and "Good for" conditions.', 'gear-engine' ),
			)
		);

		add_settings_field(
			'gear_engine_disable_general_exercises',
			__( 'Exercise suggestions without a protocol', 'gear-engine' ),
			array( $this, 'render_field_checkbox' ),
			self::PAGE_SLUG,
			'gae_section_ai',
			array(
				'id'          => 'gear_engine_disable_general_exercises',
				'label'       => __( 'Disable general suggestions', 'gear-engine' ),
				'description' => __( 'When checked, the chat only suggests exercises from Approved protocols. Otherwise it may choose from Low and Moderate risk exercises for the body area and labels them as general guidance.', 'gear-engine' ),
			)
		);

		register_setting(
			self::OPTION_GROUP,
			self::OPTION_ACTIVE_MODULES,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_active_modules' ),
				'default'           => self::get_default_active_modules(),
			)
		);
	}

	/**
	 * Default active state for toggleable feature modules.
	 *
	 * Core (feed sync, exercise_gear CPT, Gear Picker, Omnisearch + product modal)
	 * is always active regardless of these flags.
	 *
	 * @return array<string, bool>
	 */
	public static function get_default_active_modules(): array {
		return array(
			'price_comparison' => true,
			'triage'           => true,
			'protocols'        => true,
			'physio_chat'      => true,
		);
	}

	/**
	 * Get normalized active states for toggleable modules.
	 *
	 * @return array<string, bool>
	 */
	public static function get_active_modules(): array {
		$defaults = self::get_default_active_modules();
		$saved    = get_option( self::OPTION_ACTIVE_MODULES, false );
		if ( ! is_array( $saved ) ) {
			return $defaults;
		}
		$resolved = array();
		foreach ( $defaults as $key => $default_val ) {
			$resolved[ $key ] = ! empty( $saved[ $key ] );
		}
		return $resolved;
	}

	/**
	 * Check whether an optional feature module is enabled.
	 *
	 * @param string $module_key One of price_comparison, triage, protocols, physio_chat.
	 * @return bool
	 */
	public static function is_module_enabled( string $module_key ): bool {
		$active  = self::get_active_modules();
		$enabled = $active[ $module_key ] ?? true;
		return (bool) apply_filters( 'gear_engine_is_module_enabled', $enabled, $module_key );
	}

	/**
	 * Sanitize active modules option array and flush search index caches.
	 *
	 * @param mixed $value Submitted option value.
	 * @return array<string, int>
	 */
	public function sanitize_active_modules( $value ): array {
		$input = is_array( $value ) ? $value : array();
		$clean = array( '_saved' => 1 );
		foreach ( array_keys( self::get_default_active_modules() ) as $key ) {
			$clean[ $key ] = ! empty( $input[ $key ] ) ? 1 : 0;
		}
		if ( class_exists( 'Gear_Engine_Price_Comparison' ) && method_exists( 'Gear_Engine_Price_Comparison', 'flush_cache' ) ) {
			Gear_Engine_Price_Comparison::flush_cache();
		}
		return $clean;
	}

	/**
	 * Filter default module class list based on saved module toggles.
	 *
	 * Note: Gear_Engine_Price_Comparison stays loaded because it owns Omnisearch,
	 * the product detail modal, and Gear_Engine_Price_Comparison::get_feed().
	 *
	 * @param string[] $classes Module class names.
	 * @return string[]
	 */
	public static function filter_active_module_classes( array $classes ): array {
		$triage_on    = self::is_module_enabled( 'triage' );
		$protocols_on = self::is_module_enabled( 'protocols' );
		$chat_on      = self::is_module_enabled( 'physio_chat' );

		$disabled = array();
		if ( ! $triage_on ) {
			$disabled['Gear_Engine_Triage'] = true;
		}
		if ( ! $protocols_on ) {
			$disabled['Gear_Engine_Protocol_Viewer']   = true;
			$disabled['Gear_Engine_Protocol_Manager']  = true;
			$disabled['Gear_Engine_Protocol_Autofill'] = true;
			$disabled['Gear_Engine_Coverage_Report']   = true;
			$disabled['Gear_Engine_Rehab_Setup']       = true;
			$disabled['Gear_Engine_Exercise_Importer'] = true;
			$disabled['Gear_Engine_Starter_Rehab']     = true;
			if ( ! $chat_on ) {
				$disabled['Gear_Engine_Exercises_CPT'] = true;
				$disabled['Gear_Engine_Protocols']     = true;
			}
		}
		if ( ! $chat_on ) {
			$disabled['Gear_Engine_Physio_Chat']        = true;
			$disabled['Gear_Engine_Exercise_Selection'] = true;
			$disabled['Gear_Engine_AI_API']             = true;
		}

		if ( empty( $disabled ) ) {
			return $classes;
		}

		return array_values(
			array_filter(
				$classes,
				static function ( string $class_name ) use ( $disabled ): bool {
					return ! isset( $disabled[ $class_name ] );
				}
			)
		);
	}

	/**
	 * Sanitize feed URL, ensuring HTML entities like &amp; are decoded and whitespace trimmed.
	 *
	 * @param mixed $value Input value.
	 * @return string
	 */
	public function sanitize_feed_url( $value ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$url       = html_entity_decode( trim( (string) $value ), ENT_QUOTES, 'UTF-8' );
		$url       = str_replace( '&amp;', '&', $url );
		$sanitized = esc_url_raw( $url, array( 'http', 'https' ) );
		if ( ! preg_match( '#^https?://#i', $sanitized ) ) {
			return '';
		}
		return $sanitized;
	}

	/**
	 * Sanitize price value.
	 *
	 * @param mixed $value Input value.
	 * @return float
	 */
	public function sanitize_price( $value ): float {
		return max( 0.0, floatval( $value ) );
	}

	/**
	 * Retrieve the 5 feed slots (padded to 5).
	 *
	 * Migrates legacy single options if gae_feeds is empty.
	 *
	 * @return array<int, array{name: string, network: string, url: string, enabled: int}>
	 */
	public static function get_feed_slots(): array {
		$saved = get_option( 'gae_feeds', array() );

		if ( empty( $saved ) || ! is_array( $saved ) ) {
			$legacy_adtraction   = (string) get_option( 'gae_adtraction_url', '' );
			$legacy_tradetracker = (string) get_option( 'gae_tradetracker_url', '' );

			$saved = array();
			if ( ! empty( $legacy_adtraction ) ) {
				$saved[] = array(
					'name'     => 'Adtraction Partner 1',
					'network'  => 'Adtraction',
					'url'      => $legacy_adtraction,
					'enabled'  => 1,
					'mode'     => 'filtered',
					'keywords' => '',
				);
			}
			if ( ! empty( $legacy_tradetracker ) ) {
				$saved[] = array(
					'name'     => 'TradeTracker Partner 1',
					'network'  => 'TradeTracker',
					'url'      => $legacy_tradetracker,
					'enabled'  => 1,
					'mode'     => 'filtered',
					'keywords' => '',
				);
			}
		}

		$slot_count = max( self::MIN_FEED_SLOTS, min( self::MAX_FEED_SLOTS, count( $saved ) ) );
		$slots      = array();
		for ( $i = 0; $i < $slot_count; $i++ ) {
			if ( isset( $saved[ $i ] ) && is_array( $saved[ $i ] ) ) {
				$slots[ $i ] = array(
					'name'    => (string) ( $saved[ $i ]['name'] ?? '' ),
					'network' => (string) ( $saved[ $i ]['network'] ?? 'Adtraction' ),
					'url'     => (string) ( $saved[ $i ]['url'] ?? '' ),
					'enabled'  => ! empty( $saved[ $i ]['enabled'] ) ? 1 : 0,
					'mode'     => in_array( (string) ( $saved[ $i ]['mode'] ?? '' ), array( 'all', 'filtered' ), true ) ? (string) $saved[ $i ]['mode'] : 'filtered',
					'keywords' => (string) ( $saved[ $i ]['keywords'] ?? '' ),
				);
			} else {
				$slots[ $i ] = array(
					'name'    => '',
					'network' => 'Adtraction',
					'url'     => '',
					'enabled'  => 0,
					'mode'     => 'all',
					'keywords' => '',
				);
			}
		}

		return $slots;
	}

	/**
	 * Sanitize the 5-slot feeds table array.
	 *
	 * @param mixed $input Raw POST array.
	 * @return array<int, array{name: string, network: string, url: string, enabled: int}>
	 */
	public function sanitize_feeds_table( $input ): array {
		if ( ! is_array( $input ) ) {
			return array();
		}

		$sanitized = array();
		$count     = 0;

		foreach ( $input as $slot ) {
			if ( $count >= self::MAX_FEED_SLOTS || ! is_array( $slot ) ) {
				break;
			}

			$url     = $this->sanitize_feed_url( (string) ( $slot['url'] ?? '' ) );
			$name    = sanitize_text_field( (string) ( $slot['name'] ?? '' ) );
			$network = sanitize_text_field( (string) ( $slot['network'] ?? 'Adtraction' ) );
			$enabled  = ! empty( $slot['enabled'] ) ? 1 : 0;
			$raw_mode = strtolower( sanitize_key( (string) ( $slot['mode'] ?? 'filtered' ) ) );
			$mode     = in_array( $raw_mode, array( 'all', 'filtered' ), true ) ? $raw_mode : 'filtered';
			$keywords = sanitize_text_field( (string) ( $slot['keywords'] ?? '' ) );
			if ( '' === $url && '' === $name && 0 === $enabled ) {
				continue;
			}

			if ( ! in_array( $network, array( 'Adtraction', 'TradeTracker', 'TradeDoubler', 'Addrevenue', 'Generic' ), true ) ) {
				$network = 'Adtraction';
			}

			$sanitized[] = array(
				'name'    => $name,
				'network' => $network,
				'url'     => $url,
				'enabled'  => $enabled,
				'mode'     => $mode,
				'keywords' => $keywords,
			);

			$count++;
		}

		return $sanitized;
	}

	/**
	 * Render the 5-slot feeds table as a modern full-width card.
	 *
	 * @return void
	 */
	public function render_feeds_table(): void {
		$slots      = self::get_feed_slots();
		$feed_stats = get_option( 'gae_feed_stats', array() );
		if ( ! is_array( $feed_stats ) ) {
			$feed_stats = array();
		}
		for ( $pad_i = count( $slots ); $pad_i < self::MAX_FEED_SLOTS; $pad_i++ ) {
			$slots[ $pad_i ] = array(
				'name'     => '',
				'network'  => 'Adtraction',
				'url'      => '',
				'enabled'  => 0,
				'mode'     => 'all',
				'keywords' => '',
			);
		}
		$active_count = 0;
		$placeholders = array(
			'e.g. Gymgrossisten (Adtraction)',
			'e.g. XXL Sport (Adtraction)',
			'e.g. Treningspartner (TradeTracker)',
			'e.g. Outnorth (Adtraction)',
			'e.g. Intersport (Generic)',
		);

		foreach ( $slots as $slot ) {
			if ( ! empty( $slot['enabled'] ) && ! empty( $slot['url'] ) ) {
				$active_count++;
			}
		}

		$visible_count = 0;
		foreach ( $slots as $i => $slot ) {
			$has_data   = ! empty( $slot['url'] ) || ! empty( $slot['name'] );
			$is_visible = ( 0 === $i ) || $has_data || ! empty( $slot['enabled'] );
			if ( $is_visible ) {
				$visible_count++;
			}
		}
		?>
		<div class="gae-admin-card gae-feeds-card">
			<div class="gae-feeds-card-header">
				<div class="gae-feeds-card-title">
					<span class="dashicons dashicons-rss"></span>
					<div>
						<h3><?php esc_html_e( 'Partnerfeeder (opptil 15 feeds)', 'gear-engine' ); ?></h3>
						<p class="description">
							<?php esc_html_e( 'Velg «Alt utstyr» for rene trenings-/rehab-butikker (Treningspartner, Sportgymbutikken), eller «Kun utvalgte kategorier» for apotek og varehus (Farmasiet, XXL).', 'gear-engine' ); ?>
						</p>
					</div>
				</div>
				<div class="gae-feeds-card-badge">
					<span class="gae-feed-active-counter" id="gae-feed-active-badge">
						<?php printf( esc_html__( '%d aktiv(e) av %d', 'gear-engine' ), $active_count, count( $slots ) ); ?>
					</span>
				</div>
			</div>

			<div class="gae-feeds-table-wrap">
				<table class="widefat fixed gae-feeds-table">
					<thead>
						<tr>
							<th style="width: 115px;"><?php esc_html_e( 'Status', 'gear-engine' ); ?></th>
							<th style="width: 180px;"><?php esc_html_e( 'Partnernavn', 'gear-engine' ); ?></th>
							<th style="width: 130px;"><?php esc_html_e( 'Nettverk', 'gear-engine' ); ?></th>
							<th style="width: 175px;"><?php esc_html_e( 'Importmodus', 'gear-engine' ); ?></th>
							<th><?php esc_html_e( 'Feed-URL (XML, JSON, GZIP)', 'gear-engine' ); ?></th>
							<th style="width: 245px; text-align: right;"><?php esc_html_e( 'Handlinger', 'gear-engine' ); ?></th>
						</tr>
					</thead>
					<tbody id="gae-feeds-tbody">
						<?php
						foreach ( $slots as $i => $slot ) :
							$has_data   = ! empty( $slot['url'] ) || ! empty( $slot['name'] );
							$is_visible = ( 0 === $i ) || $has_data || ! empty( $slot['enabled'] );
							$slot_mode     = in_array( (string) ( $slot['mode'] ?? '' ), array( 'all', 'filtered' ), true ) ? (string) $slot['mode'] : 'filtered';
							$slot_keywords = (string) ( $slot['keywords'] ?? '' );
							$slot_label    = '' !== trim( (string) $slot['name'] ) ? trim( (string) $slot['name'] ) : sprintf( '%s #%d', (string) $slot['network'], (int) $i + 1 );
							$slot_stat     = isset( $feed_stats[ $slot_label ] ) && is_array( $feed_stats[ $slot_label ] ) ? $feed_stats[ $slot_label ] : array();
							$row_class     = 'gae-feed-row' . ( ! $is_visible ? ' gae-slot-hidden' : '' ) . ( empty( $slot['enabled'] ) ? ' is-paused' : '' );
							?>
							<tr class="<?php echo esc_attr( $row_class ); ?>" data-slot="<?php echo (int) $i; ?>">
								<td style="vertical-align: middle;">
									<div class="gae-switch-wrap">
										<label class="gae-switch" title="<?php esc_attr_e( 'Toggle Feed Active/Paused', 'gear-engine' ); ?>">
											<input type="checkbox" name="gae_feeds[<?php echo (int) $i; ?>][enabled]" class="gae-feed-enabled-toggle" value="1" <?php checked( $slot['enabled'], 1 ); ?> />
											<span class="gae-slider"></span>
										</label>
										<span class="gae-status-pill <?php echo ! empty( $slot['enabled'] ) ? 'is-active' : 'is-paused'; ?>">
											<?php echo ! empty( $slot['enabled'] ) ? esc_html__( 'Aktiv', 'gear-engine' ) : esc_html__( 'Pauset', 'gear-engine' ); ?>
										</span>
									</div>
								</td>
								<td>
									<input type="text" name="gae_feeds[<?php echo (int) $i; ?>][name]" value="<?php echo esc_attr( $slot['name'] ); ?>" placeholder="<?php echo esc_attr( $placeholders[ $i ] ?? sprintf( 'Feed #%d', $i + 1 ) ); ?>" class="regular-text gae-feed-name-input" style="width: 100%;" />
								</td>
								<td>
									<select name="gae_feeds[<?php echo (int) $i; ?>][network]" class="gae-network-select" style="width: 100%;">
										<option value="Adtraction" <?php selected( $slot['network'], 'Adtraction' ); ?>>Adtraction</option>
										<option value="TradeTracker" <?php selected( $slot['network'], 'TradeTracker' ); ?>>TradeTracker</option>
										<option value="TradeDoubler" <?php selected( $slot['network'], 'TradeDoubler' ); ?>>TradeDoubler</option>
										<option value="Addrevenue" <?php selected( $slot['network'], 'Addrevenue' ); ?>>Addrevenue</option>
										<option value="Generic" <?php selected( $slot['network'], 'Generic' ); ?>><?php esc_html_e( 'Generic / Other', 'gear-engine' ); ?></option>
									</select>
								</td>
								<td>
									<select name="gae_feeds[<?php echo (int) $i; ?>][mode]" class="gae-mode-select" style="width: 100%;" title="<?php esc_attr_e( 'Alt utstyr = spesialistbutikk (hopp over kategorikrav). Kun utvalgte kategorier = apotek/varehus.', 'gear-engine' ); ?>">
										<option value="all" <?php selected( $slot_mode, 'all' ); ?>><?php esc_html_e( 'Alt utstyr (spesialist)', 'gear-engine' ); ?></option>
										<option value="filtered" <?php selected( $slot_mode, 'filtered' ); ?>><?php esc_html_e( 'Kun utvalgte kategorier', 'gear-engine' ); ?></option>
									</select>
									<input type="text" name="gae_feeds[<?php echo (int) $i; ?>][keywords]" value="<?php echo esc_attr( $slot_keywords ); ?>" placeholder="<?php esc_attr_e( 'Ekstra nøkkelord (valgfritt)...', 'gear-engine' ); ?>" class="gae-feed-keywords-input <?php echo 'filtered' === $slot_mode ? '' : 'is-hidden'; ?>" style="width: 100%; margin-top: 4px; font-size: 11px; height: 26px;" />
								</td>
								<td>
									<div class="gae-url-col">
										<input type="url" name="gae_feeds[<?php echo (int) $i; ?>][url]" value="<?php echo esc_attr( $slot['url'] ); ?>" placeholder="https://..." class="large-text gae-feed-url-input" style="width: 100%;" />
										<div class="gae-feed-meta-row">
											<?php if ( ! empty( $slot_stat['last_synced'] ) ) : ?>
												<span class="gae-feed-stat-badge <?php echo ! empty( $slot_stat['last_error'] ) ? 'has-error' : ''; ?>">
													<?php
													printf(
														/* translators: 1: synced timestamp, 2: inserted count, 3: updated count */
														esc_html__( 'Sist synk: %1$s · +%2$d nye · %3$d oppdatert', 'gear-engine' ),
														esc_html( (string) $slot_stat['last_synced'] ),
														absint( $slot_stat['inserted'] ?? 0 ),
														absint( $slot_stat['updated'] ?? 0 )
													);
													?>
												</span>
											<?php endif; ?>
										</div>
										<div class="gae-feed-test-result"></div>
									</div>
								</td>
								<td style="text-align: right; vertical-align: middle;">
									<div class="gae-row-actions">
										<button type="button" class="button button-small gae-sync-single-feed-btn" title="<?php esc_attr_e( 'Synkroniser bare denne feeden', 'gear-engine' ); ?>">
											<span class="dashicons dashicons-update" style="font-size:14px; width:14px; height:14px; vertical-align:middle;"></span>
											<?php esc_html_e( 'Synk', 'gear-engine' ); ?>
										</button>
										<button type="button" class="button button-small gae-preview-feed-btn" title="<?php esc_attr_e( 'Forhåndsvis hva som matcher uten å lagre', 'gear-engine' ); ?>">
											<span class="dashicons dashicons-visibility" style="font-size:14px; width:14px; height:14px; vertical-align:middle;"></span>
											<?php esc_html_e( 'Forhåndsvis', 'gear-engine' ); ?>
										</button>
										<button type="button" class="button button-small gae-test-feed-btn" title="<?php esc_attr_e( 'Test connection to this feed URL', 'gear-engine' ); ?>">
											<span class="dashicons dashicons-rest-api" style="font-size:14px; width:14px; height:14px; vertical-align:middle;"></span>
											<?php esc_html_e( 'Test', 'gear-engine' ); ?>
										</button>
										<button type="button" class="button button-small button-link-delete gae-remove-feed-btn" title="<?php esc_attr_e( 'Clear / remove this feed slot', 'gear-engine' ); ?>">
											<span class="dashicons dashicons-trash" style="font-size:14px; width:14px; height:14px; vertical-align:middle;"></span>
										</button>
									</div>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>

			<div class="gae-feeds-card-footer">
				<button type="button" id="gae-add-feed-btn" class="button button-secondary" <?php disabled( $visible_count >= self::MAX_FEED_SLOTS ); ?>>
					<span class="dashicons dashicons-plus-alt2"></span>
					<span class="gae-add-feed-text">
						<?php
						$remaining = max( 0, self::MAX_FEED_SLOTS - $visible_count );
						if ( $remaining > 0 ) {
							printf( esc_html__( 'Legg til partnerfeed (%d ledige plasser)', 'gear-engine' ), $remaining );
						} else {
							esc_html_e( 'Alle 15 feedplasser er i bruk', 'gear-engine' );
						}
						?>
					</span>
				</button>
				<p class="description" style="margin: 0; font-size: 12px; color: #64748b;">
					<?php esc_html_e( 'Lim inn en Adtraction-, TradeTracker-, TradeDoubler- eller Addrevenue-URL for automatisk gjenkjenning. Aktive feeder synkroniseres automatisk daglig.', 'gear-engine' ); ?>
				</p>
		</div>
		<div id="gae-preview-panel" class="gae-admin-card gae-preview-panel" style="display:none;"></div>
		<div class="gae-legacy-end-spacer" style="display:none;"></div>
		<?php
	}

	/**
	 * Section intro: Feeds.
	 */
	public function render_feeds_section_intro(): void {
		// Handled directly inside render_feeds_table card header.
	}

	/**
	 * AJAX handler to test connection and probe format of a feed URL.
	 *
	 * @return void
	 */
	public function ajax_test_feed_url(): void {
		check_ajax_referer( 'gae_manual_sync_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'gear-engine' ) ), 403 );
		}

		$url = Gear_Engine_Sync_Engine::normalize_feed_url( $this->sanitize_feed_url( wp_unslash( $_POST['url'] ?? '' ) ) );
		// Adtraction zip=1 -> zip=0 normalization is handled by Gear_Engine_Sync_Engine::normalize_feed_url().
		$url = str_replace( '&amp;', '&', $url );

		if ( empty( $url ) || ! preg_match( '#^https?://#i', $url ) ) {
			wp_send_json_error( array( 'message' => __( 'Please enter a valid HTTP or HTTPS feed URL.', 'gear-engine' ) ) );
			return;
		}

		// Perform a safe, capped lightweight probe request (first 8KB–16KB) using range header + limit_response_size.
		$base_probe_args = array(
			'timeout'             => 15,
			'limit_response_size' => 16384,
			'sslverify'           => (bool) apply_filters( 'gear_engine_http_sslverify', true, $url ),
			'user-agent'          => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
		);
		$probe_args      = $base_probe_args;
		$probe_args['headers'] = array( 'Range' => 'bytes=0-8191' );
		$response              = function_exists( 'wp_safe_remote_get' ) ? wp_safe_remote_get( $url, $probe_args ) : wp_remote_get( $url, $probe_args );

		// Some feed servers reject byte-range requests with 400/416/501; retry once without Range.
		if ( ! is_wp_error( $response ) && in_array( (int) wp_remote_retrieve_response_code( $response ), array( 400, 416, 501 ), true ) ) {
			$response = function_exists( 'wp_safe_remote_get' ) ? wp_safe_remote_get( $url, $base_probe_args ) : wp_remote_get( $url, $base_probe_args );
		}

		if ( is_wp_error( $response ) ) {
			wp_send_json_error( array( 'message' => sprintf( __( 'Connection failed: %s', 'gear-engine' ), $response->get_error_message() ) ) );
			return;
		}

		$code = wp_remote_retrieve_response_code( $response );
		if ( 200 !== (int) $code && 206 !== (int) $code ) {
			wp_send_json_error( array( 'message' => sprintf( __( 'HTTP Error %d returned by feed server.', 'gear-engine' ), $code ) ) );
			return;
		}

		$body = wp_remote_retrieve_body( $response );
		if ( strlen( $body ) >= 4 && "PK\x03\x04" === substr( $body, 0, 4 ) ) {
			wp_send_json_error( array( 'message' => __( 'ZIP-arkiv (.zip) støttes ikke direkte. Bruk XML, JSON eller GZIP (.gz) – f.eks. zip=0 i URL-en.', 'gear-engine' ) ) );
			return;
		}
		$is_gz  = ( strlen( $body ) >= 2 && "\x1f\x8b" === substr( $body, 0, 2 ) );
		$format = 'XML';
		$sample = $body;

		if ( $is_gz ) {
			$uncompressed = function_exists( 'gzdecode' ) ? @gzdecode( $body ) : false;
			if ( ( false === $uncompressed || '' === trim( $uncompressed ) ) && function_exists( 'inflate_init' ) && function_exists( 'inflate_add' ) ) {
				$ctx = @inflate_init( ZLIB_ENCODING_GZIP );
				if ( false !== $ctx ) {
					$partial = @inflate_add( $ctx, $body );
					if ( false !== $partial && '' !== trim( $partial ) ) {
						$uncompressed = $partial;
					}
				}
			}
			if ( false !== $uncompressed && '' !== trim( $uncompressed ) ) {
				$sample = $uncompressed;
			}
		}

		$sample_trimmed = ltrim( $sample );
		if ( '' !== $sample_trimmed && preg_match( '/^<(?:!doctype\s+html|html\b)/i', $sample_trimmed ) ) {
			wp_send_json_error( array( 'message' => __( 'Serveren svarte med en HTML-side i stedet for XML/JSON-feed (sjekk URL, token eller tilgang).', 'gear-engine' ) ) );
			return;
		}
		if ( ! empty( $sample_trimmed ) && in_array( $sample_trimmed[0], array( '{', '[' ), true ) ) {
			$format = 'JSON';
		}

		$info = sprintf( 'HTTP %d · %s%s (Connected)', $code, $format, $is_gz ? ' GZIP' : '' );
		wp_send_json_success( array( 'message' => $info, 'format' => $format, 'is_gzip' => $is_gz ) );
	}

	/**
	 * Section intro: Filters.
	 */
	public function render_filters_section_intro(): void {
		echo '<p class="description">' . esc_html__( 'Configure catalog limits and merchant filtering rules. Product categories, prices, stock requirements, and blocked keywords are managed in the interactive filter panel above.', 'gear-engine' ) . '</p>';
	}

	/**
	 * Section intro: AI.
	 */
	public function render_ai_section_intro(): void {
		echo '<p class="description">' . esc_html__( 'Configures Google AI Studio (Gemini) API for the "Utstyrsvelger" quiz and product recommendation pitches. Responses are cached with multi-variant 30-day transient caching to minimize API costs.', 'gear-engine' ) . '</p>';
	}

	/**
	 * Render standard text/password/number field.
	 *
	 * @param array<string, mixed> $args Field arguments.
	 */
	public function render_field_text( array $args ): void {
		$id          = $args['id'];
		$type        = $args['type'] ?? 'text';
		$step        = $args['step'] ?? null;
		$value       = get_option( $id, '' );
		$description = $args['description'] ?? '';

		$step_attr = $step ? ' step="' . esc_attr( $step ) . '"' : '';

		printf(
			'<input type="%s" id="%s" name="%s" value="%s" class="regular-text"%s />',
			esc_attr( $type ),
			esc_attr( $id ),
			esc_attr( $id ),
			esc_attr( (string) $value ),
			$step_attr // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		);

		if ( ! empty( $description ) ) {
			printf( '<p class="description">%s</p>', esc_html( $description ) );
		}
	}

	/**
	 * Render textarea field.
	 *
	 * @param array<string, mixed> $args Field arguments.
	 */
	public function render_field_textarea( array $args ): void {
		$id          = $args['id'];
		$rows        = $args['rows'] ?? 4;
		$value       = get_option( $id, '' );
		$description = $args['description'] ?? '';

		printf(
			'<textarea id="%s" name="%s" rows="%d" class="large-text code">%s</textarea>',
			esc_attr( $id ),
			esc_attr( $id ),
			absint( $rows ),
			esc_textarea( (string) $value )
		);

		if ( ! empty( $description ) ) {
			printf( '<p class="description">%s</p>', esc_html( $description ) );
		}
	}

	/**
	 * Render checkbox field.
	 *
	 * @param array<string, mixed> $args Field arguments.
	 */
	public function render_field_checkbox( array $args ): void {
		$id          = $args['id'];
		$value       = (bool) get_option( $id, false );
		$label       = $args['label'] ?? '';
		$description = $args['description'] ?? '';

		printf(
			'<label for="%s"><input type="checkbox" id="%s" name="%s" value="1"%s /> %s</label>',
			esc_attr( $id ),
			esc_attr( $id ),
			esc_attr( $id ),
			checked( $value, true, false ),
			esc_html( $label )
		);

		if ( ! empty( $description ) ) {
			printf( '<p class="description">%s</p>', esc_html( $description ) );
		}
	}

	/**
	 * Sanitize active AI provider slug.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public function sanitize_ai_provider( $value ): string {
		$val = is_scalar( $value ) ? sanitize_key( (string) $value ) : 'gemini';
		return in_array( $val, array( 'gemini', 'claude' ), true ) ? $val : 'gemini';
	}

	/**
	 * Sanitize Gemini thinking level.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public function sanitize_thinking_level( $value ): string {
		$val = is_scalar( $value ) ? strtoupper( sanitize_text_field( (string) $value ) ) : 'LOW';
		return in_array( $val, array( 'LOW', 'MEDIUM', 'HIGH' ), true ) ? $val : 'LOW';
	}

	/**
	 * Sanitize Claude adaptive thinking effort level.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public function sanitize_claude_effort( $value ): string {
		$val = is_scalar( $value ) ? strtolower( sanitize_text_field( (string) $value ) ) : 'low';
		return in_array( $val, array( 'low', 'medium', 'high' ), true ) ? $val : 'low';
	}

	/**
	 * Render a generic select field.
	 *
	 * @param array<string, mixed> $args Field arguments.
	 */
	public function render_field_select( array $args ): void {
		$id          = (string) $args['id'];
		$default     = (string) ( $args['default'] ?? '' );
		$value       = (string) get_option( $id, $default );
		$options     = (array) ( $args['options'] ?? array() );
		$description = (string) ( $args['description'] ?? '' );

		echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $id ) . '" class="regular-text">';
		foreach ( $options as $opt_val => $opt_label ) {
			printf(
				'<option value="%s"%s>%s</option>',
				esc_attr( (string) $opt_val ),
				selected( $value, (string) $opt_val, false ),
				esc_html( (string) $opt_label )
			);
		}
		echo '</select>';

		if ( '' !== $description ) {
			printf( '<p class="description">%s</p>', esc_html( $description ) );
		}
	}

	/**
	 * Render AI model selector with live provider model discovery and custom option.
	 *
	 * @param array<string, mixed> $args Field arguments.
	 */
	public function render_field_ai_model( array $args ): void {
		$id          = (string) $args['id'];
		$provider    = (string) ( $args['provider'] ?? 'gemini' );
		$default     = (string) ( $args['default'] ?? 'gemini-3.8-flash' );
		$placeholder = (string) ( $args['placeholder'] ?? 'e.g. gemini-3.8-flash' );
		$btn_id      = (string) ( $args['btn_id'] ?? 'gae-refresh-models-btn' );
		$spinner_id  = (string) ( $args['spinner_id'] ?? 'gae-models-spinner' );
		$status_id   = (string) ( $args['status_id'] ?? 'gae-models-status' );
		$btn_label   = (string) ( $args['btn_label'] ?? __( 'Fetch Latest Models', 'gear-engine' ) );
		$value       = (string) get_option( $id, $default );
		$description = (string) ( $args['description'] ?? '' );

		$models    = Gear_Engine_AI_Client::get_available_models( $provider );
		$is_custom = ! array_key_exists( $value, $models ) && ! empty( $value );

		echo '<div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">';
		echo '<select id="' . esc_attr( $id ) . '_select" onchange="gaeToggleModelInput(\'' . esc_js( $id ) . '\', this.value);" class="regular-text">';
		foreach ( $models as $model_key => $model_label ) {
			printf(
				'<option value="%s"%s>%s</option>',
				esc_attr( $model_key ),
				selected( $value, $model_key, false ),
				esc_html( $model_label )
			);
		}
		printf(
			'<option value="custom"%s>%s</option>',
			selected( $is_custom, true, false ),
			esc_html__( 'Custom Model Name...', 'gear-engine' )
		);
		echo '</select>';

		echo '<button type="button" id="' . esc_attr( $btn_id ) . '" class="button button-secondary gae-refresh-provider-models-btn" data-provider="' . esc_attr( $provider ) . '" data-select="#' . esc_attr( $id ) . '_select" data-input="#' . esc_attr( $id ) . '" data-spinner="#' . esc_attr( $spinner_id ) . '" data-status="#' . esc_attr( $status_id ) . '">';
		echo '<span class="dashicons dashicons-update"></span>';
		echo '<span>' . esc_html( $btn_label ) . '</span>';
		echo '</button>';
		echo '<span id="' . esc_attr( $spinner_id ) . '" class="spinner" style="float:none; margin: 0 4px;"></span>';
		echo '<span id="' . esc_attr( $status_id ) . '" style="font-size: 13px; font-weight: 500;"></span>';
		echo '</div>';

		printf(
			'<input type="text" id="%s" name="%s" value="%s" class="regular-text" style="%s; margin-top: 6px;" placeholder="%s" />',
			esc_attr( $id ),
			esc_attr( $id ),
			esc_attr( $value ),
			$is_custom ? 'display: block;' : 'display: none;',
			esc_attr( $placeholder )
		);

		if ( ! empty( $description ) ) {
			printf( '<p class="description">%s</p>', esc_html( $description ) );
		}
		echo '<p class="description" style="color: #64748b; margin-top: 4px;">' . esc_html__( 'Model lists refresh dynamically from Google AI Studio and Anthropic API every 7 days (and during daily sync).', 'gear-engine' ) . '</p>';

		static $toggle_script_printed = false;
		if ( ! $toggle_script_printed ) {
			$toggle_script_printed = true;
			?>
			<script>
			function gaeToggleModelInput(fieldId, val) {
				var input = document.getElementById(fieldId);
				if (!input) return;
				if (val === 'custom') {
					input.style.display = 'block';
					input.focus();
				} else {
					input.style.display = 'none';
					input.value = val;
				}
			}
			</script>
			<?php
		}
	}

	/**
	 * Enqueue admin scripts & styles for settings page.
	 *
	 * @param string $hook_suffix Admin page hook.
	 * @return void
	 */
	public function enqueue_admin_assets( string $hook_suffix ): void {
		if ( 'settings_page_' . self::PAGE_SLUG !== $hook_suffix ) {
			return;
		}

		$css_path = GEAR_ENGINE_PATH . 'assets/css/admin.css';
		$js_path  = GEAR_ENGINE_PATH . 'assets/js/admin.js';
		$css_ver  = file_exists( $css_path ) ? (string) filemtime( $css_path ) : GEAR_ENGINE_VERSION;
		$js_ver   = file_exists( $js_path ) ? (string) filemtime( $js_path ) : GEAR_ENGINE_VERSION;

		wp_enqueue_style(
			'gae-admin-style',
			GEAR_ENGINE_URL . 'assets/css/admin.css',
			array(),
			$css_ver
		);

		wp_enqueue_script(
			'gae-admin-script',
			GEAR_ENGINE_URL . 'assets/js/admin.js',
			array( 'jquery' ),
			$js_ver,
			true
		);

		$feed_stats = get_option( 'gae_feed_stats', array() );
		if ( ! is_array( $feed_stats ) ) {
			$feed_stats = array();
		}

		wp_localize_script(
			'gae-admin-script',
			'gaeAdminData',
			array(
				'ajaxUrl'            => admin_url( 'admin-ajax.php' ),
				'syncNonce'          => wp_create_nonce( 'gae_manual_sync_nonce' ),
				'refreshModelsNonce' => wp_create_nonce( 'gae_refresh_models_nonce' ),
				'allowedCategories'  => (string) get_option( 'gae_allowed_categories', 'Tredemølle, Romaskin, Spinningsykkel, Vektstang, Vektvest, Treningsbenk, Crosstrainer, Styrkepakke' ),
				'excludedKeywords'   => (string) get_option( 'gae_excluded_keywords', 'reservedel, bruksanvisning, brukermanual, reservedeler, kabel, skrue, mutter, smøremiddel, underlagsmatte, sokker, drikkeflaske, plakat' ),
				'maxItemsPerSync'    => (int) get_option( 'gae_max_items_per_sync', 100 ),
				'maxTotalProducts'   => (int) get_option( 'gae_max_total_products', 2500 ),
				'minFeedSlots'       => self::MIN_FEED_SLOTS,
				'maxFeedSlots'       => self::MAX_FEED_SLOTS,
				'feedStats'          => $feed_stats,
				'strings'            => array(
					'syncing'        => __( 'Syncing feeds in streaming mode... Please wait.', 'gear-engine' ),
					'syncSuccess'    => __( 'Sync completed successfully!', 'gear-engine' ),
					'syncFailed'     => __( 'Sync encountered an error.', 'gear-engine' ),
					'fetchingModels' => __( 'Fetching live models from Google AI Studio...', 'gear-engine' ),
					'fetchSuccess'   => __( 'Models updated successfully!', 'gear-engine' ),
					'fetchFailed'    => __( 'Failed to fetch models. Verify your API key.', 'gear-engine' ),
					'confirmClear'   => __( 'Are you sure you want to delete ALL synced exercise gear products from your database? This cannot be undone.', 'gear-engine' ),
					'clearing'       => __( 'Clearing catalog products...', 'gear-engine' ),
					'clearSuccess'   => __( 'Catalog cleared successfully!', 'gear-engine' ),
					'clearFailed'    => __( 'Failed to clear catalog.', 'gear-engine' ),
					'savingFilters'  => __( 'Saving filter defaults...', 'gear-engine' ),
					'filtersSaved'   => __( 'Filters saved successfully!', 'gear-engine' ),
				),
			)
		);
	}

	/**
	 * Render the full settings page HTML.
	 *
	 * @return void
	 */
	public function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized user.', 'gear-engine' ), '', array( 'response' => 403 ) );
		}

		$total_gear   = wp_count_posts( Gear_Engine_CPT::POST_TYPE );
		$published    = $total_gear->publish ?? 0;
		$next_cron    = Gear_Engine_Sync_Engine::get_next_scheduled_sync();
		$last_report  = get_option( 'gae_last_sync_report', array() );
		$catalog_cap  = (int) get_option( 'gae_max_total_products', 2500 );
		$sync_limit   = (int) get_option( 'gae_max_items_per_sync', 100 );
		$min_price    = (float) get_option( 'gae_min_price', 0 );
		$max_price    = (float) get_option( 'gae_max_price', 0 );
		$min_discount = (float) get_option( 'gae_min_discount_pct', 0 );
		$only_stock   = (bool) get_option( 'gae_only_in_stock', false );
		$active_mods  = self::get_active_modules();
		$page_slug    = self::PAGE_SLUG;
		$option_group = self::OPTION_GROUP;

		$active_feed_labels = array();
		foreach ( self::get_feed_slots() as $c_idx => $c_slot ) {
			if ( ! empty( $c_slot['enabled'] ) && ! empty( $c_slot['url'] ) ) {
				$active_feed_labels[] = ! empty( $c_slot['name'] ) ? $c_slot['name'] : sprintf( __( 'Feed #%d', 'gear-engine' ), (int) $c_idx + 1 );
			}
		}

		require GEAR_ENGINE_PATH . 'includes/templates/settings-page.php';
	}

	/**
	 * AJAX handler for manual sync trigger from admin dashboard.
	 *
	 * @return void
	 */
	public function ajax_manual_sync(): void {
		check_ajax_referer( 'gae_manual_sync_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'gear-engine' ) ), 403 );
		}

		// Discard any output buffered before sync to prevent JSON corruption.
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}

		// Instantiate sync engine and run sync.
		if ( ! class_exists( 'Gear_Engine_Sync_Engine' ) ) {
			require_once GEAR_ENGINE_PATH . 'includes/class-gear-engine-sync-engine.php';
		}

		$sync_engine = new Gear_Engine_Sync_Engine();

		// Collect runtime filter overrides from POST.
		$override_rules = array();

		if ( isset( $_POST['max_items'] ) ) {
			$override_rules['max_items_per_sync'] = absint( $_POST['max_items'] );
			if ( ! empty( $_POST['save_filters'] ) ) {
				update_option( 'gae_max_items_per_sync', $override_rules['max_items_per_sync'] );
			}
		}

		if ( isset( $_POST['target_feed'] ) ) {
			$override_rules['target_feed'] = sanitize_text_field( wp_unslash( $_POST['target_feed'] ) );
		}

		if ( isset( $_POST['only_in_stock'] ) ) {
			$override_rules['only_in_stock'] = ! empty( $_POST['only_in_stock'] );
			if ( ! empty( $_POST['save_filters'] ) ) {
				update_option( 'gae_only_in_stock', $override_rules['only_in_stock'] );
			}
		}

		if ( isset( $_POST['min_price'] ) ) {
			$override_rules['min_price'] = (float) sanitize_text_field( wp_unslash( $_POST['min_price'] ) );
			if ( ! empty( $_POST['save_filters'] ) ) {
				update_option( 'gae_min_price', $override_rules['min_price'] );
			}
		}

		if ( isset( $_POST['max_price'] ) ) {
			$override_rules['max_price'] = (float) sanitize_text_field( wp_unslash( $_POST['max_price'] ) );
			if ( ! empty( $_POST['save_filters'] ) ) {
				update_option( 'gae_max_price', $override_rules['max_price'] );
			}
		}

		if ( isset( $_POST['min_discount_pct'] ) ) {
			$override_rules['min_discount_pct'] = (float) sanitize_text_field( wp_unslash( $_POST['min_discount_pct'] ) );
			if ( ! empty( $_POST['save_filters'] ) ) {
				update_option( 'gae_min_discount_pct', $override_rules['min_discount_pct'] );
			}
		}

		if ( isset( $_POST['categories'] ) ) {
			$raw_cats = sanitize_textarea_field( wp_unslash( $_POST['categories'] ) );
			$override_rules['allowed_categories'] = $sync_engine->parse_delimited_list( $raw_cats );
			if ( ! empty( $_POST['save_filters'] ) ) {
				update_option( 'gae_allowed_categories', $raw_cats );
			}
		}

		if ( isset( $_POST['excluded_keywords'] ) ) {
			$raw_kw = sanitize_textarea_field( wp_unslash( $_POST['excluded_keywords'] ) );
			$override_rules['excluded_keywords'] = $sync_engine->parse_delimited_list( $raw_kw );
			if ( ! empty( $_POST['save_filters'] ) ) {
				update_option( 'gae_excluded_keywords', $raw_kw );
			}
		}

		// Do not break an active cron/background lock unless force_unlock is explicitly requested.
		$force_unlock = ! empty( $_POST['force_unlock'] );
		$report       = $sync_engine->run_sync( array(), $force_unlock, $override_rules );

		if ( isset( $report['status'] ) && 'locked' === $report['status'] ) {
			wp_send_json_error( array( 'message' => $report['message'] ?? __( 'A sync process is already currently running.', 'gear-engine' ) ) );
			return;
		}

		if ( ! empty( $report['errors'] ) && 0 === ( $report['processed'] ?? 0 ) ) {
			wp_send_json_error( array( 'message' => implode( ' | ', $report['errors'] ) ) );
			return;
		}

		$cap_notice = '';
		if ( ! empty( $report['batch_capped'] ) ) {
			$cap_notice .= ' — ' . sprintf( __( 'Batch run cap reached (%d products).', 'gear-engine' ), (int) ( $override_rules['max_items_per_sync'] ?? get_option( 'gae_max_items_per_sync', 100 ) ) );
		}
		if ( ! empty( $report['total_capped'] ) ) {
			$cap_notice .= ' — ' . sprintf( __( 'Catalog limit reached (%d total products).', 'gear-engine' ), (int) get_option( 'gae_max_total_products', 2500 ) );
		}
		if ( ! empty( $report['scan_capped'] ) ) {
			$cap_notice .= ' — ' . sprintf( __( 'Feed scan cap reached (%d items).', 'gear-engine' ), (int) get_option( 'gae_max_scan_items', 5000 ) );
		}
		$err_notice = ! empty( $report['errors'] ) ? ' — ' . sprintf( __( 'Errors: %s', 'gear-engine' ), implode( ' | ', $report['errors'] ) ) : '';

		// Guarantee clean buffer before JSON response.
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}

		$published_count = wp_count_posts( Gear_Engine_CPT::POST_TYPE );
		$total_products  = (int) ( $published_count->publish ?? 0 );

		wp_send_json_success(
			array(
				'message'        => sprintf(
					/* translators: 1: Processed count, 2: Inserted, 3: Updated, 4: Unchanged, 5: Skipped, 6: Cap notice, 7: Error notice */
					__( 'Sync complete! Processed: %1$d (Inserted: %2$d, Updated: %3$d, Unchanged: %4$d, Skipped: %5$d)%6$s%7$s', 'gear-engine' ),
					absint( $report['processed'] ?? 0 ),
					absint( $report['inserted'] ?? 0 ),
					absint( $report['updated'] ?? 0 ),
					absint( $report['unchanged'] ?? 0 ),
					absint( $report['skipped'] ?? 0 ),
					$cap_notice,
					$err_notice
				),
				'report'         => $report,
				'total_products' => $total_products,
			)
		);
	}

	/**
	 * AJAX handler to save dashboard filters without running sync.
	 *
	 * @return void
	 */
	public function ajax_save_filters(): void {
		check_ajax_referer( 'gae_manual_sync_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'gear-engine' ) ), 403 );
		}

		if ( isset( $_POST['max_items'] ) ) {
			update_option( 'gae_max_items_per_sync', absint( $_POST['max_items'] ) );
		}
		if ( isset( $_POST['max_total_products'] ) ) {
			update_option( 'gae_max_total_products', absint( $_POST['max_total_products'] ) );
		}
		if ( isset( $_POST['only_in_stock'] ) ) {
			update_option( 'gae_only_in_stock', ! empty( $_POST['only_in_stock'] ) );
		}
		if ( isset( $_POST['min_price'] ) ) {
			update_option( 'gae_min_price', (float) sanitize_text_field( wp_unslash( $_POST['min_price'] ) ) );
		}
		if ( isset( $_POST['max_price'] ) ) {
			update_option( 'gae_max_price', (float) sanitize_text_field( wp_unslash( $_POST['max_price'] ) ) );
		}
		if ( isset( $_POST['min_discount_pct'] ) ) {
			update_option( 'gae_min_discount_pct', (float) sanitize_text_field( wp_unslash( $_POST['min_discount_pct'] ) ) );
		}
		if ( isset( $_POST['categories'] ) ) {
			update_option( 'gae_allowed_categories', sanitize_textarea_field( wp_unslash( $_POST['categories'] ) ) );
		}
		if ( isset( $_POST['excluded_keywords'] ) ) {
			update_option( 'gae_excluded_keywords', sanitize_textarea_field( wp_unslash( $_POST['excluded_keywords'] ) ) );
		}

		wp_send_json_success( array( 'message' => __( 'Filter preferences saved successfully!', 'gear-engine' ) ) );
	}

	/**
	 * AJAX handler to clear all synced exercise gear products in safe batches.
	 *
	 * @return void
	 */
	public function ajax_clear_products(): void {
		check_ajax_referer( 'gae_manual_sync_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'gear-engine' ) ), 403 );
		}

		if ( ! ini_get( 'safe_mode' ) && function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
		}

		if ( ! class_exists( 'Gear_Engine_Sync_Engine' ) ) {
			require_once GEAR_ENGINE_PATH . 'includes/class-gear-engine-sync-engine.php';
		}

		$batch_size = isset( $_POST['batch_size'] ) ? absint( $_POST['batch_size'] ) : 150;
		$batch_size = max( 25, min( 500, $batch_size ) );

		$deleted_count = 0;
		$done          = true;

		try {
			Gear_Engine_Sync_Engine::set_bulk_syncing( true );

			// Defer term and comment counting to prevent quadratic slowdown on bulk deletes.
			if ( function_exists( 'wp_defer_term_counting' ) ) {
				wp_defer_term_counting( true );
			}
			if ( function_exists( 'wp_defer_comment_counting' ) ) {
				wp_defer_comment_counting( true );
			}

			$posts = get_posts(
				array(
					'post_type'              => Gear_Engine_CPT::POST_TYPE,
					'post_status'            => 'any',
					'posts_per_page'         => $batch_size,
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			);

			if ( is_array( $posts ) ) {
				foreach ( $posts as $i => $pid ) {
					if ( wp_delete_post( (int) $pid, true ) ) {
						$deleted_count++;
					}
					if ( 0 === ( $i % 50 ) && function_exists( 'gc_collect_cycles' ) ) {
						gc_collect_cycles();
					}
				}
			}

			$remaining_ids = get_posts(
				array(
					'post_type'              => Gear_Engine_CPT::POST_TYPE,
					'post_status'            => 'any',
					'posts_per_page'         => 1,
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			);
			$done = empty( $remaining_ids );
		} finally {
			if ( function_exists( 'wp_defer_term_counting' ) ) {
				wp_defer_term_counting( false );
			}
			if ( function_exists( 'wp_defer_comment_counting' ) ) {
				wp_defer_comment_counting( false );
			}
			Gear_Engine_Sync_Engine::set_bulk_syncing( false );
		}

		if ( $done ) {
			if ( class_exists( 'Gear_Engine_Gear_Picker' ) ) {
				Gear_Engine_Gear_Picker::flush_cache();
			}
			if ( class_exists( 'Gear_Engine_Price_Comparison' ) ) {
				Gear_Engine_Price_Comparison::flush_cache();
			}
			if ( class_exists( 'Gear_Engine_Product_Service' ) ) {
				Gear_Engine_Product_Service::flush_search_cache();
			}
		}

		wp_send_json_success(
			array(
				'done'    => $done,
				'deleted' => $deleted_count,
				'message' => $done
					? sprintf(
						/* translators: %d: count of deleted products */
						__( 'Katalog tømt! %d produkter ble fjernet.', 'gear-engine' ),
						$deleted_count
					)
					: sprintf(
						/* translators: %d: count of deleted products in this batch */
						__( 'Slettet %d produkter i denne bolken...', 'gear-engine' ),
						$deleted_count
					),
			)
		);
	}

	/**
	 * AJAX handler to refresh Gemini models list directly from Google AI Studio.
	 *
	 * @return void
	 */
	/**
	 * Extract runtime filter overrides from POST and optionally persist defaults.
	 *
	 * @param Gear_Engine_Sync_Engine $sync_engine Sync engine instance for list parsing.
	 * @param bool                    $allow_save  Whether POST `save_filters` may persist options (false for dry-run previews).
	 * @return array<string, mixed>
	 */
	protected function extract_override_rules_from_post( Gear_Engine_Sync_Engine $sync_engine, bool $allow_save = true ): array {
		$override_rules = array();
		$save_defaults  = $allow_save && ! empty( $_POST['save_filters'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( isset( $_POST['max_items'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$override_rules['max_items_per_sync'] = absint( $_POST['max_items'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( $save_defaults ) {
				update_option( 'gae_max_items_per_sync', $override_rules['max_items_per_sync'] );
			}
		}

		if ( isset( $_POST['target_feed'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$override_rules['target_feed'] = sanitize_text_field( wp_unslash( $_POST['target_feed'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}

		if ( isset( $_POST['only_in_stock'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$override_rules['only_in_stock'] = ! empty( $_POST['only_in_stock'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( $save_defaults ) {
				update_option( 'gae_only_in_stock', $override_rules['only_in_stock'] );
			}
		}

		if ( isset( $_POST['min_price'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$override_rules['min_price'] = (float) sanitize_text_field( wp_unslash( $_POST['min_price'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( $save_defaults ) {
				update_option( 'gae_min_price', $override_rules['min_price'] );
			}
		}

		if ( isset( $_POST['max_price'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$override_rules['max_price'] = (float) sanitize_text_field( wp_unslash( $_POST['max_price'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( $save_defaults ) {
				update_option( 'gae_max_price', $override_rules['max_price'] );
			}
		}

		if ( isset( $_POST['min_discount_pct'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$override_rules['min_discount_pct'] = (float) sanitize_text_field( wp_unslash( $_POST['min_discount_pct'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( $save_defaults ) {
				update_option( 'gae_min_discount_pct', $override_rules['min_discount_pct'] );
			}
		}

		if ( isset( $_POST['categories'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$raw_cats                             = sanitize_textarea_field( wp_unslash( $_POST['categories'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$override_rules['allowed_categories'] = $sync_engine->parse_delimited_list( $raw_cats );
			if ( $save_defaults ) {
				update_option( 'gae_allowed_categories', $raw_cats );
			}
		}

		if ( isset( $_POST['excluded_keywords'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$raw_kw                              = sanitize_textarea_field( wp_unslash( $_POST['excluded_keywords'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$override_rules['excluded_keywords'] = $sync_engine->parse_delimited_list( $raw_kw );
			if ( $save_defaults ) {
				update_option( 'gae_excluded_keywords', $raw_kw );
			}
		}

		return $override_rules;
	}

	/**
	 * AJAX handler for chunked streaming sync (prevents timeouts & Playground crashes).
	 *
	 * @return void
	 */
	public function ajax_sync_chunk(): void {
		check_ajax_referer( 'gae_manual_sync_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'gear-engine' ) ), 403 );
		}

		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}

		if ( ! class_exists( 'Gear_Engine_Sync_Engine' ) ) {
			require_once GEAR_ENGINE_PATH . 'includes/class-gear-engine-sync-engine.php';
		}

		$sync_engine = new Gear_Engine_Sync_Engine();
		$session_id  = isset( $_POST['session_id'] ) ? sanitize_key( wp_unslash( $_POST['session_id'] ) ) : '';
		$cancel      = ! empty( $_POST['cancel'] );

		$options = array(
			'cancel'       => $cancel,
			'force_unlock' => ! empty( $_POST['force_unlock'] ),
		);

		if ( '' === $session_id && ! $cancel ) {
			$override_rules            = $this->extract_override_rules_from_post( $sync_engine );
			$options['target_feed']    = isset( $override_rules['target_feed'] ) ? (string) $override_rules['target_feed'] : '';
			$options['override_rules'] = $override_rules;
		}

		$result = $sync_engine->run_sync_chunk( $session_id, $options );

		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}

		if ( isset( $result['status'] ) && 'locked' === $result['status'] ) {
			wp_send_json_error( array( 'message' => implode( ' | ', (array) ( $result['errors'] ?? array() ) ) ) );
			return;
		}

		if ( ! empty( $result['errors'] ) && 0 === (int) ( $result['scanned'] ?? 0 ) && ! empty( $result['done'] ) ) {
			wp_send_json_error( array( 'message' => implode( ' | ', (array) $result['errors'] ) ) );
			return;
		}

		wp_send_json_success( $result );
	}

	/**
	 * AJAX handler for dry-run feed preview (no DB writes).
	 *
	 * @return void
	 */
	public function ajax_preview_feed(): void {
		check_ajax_referer( 'gae_manual_sync_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'gear-engine' ) ), 403 );
		}

		$feed_url  = isset( $_POST['url'] ) ? $this->sanitize_feed_url( wp_unslash( $_POST['url'] ) ) : '';
		$feed_name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : __( 'Feed', 'gear-engine' );

		if ( '' === $feed_url || ! preg_match( '#^https?://#i', $feed_url ) ) {
			wp_send_json_error( array( 'message' => __( 'Skriv inn en gyldig HTTP/HTTPS feed-URL først.', 'gear-engine' ) ) );
			return;
		}

		if ( ! class_exists( 'Gear_Engine_Sync_Engine' ) ) {
			require_once GEAR_ENGINE_PATH . 'includes/class-gear-engine-sync-engine.php';
		}

		$sync_engine    = new Gear_Engine_Sync_Engine();
		$override_rules = $this->extract_override_rules_from_post( $sync_engine, false );

		// Allow live unsaved mode / keywords / network from the admin table row.
		$row_mode     = isset( $_POST['mode'] ) ? strtolower( sanitize_key( wp_unslash( $_POST['mode'] ) ) ) : '';
		$row_network  = isset( $_POST['network'] ) ? sanitize_text_field( wp_unslash( $_POST['network'] ) ) : '';
		$row_keywords = isset( $_POST['keywords'] ) ? sanitize_text_field( wp_unslash( $_POST['keywords'] ) ) : '';

		if ( '' !== $row_network ) {
			$override_rules['feed_network'] = $row_network;
		}
		if ( 'all' === $row_mode ) {
			$override_rules['allowed_categories'] = array();
			$override_rules['required_keywords']  = array();
		} elseif ( 'filtered' === $row_mode && '' !== $row_keywords ) {
			$extra_kw                             = $sync_engine->parse_delimited_list( $row_keywords );
			$base_allowed                         = isset( $override_rules['allowed_categories'] ) && is_array( $override_rules['allowed_categories'] ) ? $override_rules['allowed_categories'] : array();
			$override_rules['allowed_categories'] = array_values( array_unique( array_merge( $base_allowed, $extra_kw ) ) );
		}

		$preview = $sync_engine->preview_feed( $feed_url, $feed_name, $override_rules, 2000 );
		if ( ! empty( $preview['errors'] ) && 0 === (int) $preview['scanned'] ) {
			wp_send_json_error( array( 'message' => implode( ' | ', (array) $preview['errors'] ) ) );
			return;
		}

		$preview['feed_name'] = $feed_name;
		if ( in_array( $row_mode, array( 'all', 'filtered' ), true ) ) {
			$preview['mode'] = $row_mode;
		}

		wp_send_json_success( $preview );
	}

	/**
	 * AJAX handler to queue a full background sync via Action Scheduler / WP-Cron.
	 *
	 * @return void
	 */
	public function ajax_queue_background_sync(): void {
		check_ajax_referer( 'gae_manual_sync_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'gear-engine' ) ), 403 );
		}

		if ( ! class_exists( 'Gear_Engine_Sync_Engine' ) ) {
			require_once GEAR_ENGINE_PATH . 'includes/class-gear-engine-sync-engine.php';
		}

		$sync_engine = new Gear_Engine_Sync_Engine();
		$backend     = $sync_engine->queue_background_sync();

		if ( 'none' === $backend ) {
			wp_send_json_error( array( 'message' => __( 'Kunne ikke legge til bakgrunnsjobb.', 'gear-engine' ) ) );
			return;
		}

		$label = ( 'action_scheduler' === $backend ) ? 'Action Scheduler' : 'WP-Cron';
		wp_send_json_success(
			array(
				'backend' => $backend,
				'message' => sprintf( __( 'Bakgrunnssynk lagt i kø (%s). Du kan lukke denne fanen trygt.', 'gear-engine' ), $label ),
			)
		);
	}

	public function ajax_refresh_models(): void {
		check_ajax_referer( 'gae_refresh_models_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'gear-engine' ) ), 403 );
		}

		$provider = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : 'gemini';
		if ( ! in_array( $provider, array( 'gemini', 'claude' ), true ) ) {
			$provider = 'gemini';
		}

		$models         = Gear_Engine_AI_Client::get_available_models( $provider, true );
		$provider_label = ( 'claude' === $provider ) ? 'Anthropic Claude' : 'Google AI';

		wp_send_json_success(
			array(
				'provider' => $provider,
				'message'  => sprintf(
					/* translators: 1: count of models, 2: provider name */
					__( 'Updated! %1$d models available from %2$s.', 'gear-engine' ),
					count( $models ),
					$provider_label
				),
				'models'   => $models,
			)
		);
	}
}


// Deprecated alias preserved for backwards compatibility.
if ( ! class_exists( 'GAE_Settings', false ) ) {
	class_alias( 'Gear_Engine_Settings', 'GAE_Settings' );
}

