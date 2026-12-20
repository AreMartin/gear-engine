<?php
/**
 * Gear picker module: a guided quiz that recommends exercise gear from the imported feed products.
 *
 * Each product type is described by a JSON config in modules/gear-picker/configs/{type}.json:
 * which `exercise_gear` posts qualify, how specs are read from their text, and the quiz steps with
 * declarative scoring rules. Products come from the CPT filled by the affiliate feed sync.
 *
 * @package GearEngine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Class Gear_Engine_Gear_Picker
 */
class Gear_Engine_Gear_Picker {

	/**
	 * Shortcode tag.
	 */
	public const SHORTCODE_TAG = 'gear_engine_gear_picker';

	/**
	 * Hub shortcode tag.
	 */
	public const HUB_SHORTCODE_TAG = 'gear_engine_gear_picker_hub';

	/**
	 * Option holding the cache version; bumping it invalidates every cached product list.
	 */
	public const OPTION_CACHE_VERSION = 'gear_engine_picker_cache_version';

	/**
	 * Background action hook for warming gear picker caches after feed sync.
	 */
	public const WARM_CACHE_HOOK = 'gear_engine_warm_picker_cache';

	/**
	 * Minimum qualifying products required to show a picker in the hub or cross-links.
	 */
	public const MIN_HUB_PRODUCTS = 3;

	/**
	 * Decoded configs cache, keyed by type.
	 *
	 * @var array<string, array|WP_Error>
	 */
	private static $config_cache = array();

	/**
	 * Request-level cache of qualifying product counts per picker type.
	 *
	 * @var array<string, int>|null
	 */
	private static $product_counts_cache = null;

	/**
	 * Per-request cache of decoded enriched data files, keyed by picker type (false = no file).
	 *
	 * @var array<string, array<string, mixed>|false>
	 */
	private static $enriched_cache = array();

	/**
	 * Per-request combined lookup map across all *_enriched.json files, keyed by group_id.
	 *
	 * @var array<string, array<string, mixed>>|null
	 */
	private static $enriched_all_cache = null;

	/**
	 * Per-request normalized slug fallback index, keyed by scope ('_all' or 'type:<slug>').
	 * Maps normalized_slug => canonical group_id (or false when ambiguous across > 1 slug).
	 *
	 * @var array<string, array<string, string|false>>
	 */
	private static $enriched_norm_index_cache = array();

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'register_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
		add_action( 'save_post_' . Gear_Engine_CPT::POST_TYPE, array( __CLASS__, 'flush_cache' ) );
		add_action( 'deleted_post', array( __CLASS__, 'maybe_flush_cache_on_delete' ), 10, 2 );
		add_action( 'gear_engine_sync_completed', array( __CLASS__, 'schedule_cache_warm' ) );
		add_action( self::WARM_CACHE_HOOK, array( __CLASS__, 'warm_caches' ) );
	}

	/**
	 * Register shared assets.
	 *
	 * @return void
	 */
	public function register_assets(): void {
		$base          = GEAR_ENGINE_URL . 'modules/gear-picker/assets/';
		$base_path     = GEAR_ENGINE_PATH . 'modules/gear-picker/assets/';
		$css_mtime     = file_exists( $base_path . 'css/gear-picker.css' ) ? filemtime( $base_path . 'css/gear-picker.css' ) : false;
		$scoring_mtime = file_exists( $base_path . 'js/gear-picker-scoring.js' ) ? filemtime( $base_path . 'js/gear-picker-scoring.js' ) : false;
		$js_mtime      = file_exists( $base_path . 'js/gear-picker.js' ) ? filemtime( $base_path . 'js/gear-picker.js' ) : false;
		$hub_js_mtime  = file_exists( $base_path . 'js/gear-picker-hub.js' ) ? filemtime( $base_path . 'js/gear-picker-hub.js' ) : false;

		wp_register_style( 'gear-engine-gear-picker', $base . 'css/gear-picker.css', array( 'gear-engine-tokens', 'gear-engine-material-symbols' ), false !== $css_mtime ? (string) $css_mtime : GEAR_ENGINE_VERSION );
		wp_register_script( 'gear-engine-gear-picker-scoring', $base . 'js/gear-picker-scoring.js', array(), false !== $scoring_mtime ? (string) $scoring_mtime : GEAR_ENGINE_VERSION, true );
		wp_register_script( 'gear-engine-gear-picker', $base . 'js/gear-picker.js', array( 'gear-engine-gear-picker-scoring' ), false !== $js_mtime ? (string) $js_mtime : GEAR_ENGINE_VERSION, true );
		wp_register_script( 'gear-engine-gear-picker-hub', $base . 'js/gear-picker-hub.js', array(), false !== $hub_js_mtime ? (string) $hub_js_mtime : GEAR_ENGINE_VERSION, true );
	}

	/**
	 * Register the [gear_engine_gear_picker] and [gear_engine_gear_picker_hub] shortcodes.
	 *
	 * @return void
	 */
	public function register_shortcode(): void {
		add_shortcode( self::SHORTCODE_TAG, array( $this, 'render' ) );
		add_shortcode( self::HUB_SHORTCODE_TAG, array( $this, 'render_hub' ) );
	}

	/**
	 * Invalidate cached product lists.
	 *
	 * @return void
	 */
	public static function flush_cache(): void {
		if ( class_exists( 'Gear_Engine_Sync_Engine' ) && Gear_Engine_Sync_Engine::is_bulk_syncing() ) {
			return;
		}
		self::$product_counts_cache      = null;
		self::$enriched_cache            = array();
		self::$enriched_all_cache        = null;
		self::$enriched_norm_index_cache = array();
		if ( function_exists( 'update_option' ) ) {
			update_option( self::OPTION_CACHE_VERSION, time(), false );
		}
	}

	/**
	 * Flush picker cache only when an exercise_gear post is deleted.
	 *
	 * @param int          $post_id Deleted post ID.
	 * @param WP_Post|null $post    Deleted post object when available.
	 * @return void
	 */
	public static function maybe_flush_cache_on_delete( int $post_id = 0, $post = null ): void {
		if ( $post instanceof WP_Post && isset( $post->post_type ) ) {
			if ( Gear_Engine_CPT::POST_TYPE !== $post->post_type ) {
				return;
			}
		} elseif ( $post_id > 0 && function_exists( 'get_post_type' ) ) {
			if ( Gear_Engine_CPT::POST_TYPE !== get_post_type( $post_id ) ) {
				return;
			}
		}
		self::flush_cache();
	}

	/**
	 * Queue background pre-warming of picker caches after a feed sync finishes.
	 *
	 * @return void
	 */
	public static function schedule_cache_warm(): void {
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			if ( ! function_exists( 'as_has_scheduled_action' ) || ! as_has_scheduled_action( self::WARM_CACHE_HOOK ) ) {
				as_enqueue_async_action( self::WARM_CACHE_HOOK, array(), 'gear-engine' );
			}
			return;
		}
		if ( function_exists( 'wp_schedule_single_event' ) && function_exists( 'wp_next_scheduled' ) ) {
			if ( ! wp_next_scheduled( self::WARM_CACHE_HOOK ) ) {
				wp_schedule_single_event( time() + 5, self::WARM_CACHE_HOOK );
			}
		}
	}

	/**
	 * Pre-warm product counts and per-type product caches in a single catalog scan
	 * so visitors never hit a cold build after feed sync.
	 *
	 * @return string[] List of picker type slugs warmed.
	 */
	public static function warm_caches(): array {
		if ( ! class_exists( 'Gear_Engine_Product_Service' ) ) {
			return array();
		}

		$lock_key = 'gear_engine_picker_cache_warming';
		if ( function_exists( 'get_transient' ) && get_transient( $lock_key ) ) {
			return array();
		}
		if ( function_exists( 'set_transient' ) ) {
			set_transient( $lock_key, 1, 120 );
		}

		$warmed = array();
		try {
			$configs = array();
			foreach ( self::get_types() as $type ) {
				$config = self::get_config( $type );
				if ( ! is_wp_error( $config ) ) {
					$configs[ $type ] = $config;
				}
			}

			$posts = Gear_Engine_Product_Service::get_raw_posts(
				array(
					'posts_per_page' => (int) apply_filters( 'gear_engine_gear_picker_max_products', 2500 ),
				)
			);
			$feed_lookup = self::build_feed_lookup();
			$ttl         = (int) apply_filters( 'gear_engine_gear_picker_cache_ttl', defined( 'HOUR_IN_SECONDS' ) ? HOUR_IN_SECONDS : 3600 );
			$counts      = array();

			foreach ( $configs as $type => $config ) {
				$items = self::build_products_from_posts( $type, $config, $posts, false, $feed_lookup );
				if ( function_exists( 'set_transient' ) ) {
					set_transient( self::get_products_cache_key( $type, $config ), $items, $ttl );
				}
				$counts[ $type ] = count( $items );
				$warmed[]        = $type;
			}

			if ( function_exists( 'set_transient' ) ) {
				set_transient( self::get_counts_cache_key( $configs ), $counts, $ttl );
			}
			self::$product_counts_cache = $counts;
		} finally {
			if ( function_exists( 'delete_transient' ) ) {
				delete_transient( $lock_key );
			}
		}

		return $warmed;
	}

	/**
	 * Available picker types (config file names).
	 *
	 * @return string[]
	 */
	public static function get_types(): array {
		$types = array();
		foreach ( (array) glob( GEAR_ENGINE_PATH . 'modules/gear-picker/configs/*.json' ) as $file ) {
			$slug = basename( $file, '.json' );
			if ( str_ends_with( $slug, '_enriched' ) ) {
				continue; // Curated data file from the data pipeline, not a picker config.
			}
			$types[] = $slug;
		}
		sort( $types );
		return $types;
	}

	/**
	 * Load and validate a type config.
	 *
	 * @param string $type Type slug.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function get_config( string $type ) {
		$type = sanitize_key( $type );
		if ( isset( self::$config_cache[ $type ] ) ) {
			return self::$config_cache[ $type ];
		}

		$config = Gear_Engine_Config_Loader::load(
			GEAR_ENGINE_PATH . 'modules/gear-picker/configs/',
			$type,
			static function ( $c ) {
				return ! empty( $c['steps'] ) && ! empty( $c['match'] ) && isset( $c['specs'] );
			}
		);

		if ( null === $config ) {
			$file = GEAR_ENGINE_PATH . 'modules/gear-picker/configs/' . $type . '.json';
			if ( '' === $type || ! is_readable( $file ) ) {
				return new WP_Error( 'gear_engine_picker_unknown', sprintf( 'Unknown gear picker type "%s".', $type ) );
			}
			return new WP_Error( 'gear_engine_picker_invalid', sprintf( 'Invalid gear picker config "%s".', $type ) );
		}

		/**
		 * Filters a gear picker config.
		 *
		 * @param array  $config Decoded config.
		 * @param string $type   Type slug.
		 */
		$config                       = (array) apply_filters( 'gear_engine_gear_picker_config', $config, $type );
		self::$config_cache[ $type ] = $config;
		return $config;
	}

	/**
	 * Lowercase a string, multibyte aware.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function lower( string $text ): string {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}

	/**
	 * Whether the lowercase haystack contains any of the keywords.
	 *
	 * @param string   $haystack Lowercase text.
	 * @param string[] $keywords Keywords.
	 * @return bool
	 */
	private static function contains_any( string $haystack, array $keywords ): bool {
		foreach ( $keywords as $keyword ) {
			if ( '' !== $keyword && false !== strpos( $haystack, self::lower( (string) $keyword ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether any regex matches.
	 *
	 * @param string   $text     Text.
	 * @param string[] $patterns Patterns with delimiters.
	 * @return bool
	 */
	private static function matches_any_pattern( string $text, array $patterns ): bool {
		foreach ( $patterns as $pattern ) {
			if ( 1 === @preg_match( (string) $pattern, $text ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Config patterns may be malformed.
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a product (title and category names) belongs to the picker type.
	 *
	 * "exclude" words are checked in title and categories, "exclude_title" words and patterns in the title only.
	 *
	 * @param string               $title     Product title.
	 * @param string[]             $terms     Category names.
	 * @param array<string, mixed> $match     Config "match" block.
	 * @param bool                 $has_scope Whether a category scope already restricted the query.
	 * @return bool
	 */
	public static function is_match( string $title, array $terms, array $match, bool $has_scope = false ): bool {
		return '' === self::match_reason( $title, $terms, $match, $has_scope );
	}

	/**
	 * Why a product does not belong to the picker type.
	 *
	 * @param string               $title     Product title.
	 * @param string[]             $terms     Category names.
	 * @param array<string, mixed> $match     Config "match" block.
	 * @param bool                 $has_scope Whether a category scope already restricted the query.
	 * @return string "" when it matches, "other_type" when it lacks every include word, "excluded" for accessories and spare parts.
	 */
	public static function match_reason( string $title, array $terms, array $match, bool $has_scope = false ): string {
		$title_lower = self::lower( $title );
		$haystack    = self::lower( $title . ' ' . implode( ' ', $terms ) );

		if ( ! $has_scope && ! self::contains_any( $haystack, (array) ( $match['include'] ?? array() ) ) ) {
			return 'other_type';
		}
		if ( self::contains_any( $haystack, (array) ( $match['exclude'] ?? array() ) )
			|| self::contains_any( $title_lower, (array) ( $match['exclude_title'] ?? array() ) )
			|| self::matches_any_pattern( $title_lower, (array) ( $match['exclude_patterns'] ?? array() ) ) ) {
			return 'excluded';
		}
		return '';
	}

	/**
	 * Read specs from free text using the config "specs" block.
	 *
	 * Numbers that cannot be read are null and flags false, unless the spec has an "estimate" list
	 * (price thresholds, first match wins) that supplies a value. Estimated keys are returned in "est"
	 * so the UI can avoid presenting them as facts.
	 *
	 * @param string               $text  Product text.
	 * @param array<string, mixed> $specs Config "specs" block.
	 * @param float                $price Product price, used for estimates.
	 * @return array{specs: array<string, float|int|bool|null>, est: string[]}
	 */
	public static function extract_specs( string $text, array $specs, float $price = 0.0 ): array {
		$lower  = self::lower( wp_strip_all_tags( $text ) );
		$result = array();
		$est    = array();

		foreach ( $specs as $key => $def ) {
			$def     = (array) $def;
			$is_flag = 'flag' === ( $def['type'] ?? '' );

			// Optional "ignore_patterns": phrases (negations such as "uten hengsler", look-alikes such as
			// "myke hengsler") removed from the text before this spec is read, so they cannot count as evidence.
			$spec_text = $lower;
			foreach ( (array) ( $def['ignore_patterns'] ?? array() ) as $ignore ) {
				$stripped = @preg_replace( (string) $ignore, ' ', $spec_text ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Config patterns may be malformed.
				if ( is_string( $stripped ) ) {
					$spec_text = $stripped;
				}
			}

			if ( $is_flag ) {
				$value = self::contains_any( $spec_text, (array) ( $def['keywords'] ?? array() ) )
					|| self::matches_any_pattern( $spec_text, (array) ( $def['patterns'] ?? array() ) );
			} else {
				$value = null;
				foreach ( (array) ( $def['patterns'] ?? array() ) as $pattern ) {
					if ( 1 !== @preg_match( (string) $pattern, $spec_text, $m ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Config patterns may be malformed.
						continue;
					}
					$number = (float) str_replace( ',', '.', $m[1] );
					if ( $number >= (float) ( $def['min'] ?? 0 ) && $number <= (float) ( $def['max'] ?? PHP_INT_MAX ) ) {
						$value = $number;
						break;
					}
				}
			}

			if ( ! $value ) {
				foreach ( (array) ( $def['estimate'] ?? array() ) as $rule ) {
					$rule = (array) $rule;
					if ( ( isset( $rule['gt'] ) && $price <= (float) $rule['gt'] ) || ( isset( $rule['gte'] ) && $price < (float) $rule['gte'] ) ) {
						continue;
					}
					$value = $rule['value'];
					$est[] = (string) $key;
					break;
				}
			}

			$result[ $key ] = $value;
		}

		return array(
			'specs' => $result,
			'est'   => $est,
		);
	}

	/**
	 * Build the client payload for one product, or null when it does not qualify.
	 *
	 * @param WP_Post              $post      Gear post.
	 * @param array<string, mixed> $config    Picker config.
	 * @param bool                 $has_scope Whether a category scope restricted the query.
	 * @return array<string, mixed>|null
	 */
	public static function build_item( WP_Post $post, array $config, bool $has_scope = false ): ?array {
		return self::evaluate_post( $post, $config, $has_scope )['item'];
	}

	/**
	 * Decide whether a product qualifies and, if not, why.
	 *
	 * Reasons: other_type, excluded, out_of_stock, no_price, below_min_price, no_link.
	 *
	 * @param WP_Post              $post      Gear post.
	 * @param array<string, mixed> $config    Picker config.
	 * @param bool                 $has_scope Whether a category scope restricted the query.
	 * @return array{item: array<string, mixed>|null, reason: string}
	 */
	public static function evaluate_post( WP_Post $post, array $config, bool $has_scope = false ): array {
		$terms = array();
		if ( function_exists( 'get_the_terms' ) ) {
			$raw_terms = get_the_terms( $post->ID, Gear_Engine_CPT::TAXONOMY );
			if ( ! is_wp_error( $raw_terms ) && is_array( $raw_terms ) ) {
				foreach ( $raw_terms as $term_obj ) {
					if ( is_object( $term_obj ) && isset( $term_obj->name ) ) {
						$terms[] = (string) $term_obj->name;
					} elseif ( is_string( $term_obj ) ) {
						$terms[] = $term_obj;
					}
				}
			}
		} elseif ( function_exists( 'wp_get_post_terms' ) ) {
			$raw_terms = wp_get_post_terms( $post->ID, Gear_Engine_CPT::TAXONOMY, array( 'fields' => 'names' ) );
			$terms     = is_wp_error( $raw_terms ) ? array() : (array) $raw_terms;
		}
		$title = wp_strip_all_tags( html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ) );

		$reason = self::match_reason( $title, $terms, (array) $config['match'], $has_scope );
		if ( '' !== $reason ) {
			return array( 'item' => null, 'reason' => $reason );
		}

		$in_stock = get_post_meta( $post->ID, Gear_Engine_CPT::META_IN_STOCK, true );
		$price    = (float) get_post_meta( $post->ID, Gear_Engine_CPT::META_PRICE, true );
		$url      = (string) get_post_meta( $post->ID, Gear_Engine_CPT::META_AFFILIATE_URL, true );

		if ( '0' === (string) $in_stock ) {
			return array( 'item' => null, 'reason' => 'out_of_stock' );
		}
		if ( $price <= 0 ) {
			return array( 'item' => null, 'reason' => 'no_price' );
		}
		if ( $price < (float) ( $config['match']['min_price'] ?? 0 ) ) {
			return array( 'item' => null, 'reason' => 'below_min_price' );
		}
		if ( '' === $url ) {
			return array( 'item' => null, 'reason' => 'no_link' );
		}

		$image = (string) get_post_meta( $post->ID, Gear_Engine_CPT::META_IMAGE_URL, true );
		if ( has_post_thumbnail( $post->ID ) ) {
			$thumb = wp_get_attachment_image_src( get_post_thumbnail_id( $post->ID ), 'large' );
			$image = ! empty( $thumb[0] ) ? $thumb[0] : $image;
		}

		$old  = (float) get_post_meta( $post->ID, Gear_Engine_CPT::META_REGULAR_PRICE, true );
		$read = self::extract_specs( $title . ' ' . $post->post_excerpt . ' ' . $post->post_content, (array) $config['specs'], $price );

		// Curated values from <category>_enriched.json (data-pipeline output) override text
		// extraction. Manual post meta overrides below still win (highest priority).
		$enriched    = self::get_enriched( (string) ( $config['id'] ?? '' ) );
		$group_id    = self::compute_group_id( $title );
		$is_enriched = false;
		if ( is_array( $enriched ) ) {
			$matched = self::resolve_enriched_match( $enriched, $group_id, 'type:' . sanitize_key( (string) ( $config['id'] ?? '' ) ) );
			if ( is_array( $matched ) ) {
				$group_id    = $matched['slug'];
				$is_enriched = true;
				foreach ( (array) $config['specs'] as $spec_key => $spec_def ) {
					if ( ! array_key_exists( $spec_key, $matched['specs'] ) ) {
						continue;
					}
					$value     = $matched['specs'][ $spec_key ];
					$spec_type = is_array( $spec_def ) ? (string) ( $spec_def['type'] ?? 'number' ) : 'number';
					if ( null === $value ) {
						$read['specs'][ $spec_key ] = null; // Curated unknown: never fall back to a guess.
					} elseif ( 'flag' === $spec_type ) {
						$read['specs'][ $spec_key ] = (bool) $value;
					} else {
						$read['specs'][ $spec_key ] = (float) $value;
					}
					$read['est'] = array_values( array_diff( $read['est'], array( $spec_key ) ) );
				}
			}
		}

		// Apply manual post meta spec overrides.
		if ( ! empty( $config['specs'] ) && is_array( $config['specs'] ) ) {
			foreach ( $config['specs'] as $spec_key => $spec_def ) {
				$override = get_post_meta( $post->ID, '_gear_engine_spec_' . $spec_key, true );
				if ( '' !== $override && false !== $override && null !== $override ) {
					$spec_type = is_array( $spec_def ) ? ( $spec_def['type'] ?? 'number' ) : 'number';
					if ( 'flag' === $spec_type ) {
						$read['specs'][ $spec_key ] = in_array( (string) $override, array( '1', 'yes', 'true' ), true );
					} elseif ( 'number' === $spec_type ) {
						$read['specs'][ $spec_key ] = (float) $override;
					} else {
						$read['specs'][ $spec_key ] = $override;
					}
					// Remove from estimates since it is now explicitly verified.
					$read['est'] = array_values( array_diff( $read['est'], array( $spec_key ) ) );
				}
			}
		}

		$raw_merchant = wp_strip_all_tags( html_entity_decode( (string) get_post_meta( $post->ID, Gear_Engine_CPT::META_MERCHANT, true ), ENT_QUOTES, 'UTF-8' ) );
		$shop_name    = $raw_merchant;
		$brand_name   = '';
		if ( preg_match( '/^(.*?)\s*\(([^)]+)\)$/', $raw_merchant, $shop_match ) ) {
			$brand_name = trim( $shop_match[1] );
			$shop_name  = trim( $shop_match[2] );
		}
		if ( '' !== $brand_name && preg_match( '/\b' . preg_quote( $brand_name, '/' ) . '\b/iu', $title ) ) {
			$brand_name = '';
		}

		$category_name = ! empty( $terms ) && is_string( $terms[0] ?? null ) ? (string) $terms[0] : '';
		if ( '' === $category_name && function_exists( 'get_the_terms' ) ) {
			$cat_terms = get_the_terms( $post->ID, Gear_Engine_CPT::TAXONOMY );
			if ( ! is_wp_error( $cat_terms ) && ! empty( $cat_terms ) && is_object( $cat_terms[0] ) && isset( $cat_terms[0]->name ) ) {
				$category_name = (string) $cat_terms[0]->name;
			}
		}
		if ( '' === $category_name ) {
			$category_name = (string) ( $config['label'] ?? '' );
		}

		$item = array(
			'id'        => $post->ID,
			'name'      => $title,
			'shop'      => $shop_name,
			'brand'     => $brand_name,
			'raw_shop'  => $raw_merchant,
			'shop_logo' => esc_url_raw( (string) apply_filters( 'gear_engine_merchant_logo', (string) get_post_meta( $post->ID, '_merchant_logo_url', true ), $shop_name, $post ) ),
			'ean'       => (string) get_post_meta( $post->ID, Gear_Engine_CPT::META_EAN, true ),
			'category'  => $category_name,
			'price'     => $price,
			'old'       => $old > $price ? $old : 0,
			'cur'       => (string) get_post_meta( $post->ID, Gear_Engine_CPT::META_CURRENCY, true ) ?: 'kr',
			'img'       => esc_url_raw( $image ),
			'url'       => esc_url_raw( $url ),
			'specs'     => $read['specs'],
			'est'       => $read['est'],
		);

		if ( is_array( $enriched ) ) {
			// Price, stock, image and affiliate link above always come from the live feed;
			// these keys only document which curated group the listing belongs to.
			$item['group_id'] = $group_id;
			$item['enriched'] = $is_enriched;
		}

		/**
		 * Filter the qualifying gear picker product item.
		 *
		 * @param array<string, mixed>|null $item   Item payload.
		 * @param WP_Post                   $post   Post object.
		 * @param array<string, mixed>      $config Gear picker configuration.
		 */
		$item = apply_filters( 'gear_engine_picker_item', $item, $post, $config );

		if ( empty( $item ) || ! is_array( $item ) ) {
			return array(
				'item'   => null,
				'reason' => 'filtered',
			);
		}

		return array(
			'item'   => $item,
			'reason' => '',
		);
	}

	/**
	 * Strip trailing clothing/brace pack counts, size, and side suffixes (e.g. " - XL", ", Str. 3", " - Venstre - L", ", Medium, 1 stk.") from a title.
	 *
	 * @param string $title Product title.
	 * @return array{base: string, size: string}
	 */
	public static function strip_size_variant( string $title ): array {
		$base = trim( $title );
		$size = '';

		$size_tokens = 'XXXXL|4XL|3XL|2XL|XXXL|XXXXS|XXXS|2XS|XXS|XXL|XS|XL|XXXX-?LARGE|XXX-?LARGE|XX-?LARGE|X-?LARGE|XXXX-?SMALL|XXX-?SMALL|XX-?SMALL|X-?SMALL|SMALL|MEDIUM|LARGE|S\/M|M\/L|L\/XL|XL\/XXL|S-M|M-L|L-XL|S|M|L|ONE\s*SIZE';
		$side_tokens = 'Venstre|Høyre|Left|Right';
		$size_map    = array(
			'SMALL'      => 'S',
			'MEDIUM'     => 'M',
			'LARGE'      => 'L',
			'X-LARGE'    => 'XL',
			'XLARGE'     => 'XL',
			'XX-LARGE'   => 'XXL',
			'XXLARGE'    => 'XXL',
			'XXX-LARGE'  => 'XXXL',
			'XXXLARGE'   => 'XXXL',
			'XXXX-LARGE' => 'XXXXL',
			'XXXXLARGE'  => 'XXXXL',
			'X-SMALL'    => 'XS',
			'XSMALL'     => 'XS',
			'XX-SMALL'   => 'XXS',
			'XXSMALL'    => 'XXS',
			'XXX-SMALL'  => 'XXXS',
			'XXXSMALL'   => 'XXXS',
			'XXXX-SMALL' => 'XXXXS',
			'XXXXSMALL'  => 'XXXXS',
			'ONESIZE'    => 'ONE SIZE',
			'ONE SIZE'   => 'ONE SIZE',
		);

		$patterns = array(
			'/(?:\s*[-–—,|\/]\s*)\d+\s*(?:stk\.?|par)\s*$/iu',
			'/(?:\s*[-–—,|\/]|\s)\s*(?:str\.?|størrelse|size)\s*:?\s*(' . $size_tokens . '|\d{1,2}(?:\s*[-–]\s*\d{1,2})?)\s*$/iu',
			'/(?:\s*[-–—,|\/]\s*|\s*\()(' . $size_tokens . ')\)?\s*$/iu',
			'/(?:\s*[-–—,|\/]\s*|\s*\(|\s+)(' . $side_tokens . ')\)?\s*$/iu',
		);

		// Loop up to 4 times so combined suffixes like ", Medium, 1 stk." or "høyre, Medium, 1 stk." are stripped cleanly.
		for ( $pass = 0; $pass < 4; $pass++ ) {
			$matched = false;
			foreach ( $patterns as $idx => $pattern ) {
				if ( 1 === @preg_match( $pattern, $base, $m ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					if ( '' === $size && ( 1 === $idx || 2 === $idx ) ) {
						$token = strtoupper( (string) preg_replace( '/\s+/', ' ', trim( $m[1] ) ) );
						$size  = $size_map[ $token ] ?? $token;
					}
					$next = (string) preg_replace( '/[\s\-–—,|\/]+$/u', '', substr( $base, 0, -strlen( $m[0] ) ) );
					if ( '' !== $next && $next !== $base ) {
						$base    = $next;
						$matched = true;
						break;
					}
				}
			}
			if ( ! $matched ) {
				break;
			}
		}

		$trimmed = trim( $title );
		return array(
			'base' => '' !== $base ? $base : $trimmed,
			'size' => $size,
		);
	}

	/**
	 * Size preference used when picking a variant-group representative (lower rank wins).
	 *
	 * @return array<string, int>
	 */
	private static function get_size_rank(): array {
		return array(
			''         => 0,
			'M'        => 1,
			'L'        => 2,
			'M/L'      => 3,
			'M-L'      => 3,
			'S/M'      => 4,
			'S-M'      => 4,
			'ONE SIZE' => 5,
			'L/XL'     => 6,
			'L-XL'     => 6,
			'XL'       => 7,
			'S'        => 8,
			'XXL'      => 9,
			'2XL'      => 9,
			'XL/XXL'   => 10,
			'XS'       => 11,
			'XXXL'     => 12,
			'3XL'      => 12,
			'XXXXL'    => 13,
			'4XL'      => 13,
			'XXS'      => 14,
			'2XS'      => 14,
			'XXXS'     => 15,
			'XXXXS'    => 16,
		);
	}

	/**
	 * Candidate enriched data files for a picker type.
	 *
	 * The data pipeline may use a plural category slug (e.g. "knestotter" for the
	 * picker type "knestotte"), so both singular and plural filenames are probed.
	 *
	 * @param string $type Sanitized picker type slug.
	 * @return string[]
	 */
	private static function enriched_file_candidates( string $type ): array {
		if ( '' === $type ) {
			return array();
		}
		$dir = GEAR_ENGINE_PATH . 'modules/gear-picker/configs/';
		return array(
			$dir . $type . '_enriched.json',
			$dir . $type . 'r_enriched.json',
			$dir . $type . 'er_enriched.json',
			$dir . $type . 'e_enriched.json',
		);
	}

	/**
	 * Decoded curated data from <category>_enriched.json, keyed by group_id.
	 *
	 * @param string $type Picker type slug (config "id").
	 * @return array<string, mixed>|null Null when the type has no enriched file.
	 */
	public static function get_enriched( string $type ): ?array {
		$type = sanitize_key( $type );
		if ( array_key_exists( $type, self::$enriched_cache ) ) {
			$cached = self::$enriched_cache[ $type ];
			return is_array( $cached ) ? $cached : null;
		}

		$data = null;
		foreach ( self::enriched_file_candidates( $type ) as $file ) {
			if ( ! is_readable( $file ) ) {
				continue;
			}
			$decoded = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local bundled file.
			if ( is_array( $decoded ) ) {
				$data = $decoded;
				break;
			}
		}
		self::$enriched_cache[ $type ] = null === $data ? false : $data;
		return $data;
	}

	/**
	 * Cache-busting signature for a type's enriched file (empty when there is none).
	 *
	 * @param string $type Picker type slug.
	 * @return string
	 */
	public static function get_enriched_signature( string $type ): string {
		foreach ( self::enriched_file_candidates( sanitize_key( $type ) ) as $file ) {
			if ( is_readable( $file ) ) {
				return basename( $file ) . ':' . (string) filemtime( $file ) . ':' . (string) filesize( $file );
			}
		}
		return '';
	}

	/**
	 * Combined cache-busting signature across all *_enriched.json files.
	 *
	 * @return string MD5 hash of readable enriched file metadata, or empty string.
	 */
	public static function get_all_enriched_signature(): string {
		$files = glob( GEAR_ENGINE_PATH . 'modules/gear-picker/configs/*_enriched.json' );
		if ( ! is_array( $files ) || empty( $files ) ) {
			return '';
		}
		sort( $files );
		$parts = array();
		foreach ( $files as $file ) {
			if ( is_readable( $file ) ) {
				$parts[] = basename( $file ) . ':' . (string) filemtime( $file ) . ':' . (string) filesize( $file );
			}
		}
		return empty( $parts ) ? '' : md5( implode( '|', $parts ) );
	}

	/**
	 * Deterministic slug mirroring slugify() in data-pipeline/prepare_feed.py.
	 *
	 * @param string $text Text to slugify.
	 * @return string
	 */
	public static function slugify_group_id( string $text ): string {
		if ( function_exists( 'remove_accents' ) ) {
			$text = remove_accents( $text );
		}
		$text = strtr( $text, array( 'æ' => 'ae', 'Æ' => 'ae', 'ø' => 'o', 'Ø' => 'o', 'å' => 'a', 'Å' => 'a' ) );
		$slug = (string) preg_replace( '/[^a-z0-9]+/u', '-', self::lower( $text ) );
		return trim( $slug, '-' );
	}

	/**
	 * Group id for a product title: size/side-stripped base name, slugified.
	 *
	 * Mirrors the grouping in data-pipeline/prepare_feed.py so live-feed listings
	 * match the curated enriched entries.
	 *
	 * @param string $title Product title.
	 * @return string
	 */
	public static function compute_group_id( string $title ): string {
		$parsed = self::strip_size_variant( $title );
		return self::slugify_group_id( $parsed['base'] );
	}

	/**
	 * Normalize a slug for tolerant matching against *_enriched.json keys.
	 *
	 * Canonicalizes known brand/series aliases (e.g. NordicTrack Commercial -> C),
	 * removes generic category/noise tokens and 4-digit model years (2020-2029),
	 * and collapses single-letter + digit hyphens (e.g. f-85 -> f85, c-1750 -> c1750).
	 *
	 * @param string $slug Lowercase hyphenated group_id slug.
	 * @return string Normalized slug, or empty string if too generic to match safely.
	 */
	public static function normalize_enriched_slug( string $slug ): string {
		$slug = (string) preg_replace( '/(?:^|-)nordictrack-commercial-(\d+)(?=-|$)/', '-nordictrack-c-$1', $slug );
		$slug = (string) preg_replace( '/(?:^|-)nordictrack-commercial-([a-z]\d+)(?=-|$)/', '-nordictrack-$1', $slug );
		$slug = (string) preg_replace( '/(?:^|-)best-i-test(?=-|$)/', '-', $slug );
		$slug = (string) preg_replace( '/(?:^|-)exercise-bike(?=-|$)/', '-', $slug );

		$stop_tokens = array(
			'tredemolle',
			'treadmill',
			'lamelltredemolle',
			'motbakkemolle',
			'gamolle',
			'kontorgamolle',
			'ergometersykkel',
			'spinningsykkel',
			'trimsykkel',
			'treningssykkel',
			'mosjonssykkel',
			'lopeband',
			'lopemolle',
			'roapparat',
			'elipsetrener',
			'knestotte',
			'ankelstotte',
			'ankelskinne',
			'knebandasje',
			'ankelbandasje',
			'modell',
			'nyhet',
		);

		$parts = array();
		foreach ( explode( '-', $slug ) as $part ) {
			if ( '' === $part || in_array( $part, $stop_tokens, true ) ) {
				continue;
			}
			if ( 1 === preg_match( '/^202[0-9]$/', $part ) ) {
				continue;
			}
			$parts[] = $part;
		}

		$out = implode( '-', $parts );
		$out = (string) preg_replace( '/(?<=^|-)([a-z])-(\d+)/', '$1$2', $out );
		$out = trim( (string) preg_replace( '/-+/', '-', $out ), '-' );

		if ( '' === $out || strlen( $out ) < 2 ) {
			return '';
		}
		if ( false === strpos( $out, '-' ) && 1 !== preg_match( '/\d/', $out ) ) {
			return '';
		}

		return $out;
	}

	/**
	 * Resolve a group_id against an enriched map: exact match first, then unique normalized match.
	 *
	 * Ambiguous normalized collisions across multiple slugs in the same scope are marked false
	 * so we never guess between distinct products (e.g. NordicTrack X24 treadmill vs spin bike).
	 *
	 * @param array<string, mixed> $enriched Enriched map keyed by canonical slug.
	 * @param string               $group_id Raw group_id computed from title.
	 * @param string               $scope    Cache scope key ('_all' or 'type:<slug>').
	 * @return array{slug: string, specs: array<string, mixed>}|null
	 */
	private static function resolve_enriched_match( array $enriched, string $group_id, string $scope ): ?array {
		if ( '' === $group_id ) {
			return null;
		}

		if ( isset( $enriched[ $group_id ] ) && is_array( $enriched[ $group_id ] ) ) {
			return array(
				'slug'  => $group_id,
				'specs' => $enriched[ $group_id ],
			);
		}

		if ( ! isset( self::$enriched_norm_index_cache[ $scope ] ) ) {
			$index = array();
			foreach ( $enriched as $slug => $specs ) {
				if ( ! is_string( $slug ) || ! is_array( $specs ) ) {
					continue;
				}
				$norm = self::normalize_enriched_slug( $slug );
				if ( '' === $norm ) {
					continue;
				}
				if ( ! array_key_exists( $norm, $index ) ) {
					$index[ $norm ] = $slug;
				} elseif ( $index[ $norm ] !== $slug ) {
					$index[ $norm ] = false; // Ambiguous across multiple slugs: never guess.
				}
			}
			self::$enriched_norm_index_cache[ $scope ] = $index;
		}

		$target_norm = self::normalize_enriched_slug( $group_id );
		if ( '' !== $target_norm && isset( self::$enriched_norm_index_cache[ $scope ][ $target_norm ] ) ) {
			$matched_slug = self::$enriched_norm_index_cache[ $scope ][ $target_norm ];
			if ( is_string( $matched_slug ) && isset( $enriched[ $matched_slug ] ) && is_array( $enriched[ $matched_slug ] ) ) {
				return array(
					'slug'  => $matched_slug,
					'specs' => $enriched[ $matched_slug ],
				);
			}
		}

		return null;
	}

	/**
	 * Infer picker enriched file type from a product category label.
	 *
	 * @param string $category Category name.
	 * @return string Picker type slug, or empty string when unrecognized.
	 */
	private static function infer_enriched_type_from_category( string $category ): string {
		$cat = self::lower( trim( $category ) );
		if ( '' === $cat ) {
			return '';
		}
		if ( false !== strpos( $cat, 'tredemøll' ) || false !== strpos( $cat, 'tredemoll' ) || false !== strpos( $cat, 'treadmill' ) || false !== strpos( $cat, 'gåmøll' ) || false !== strpos( $cat, 'gamoll' ) || false !== strpos( $cat, 'motbakkemøll' ) || false !== strpos( $cat, 'motbakkemoll' ) ) {
			return 'treadmill';
		}
		if ( false !== strpos( $cat, 'ergometersyk' ) || false !== strpos( $cat, 'spinningsyk' ) || false !== strpos( $cat, 'trimsyk' ) || false !== strpos( $cat, 'treningssyk' ) ) {
			return 'ergometersykkel';
		}
		if ( false !== strpos( $cat, 'knestøtt' ) || false !== strpos( $cat, 'knestott' ) || false !== strpos( $cat, 'knebandasj' ) || false !== strpos( $cat, 'knestropp' ) ) {
			return 'knestotte';
		}
		if ( false !== strpos( $cat, 'ankelstøtt' ) || false !== strpos( $cat, 'ankelstott' ) || false !== strpos( $cat, 'ankelskinn' ) || false !== strpos( $cat, 'ankelbandasj' ) ) {
			return 'ankelstotte';
		}
		return '';
	}

	/**
	 * Look up the raw curated record (including explicit nulls and false flags) for a product title
	 * across *_enriched.json files. When $category is supplied, the matching category file is tried first
	 * to avoid cross-category collisions (e.g. NordicTrack X24 treadmill vs spin bike).
	 *
	 * @param string $title    Product title.
	 * @param string $category Optional category name to scope lookup safely.
	 * @return array<string, mixed>|null
	 */
	public static function get_enriched_raw_for_title( string $title, string $category = '' ): ?array {
		$group_id = self::compute_group_id( $title );
		if ( '' === $group_id ) {
			return null;
		}

		if ( '' !== $category ) {
			$inferred_type = self::infer_enriched_type_from_category( $category );
			if ( '' !== $inferred_type ) {
				$typed = self::get_enriched( $inferred_type );
				if ( is_array( $typed ) ) {
					$matched = self::resolve_enriched_match( $typed, $group_id, 'type:' . sanitize_key( $inferred_type ) );
					if ( is_array( $matched ) ) {
						return $matched['specs'];
					}
				}
			}
		}

		if ( null === self::$enriched_all_cache ) {
			self::$enriched_all_cache = array();
			$files                    = glob( GEAR_ENGINE_PATH . 'modules/gear-picker/configs/*_enriched.json' );
			if ( is_array( $files ) ) {
				foreach ( $files as $file ) {
					if ( ! is_readable( $file ) ) {
						continue;
					}
					$decoded = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local bundled file.
					if ( ! is_array( $decoded ) ) {
						continue;
					}
					foreach ( $decoded as $slug => $specs ) {
						if ( is_string( $slug ) && is_array( $specs ) && ! isset( self::$enriched_all_cache[ $slug ] ) ) {
							self::$enriched_all_cache[ $slug ] = $specs;
						}
					}
				}
			}
		}

		$matched = self::resolve_enriched_match( self::$enriched_all_cache, $group_id, '_all' );
		return is_array( $matched ) ? $matched['specs'] : null;
	}

	/**
	 * Look up curated Norwegian spec highlights for a product title across all *_enriched.json files.
	 *
	 * @param string $title    Product title.
	 * @param string $category Optional category name to scope lookup safely.
	 * @return array<string, string|bool|int|float>
	 */
	public static function get_enriched_specs_for_title( string $title, string $category = '' ): array {
		$raw = self::get_enriched_raw_for_title( $title, $category );
		if ( null === $raw ) {
			return array();
		}

		$formatted        = array();
		$numeric_units    = array(
			'speed'    => array( 'key' => 'toppfart', 'unit' => ' km/t' ),
			'weight'   => array( 'key' => 'maks_vekt', 'unit' => ' kg' ),
			'incline'  => array( 'key' => 'stigning', 'unit' => '%' ),
			'flywheel' => array( 'key' => 'svinghjul', 'unit' => ' kg' ),
		);
		$true_flag_labels = array(
			'motor_incline' => 'motorisert_stigning',
			'cushion'       => 'god_demping',
			'rehab'         => 'egnet_for_rehab',
			'app'           => 'app_stotte',
			'screen'        => 'innebygd_skjerm',
			'low_step'      => 'lavt_innsteg',
			'spinning'      => 'spinningsykkel',
			'recumbent'     => 'sittesykkel',
			'magnetic'      => 'magnetmotstand',
			'quiet'         => 'stillegaende',
			'hinged'        => 'hengslet_skinne',
			'side_support'  => 'sidestotte',
			'sleeve'        => 'kompresjonsstrompe',
			'patella'       => 'patellastotte',
			'wrap'          => 'justerbar_borrelas',
			'shell'         => 'fast_skall',
			'straps'        => 'stabiliserende_stropper',
			'inversion'     => 'overtrakksbeskyttelse',
		);

		foreach ( $raw as $key => $val ) {
			if ( 'needs_review' === $key || null === $val ) {
				continue;
			}
			if ( isset( $numeric_units[ $key ] ) && is_numeric( $val ) ) {
				$num_str                                       = ( is_int( $val ) || floor( (float) $val ) === (float) $val ) ? (string) (int) $val : (string) $val;
				$formatted[ $numeric_units[ $key ]['key'] ] = $num_str . $numeric_units[ $key ]['unit'];
			} elseif ( 'foldable' === $key ) {
				$formatted['sammenleggbar'] = (bool) $val;
			} elseif ( isset( $true_flag_labels[ $key ] ) ) {
				if ( true === $val ) {
					$formatted[ $true_flag_labels[ $key ] ] = true;
				}
			} elseif ( is_numeric( $val ) || true === $val ) {
				$formatted[ sanitize_key( (string) $key ) ] = $val;
			}
		}

		return $formatted;
	}

	/**
	 * Collapse live-feed listings into one item per shop + enriched group_id.
	 *
	 * Specs were already overridden per item in evaluate_post(); this merges the
	 * variant listings (sizes, sides, duplicate entries) within the same merchant
	 * so multi-shop price comparison, shop-accurate sizes,
	 * and best-offer discounts are preserved while keeping fresh price/image/link.
	 *
	 * @param array<int, array<string, mixed>> $items Qualifying items.
	 * @return array<int, array<string, mixed>>
	 */
	public static function merge_enriched_groups( array $items ): array {
		$size_rank = self::get_size_rank();
		$groups    = array();
		foreach ( $items as $item ) {
			$parsed   = self::strip_size_variant( (string) ( $item['name'] ?? '' ) );
			$group_id = isset( $item['group_id'] ) && '' !== $item['group_id']
				? (string) $item['group_id']
				: self::slugify_group_id( $parsed['base'] );
			$shop     = self::lower( (string) ( $item['shop'] ?? '' ) );
			$key      = $shop . '|' . $group_id;
			$groups[ $key ][] = array(
				'item'     => $item,
				'group_id' => $group_id,
				'base'     => $parsed['base'],
				'size'     => $parsed['size'],
			);
		}

		$result = array();
		foreach ( $groups as $group ) {
			usort(
				$group,
				static function ( array $a, array $b ) use ( $size_rank ): int {
					$rank_a = $size_rank[ $a['size'] ] ?? 99;
					$rank_b = $size_rank[ $b['size'] ] ?? 99;
					if ( $rank_a !== $rank_b ) {
						return $rank_a <=> $rank_b;
					}
					return (float) ( $a['item']['price'] ?? 0 ) <=> (float) ( $b['item']['price'] ?? 0 );
				}
			);

			$winner = $group[0]['item'];
			if ( count( $group ) > 1 ) {
				$winner['name'] = $group[0]['base'];
			}

			$sizes = array();
			foreach ( $group as $entry ) {
				if ( '' !== $entry['size'] && ! in_array( $entry['size'], $sizes, true ) ) {
					$sizes[] = $entry['size'];
				}
			}
			usort(
				$sizes,
				static function ( string $a, string $b ) use ( $size_rank ): int {
					return ( $size_rank[ $a ] ?? 99 ) <=> ( $size_rank[ $b ] ?? 99 );
				}
			);

			$winner['group_id'] = (string) $group[0]['group_id'];
			$winner['sizes']    = $sizes;
			$result[]           = $winner;
		}
		return $result;
	}

	/**
	 * Variant collapsing for a picker type: only configs with dedupe_variants enabled
	 * collapse variants (enriched categories via merge_enriched_groups(), others via dedupe_variants()).
	 *
	 * @param array<int, array<string, mixed>> $items  Qualifying items.
	 * @param array<string, mixed>             $config Picker config.
	 * @param string                           $type   Picker type slug.
	 * @return array<int, array<string, mixed>>
	 */
	private static function collapse_items( array $items, array $config, string $type ): array {
		if ( empty( $config['match']['dedupe_variants'] ) ) {
			return $items;
		}
		if ( is_array( self::get_enriched( $type ) ) ) {
			return self::merge_enriched_groups( $items );
		}
		return self::dedupe_variants( $items );
	}

	/**
	 * Collapse size-variant duplicates from the same merchant into one representative item.
	 *
	 * Prefers common medium sizes over extreme sizes, then the lowest price within the same size.
	 * Listings without a parseable size suffix are preferred as the canonical representative.
	 * Strips the size suffix from the display name whenever multiple sizes were merged.
	 *
	 * @param array<int, array<string, mixed>> $items Qualifying items.
	 * @return array<int, array<string, mixed>>
	 */
	public static function dedupe_variants( array $items ): array {
		$size_rank = self::get_size_rank();

		$groups = array();
		foreach ( $items as $item ) {
			$parsed = self::strip_size_variant( (string) ( $item['name'] ?? '' ) );
			$shop   = self::lower( (string) ( $item['shop'] ?? '' ) );
			$key    = $shop . '|' . self::lower( $parsed['base'] );

			$groups[ $key ][] = array(
				'item' => $item,
				'base' => $parsed['base'],
				'size' => $parsed['size'],
			);
		}

		$result = array();
		foreach ( $groups as $group ) {
			if ( 1 === count( $group ) ) {
				$result[] = $group[0]['item'];
				continue;
			}

			usort(
				$group,
				static function ( array $a, array $b ) use ( $size_rank ): int {
					$rank_a = $size_rank[ $a['size'] ] ?? 99;
					$rank_b = $size_rank[ $b['size'] ] ?? 99;
					if ( $rank_a !== $rank_b ) {
						return $rank_a <=> $rank_b;
					}
					$price_a = (float) ( $a['item']['price'] ?? 0 );
					$price_b = (float) ( $b['item']['price'] ?? 0 );
					return $price_a <=> $price_b;
				}
			);

			$winner         = $group[0]['item'];
			$winner['name'] = $group[0]['base'];
			$result[]       = $winner;
		}

		return $result;
	}

	/**
	 * Cache key for a picker type's qualifying products list.
	 *
	 * @param string               $type     Type slug.
	 * @param array<string, mixed> $config   Picker config.
	 * @param string[]             $category Optional gear_category term slugs.
	 * @return string
	 */
	private static function get_products_cache_key( string $type, array $config, array $category = array() ): string {
		$encoded = function_exists( 'wp_json_encode' )
			? (string) wp_json_encode( array( $config['match'] ?? array(), $config['specs'] ?? array() ) )
			: (string) json_encode( array( $config['match'] ?? array(), $config['specs'] ?? array() ) );
		$config_sig = md5( $encoded . '|' . self::get_enriched_signature( $type ) );
		$cache_ver  = function_exists( 'get_option' ) ? get_option( self::OPTION_CACHE_VERSION, 0 ) : 0;
		return 'gear_engine_picker_' . md5( $type . '|' . implode( ',', $category ) . '|' . $cache_ver . '|' . $config_sig . '|modal_v4' );
	}

	/**
	 * Cache key for qualifying product counts across all valid picker configs.
	 *
	 * @param array<string, array<string, mixed>> $configs Map of type => config.
	 * @return string
	 */
	private static function get_counts_cache_key( array $configs ): string {
		$sig_parts = array();
		foreach ( $configs as $type => $config ) {
			$sig_parts[ $type ] = array(
				'match'    => $config['match'] ?? array(),
				'specs'    => $config['specs'] ?? array(),
				'enriched' => self::get_enriched_signature( $type ),
			);
		}
		$encoded_sigs = function_exists( 'wp_json_encode' )
			? (string) wp_json_encode( $sig_parts )
			: (string) json_encode( $sig_parts );
		$cache_ver    = function_exists( 'get_option' ) ? get_option( self::OPTION_CACHE_VERSION, 0 ) : 0;
		return 'gear_engine_picker_counts_' . md5( (string) $cache_ver . '|' . $encoded_sigs );
	}

	/**
	 * Build an ID and EAN lookup map from the Price Comparison feed once per pass.
	 *
	 * @return array{by_id: array<int, array<string, mixed>>, by_ean: array<string, array<string, mixed>>}
	 */
	private static function build_feed_lookup(): array {
		$by_id  = array();
		$by_ean = array();

		if ( class_exists( 'Gear_Engine_Price_Comparison' ) && method_exists( 'Gear_Engine_Price_Comparison', 'get_feed' ) ) {
			$feed_rows = Gear_Engine_Price_Comparison::get_feed();
			if ( is_array( $feed_rows ) ) {
				foreach ( $feed_rows as $row ) {
					if ( ! is_array( $row ) ) {
						continue;
					}
					$rid = isset( $row['id'] ) ? (int) $row['id'] : 0;
					if ( $rid > 0 ) {
						$by_id[ $rid ] = $row;
					}
					if ( ! empty( $row['altIds'] ) && is_array( $row['altIds'] ) ) {
						foreach ( $row['altIds'] as $alt_id ) {
							$aid = (int) $alt_id;
							if ( $aid > 0 ) {
								$by_id[ $aid ] = $row;
							}
						}
					}
					$rean = trim( (string) ( $row['ean'] ?? '' ) );
					if ( '' !== $rean ) {
						$by_ean[ $rean ] = $row;
					}
				}
			}
		}

		return array(
			'by_id'  => $by_id,
			'by_ean' => $by_ean,
		);
	}

	/**
	 * Attach multi-store pricing and modal specs from a pre-indexed feed lookup.
	 *
	 * @param array<int, array<string, mixed>>                                                       $items       Qualifying items.
	 * @param array{by_id: array<int, array<string, mixed>>, by_ean: array<string, array<string, mixed>>} $feed_lookup Feed lookup.
	 * @return array<int, array<string, mixed>>
	 */
	private static function attach_price_comparison_meta( array $items, array $feed_lookup ): array {
		$by_id  = $feed_lookup['by_id'] ?? array();
		$by_ean = $feed_lookup['by_ean'] ?? array();
		if ( empty( $by_id ) && empty( $by_ean ) ) {
			return $items;
		}

		foreach ( $items as &$item ) {
			$iid   = (int) ( $item['id'] ?? 0 );
			$iean  = trim( (string) ( $item['ean'] ?? '' ) );
			$match = $by_id[ $iid ] ?? ( '' !== $iean ? ( $by_ean[ $iean ] ?? null ) : null );
			if ( is_array( $match ) ) {
				if ( ! empty( $match['stores'] ) && is_array( $match['stores'] ) ) {
					$item['stores'] = $match['stores'];
				}
				if ( ! empty( $match['specs'] ) && is_array( $match['specs'] ) ) {
					$item['modal_specs'] = $match['specs'];
				}
				$alt_ids = array();
				$mid     = isset( $match['id'] ) ? (int) $match['id'] : 0;
				if ( $mid > 0 && $mid !== $iid ) {
					$alt_ids[] = $mid;
				}
				if ( ! empty( $match['altIds'] ) && is_array( $match['altIds'] ) ) {
					foreach ( $match['altIds'] as $aid ) {
						$aid_int = (int) $aid;
						if ( $aid_int > 0 && $aid_int !== $iid && ! in_array( $aid_int, $alt_ids, true ) ) {
							$alt_ids[] = $aid_int;
						}
					}
				}
				if ( ! empty( $alt_ids ) ) {
					$item['alt_ids'] = $alt_ids;
				}
				$match_ean = trim( (string) ( $match['ean'] ?? '' ) );
				if ( '' !== $match_ean && 1 !== preg_match( '/^\d{8,14}$/', $iean ) && 1 === preg_match( '/^\d{8,14}$/', $match_ean ) ) {
					$item['ean'] = $match_ean;
				}
			}
		}
		unset( $item );

		return $items;
	}

	/**
	 * Collapse multi-store listings sharing the same EAN into one representative item.
	 *
	 * Keeps the cheapest positive-priced offer (tie-broken by post ID ascending)
	 * and merges available sizes across stores. Full multi-store pricing is attached
	 * separately via `attach_price_comparison_meta()`.
	 *
	 * @param array<int, array<string, mixed>> $items Qualifying items.
	 * @return array<int, array<string, mixed>>
	 */
	public static function dedupe_by_ean( array $items, array $feed_lookup = array() ): array {
		$size_rank  = self::get_size_rank();
		$by_id      = $feed_lookup['by_id'] ?? array();
		$result     = array();
		$ean_groups = array();
		$ean_order  = array();

		foreach ( $items as $item ) {
			$iid = isset( $item['id'] ) ? (int) $item['id'] : 0;
			$ean = trim( (string) ( $item['ean'] ?? '' ) );
			if ( $iid > 0 && isset( $by_id[ $iid ] ) && is_array( $by_id[ $iid ] ) ) {
				$group_key = 'feed_' . (int) ( $by_id[ $iid ]['id'] ?? $iid );
			} elseif ( '' !== $ean ) {
				$group_key = 'ean_' . ltrim( $ean, '0' );
				if ( 'ean_' === $group_key ) {
					$group_key = 'ean_' . $ean;
				}
			} else {
				$result[] = array( 'passthrough' => $item );
				continue;
			}
			if ( ! isset( $ean_groups[ $group_key ] ) ) {
				$ean_groups[ $group_key ] = array();
				$ean_order[]              = count( $result );
				$result[]                 = array( 'ean' => $group_key );
			}
			$ean_groups[ $group_key ][] = $item;
		}

		$collapsed = array();
		foreach ( $result as $slot ) {
			if ( isset( $slot['passthrough'] ) ) {
				$collapsed[] = $slot['passthrough'];
				continue;
			}
			$group = $ean_groups[ $slot['ean'] ];
			if ( 1 === count( $group ) ) {
				$collapsed[] = $group[0];
				continue;
			}

			usort(
				$group,
				static function ( array $a, array $b ): int {
					$price_a = (float) ( $a['price'] ?? 0 );
					$price_b = (float) ( $b['price'] ?? 0 );
					if ( ( $price_a > 0 ) !== ( $price_b > 0 ) ) {
						return ( $price_a > 0 ) ? -1 : 1;
					}
					if ( $price_a !== $price_b ) {
						return $price_a <=> $price_b;
					}
					return (int) ( $a['id'] ?? 0 ) <=> (int) ( $b['id'] ?? 0 );
				}
			);

			$winner = $group[0];
			$sizes  = array();
			foreach ( $group as $entry ) {
				if ( ! empty( $entry['sizes'] ) && is_array( $entry['sizes'] ) ) {
					foreach ( $entry['sizes'] as $sz ) {
						$sz_str = (string) $sz;
						if ( '' !== $sz_str && ! in_array( $sz_str, $sizes, true ) ) {
							$sizes[] = $sz_str;
						}
					}
				}
			}
			if ( ! empty( $sizes ) ) {
				usort(
					$sizes,
					static function ( string $a, string $b ) use ( $size_rank ): int {
						return ( $size_rank[ $a ] ?? 99 ) <=> ( $size_rank[ $b ] ?? 99 );
					}
				);
				$winner['sizes'] = $sizes;
			}
			if ( empty( $winner['enriched'] ) ) {
				foreach ( $group as $entry ) {
					if ( ! empty( $entry['enriched'] ) ) {
						$winner['enriched'] = true;
						if ( isset( $entry['group_id'] ) ) {
							$winner['group_id'] = $entry['group_id'];
						}
						if ( isset( $entry['specs'] ) && is_array( $entry['specs'] ) ) {
							$winner['specs'] = $entry['specs'];
						}
						if ( isset( $entry['est'] ) && is_array( $entry['est'] ) ) {
							$winner['est'] = $entry['est'];
						}
						break;
					}
				}
			}

			// Pool verified (non-estimated) specs from sibling offers sharing the same EAN.
			$winner_specs = isset( $winner['specs'] ) && is_array( $winner['specs'] ) ? $winner['specs'] : array();
			$winner_est   = isset( $winner['est'] ) && is_array( $winner['est'] ) ? $winner['est'] : array();
			$is_curated   = ! empty( $winner['enriched'] );
			foreach ( $group as $idx => $entry ) {
				if ( 0 === $idx || empty( $entry['specs'] ) || ! is_array( $entry['specs'] ) ) {
					continue;
				}
				$entry_est = isset( $entry['est'] ) && is_array( $entry['est'] ) ? $entry['est'] : array();
				foreach ( $entry['specs'] as $spec_key => $spec_val ) {
					if ( null === $spec_val || false === $spec_val || '' === $spec_val ) {
						continue;
					}
					if ( in_array( $spec_key, $entry_est, true ) ) {
						continue; // Never copy an estimated guess from a sibling.
					}
					$winner_is_est     = in_array( $spec_key, $winner_est, true );
					$winner_is_missing = ! array_key_exists( $spec_key, $winner_specs ) || null === $winner_specs[ $spec_key ] || false === $winner_specs[ $spec_key ] || '' === $winner_specs[ $spec_key ];
					// For curated winners, never overwrite an explicit curated null/false; only fill if estimated or absent key.
					if ( $winner_is_est || ( ! $is_curated && $winner_is_missing ) ) {
						$winner_specs[ $spec_key ] = $spec_val;
						$winner_est                = array_values( array_diff( $winner_est, array( $spec_key ) ) );
					}
				}
			}
			if ( ! empty( $winner_specs ) || isset( $winner['specs'] ) ) {
				$winner['specs'] = $winner_specs;
			}
			if ( isset( $winner['est'] ) || ! empty( $winner_est ) ) {
				$winner['est'] = array_values( $winner_est );
			}

			$collapsed[] = $winner;
		}

		return $collapsed;
	}

	/**
	 * Build, collapse, and enrich qualifying items from a pre-fetched post array.
	 *
	 * @param string                                                                                      $type        Type slug.
	 * @param array<string, mixed>                                                                        $config      Picker config.
	 * @param WP_Post[]                                                                                   $posts       Raw gear posts.
	 * @param bool                                                                                        $has_scope   Whether a category scope restricted the query.
	 * @param array{by_id: array<int, array<string, mixed>>, by_ean: array<string, array<string, mixed>>} $feed_lookup Pre-indexed feed lookup.
	 * @return array<int, array<string, mixed>>
	 */
	private static function build_products_from_posts( string $type, array $config, array $posts, bool $has_scope, array $feed_lookup ): array {
		$items = array();
		foreach ( $posts as $post ) {
			$item = self::build_item( $post, $config, $has_scope );
			if ( $item ) {
				$items[] = $item;
			}
		}
		$items = self::collapse_items( $items, $config, $type );
		$items = self::dedupe_by_ean( $items, $feed_lookup );
		return self::attach_price_comparison_meta( $items, $feed_lookup );
	}

	/**
	 * Qualifying products for a picker type, cached.
	 *
	 * @param string               $type     Type slug.
	 * @param array<string, mixed> $config   Picker config.
	 * @param string[]             $category Optional gear_category term slugs restricting the query.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_products( string $type, array $config, array $category = array() ): array {
		$cache_key = self::get_products_cache_key( $type, $config, $category );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$posts = Gear_Engine_Product_Service::get_raw_posts(
			array(
				'posts_per_page' => (int) apply_filters( 'gear_engine_gear_picker_max_products', 2500 ),
				'category'       => $category,
			)
		);

		$items = self::build_products_from_posts( $type, $config, $posts, (bool) $category, self::build_feed_lookup() );
		set_transient( $cache_key, $items, (int) apply_filters( 'gear_engine_gear_picker_cache_ttl', defined( 'HOUR_IN_SECONDS' ) ? HOUR_IN_SECONDS : 3600 ) );
		return $items;
	}

	/**
	 * Qualifying product counts per picker type, computed in a single raw post scan and cached.
	 *
	 * Returns null when the product catalog service is unavailable (for isolated config tests).
	 *
	 * @return array<string, int>|null
	 */
	public static function get_product_counts(): ?array {
		if ( ! class_exists( 'Gear_Engine_Product_Service' ) ) {
			return null;
		}
		if ( is_array( self::$product_counts_cache ) ) {
			return self::$product_counts_cache;
		}

		$configs = array();
		foreach ( self::get_types() as $type ) {
			$config = self::get_config( $type );
			if ( ! is_wp_error( $config ) ) {
				$configs[ $type ] = $config;
			}
		}

		$cache_key = self::get_counts_cache_key( $configs );
		if ( function_exists( 'get_transient' ) ) {
			$cached = get_transient( $cache_key );
			if ( is_array( $cached ) ) {
				self::$product_counts_cache = $cached;
				return $cached;
			}
		}

		$posts = Gear_Engine_Product_Service::get_raw_posts(
			array(
				'posts_per_page' => (int) apply_filters( 'gear_engine_gear_picker_max_products', 2500 ),
			)
		);

		$counts = array();
		foreach ( $configs as $type => $config ) {
			$items = array();
			foreach ( $posts as $post ) {
				$item = self::build_item( $post, $config, false );
				if ( $item ) {
					$items[] = $item;
				}
			}
			$items           = self::collapse_items( $items, $config, $type );
			$items           = self::dedupe_by_ean( $items );
			$counts[ $type ] = count( $items );
		}

		if ( function_exists( 'set_transient' ) ) {
			$ttl = (int) apply_filters( 'gear_engine_gear_picker_cache_ttl', defined( 'HOUR_IN_SECONDS' ) ? HOUR_IN_SECONDS : 3600 );
			set_transient( $cache_key, $counts, $ttl );
		}

		self::$product_counts_cache = $counts;
		return $counts;
	}

	/**
	 * Whether a picker type exists and matches at least the required minimum number of products.
	 *
	 * @param string $type Picker slug.
	 * @param int    $min  Minimum qualifying products required.
	 * @return bool
	 */
	public static function has_products( string $type, int $min = self::MIN_HUB_PRODUCTS ): bool {
		$type = sanitize_key( $type );
		if ( '' === $type || ! in_array( $type, self::get_types(), true ) ) {
			return false;
		}

		$counts = self::get_product_counts();
		if ( null === $counts ) {
			return true;
		}

		return ( $counts[ $type ] ?? 0 ) >= max( 1, $min );
	}

	/**
	 * Config subset needed by the browser (extraction rules stay on the server).
	 *
	 * @param array<string, mixed> $config Picker config.
	 * @return array<string, mixed>
	 */
	public static function get_client_config( array $config ): array {
		return array_intersect_key( $config, array_flip( array( 'id', 'label', 'pills', 'limit', 'intro', 'steps', 'fallback', 'scoring', 'notes', 'presets' ) ) );
	}

	/**
	 * Render the shortcode.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 * @return string
	 */
	public function render( $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'type'     => 'treadmill',
				'category' => '',
			),
			is_array( $atts ) ? $atts : array(),
			self::SHORTCODE_TAG
		);

		$type = sanitize_key( $atts['type'] );
		if ( 'hub' === $type ) {
			return $this->render_hub( $atts );
		}

		$config = self::get_config( $type );
		if ( is_wp_error( $config ) ) {
			return current_user_can( 'edit_posts' )
				? '<p class="gear-engine-picker-error">' . esc_html( $config->get_error_message() ) . '</p>'
				: '';
		}

		$category = array_values( array_filter( array_map( 'sanitize_title', explode( ',', (string) $atts['category'] ) ) ) );
		$items    = self::get_products( $type, $config, $category );
		$payload  = array(
			'config' => self::get_client_config( $config ),
			'items'  => $items,
		);

		wp_enqueue_style( 'gear-engine-gear-picker' );
		wp_enqueue_script( 'gear-engine-gear-picker' );
		wp_enqueue_style( 'gear-engine-omnisearch' );
		wp_enqueue_script( 'gear-engine-omnisearch' );

		ob_start();
		include GEAR_ENGINE_PATH . 'modules/gear-picker/templates/picker-container.php';
		return (string) ob_get_clean();
	}

	/**
	 * Return an inline SVG icon for a hub card.
	 *
	 * @param string $icon Icon key.
	 * @return string SVG markup.
	 */
	public static function get_hub_icon( string $icon ): string {
		$stroke = 'stroke="currentColor" stroke-width="var(--ge-icon-stroke, 1.75px)" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"';
		switch ( $icon ) {
			case 'treadmill':
				return '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" ' . $stroke . '><circle cx="17" cy="4" r="2"/><path d="M4 17l6-3 3 2 5-6"/><path d="M10 14l-2 5-5-2"/><path d="M21 21H3"/></svg>';
			case 'rower':
				return '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" ' . $stroke . '><circle cx="18" cy="5" r="2"/><path d="M4 19l4-3 5 2 7-6"/><path d="M2 12h5l3 4"/><path d="M7 21h14"/></svg>';
			case 'bike':
				return '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" ' . $stroke . '><circle cx="5.5" cy="17.5" r="3.5"/><circle cx="18.5" cy="17.5" r="3.5"/><path d="M15 6h2l3 6.5-1.5.5"/><path d="M12 17.5V14l-3-3 4-3 3 3"/><circle cx="12" cy="5" r="1"/></svg>';
			case 'ellipse':
				return '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" ' . $stroke . '><circle cx="12" cy="4" r="2"/><path d="M8 9l8 2-2 9-4-1"/><path d="M6 19l4-1 2-6"/><ellipse cx="12" cy="19" rx="8" ry="3"/></svg>';
			case 'dumbbell':
				return '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" ' . $stroke . '><path d="M6 5v14M18 5v14M2 9v6M22 9v6M6 12h12"/></svg>';
			case 'multigym':
				return '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" ' . $stroke . '><rect x="4" y="3" width="16" height="18" rx="2"/><line x1="4" y1="9" x2="20" y2="9"/><line x1="4" y1="15" x2="20" y2="15"/><line x1="12" y1="3" x2="12" y2="21"/></svg>';
			case 'rack':
				return '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" ' . $stroke . '><line x1="4" y1="3" x2="4" y2="21"/><line x1="20" y1="3" x2="20" y2="21"/><line x1="4" y1="7" x2="20" y2="7"/><circle cx="8" cy="7" r="1.5"/><circle cx="16" cy="7" r="1.5"/><line x1="2" y1="21" x2="22" y2="21"/></svg>';
			case 'bench':
				return '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" ' . $stroke . '><line x1="2" y1="10" x2="22" y2="10"/><path d="M4 10v7M20 10v7M12 10v7"/><line x1="2" y1="17" x2="6" y2="17"/><line x1="18" y1="17" x2="22" y2="17"/></svg>';
			case 'shield':
				return '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" ' . $stroke . '><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><polyline points="9 12 11 14 15 10"/></svg>';
			case 'target':
				return '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" ' . $stroke . '><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/></svg>';
			case 'activity':
				return '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" ' . $stroke . '><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg>';
			default:
				return '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" ' . $stroke . '><circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15 15"/></svg>';
		}
	}

	/**
	 * Retrieve catalog structure and guides for the Hub view.
	 *
	 * @return array{categories: array<string, array<string, string>>, items: array<int, array<string, mixed>>}
	 */
	public static function get_hub_data(): array {
		$available_types = self::get_types();

		$categories = array(
			'all'       => array(
				'id'    => 'all',
				'label' => __( 'Alle', 'gear-engine' ),
				'desc'  => __( 'Alle tilgjengelige utstyrsvelgere.', 'gear-engine' ),
			),
			'kondisjon' => array(
				'id'    => 'kondisjon',
				'label' => __( 'Kondisjon', 'gear-engine' ),
				'desc'  => __( 'Apparater for hjerte, lunge og forbrenning.', 'gear-engine' ),
			),
			'styrke'    => array(
				'id'    => 'styrke',
				'label' => __( 'Styrke', 'gear-engine' ),
				'desc'  => __( 'Utstyr for muskelvekst og funksjonell styrke.', 'gear-engine' ),
			),
			'rehab'     => array(
				'id'    => 'rehab',
				'label' => __( 'Rehab og Helse', 'gear-engine' ),
				'desc'  => __( 'Skånsomme apparater med minimal leddbelastning.', 'gear-engine' ),
			),
		);

		$items = array(
			// 1. Kondisjon
			array(
				'slug'          => 'treadmill',
				'category'      => 'kondisjon',
				'category_name' => __( 'Kondisjon', 'gear-engine' ),
				'title'         => __( 'Tredemølle', 'gear-engine' ),
				'desc'          => __( 'Riktig motor, demping og løpeflate for din vekt og fart.', 'gear-engine' ),
				'badge'         => __( 'Mest populær', 'gear-engine' ),
				'time'          => __( '1 min test', 'gear-engine' ),
				'image'         => '',
				'icon'          => 'treadmill',
				'available'     => in_array( 'treadmill', $available_types, true ),
			),
			array(
				'slug'          => 'romaskin',
				'category'      => 'kondisjon',
				'category_name' => __( 'Kondisjon', 'gear-engine' ),
				'title'         => __( 'Romaskin', 'gear-engine' ),
				'desc'          => __( 'Vann, luft eller magnet tilpasset støynivå og rygg.', 'gear-engine' ),
				'badge'         => __( 'Mest effektiv', 'gear-engine' ),
				'time'          => __( '1 min test', 'gear-engine' ),
				'image'         => '',
				'icon'          => 'rower',
				'available'     => in_array( 'romaskin', $available_types, true ),
			),
			array(
				'slug'          => 'ergometersykkel',
				'category'      => 'kondisjon',
				'category_name' => __( 'Kondisjon', 'gear-engine' ),
				'title'         => __( 'Treningssykkel', 'gear-engine' ),
				'desc'          => __( 'Skånsom kondisjon og sittestilling for knær og hofter.', 'gear-engine' ),
				'badge'         => __( 'Leddvennlig', 'gear-engine' ),
				'time'          => __( '1 min test', 'gear-engine' ),
				'image'         => '',
				'icon'          => 'bike',
				'available'     => in_array( 'ergometersykkel', $available_types, true ),
			),
			array(
				'slug'          => 'ellipsetrener',
				'category'      => 'kondisjon',
				'category_name' => __( 'Kondisjon', 'gear-engine' ),
				'title'         => __( 'Ellipsetrener', 'gear-engine' ),
				'desc'          => __( 'Effektiv helkroppstrening uten støt mot leddene.', 'gear-engine' ),
				'badge'         => __( 'Skånsom', 'gear-engine' ),
				'time'          => __( '1 min test', 'gear-engine' ),
				'image'         => '',
				'icon'          => 'ellipse',
				'available'     => in_array( 'ellipsetrener', $available_types, true ),
			),

			// 2. Styrke
			array(
				'slug'          => 'manualer',
				'category'      => 'styrke',
				'category_name' => __( 'Styrke', 'gear-engine' ),
				'title'         => __( 'Justerbare Manualer', 'gear-engine' ),
				'desc'          => __( 'Kompakte vektsystemer for komplett hjemmestyrke.', 'gear-engine' ),
				'badge'         => __( 'Plassbesparende', 'gear-engine' ),
				'time'          => __( '1 min test', 'gear-engine' ),
				'image'         => '',
				'icon'          => 'dumbbell',
				'available'     => in_array( 'manualer', $available_types, true ),
			),
			array(
				'slug'          => 'multigym',
				'category'      => 'styrke',
				'category_name' => __( 'Styrke', 'gear-engine' ),
				'title'         => __( 'Multigym', 'gear-engine' ),
				'desc'          => __( 'Alt-i-ett treningsstasjon med magasin og kabler.', 'gear-engine' ),
				'badge'         => __( 'Helkropp', 'gear-engine' ),
				'time'          => __( '1 min test', 'gear-engine' ),
				'image'         => '',
				'icon'          => 'multigym',
				'available'     => in_array( 'multigym', $available_types, true ),
			),
			array(
				'slug'          => 'kneboystativ',
				'category'      => 'styrke',
				'category_name' => __( 'Styrke', 'gear-engine' ),
				'title'         => __( 'Knebøystativ og Rack', 'gear-engine' ),
				'desc'          => __( 'Sikker trening i knebøy, benkpress og baseøvelser.', 'gear-engine' ),
				'badge'         => __( 'Tung styrke', 'gear-engine' ),
				'time'          => __( '1 min test', 'gear-engine' ),
				'image'         => '',
				'icon'          => 'rack',
				'available'     => in_array( 'kneboystativ', $available_types, true ),
			),
			array(
				'slug'          => 'treningsbenk',
				'category'      => 'styrke',
				'category_name' => __( 'Styrke', 'gear-engine' ),
				'title'         => __( 'Treningsbenk', 'gear-engine' ),
				'desc'          => __( 'Stabile flat- og skråbenker med god vektkapasitet.', 'gear-engine' ),
				'badge'         => __( 'Basisutstyr', 'gear-engine' ),
				'time'          => __( '1 min test', 'gear-engine' ),
				'image'         => '',
				'icon'          => 'bench',
				'available'     => in_array( 'treningsbenk', $available_types, true ),
			),

			// 3. Rehab & Helse
			array(
				'slug'          => 'rehab-guide',
				'category'      => 'rehab',
				'category_name' => __( 'Rehab og Helse', 'gear-engine' ),
				'title'         => __( 'Rehab-guiden', 'gear-engine' ),
				'desc'          => __( 'Finn riktig støtte, sirkulasjon og avlastning for dine ledd.', 'gear-engine' ),
				'badge'         => __( 'Anbefalt start', 'gear-engine' ),
				'time'          => __( '1 min test', 'gear-engine' ),
				'image'         => '',
				'icon'          => 'shield',
				'available'     => in_array( 'rehab-guide', $available_types, true ),
			),
			array(
				'slug'          => 'knestotte',
				'category'      => 'rehab',
				'category_name' => __( 'Rehab og Helse', 'gear-engine' ),
				'title'         => __( 'Knestøtte og Kneskinne', 'gear-engine' ),
				'desc'          => __( 'Skiller mellom kompresjonssleeve, sideavstivere og hengslede skinner.', 'gear-engine' ),
				'badge'         => __( 'Leddstøtte', 'gear-engine' ),
				'time'          => __( '1 min test', 'gear-engine' ),
				'image'         => '',
				'icon'          => 'shield',
				'available'     => in_array( 'knestotte', $available_types, true ),
			),
			array(
				'slug'          => 'ankelstotte',
				'category'      => 'rehab',
				'category_name' => __( 'Rehab og Helse', 'gear-engine' ),
				'title'         => __( 'Ankelstøtte og Ankelbandasje', 'gear-engine' ),
				'desc'          => __( 'Skiller mellom elastisk kompresjon, strapstøtte og halvstive skinner.', 'gear-engine' ),
				'badge'         => __( 'Leddstøtte', 'gear-engine' ),
				'time'          => __( '1 min test', 'gear-engine' ),
				'image'         => '',
				'icon'          => 'shield',
				'available'     => in_array( 'ankelstotte', $available_types, true ),
			),
			array(
				'slug'          => 'skaansom-kondisjon',
				'category'      => 'rehab',
				'category_name' => __( 'Rehab og Helse', 'gear-engine' ),
				'title'         => __( 'Skånsom Kondisjon', 'gear-engine' ),
				'desc'          => __( 'Lavt innsteg, oppreist sittestilling og myk motstand.', 'gear-engine' ),
				'badge'         => __( 'Leddskånsom', 'gear-engine' ),
				'time'          => __( '1 min test', 'gear-engine' ),
				'image'         => '',
				'icon'          => 'shield',
				'available'     => in_array( 'skaansom-kondisjon', $available_types, true ),
			),
			array(
				'slug'          => 'balanse',
				'category'      => 'rehab',
				'category_name' => __( 'Rehab og Helse', 'gear-engine' ),
				'title'         => __( 'Balanse og Stabilitet', 'gear-engine' ),
				'desc'          => __( 'Puter og brett for stabilitet og leddopptrening.', 'gear-engine' ),
				'badge'         => __( 'Forebyggende', 'gear-engine' ),
				'time'          => __( '1 min test', 'gear-engine' ),
				'image'         => '',
				'icon'          => 'target',
				'available'     => in_array( 'balanse', $available_types, true ),
			),
			array(
				'slug'          => 'pedaltrener',
				'category'      => 'rehab',
				'category_name' => __( 'Rehab og Helse', 'gear-engine' ),
				'title'         => __( 'Pedaltrener', 'gear-engine' ),
				'desc'          => __( 'Sirkulasjonstrening fra stol og sofa i stuen.', 'gear-engine' ),
				'badge'         => __( 'Kompakt', 'gear-engine' ),
				'time'          => __( '1 min test', 'gear-engine' ),
				'image'         => '',
				'icon'          => 'activity',
				'available'     => in_array( 'pedaltrener', $available_types, true ),
			),
		);

		foreach ( $items as &$item ) {
			$slug            = (string) $item['slug'];
			$img_url         = '';
			$exts            = array( 'webp', 'png', 'jpg', 'jpeg' );
			$slug_candidates = array( $slug );
			if ( 'treadmill' === $slug ) {
				$slug_candidates[] = 'tredemolle';
			} elseif ( 'tredemolle' === $slug ) {
				$slug_candidates[] = 'treadmill';
			}
			foreach ( $slug_candidates as $cand_slug ) {
				foreach ( $exts as $ext ) {
					$candidate_file = GEAR_ENGINE_PATH . 'modules/gear-picker/assets/images/' . $cand_slug . '.' . $ext;
					if ( file_exists( $candidate_file ) ) {
						$img_url = GEAR_ENGINE_URL . 'modules/gear-picker/assets/images/' . $cand_slug . '.' . $ext;
						break 2;
					}
				}
			}
			/**
			 * Filters the image URL for a gear picker hub card.
			 *
			 * @param string $img_url Resolved local image URL, or empty string.
			 * @param string $slug    Picker slug.
			 * @param array  $item    Item metadata.
			 */
			$item['image'] = (string) apply_filters( 'gear_engine_picker_hub_item_image', $img_url, $slug, $item );
		}
		unset( $item );

		$product_counts = self::get_product_counts();
		if ( is_array( $product_counts ) ) {
			foreach ( $items as &$item ) {
				$item['product_count'] = (int) ( $product_counts[ $item['slug'] ] ?? 0 );
			}
			unset( $item );

			$items = array_values(
				array_filter(
					$items,
					static function ( array $item ) use ( $product_counts ): bool {
						return ! empty( $item['available'] ) && ( $product_counts[ $item['slug'] ] ?? 0 ) >= self::MIN_HUB_PRODUCTS;
					}
				)
			);

			$active_cats = array();
			foreach ( $items as $item ) {
				if ( ! empty( $item['category'] ) ) {
					$active_cats[ (string) $item['category'] ] = true;
				}
			}

			$categories = array_filter(
				$categories,
				static function ( string $cat_id ) use ( $active_cats ): bool {
					return 'all' === $cat_id || isset( $active_cats[ $cat_id ] );
				},
				ARRAY_FILTER_USE_KEY
			);
		}

		return apply_filters(
			'gear_engine_gear_picker_hub_data',
			array(
				'categories' => $categories,
				'items'      => $items,
			)
		);
	}

	/**
	 * Render the hub shortcode [gear_engine_gear_picker_hub].
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 * @return string
	 */
	public function render_hub( $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'kategori' => '',
				'category' => '',
			),
			is_array( $atts ) ? $atts : array(),
			self::HUB_SHORTCODE_TAG
		);

		// If a specific quiz type is requested via query param (e.g. ?type=treadmill), render that quiz with a back button.
		if ( isset( $_GET['type'] ) && '' !== $_GET['type'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation.
			$selected_type = sanitize_key( wp_unslash( $_GET['type'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$type_config   = self::get_config( $selected_type );

			if ( ! is_wp_error( $type_config ) ) {
				$back_url = esc_url( remove_query_arg( 'type' ) );
				$output   = '<nav class="gear-engine-hub__back-bar" aria-label="' . esc_attr__( 'Navigasjon', 'gear-engine' ) . '">'
					. '<a href="' . $back_url . '" class="gear-engine-hub__back-btn" aria-label="' . esc_attr__( 'Tilbake til alle utstyrsvelgere', 'gear-engine' ) . '" title="' . esc_attr__( 'Tilbake til alle utstyrsvelgere', 'gear-engine' ) . '">'
					. '<span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>'
					. '</a>'
					. '<a href="' . $back_url . '" class="gear-engine-hub__back-title" style="text-decoration:none">' . esc_html__( 'Alle utstyrsvelgere', 'gear-engine' ) . '</a>'
					. '</nav>';
				$output .= $this->render( array( 'type' => $selected_type ) );
				return $output;
			}
		}

		$hub_data         = self::get_hub_data();
		$categories       = $hub_data['categories'] ?? array();
		$items            = $hub_data['items'] ?? array();
		$initial_category = sanitize_key( (string) ( $atts['kategori'] ?: $atts['category'] ) );

		if ( '' === $initial_category && isset( $_GET['kategori'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$initial_category = sanitize_key( wp_unslash( $_GET['kategori'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		} elseif ( '' === $initial_category && isset( $_GET['cat'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$initial_category = sanitize_key( wp_unslash( $_GET['cat'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		if ( '' !== $initial_category && ! isset( $categories[ $initial_category ] ) ) {
			$initial_category = 'all';
		}

		wp_enqueue_style( 'gear-engine-gear-picker' );
		wp_enqueue_script( 'gear-engine-gear-picker-hub' );

		ob_start();
		include GEAR_ENGINE_PATH . 'modules/gear-picker/templates/picker-hub.php';
		return (string) ob_get_clean();
	}
}
