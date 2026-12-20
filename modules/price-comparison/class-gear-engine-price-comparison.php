<?php
/**
 * Price Comparison Engine Module.
 *
 * Faceted price comparison catalog for exercise gear across partner shops,
 * with real-time filtering, dual-range price slider, category tabs,
 * and grid/list layout toggling.
 *
 * @package GearEngine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Class Gear_Engine_Price_Comparison
 */
class Gear_Engine_Price_Comparison {

	/**
	 * Shortcode tag.
	 */
	public const SHORTCODE_TAG = 'gear_engine_price_comparison';

	/**
	 * Secondary alias shortcode tag.
	 */
	public const SHORTCODE_ALIAS = 'fysionett_prissammenligning';

	/**
	 * Global omni-search shortcode tag.
	 */
	public const SEARCH_SHORTCODE_TAG = 'gear_engine_search';

	/**
	 * Secondary alias for global omni-search shortcode.
	 */
	public const SEARCH_SHORTCODE_ALIAS = 'fysionett_sok';

	/**
	 * Option holding cache version for feed invalidation.
	 */
	public const OPTION_CACHE_VERSION = 'gear_engine_price_comparison_cache_version';

	/**
	 * Option holding cache version for editorial article search index invalidation.
	 */
	public const OPTION_ARTICLES_CACHE_VERSION = 'gear_engine_articles_cache_version';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'register_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
		add_action( 'save_post_' . Gear_Engine_CPT::POST_TYPE, array( __CLASS__, 'flush_cache' ) );
		add_action( 'save_post_post', array( __CLASS__, 'maybe_flush_articles_cache_on_save' ), 10, 2 );
		add_action( 'deleted_post', array( __CLASS__, 'maybe_flush_cache_on_delete' ), 10, 2 );
		add_action( 'deleted_post', array( __CLASS__, 'maybe_flush_articles_cache_on_delete' ), 10, 2 );
	}

	/**
	 * Register public read-only REST endpoint for lazy-loading Omnisearch feed data.
	 *
	 * @return void
	 */
	public function register_rest_routes(): void {
		if ( ! function_exists( 'register_rest_route' ) ) {
			return;
		}
		register_rest_route(
			'gear-engine/v1',
			'/search-feed',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_get_search_feed' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * REST handler returning versioned feed products and global search index for Omnisearch.
	 *
	 * @return WP_REST_Response|array<string, mixed>
	 */
	public static function rest_get_search_feed() {
		$feed_ver = (int) get_option( self::OPTION_CACHE_VERSION, 0 ) . '_' . (int) get_option( self::OPTION_ARTICLES_CACHE_VERSION, 0 );
		$payload  = array(
			'version'     => $feed_ver,
			'products'    => self::get_feed(),
			'articles'    => self::get_articles_index(),
			'searchIndex' => self::get_global_search_index(),
		);
		if ( class_exists( 'WP_REST_Response' ) ) {
			$response = new WP_REST_Response( $payload, 200 );
			if ( method_exists( $response, 'header' ) ) {
				$response->header( 'Cache-Control', 'public, max-age=300, stale-while-revalidate=600' );
			}
			return $response;
		}
		return $payload;
	}

	/**
	 * Register module scripts and styles.
	 *
	 * @return void
	 */
	public function register_assets(): void {
		$base_url       = GEAR_ENGINE_URL . 'modules/price-comparison/assets/';
		$base_path      = GEAR_ENGINE_PATH . 'modules/price-comparison/assets/';
		$omni_css_path  = $base_path . 'css/omnisearch-modal.css';
		$omni_js_path   = $base_path . 'js/omnisearch-core.js';
		$omni_css_mtime = file_exists( $omni_css_path ) ? filemtime( $omni_css_path ) : false;
		$omni_js_mtime  = file_exists( $omni_js_path ) ? filemtime( $omni_js_path ) : false;
		$css_path       = $base_path . 'css/price-comparison.css';
		$js_path        = $base_path . 'js/price-comparison.js';
		$css_mtime      = file_exists( $css_path ) ? filemtime( $css_path ) : false;
		$js_mtime       = file_exists( $js_path ) ? filemtime( $js_path ) : false;

		// Lightweight shared Omnisearch + 840px Product Detail Modal bundle.
		wp_register_style(
			'gear-engine-omnisearch',
			$base_url . 'css/omnisearch-modal.css',
			array( 'gear-engine-tokens', 'gear-engine-material-symbols' ),
			false !== $omni_css_mtime ? (string) $omni_css_mtime : GEAR_ENGINE_VERSION
		);

		wp_register_script(
			'gear-engine-omnisearch',
			$base_url . 'js/omnisearch-core.js',
			array(),
			false !== $omni_js_mtime ? (string) $omni_js_mtime : GEAR_ENGINE_VERSION,
			true
		);

		// Catalog add-on loaded only by [gear_engine_price_comparison].
		wp_register_style(
			'gear-engine-price-comparison',
			$base_url . 'css/price-comparison.css',
			array( 'gear-engine-omnisearch' ),
			false !== $css_mtime ? (string) $css_mtime : GEAR_ENGINE_VERSION
		);

		wp_register_script(
			'gear-engine-price-comparison',
			$base_url . 'js/price-comparison.js',
			array( 'gear-engine-omnisearch' ),
			false !== $js_mtime ? (string) $js_mtime : GEAR_ENGINE_VERSION,
			true
		);
	}

	/**
	 * Register shortcodes.
	 *
	 * @return void
	 */
	public function register_shortcode(): void {
		add_shortcode( self::SHORTCODE_TAG, array( $this, 'render' ) );
		add_shortcode( self::SHORTCODE_ALIAS, array( $this, 'render' ) );
		add_shortcode( self::SEARCH_SHORTCODE_TAG, array( $this, 'render_search_shortcode' ) );
		add_shortcode( self::SEARCH_SHORTCODE_ALIAS, array( $this, 'render_search_shortcode' ) );
		add_shortcode( 'gear_search', array( $this, 'render_search_shortcode' ) );
	}

	/**
	 * Flush transient cache on product updates.
	 *
	 * @return void
	 */
	public static function flush_cache(): void {
		if ( class_exists( 'Gear_Engine_Sync_Engine' ) && Gear_Engine_Sync_Engine::is_bulk_syncing() ) {
			return;
		}
		update_option( self::OPTION_CACHE_VERSION, time(), false );
	}

	/**
	 * Flush price comparison cache only when an `exercise_gear` post is deleted.
	 *
	 * @param int          $post_id Deleted post ID.
	 * @param WP_Post|null $post    Deleted post object when passed by core.
	 * @return void
	 */
	public static function maybe_flush_cache_on_delete( int $post_id, $post = null ): void {
		$post_type = '';
		if ( $post instanceof WP_Post ) {
			$post_type = (string) $post->post_type;
		} elseif ( function_exists( 'get_post_type' ) ) {
			$post_type = (string) get_post_type( $post_id );
		}
		if ( Gear_Engine_CPT::POST_TYPE !== $post_type ) {
			return;
		}
		self::flush_cache();
	}

	/**
	 * Flush articles search index cache on publish/update, ignoring revisions, autosaves, and auto-drafts.
	 *
	 * @param int          $post_id Post ID.
	 * @param WP_Post|null $post    Post object when provided by core.
	 * @return void
	 */
	public static function maybe_flush_articles_cache_on_save( int $post_id, $post = null ): void {
		if ( function_exists( 'wp_is_post_revision' ) && wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( function_exists( 'wp_is_post_autosave' ) && wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( $post instanceof WP_Post && 'auto-draft' === $post->post_status ) {
			return;
		}
		self::flush_articles_cache();
	}

	/**
	 * Flush transient cache for the editorial articles search index.
	 *
	 * @return void
	 */
	public static function flush_articles_cache(): void {
		update_option( self::OPTION_ARTICLES_CACHE_VERSION, time(), false );
	}

	/**
	 * Flush articles search index cache only when a standard blog post is deleted.
	 *
	 * @param int          $post_id Deleted post ID.
	 * @param WP_Post|null $post    Deleted post object when passed by core.
	 * @return void
	 */
	public static function maybe_flush_articles_cache_on_delete( int $post_id, $post = null ): void {
		$post_type = '';
		if ( $post instanceof WP_Post ) {
			$post_type = (string) $post->post_type;
		} elseif ( function_exists( 'get_post_type' ) ) {
			$post_type = (string) get_post_type( $post_id );
		}
		if ( 'post' !== $post_type ) {
			return;
		}
		self::flush_articles_cache();
	}

	/**
	 * Build lightweight transient-cached search index for published WordPress articles (posts).
	 *
	 * Loaded lazily via /wp-json/gear-engine/v1/search-feed so zero bytes are added to initial HTML.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_articles_index(): array {
		$cache_key = 'gear_engine_articles_search_index_v1_' . (int) get_option( self::OPTION_ARTICLES_CACHE_VERSION, 0 );
		if ( function_exists( 'get_transient' ) ) {
			$cached = get_transient( $cache_key );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		if ( ! class_exists( 'WP_Query' ) ) {
			return array();
		}

		$query = new WP_Query(
			array(
				'post_type'              => 'post',
				'post_status'            => 'publish',
				'posts_per_page'         => 600,
				'orderby'                => 'date',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => true,
			)
		);

		$posts    = is_array( $query->posts ) ? $query->posts : array();
		$articles = array();

		foreach ( $posts as $post ) {
			if ( ! is_object( $post ) || empty( $post->ID ) ) {
				continue;
			}
			if ( isset( $post->post_type ) && 'post' !== (string) $post->post_type ) {
				continue;
			}
			$title = trim( html_entity_decode( wp_strip_all_tags( (string) ( $post->post_title ?? '' ) ), ENT_QUOTES, 'UTF-8' ) );
			if ( '' === $title ) {
				continue;
			}

			$url = function_exists( 'get_permalink' )
				? (string) get_permalink( (int) $post->ID )
				: ( function_exists( 'home_url' ) ? home_url( '/?p=' . (int) $post->ID ) : '/?p=' . (int) $post->ID );
			if ( '' === $url ) {
				continue;
			}

			$cat_names   = array();
			$primary_cat = '';
			if ( function_exists( 'get_the_category' ) ) {
				$cats = get_the_category( (int) $post->ID );
				if ( is_array( $cats ) ) {
					foreach ( $cats as $c ) {
						$cname = trim( (string) ( $c->name ?? '' ) );
						if ( '' === $cname ) {
							continue;
						}
						$cat_names[] = $cname;
						$clower      = mb_strtolower( $cname, 'UTF-8' );
						if ( '' === $primary_cat && 'ukategorisert' !== $clower && 'uncategorized' !== $clower ) {
							$primary_cat = $cname;
						}
					}
					if ( '' === $primary_cat && ! empty( $cat_names ) ) {
						$primary_cat = $cat_names[0];
					}
				}
			}

			$tag_names = array();
			if ( function_exists( 'get_the_tags' ) ) {
				$tags = get_the_tags( (int) $post->ID );
				if ( is_array( $tags ) ) {
					foreach ( $tags as $t ) {
						$tname = trim( (string) ( $t->name ?? '' ) );
						if ( '' !== $tname ) {
							$tag_names[] = $tname;
						}
					}
				}
			}

			$raw_excerpt = trim( wp_strip_all_tags( (string) ( $post->post_excerpt ?? '' ) ) );
			if ( '' === $raw_excerpt ) {
				$raw_content = trim( wp_strip_all_tags( (string) ( $post->post_content ?? '' ) ) );
				$raw_excerpt = '' !== $raw_content
					? ( function_exists( 'wp_trim_words' ) ? wp_trim_words( $raw_content, 14, '…' ) : mb_substr( $raw_content, 0, 110, 'UTF-8' ) )
					: '';
			} else {
				$raw_excerpt = function_exists( 'wp_trim_words' ) ? wp_trim_words( $raw_excerpt, 14, '…' ) : mb_substr( $raw_excerpt, 0, 110, 'UTF-8' );
			}
			$subtitle = '' !== $raw_excerpt ? $raw_excerpt : $primary_cat;
			$keywords = mb_strtolower( trim( implode( ' ', array_merge( $cat_names, $tag_names ) ) ), 'UTF-8' );

			$articles[] = array(
				'id'       => (int) $post->ID,
				'type'     => 'article',
				'title'    => $title,
				'subtitle' => $subtitle,
				'category' => $primary_cat,
				'keywords' => $keywords,
				'url'      => esc_url_raw( $url ),
			);
		}

		/**
		 * Filter the articles index exposed to Omnisearch.
		 *
		 * @param array<int, array<string, mixed>> $articles Indexed article records.
		 */
		$articles = (array) apply_filters( 'gear_engine_articles_search_index', $articles );

		if ( function_exists( 'set_transient' ) ) {
			set_transient( $cache_key, $articles, HOUR_IN_SECONDS );
		}

		return $articles;
	}

	/**
	 * Infer department slug from category name and post title.
	 *
	 * @param string $category   Category name.
	 * @param string $post_title Post title.
	 * @return string Department slug (kondisjon, styrke, rehabilitering, restitusjon).
	 */
	public static function infer_department( string $category, string $post_title = '' ): string {
		$text = mb_strtolower( $category . ' ' . $post_title, 'UTF-8' );

		if ( preg_match( '/tredem[øo]lle|romaskin|sykkel|spinningsykkel|ellipse|\bski(?:erg|maskin|trainer)?\b/ui', $text ) ) {
			return 'kondisjon';
		}
		if ( preg_match( '/manual|dumbbell|vektstang|barbell|kettlebell|rack|stativ|vektplate|benk/ui', $text ) ) {
			return 'styrke';
		}
		if ( preg_match( '/knest[øo]tte|ankelst[øo]tte|ryggbelte|st[øo]tte|skinne|ortose|bandasje|tommel|h[åa]ndledd|albue|stokk|krykke|balanse|pedaltrener|kne|ankel|rygg|strikk|powerband|rehab/ui', $text ) ) {
			return 'rehabilitering';
		}
		if ( preg_match( '/massasje|theragun|foam|tens|restitusjon/ui', $text ) ) {
			return 'restitusjon';
		}

		return 'kondisjon';
	}

	/**
	 * Get fallback products matching the user's Unsplash reference dataset.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_fallback_products(): array {
		$mock_img_base = GEAR_ENGINE_URL . 'modules/price-comparison/assets/images/mock-products/';

		return array(
			array(
				'id'            => 1,
				'department'    => 'kondisjon',
				'category'      => 'Romaskiner',
				'brand'         => 'Concept2',
				'name'          => 'RowErg PM5 Romaskin Standard',
				'currentPrice'  => 12490,
				'originalPrice' => 15600,
				'discount'      => 20,
				'shop'          => 'Fjellsport',
				'otherShops'    => 3,
				'inStock'       => true,
				'image'         => $mock_img_base . 'rowing-machine.png',
				'url'           => '#',
				'stores'        => array(
					array( 'shop' => 'Fjellsport', 'price' => 12490, 'inStock' => true, 'isBest' => true, 'url' => '#' ),
					array( 'shop' => 'Treningspartner', 'price' => 12990, 'inStock' => true, 'isBest' => false, 'url' => '#' ),
					array( 'shop' => 'X-Life', 'price' => 13490, 'inStock' => true, 'isBest' => false, 'url' => '#' ),
					array( 'shop' => 'Anton Sport', 'price' => 13990, 'inStock' => false, 'isBest' => false, 'url' => '#' ),
				),
				'specs'         => array(
					'Motstand'        => 'Luftmotstand',
					'Brukervekt'      => '227 kg',
					'Skjerm'          => 'PM5',
					'Plassbesparende' => 'Ja (delt i 2)',
					'Setehøyde'       => '36 cm',
				),
			),
			array(
				'id'            => 2,
				'department'    => 'kondisjon',
				'category'      => 'Tredemøller',
				'brand'         => 'Sole',
				'name'          => 'F85 Tredemølle 2024-modell m/Bluetooth og touchskjerm',
				'currentPrice'  => 24900,
				'originalPrice' => 29294,
				'discount'      => 15,
				'shop'          => 'Treningspartner',
				'otherShops'    => 2,
				'inStock'       => true,
				'image'         => $mock_img_base . 'treadmill.png',
				'url'           => '#',
				'stores'        => array(
					array( 'shop' => 'Treningspartner', 'price' => 24900, 'inStock' => true, 'isBest' => true, 'url' => '#' ),
					array( 'shop' => 'Gymgrossisten', 'price' => 26490, 'inStock' => true, 'isBest' => false, 'url' => '#' ),
					array( 'shop' => 'Fjellsport', 'price' => 27990, 'inStock' => false, 'isBest' => false, 'url' => '#' ),
				),
				'specs'         => array(
					'Toppfart'      => '22 km/t',
					'Motor'         => '4.0 HK',
					'Løpeflate'     => '56 x 152 cm',
					'Maks stigning' => '15 %',
					'Brukervekt'    => '165 kg',
					'Vekt'          => '125 kg',
				),
			),
			array(
				'id'            => 3,
				'department'    => 'styrke',
				'category'      => 'Kettlebells',
				'brand'         => 'Abilica',
				'name'          => 'Competition Kettlebell 16kg',
				'currentPrice'  => 899,
				'originalPrice' => 1199,
				'discount'      => 25,
				'shop'          => 'X-Life',
				'otherShops'    => 1,
				'inStock'       => true,
				'image'         => 'https://images.unsplash.com/photo-1584735935682-2f2b69dff9d2?auto=format&fit=crop&w=400&h=400&q=80',
				'url'           => '#',
				'stores'        => array(
					array( 'shop' => 'X-Life', 'price' => 899, 'inStock' => true, 'isBest' => true, 'url' => '#' ),
					array( 'shop' => 'Treningspartner', 'price' => 999, 'inStock' => true, 'isBest' => false, 'url' => '#' ),
				),
				'specs'         => array(
					'Vekt' => '16 kg',
					'Type' => 'Konkurranse (stål)',
					'Grep' => '33 mm',
				),
			),
			array(
				'id'            => 4,
				'department'    => 'styrke',
				'category'      => 'Racks og stativer',
				'brand'         => 'Titan Life',
				'name'          => 'Squat Rack Pro Hjemmegym',
				'currentPrice'  => 3499,
				'originalPrice' => 4500,
				'discount'      => 22,
				'shop'          => 'Treningspartner',
				'otherShops'    => 0,
				'inStock'       => true,
				'image'         => 'https://images.unsplash.com/photo-1518611012118-696072aa579a?auto=format&fit=crop&w=400&h=400&q=80',
				'url'           => '#',
				'specs'         => array(
					'Maksbelastning' => '300 kg',
					'Høyde'          => '180 cm',
					'Bredde'         => '120 cm',
					'Vekt'           => '55 kg',
				),
			),
			array(
				'id'            => 5,
				'department'    => 'styrke',
				'category'      => 'Vektstenger',
				'brand'         => 'Gymgrossisten',
				'name'          => 'Olympisk Vektstang 20kg',
				'currentPrice'  => 1999,
				'originalPrice' => 2499,
				'discount'      => 20,
				'shop'          => 'Gymgrossisten',
				'otherShops'    => 0,
				'inStock'       => true,
				'image'         => 'https://images.unsplash.com/photo-1571019614242-c5c5dee9f50b?auto=format&fit=crop&w=400&h=400&q=80',
				'url'           => '#',
				'specs'         => array(
					'Vekt'           => '20 kg',
					'Lengde'         => '220 cm',
					'Grepsdiameter'  => '28 mm',
					'Maksbelastning' => '680 kg',
				),
			),
			array(
				'id'            => 7,
				'department'    => 'restitusjon',
				'category'      => 'Massasjepistoler',
				'brand'         => 'Therabody',
				'name'          => 'Theragun Pro G5',
				'currentPrice'  => 4999,
				'originalPrice' => 5999,
				'discount'      => 16,
				'shop'          => 'Anton Sport',
				'otherShops'    => 0,
				'inStock'       => true,
				'image'         => 'https://images.unsplash.com/photo-1544367567-0f2fcb009e0b?auto=format&fit=crop&w=400&h=400&q=80',
				'url'           => '#',
				'specs'         => array(
					'Slaglengde' => '16 mm',
					'Kraft'      => '27 kg motstandskraft',
					'Batteri'    => '150 min',
					'Hastighet'  => '5 trinn',
				),
			),
			array(
				'id'            => 8,
				'department'    => 'styrke',
				'category'      => 'Manualer',
				'brand'         => 'Bowflex',
				'name'          => 'SelectTech 552i Justerbare Manualer',
				'currentPrice'  => 2999,
				'originalPrice' => null,
				'discount'      => null,
				'shop'          => 'Fjellsport',
				'otherShops'    => 2,
				'inStock'       => true,
				'image'         => 'https://images.unsplash.com/photo-1517502884422-41eaead166d4?auto=format&fit=crop&w=400&h=400&q=80',
				'url'           => '#',
				'stores'        => array(
					array( 'shop' => 'Fjellsport', 'price' => 2999, 'inStock' => true, 'isBest' => true, 'url' => '#' ),
					array( 'shop' => 'Treningspartner', 'price' => 3299, 'inStock' => true, 'isBest' => false, 'url' => '#' ),
					array( 'shop' => 'Gymgrossisten', 'price' => 3499, 'inStock' => true, 'isBest' => false, 'url' => '#' ),
				),
				'specs'         => array(
					'Vektintervall'   => '2 - 24 kg',
					'Antall trinn'    => '15',
					'Plassbesparende' => 'Ja',
				),
			),
			array(
				'id'            => 9,
				'department'    => 'rehabilitering',
				'category'      => 'Knestøtter',
				'brand'         => 'Bauerfeind',
				'name'          => 'GenuTrain Knestøtte Aktiv V2',
				'currentPrice'  => 849,
				'originalPrice' => 1099,
				'discount'      => 22,
				'shop'          => 'Fjellsport',
				'otherShops'    => 1,
				'inStock'       => true,
				'image'         => 'https://images.unsplash.com/photo-1576678927484-cc907957088c?auto=format&fit=crop&w=400&h=400&q=80',
				'url'           => '#',
				'specs'         => array(
					'Type'          => 'Aktiv støtte',
					'Neopren'       => 'Nei',
					'Sideavstivere' => 'Ja',
				),
			),
			array(
				'id'            => 10,
				'department'    => 'rehabilitering',
				'category'      => 'Treningsstrikker',
				'brand'         => 'Abilica',
				'name'          => 'Rubber Band Treningsstrikk 3-pk',
				'currentPrice'  => 249,
				'originalPrice' => 349,
				'discount'      => 28,
				'shop'          => 'Treningspartner',
				'otherShops'    => 0,
				'inStock'       => true,
				'image'         => 'https://images.unsplash.com/photo-1598289431512-b97b0917affc?auto=format&fit=crop&w=400&h=400&q=80',
				'url'           => '#',
				'specs'         => array(
					'Motstand'  => 'Lett, Medium, Hard',
					'Materiale' => 'Lateksfritt gummi',
					'Lengde'    => '30 cm',
				),
			),
			array(
				'id'            => 11,
				'department'    => 'restitusjon',
				'category'      => 'Foam Rollers',
				'brand'         => 'TriggerPoint',
				'name'          => 'GRID Foam Roller 33cm',
				'currentPrice'  => 399,
				'originalPrice' => 499,
				'discount'      => 20,
				'shop'          => 'X-Life',
				'otherShops'    => 1,
				'inStock'       => true,
				'image'         => 'https://images.unsplash.com/photo-1518611012118-696072aa579a?auto=format&fit=crop&w=400&h=400&q=80',
				'url'           => '#',
				'specs'         => array(
					'Lengde'         => '33 cm',
					'Diameter'       => '14 cm',
					'Maksbelastning' => '225 kg',
					'Materiale'      => 'EVA-skum',
				),
			),
		);
	}

	/**
	 * Build normalized price comparison product feed from exercise_gear CPT.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_feed(): array {
		$cache_version = get_option( self::OPTION_CACHE_VERSION, 0 );
		$enriched_sig  = ( class_exists( 'Gear_Engine_Gear_Picker' ) && method_exists( 'Gear_Engine_Gear_Picker', 'get_all_enriched_signature' ) )
			? '_' . substr( Gear_Engine_Gear_Picker::get_all_enriched_signature(), 0, 8 )
			: '';
		$cache_key     = 'gear_engine_price_comparison_feed_v9_' . $cache_version . $enriched_sig;
		$stale_key     = 'gear_engine_price_comparison_feed_stale';
		$lock_key      = 'gear_engine_pc_feed_building';
		$cached        = get_transient( $cache_key );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		// Stampede guard: if another worker is rebuilding, serve stale cached feed when available.
		$can_lock = function_exists( 'get_transient' ) && function_exists( 'set_transient' ) && function_exists( 'delete_transient' );
		if ( $can_lock && get_transient( $lock_key ) ) {
			$stale = get_transient( $stale_key );
			if ( is_array( $stale ) && ! empty( $stale ) ) {
				return $stale;
			}
		}
		if ( $can_lock ) {
			set_transient( $lock_key, 1, 20 );
		}

		try {
		$posts = Gear_Engine_Product_Service::get_raw_posts(
			array(
				'posts_per_page' => (int) apply_filters( 'gear_engine_price_comparison_max_products', 2500 ),
			)
		);

		if ( empty( $posts ) ) {
			$empty_result = apply_filters( 'gear_engine_price_comparison_use_fallback', false ) ? self::get_fallback_products() : array();
			if ( empty( $empty_result ) ) {
				set_transient( $cache_key, array(), defined( 'MINUTE_IN_SECONDS' ) ? 5 * MINUTE_IN_SECONDS : 300 );
			}
			return $empty_result;
		}

		// First pass: collect merchant offers per EAN/clean name to build stores array, compute otherShops,
		// track merged post IDs (altIds), and select the single best representative post (cheapest in-stock offer) per group.
		$item_counts      = array();
		$store_groups     = array();
		$group_post_ids   = array();
		$group_posts      = array();
		$best_post_by_key = array();
		$best_meta_by_key = array();
		$group_has_gtin     = array();
		$group_gtins        = array();
		$group_shops        = array();
		$group_canonical    = array();
		$group_brand        = array();
		$group_scope        = array();
		$group_mpns         = array();
		$group_numeric_skus = array();
		foreach ( $posts as $p ) {
			$ean     = (string) get_post_meta( $p->ID, Gear_Engine_CPT::META_EAN, true );
			$ean_key = self::normalize_ean_key( $ean );
			$key     = ! empty( $ean_key ) ? 'ean_' . $ean_key : 'name_' . sanitize_title( $p->post_title );
			if ( ! isset( $item_counts[ $key ] ) ) {
				$item_counts[ $key ]        = 0;
				$store_groups[ $key ]       = array();
				$group_post_ids[ $key ]     = array();
				$group_posts[ $key ]        = array();
				$group_has_gtin[ $key ]     = false;
				$group_gtins[ $key ]        = array();
				$group_shops[ $key ]        = array();
				$group_canonical[ $key ]    = '';
				$group_brand[ $key ]        = '';
				$group_scope[ $key ]        = '';
				$group_mpns[ $key ]         = array();
				$group_numeric_skus[ $key ] = array();
			}
			$item_counts[ $key ]++;
			$group_post_ids[ $key ][] = (int) $p->ID;
			$group_posts[ $key ][]    = $p;
			if ( self::is_standard_gtin( $ean ) ) {
				$group_has_gtin[ $key ] = true;
				$gtin_norm              = self::normalize_ean_key( $ean );
				if ( '' !== $gtin_norm ) {
					$group_gtins[ $key ][ $gtin_norm ] = true;
				}
			}

			$p_price     = (float) get_post_meta( $p->ID, Gear_Engine_CPT::META_PRICE, true );
			$p_regular   = (float) get_post_meta( $p->ID, Gear_Engine_CPT::META_REGULAR_PRICE, true );
			$p_url       = (string) get_post_meta( $p->ID, Gear_Engine_CPT::META_AFFILIATE_URL, true );
			$p_raw_merch = (string) get_post_meta( $p->ID, Gear_Engine_CPT::META_MERCHANT, true );
			$p_stock     = (bool) get_post_meta( $p->ID, Gear_Engine_CPT::META_IN_STOCK, true );
			$p_mpn       = (string) get_post_meta( $p->ID, Gear_Engine_CPT::META_MPN, true );
			$p_brand     = '';
			$p_shop      = $p_raw_merch;
			if ( preg_match( '/^(.*?)\s*\(([^)]+)\)$/', $p_raw_merch, $m ) ) {
				$p_brand = trim( $m[1] );
				$p_shop  = trim( $m[2] );
			}
			$p_shop_label = $p_shop ?: 'Nettbutikk';
			$p_shop_key   = mb_strtolower( trim( $p_shop_label ), 'UTF-8' );
			if ( '' !== $p_shop_key ) {
				$group_shops[ $key ][ $p_shop_key ] = true;
			}

			if ( '' === $group_brand[ $key ] ) {
				$group_brand[ $key ] = self::extract_brand_slug( $p_brand, (string) $p->post_title );
			}
			$p_category = 'Treningsutstyr';
			$p_terms    = get_the_terms( $p->ID, Gear_Engine_CPT::TAXONOMY );
			if ( ! empty( $p_terms ) && ! is_wp_error( $p_terms ) ) {
				$p_category = $p_terms[0]->name;
			}
			if ( '' === $group_scope[ $key ] ) {
				$group_scope[ $key ] = self::canonical_category_scope( $p_category, (string) $p->post_title );
			}
			if ( '' === $group_canonical[ $key ] ) {
				$group_canonical[ $key ] = self::build_canonical_model_key( (string) $p->post_title, $p_brand, $p_category );
			}

			// Collect normalized MPN codes and 5-7 digit numeric SKUs for Layer 2 & Layer 3 cross-merchant matching.
			$mpn_candidates = array( $p_mpn );
			$ean_trimmed    = trim( $ean );
			if ( '' !== $ean_trimmed && ! self::is_standard_gtin( $ean_trimmed ) && 0 !== strpos( $ean_trimmed, 'url_' ) && 0 !== strpos( $ean_trimmed, 'item_' ) ) {
				$mpn_candidates[] = $ean_trimmed;
			}
			foreach ( $mpn_candidates as $raw_code ) {
				$norm_code = self::normalize_mpn_code( $raw_code );
				if ( '' !== $norm_code ) {
					$group_mpns[ $key ][ $norm_code ] = true;
					if ( 1 === preg_match( '/^\d{5,7}$/', $norm_code ) ) {
						$group_numeric_skus[ $key ][ $norm_code ] = true;
					}
				}
			}

			$store_groups[ $key ][] = array(
				'shop'          => $p_shop_label,
				'price'         => $p_price > 0 ? $p_price : 0,
				'originalPrice' => ( $p_regular > $p_price && $p_price > 0 ) ? $p_regular : null,
				'inStock'       => $p_stock,
				'url'           => esc_url_raw( $p_url ?: '#' ),
			);

			$cand = array(
				'inStock' => $p_stock,
				'price'   => $p_price > 0 ? $p_price : 0.0,
				'id'      => (int) $p->ID,
			);
			if ( ! isset( $best_meta_by_key[ $key ] ) ) {
				$best_meta_by_key[ $key ] = $cand;
				$best_post_by_key[ $key ] = $cand['id'];
			} else {
				$curr         = $best_meta_by_key[ $key ];
				$cand_is_best = false;
				if ( $cand['inStock'] !== $curr['inStock'] ) {
					$cand_is_best = $cand['inStock'];
				} elseif ( ( $cand['price'] > 0 ) !== ( $curr['price'] > 0 ) ) {
					$cand_is_best = ( $cand['price'] > 0 );
				} elseif ( $cand['price'] !== $curr['price'] ) {
					$cand_is_best = ( $cand['price'] < $curr['price'] );
				} else {
					$cand_is_best = ( $cand['id'] < $curr['id'] );
				}
				if ( $cand_is_best ) {
					$best_meta_by_key[ $key ] = $cand;
					$best_post_by_key[ $key ] = $cand['id'];
				}
			}
		}

		// Pass 1.5: 3-stage cross-merchant merge pipeline (Layer 2: Brand+Scope+MPN, Layer 3: SKU-in-EAN-13,
		// Layer 4: Canonical model title fallback). Never merges conflicting standard GTINs or overlapping shops.
		$key_redirect = array();
		$resolve_root = static function ( string $k ) use ( &$key_redirect ): string {
			$seen = array();
			while ( isset( $key_redirect[ $k ] ) && $key_redirect[ $k ] !== $k && ! isset( $seen[ $k ] ) ) {
				$seen[ $k ] = true;
				$k          = $key_redirect[ $k ];
			}
			return $k;
		};
		$try_merge = static function ( string $target_key, string $cand_key ) use (
			&$key_redirect,
			&$resolve_root,
			&$item_counts,
			&$store_groups,
			&$group_post_ids,
			&$group_posts,
			&$group_shops,
			&$group_has_gtin,
			&$group_gtins,
			&$group_mpns,
			&$group_numeric_skus,
			&$best_meta_by_key,
			&$best_post_by_key
		): void {
			$t = $resolve_root( $target_key );
			$c = $resolve_root( $cand_key );
			if ( $t === $c ) {
				return;
			}
			if ( ! empty( $group_has_gtin[ $t ] ) && ! empty( $group_has_gtin[ $c ] ) ) {
				return;
			}
			if ( ! empty( array_intersect_key( $group_shops[ $t ], $group_shops[ $c ] ) ) ) {
				return;
			}
			// Always keep the GTIN-bearing group as root when one side has a GTIN.
			if ( empty( $group_has_gtin[ $t ] ) && ! empty( $group_has_gtin[ $c ] ) ) {
				$tmp = $t;
				$t   = $c;
				$c   = $tmp;
			}
			$item_counts[ $t ]        += $item_counts[ $c ];
			$store_groups[ $t ]        = array_merge( $store_groups[ $t ], $store_groups[ $c ] );
			$group_post_ids[ $t ]      = array_merge( $group_post_ids[ $t ], $group_post_ids[ $c ] );
			$group_posts[ $t ]         = array_merge( $group_posts[ $t ], $group_posts[ $c ] );
			$group_shops[ $t ]         = $group_shops[ $t ] + $group_shops[ $c ];
			$group_gtins[ $t ]         = $group_gtins[ $t ] + $group_gtins[ $c ];
			$group_mpns[ $t ]          = $group_mpns[ $t ] + $group_mpns[ $c ];
			$group_numeric_skus[ $t ]  = $group_numeric_skus[ $t ] + $group_numeric_skus[ $c ];
			$group_has_gtin[ $t ]      = $group_has_gtin[ $t ] || $group_has_gtin[ $c ];

			$curr         = $best_meta_by_key[ $t ];
			$cand_meta    = $best_meta_by_key[ $c ];
			$cand_is_best = false;
			if ( $cand_meta['inStock'] !== $curr['inStock'] ) {
				$cand_is_best = $cand_meta['inStock'];
			} elseif ( ( $cand_meta['price'] > 0 ) !== ( $curr['price'] > 0 ) ) {
				$cand_is_best = ( $cand_meta['price'] > 0 );
			} elseif ( $cand_meta['price'] !== $curr['price'] ) {
				$cand_is_best = ( $cand_meta['price'] < $curr['price'] );
			} else {
				$cand_is_best = ( $cand_meta['id'] < $curr['id'] );
			}
			if ( $cand_is_best ) {
				$best_meta_by_key[ $t ] = $cand_meta;
				$best_post_by_key[ $t ] = $cand_meta['id'];
			}
			$key_redirect[ $c ] = $t;
		};

		// Stage 1.5a (Layer 2): Brand + Category Scope + MPN.
		$mpn_buckets = array();
		foreach ( $group_mpns as $gkey => $mpn_map ) {
			$brand = $group_brand[ $gkey ] ?? '';
			$scope = $group_scope[ $gkey ] ?? '';
			if ( '' === $brand || '' === $scope || empty( $mpn_map ) ) {
				continue;
			}
			foreach ( $mpn_map as $code => $_ ) {
				$mpn_buckets[ $brand . '::' . $scope . '::' . $code ][] = $gkey;
			}
		}
		foreach ( $mpn_buckets as $keys ) {
			if ( count( $keys ) < 2 ) {
				continue;
			}
			$target_key = $keys[0];
			foreach ( $keys as $candidate_key ) {
				if ( ! empty( $group_has_gtin[ $candidate_key ] ) ) {
					$target_key = $candidate_key;
					break;
				}
			}
			foreach ( $keys as $cand_key ) {
				$try_merge( $target_key, $cand_key );
			}
		}

		// Stage 1.5b (Layer 3): Embedded 5-7 digit numeric SKU inside Nordic EAN-13 (GS1 check-digit aligned).
		$gtin13_by_brand_scope = array();
		foreach ( $group_gtins as $gkey => $gtin_map ) {
			$root = $resolve_root( $gkey );
			if ( $root !== $gkey ) {
				continue;
			}
			$brand = $group_brand[ $gkey ] ?? '';
			$scope = $group_scope[ $gkey ] ?? '';
			if ( '' === $brand || '' === $scope || empty( $gtin_map ) ) {
				continue;
			}
			foreach ( $gtin_map as $gtin => $_ ) {
				$gtin_s = (string) $gtin;
				if ( 13 === strlen( $gtin_s ) && ctype_digit( $gtin_s ) ) {
					$gtin13_by_brand_scope[ $brand . '::' . $scope ][ $gkey ][] = $gtin_s;
				}
			}
		}
		foreach ( $group_numeric_skus as $sku_key => $sku_map ) {
			$sku_root = $resolve_root( $sku_key );
			if ( $sku_root !== $sku_key || ! empty( $group_has_gtin[ $sku_root ] ) || empty( $sku_map ) ) {
				continue;
			}
			$brand = $group_brand[ $sku_root ] ?? '';
			$scope = $group_scope[ $sku_root ] ?? '';
			$bs    = $brand . '::' . $scope;
			if ( '' === $brand || '' === $scope || empty( $gtin13_by_brand_scope[ $bs ] ) ) {
				continue;
			}
			foreach ( $sku_map as $sku => $_ ) {
				$sku_s   = (string) $sku;
				$sku_len = strlen( $sku_s );
				if ( $sku_len < 5 || $sku_len > 7 ) {
					continue;
				}
				foreach ( $gtin13_by_brand_scope[ $bs ] as $gtin_key => $gtin_list ) {
					foreach ( $gtin_list as $gtin13 ) {
						if ( substr( $gtin13, 12 - $sku_len, $sku_len ) === $sku_s ) {
							$try_merge( $gtin_key, $sku_root );
							break 2;
						}
					}
				}
			}
		}

		// Stage 1.5c (Layer 4): Conservative canonical model title fallback.
		$canonical_buckets = array();
		foreach ( $group_canonical as $gkey => $ckey ) {
			if ( '' === $ckey ) {
				continue;
			}
			$canonical_buckets[ $ckey ][] = $gkey;
		}
		foreach ( $canonical_buckets as $keys ) {
			if ( count( $keys ) < 2 ) {
				continue;
			}
			$target_key = $keys[0];
			foreach ( $keys as $candidate_key ) {
				if ( ! empty( $group_has_gtin[ $resolve_root( $candidate_key ) ] ) ) {
					$target_key = $candidate_key;
					break;
				}
			}
			foreach ( $keys as $cand_key ) {
				$try_merge( $target_key, $cand_key );
			}
		}

		$feed = array();

		foreach ( $posts as $post ) {
			$post_id       = $post->ID;
			$ean           = (string) get_post_meta( $post_id, Gear_Engine_CPT::META_EAN, true );
			$ean_key       = self::normalize_ean_key( $ean );
			$group_key     = ! empty( $ean_key ) ? 'ean_' . $ean_key : 'name_' . sanitize_title( $post->post_title );
			$group_key     = $resolve_root( $group_key );
			if ( isset( $best_post_by_key[ $group_key ] ) && (int) $best_post_by_key[ $group_key ] !== (int) $post_id ) {
				continue;
			}
			$price         = (float) get_post_meta( $post_id, Gear_Engine_CPT::META_PRICE, true );
			$regular_price = (float) get_post_meta( $post_id, Gear_Engine_CPT::META_REGULAR_PRICE, true );
			$affiliate_url = (string) get_post_meta( $post_id, Gear_Engine_CPT::META_AFFILIATE_URL, true );
			$raw_merchant  = (string) get_post_meta( $post_id, Gear_Engine_CPT::META_MERCHANT, true );
			$in_stock      = (bool) get_post_meta( $post_id, Gear_Engine_CPT::META_IN_STOCK, true );

			// Resolve image.
			$image_url = '';
			if ( has_post_thumbnail( $post_id ) ) {
				$thumb = wp_get_attachment_image_src( get_post_thumbnail_id( $post_id ), 'large' );
				if ( ! empty( $thumb[0] ) ) {
					$image_url = $thumb[0];
				}
			}
			if ( empty( $image_url ) ) {
				$image_url = (string) get_post_meta( $post_id, Gear_Engine_CPT::META_IMAGE_URL, true );
			}
			if ( empty( $image_url ) ) {
				$image_url = 'https://placehold.co/400x400/f1f5f9/0C2340?text=' . rawurlencode( $post->post_title );
			}

			// Resolve category from taxonomy.
			$category = 'Treningsutstyr';
			$terms    = get_the_terms( $post_id, Gear_Engine_CPT::TAXONOMY );
			if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) {
				$category = $terms[0]->name;
			}

			// Resolve merchant shop name and explicit brand (never guess brand from title words or shop name).
			$shop_name = $raw_merchant;
			$brand     = '';

			if ( preg_match( '/^(.*?)\s*\(([^)]+)\)$/', $raw_merchant, $merchant_match ) ) {
				$brand     = trim( $merchant_match[1] );
				$shop_name = trim( $merchant_match[2] );
			}
			if ( empty( $shop_name ) ) {
				$shop_name = 'Nettbutikk';
			}

			// Calculate discount percentage.
			$discount = null;
			if ( $regular_price > $price && $regular_price > 0 && $price > 0 ) {
				$discount = (int) round( ( ( $regular_price - $price ) / $regular_price ) * 100 );
			}

			// Calculate count of other shops selling this product.
			$stores      = $store_groups[ $group_key ] ?? array();
			$total_shops = ! empty( $stores ) ? count( $stores ) : ( $item_counts[ $group_key ] ?? 1 );
			$other_shops = max( 0, $total_shops - 1 );

			// Order sibling posts sharing the same EAN/key with the winning post first so its values win.
			$sibling_posts = array( $post );
			foreach ( $group_posts[ $group_key ] ?? array() as $sib ) {
				if ( (int) $sib->ID !== (int) $post_id ) {
					$sibling_posts[] = $sib;
				}
			}

			// Resolve specs if set in meta (array or JSON-encoded), pooling missing fields from EAN siblings.
			$specs    = array();
			$spec_map = array(
				'speed'         => array( 'label' => 'Toppfart', 'unit' => ' km/t' ),
				'weight'        => array( 'label' => 'Brukervekt', 'unit' => ' kg' ),
				'incline'       => array( 'label' => 'Maks stigning', 'unit' => ' %' ),
				'flywheel'      => array( 'label' => 'Svinghjul', 'unit' => ' kg' ),
				'stride'        => array( 'label' => 'Steglengde', 'unit' => ' cm' ),
				'max_load'      => array( 'label' => 'Maks belastning', 'unit' => ' kg' ),
				'max_weight'    => array( 'label' => 'Maks vekt', 'unit' => ' kg' ),
				'stack_weight'  => array( 'label' => 'Vektmagasin', 'unit' => ' kg' ),
				'user_weight'   => array( 'label' => 'Brukervekt', 'unit' => ' kg' ),
				'levels'        => array( 'label' => 'Motstand', 'unit' => ' trinn' ),
				'motor_incline' => array( 'label' => 'Motorisert stigning', 'flag' => true ),
				'cushion'       => array( 'label' => 'Støtdemping', 'flag' => true ),
				'foldable'      => array( 'label' => 'Sammenleggbar', 'flag' => true ),
				'screen'        => array( 'label' => 'Skjerm', 'flag' => true ),
				'app'           => array( 'label' => 'App-støtte', 'flag' => true ),
				'rehab'         => array( 'label' => 'Rehabilitering', 'flag' => true ),
				'magnetic'      => array( 'label' => 'Magnetisk motstand', 'flag' => true ),
				'air'           => array( 'label' => 'Luftmotstand', 'flag' => true ),
				'water'         => array( 'label' => 'Vannmotstand', 'flag' => true ),
				'quiet'         => array( 'label' => 'Stillegående drift', 'flag' => true ),
			);
			foreach ( $sibling_posts as $sib ) {
				$sib_id    = (int) $sib->ID;
				$raw_specs = get_post_meta( $sib_id, '_gear_engine_specs', true );
				if ( is_string( $raw_specs ) && '' !== trim( $raw_specs ) ) {
					$decoded   = json_decode( $raw_specs, true );
					$sib_specs = is_array( $decoded ) ? $decoded : array();
				} else {
					$sib_specs = is_array( $raw_specs ) ? $raw_specs : array();
				}
				foreach ( $sib_specs as $sk => $sv ) {
					if ( ! isset( $specs[ $sk ] ) || '' === $specs[ $sk ] ) {
						$specs[ $sk ] = $sv;
					}
				}
				foreach ( $spec_map as $meta_key => $info ) {
					$label = $info['label'];
					if ( empty( $specs[ $label ] ) ) {
						$val = get_post_meta( $sib_id, Gear_Engine_CPT::META_SPEC_PREFIX . $meta_key, true );
						if ( '' !== $val && false !== $val && null !== $val ) {
							if ( ! empty( $info['flag'] ) ) {
								if ( '1' === (string) $val || 'yes' === (string) $val || 'true' === (string) $val ) {
									$specs[ $label ] = 'Ja';
								} elseif ( '0' === (string) $val || 'no' === (string) $val ) {
									$specs[ $label ] = 'Nei';
								}
							} else {
								$specs[ $label ] = $val . $info['unit'];
							}
						}
					}
				}
			}

			// Merge curated *_enriched.json specs after manual meta; try sibling titles when winning title misses.
			$enriched_result = array(
				'specs'   => $specs,
				'locked'  => array(),
				'matched' => false,
			);
			foreach ( $sibling_posts as $sib ) {
				$candidate = self::apply_enriched_specs( (string) $sib->post_title, $specs, $category );
				if ( ! empty( $candidate['matched'] ) ) {
					$enriched_result = $candidate;
					break;
				}
			}
			$specs          = $enriched_result['specs'];
			$curated_locked = $enriched_result['locked'];

			// Pool descriptions (and distinct sibling titles) across EAN siblings so richer merchants fill regex specs.
			$pooled_content = (string) $post->post_content;
			$seen_contents  = array( trim( $pooled_content ) );
			foreach ( $sibling_posts as $sib ) {
				if ( (int) $sib->ID === (int) $post_id ) {
					continue;
				}
				$sib_title = trim( (string) $sib->post_title );
				if ( '' !== $sib_title && $sib_title !== trim( (string) $post->post_title ) && ! in_array( $sib_title, $seen_contents, true ) ) {
					$pooled_content .= "\n" . $sib_title;
					$seen_contents[] = $sib_title;
				}
				$sib_content = trim( (string) $sib->post_content );
				if ( '' !== $sib_content && ! in_array( $sib_content, $seen_contents, true ) ) {
					$pooled_content .= "\n" . $sib_content;
					$seen_contents[] = $sib_content;
				}
			}

			// Automatically extract product specs from title, pooled description and category.
			$specs = self::extract_product_specs( $post->post_title, $pooled_content, $category, (float) $price, $specs );

			// Ensure curated null/false flags are never overwritten by regex extraction.
			foreach ( $curated_locked as $locked_label ) {
				unset( $specs[ $locked_label ] );
			}

			// Resolve department.
			$department = (string) get_post_meta( $post_id, '_gear_engine_department', true );
			if ( empty( $department ) ) {
				$department = self::infer_department( $category, $post->post_title );
			}

			// Sort store offers by in-stock first, then lowest positive price ascending.
			if ( ! empty( $stores ) ) {
				usort(
					$stores,
					static function ( array $a, array $b ): int {
						$stock_a = ! empty( $a['inStock'] );
						$stock_b = ! empty( $b['inStock'] );
						if ( $stock_a !== $stock_b ) {
							return $stock_a ? -1 : 1;
						}
						$price_a = (float) ( $a['price'] ?? 0 );
						$price_b = (float) ( $b['price'] ?? 0 );
						if ( ( $price_a > 0 ) !== ( $price_b > 0 ) ) {
							return ( $price_a > 0 ) ? -1 : 1;
						}
						return $price_a <=> $price_b;
					}
				);
				$has_in_stock_pos = false;
				$min_eligible     = 0.0;
				$max_positive     = 0.0;
				foreach ( $stores as $st_scan ) {
					$p_scan = (float) ( $st_scan['price'] ?? 0 );
					if ( $p_scan > 0 ) {
						if ( $p_scan > $max_positive ) {
							$max_positive = $p_scan;
						}
						if ( ! empty( $st_scan['inStock'] ) ) {
							$has_in_stock_pos = true;
						}
					}
				}
				foreach ( $stores as $st_scan ) {
					$p_scan = (float) ( $st_scan['price'] ?? 0 );
					if ( $p_scan <= 0 ) {
						continue;
					}
					if ( $has_in_stock_pos && empty( $st_scan['inStock'] ) ) {
						continue;
					}
					if ( 0.0 === $min_eligible || $p_scan < $min_eligible ) {
						$min_eligible = $p_scan;
					}
				}
				$has_price_spread = ( $min_eligible > 0.0 && $max_positive > $min_eligible );
				foreach ( $stores as &$st ) {
					$p_val        = (float) ( $st['price'] ?? 0 );
					$eligible     = $has_in_stock_pos ? ! empty( $st['inStock'] ) : true;
					$st['isBest'] = ( $has_price_spread && $eligible && $p_val > 0 && abs( $p_val - $min_eligible ) < 0.01 );
				}
				unset( $st );
			}

			// Prefer a canonical 8-14 digit GTIN from merged siblings when the winning post only has a merchant SKU.
			$display_ean = $ean;
			if ( ! self::is_standard_gtin( $display_ean ) ) {
				foreach ( $sibling_posts as $sib ) {
					$sib_ean = (string) get_post_meta( $sib->ID, Gear_Engine_CPT::META_EAN, true );
					if ( self::is_standard_gtin( $sib_ean ) ) {
						$display_ean = $sib_ean;
						break;
					}
				}
			}

			$alt_ids = array_values( array_diff( $group_post_ids[ $group_key ] ?? array(), array( (int) $post_id ) ) );

			$feed_item = array(
				'id'            => $post_id,
				'ean'           => $display_ean,
				'department'    => $department,
				'category'      => $category,
				'brand'         => $brand,
				'name'          => $post->post_title,
				'currentPrice'  => $price > 0 ? $price : 0,
				'originalPrice' => ( $regular_price > $price && $regular_price > 0 ) ? $regular_price : null,
				'discount'      => $discount,
				'shop'          => $shop_name,
				'otherShops'    => $other_shops,
				'stores'        => $stores,
				'inStock'       => $in_stock,
				'image'         => esc_url_raw( $image_url ),
				'url'           => esc_url_raw( $affiliate_url ?: '#' ),
				'specs'         => $specs,
			);
			if ( ! empty( $alt_ids ) ) {
				$feed_item['altIds'] = $alt_ids;
			}
			$feed[] = $feed_item;
		}

		if ( empty( $feed ) ) {
			$empty_result = apply_filters( 'gear_engine_price_comparison_use_fallback', false ) ? self::get_fallback_products() : array();
			if ( empty( $empty_result ) ) {
				set_transient( $cache_key, array(), defined( 'MINUTE_IN_SECONDS' ) ? 5 * MINUTE_IN_SECONDS : 300 );
			}
			return $empty_result;
		}

		set_transient( $cache_key, $feed, HOUR_IN_SECONDS );
		set_transient( $stale_key, $feed, 6 * HOUR_IN_SECONDS );
		return $feed;
		} finally {
			if ( $can_lock ) {
				delete_transient( $lock_key );
			}
		}
	}

	/**
	 * Check whether an identifier looks like a standard EAN-8/UPC-12/EAN-13/GTIN-14 barcode.
	 *
	 * @param string $ean Raw EAN/SKU meta value.
	 * @return bool
	 */
	private static function is_standard_gtin( string $ean ): bool {
		return 1 === preg_match( '/^\d{8,14}$/', trim( $ean ) );
	}

	/**
	 * Normalize an EAN/SKU grouping key so zero-padded GTIN-14 matches GTIN-13 directly.
	 *
	 * @param string $ean Raw EAN/SKU meta value.
	 * @return string
	 */
	private static function normalize_ean_key( string $ean ): string {
		$trimmed = trim( $ean );
		if ( '' === $trimmed ) {
			return '';
		}
		if ( self::is_standard_gtin( $trimmed ) ) {
			$stripped = ltrim( $trimmed, '0' );
			return '' !== $stripped ? $stripped : $trimmed;
		}
		return $trimmed;
	}

	/**
	 * Map a category/title pair to a safe product-type scope so distinct product types never merge.
	 *
	 * @param string $category Category term name.
	 * @param string $title    Product title.
	 * @return string
	 */
	private static function canonical_category_scope( string $category, string $title ): string {
		$fold = static function ( string $s ): string {
			$s = mb_strtolower( trim( $s ), 'UTF-8' );
			return str_replace( array( 'æ', 'ø', 'å' ), array( 'ae', 'o', 'a' ), $s );
		};

		$cat_norm = $fold( $category );
		$match    = static function ( string $haystack ): string {
			if ( 1 === preg_match( '/tredemoll|treadmill|gamoll|motbakkemoll|lopeband|lopemoll|gangband/', $haystack ) ) {
				return 'tredemolle';
			}
			if ( 1 === preg_match( '/ergometersyk|treningssyk|trimsyk|spinningsyk|mosjonssyk|sittesyk|liggesyk|exercise[- ]bike/', $haystack ) ) {
				return 'sykkel';
			}
			if ( 1 === preg_match( '/romaskin|roapparat|roergometer/', $haystack ) ) {
				return 'romaskin';
			}
			if ( 1 === preg_match( '/ellipsetren|elipsetren|ellipsemaskin|crosstrainer/', $haystack ) ) {
				return 'ellipsetrener';
			}
			if ( 1 === preg_match( '/knestott|knebandasj/', $haystack ) ) {
				return 'knestotte';
			}
			if ( 1 === preg_match( '/ankelstott|ankelskinn|ankelbandasj/', $haystack ) ) {
				return 'ankelstotte';
			}
			return '';
		};

		$from_cat = $match( $cat_norm );
		if ( '' !== $from_cat ) {
			return $from_cat;
		}
		if ( '' === $cat_norm || in_array( $cat_norm, array( 'treningsutstyr', 'annet', 'uncategorized' ), true ) ) {
			$from_title = $match( $fold( $title ) );
			if ( '' !== $from_title ) {
				return $from_title;
			}
		}

		$slug = trim( (string) preg_replace( '/[^a-z0-9]+/', '-', $cat_norm ), '-' );
		return '' !== $slug ? $slug : 'annet';
	}

	/**
	 * Normalize an MPN / manufacturer part number (strips common merchant prefixes like SU-).
	 *
	 * @param string $raw Raw MPN or SKU value.
	 * @return string Normalized uppercase alphanumeric code, or empty string when unsuitable.
	 */
	private static function normalize_mpn_code( string $raw ): string {
		$code = strtoupper( trim( $raw ) );
		if ( '' === $code ) {
			return '';
		}
		$code = (string) preg_replace( '/^(?:SU|AB|TP|GG|SKU|ART)-/', '', $code );
		$code = (string) preg_replace( '/[^A-Z0-9]/', '', $code );
		if ( strlen( $code ) < 4 || 1 !== preg_match( '/\d/', $code ) ) {
			return '';
		}
		if ( self::is_standard_gtin( $code ) ) {
			return '';
		}
		return $code;
	}

	/**
	 * Extract a normalized brand slug from explicit brand metadata or product title prefix.
	 *
	 * @param string $brand Explicit brand name if known.
	 * @param string $title Product title.
	 * @return string Lowercased folded brand token or empty string.
	 */
	private static function extract_brand_slug( string $brand, string $title ): string {
		$fold = static function ( string $s ): string {
			$s = mb_strtolower( trim( $s ), 'UTF-8' );
			return str_replace( array( 'æ', 'ø', 'å' ), array( 'ae', 'o', 'a' ), $s );
		};
		$generic = array(
			'tredemolle', 'treadmill', 'ergometersykkel', 'spinningsykkel', 'trimsykkel',
			'treningssykkel', 'mosjonssykkel', 'lopeband', 'lopemolle', 'gangband',
			'romaskin', 'roapparat', 'roergometer', 'ellipsetrener', 'elipsetrener',
			'ellipsemaskin', 'crosstrainer', 'stakemaskin', 'treningsbenk', 'vektbenk',
			'styrkebenk', 'kneboystativ', 'knestotte', 'ankelstotte', 'ankelskinne',
			'knebandasje', 'ankelbandasje', 'ortose', 'stottebandasje', 'massasjepistol',
			'vibrasjonspistol', 'skumrulle', 'foamroller', 'balansebrett', 'balansepute',
			'manualer', 'hantler', 'vektskive', 'vektstang', 'nettbutikk', 'annet',
		);

		$b_norm   = $fold( $brand );
		$b_tokens = preg_split( '/[^a-z0-9]+/', $b_norm, -1, PREG_SPLIT_NO_EMPTY );
		if ( is_array( $b_tokens ) && ! empty( $b_tokens ) && ! in_array( $b_tokens[0], $generic, true ) ) {
			return $b_tokens[0];
		}

		$t_norm = $fold( $title );
		if ( 1 === preg_match( '/^([a-z0-9]{2,})\s*-\s+/', $t_norm, $m ) && ! in_array( $m[1], $generic, true ) ) {
			return $m[1];
		}

		$t_tokens = preg_split( '/[^a-z0-9]+/', $t_norm, -1, PREG_SPLIT_NO_EMPTY );
		if ( is_array( $t_tokens ) && ! empty( $t_tokens ) ) {
			$first = $t_tokens[0];
			if ( strlen( $first ) >= 3 && ! ctype_digit( $first ) && ! in_array( $first, $generic, true ) ) {
				return $first;
			}
		}

		return '';
	}

	/**
	 * Build a conservative canonical model key for safe cross-merchant SKU/EAN merging.
	 *
	 * Strips only generic category/noise words (preserving model suffixes, weights, and sizes)
	 * and scopes by category group so distinct models or categories never collide.
	 *
	 * @param string $title    Product title.
	 * @param string $brand    Explicit brand name (if known).
	 * @param string $category Category term name.
	 * @return string Canonical key like "sykkel::abilica-voyage-bt", or empty string when too generic.
	 */
	private static function build_canonical_model_key( string $title, string $brand, string $category ): string {
		$fold = static function ( string $s ): string {
			$s = mb_strtolower( trim( $s ), 'UTF-8' );
			return str_replace( array( 'æ', 'ø', 'å' ), array( 'ae', 'o', 'a' ), $s );
		};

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
			'gangband',
			'romaskin',
			'roapparat',
			'roergometer',
			'ellipsetrener',
			'elipsetrener',
			'ellipsemaskin',
			'crosstrainer',
			'stakemaskin',
			'treningsbenk',
			'vektbenk',
			'styrkebenk',
			'kneboystativ',
			'knestotte',
			'ankelstotte',
			'ankelskinne',
			'knebandasje',
			'ankelbandasje',
			'ortose',
			'stottebandasje',
			'massasjepistol',
			'vibrasjonspistol',
			'skumrulle',
			'foamroller',
			'balansebrett',
			'balansepute',
			'manualer',
			'hantler',
			'vektskive',
			'vektstang',
			'modell',
			'nyhet',
		);

		$norm = $fold( $title );
		$norm = (string) preg_replace( '/\b(?:best\s+i\s+test|testvinner|bestselger|bestseller|kampanje|tilbud|fri\s+frakt|frifrakt|black\s+edition|limited\s+edition)\b/', ' ', $norm );
		$norm = (string) preg_replace( '/\b202[0-9]\b/', ' ', $norm );
		$norm = (string) preg_replace( '/\bnordictrack[\s-]+commercial[\s-]+(\d+)\b/', 'nordictrack c $1', $norm );
		$norm = (string) preg_replace( '/\b([a-z])-(\d+)\b/', '$1$2', $norm );

		$raw_tokens = preg_split( '/[^a-z0-9]+/', $norm, -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $raw_tokens ) ) {
			return '';
		}

		$tokens = array();
		foreach ( $raw_tokens as $tok ) {
			if ( in_array( $tok, $stop_tokens, true ) ) {
				continue;
			}
			$tokens[] = $tok;
		}

		$brand_norm   = $fold( $brand );
		$brand_tokens = preg_split( '/[^a-z0-9]+/', $brand_norm, -1, PREG_SPLIT_NO_EMPTY );
		if ( is_array( $brand_tokens ) && ! empty( $brand_tokens ) && ! in_array( $brand_tokens[0], $tokens, true ) ) {
			$tokens = array_merge( $brand_tokens, $tokens );
		}

		$model_slug = implode( '-', $tokens );
		if ( count( $tokens ) < 2 || strlen( $model_slug ) < 6 ) {
			return '';
		}

		return self::canonical_category_scope( $category, $title ) . '::' . $model_slug;
	}

	/**
	 * Merge curated *_enriched.json values into $specs without overriding manual meta.
	 *
	 * Explicit null or false values in curated JSON are returned in `locked` so regex
	 * extraction cannot backfill guessed values afterwards.
	 *
	 * @param string               $title    Product title.
	 * @param array<string,string> $specs    Existing specs from manual post meta.
	 * @param string               $category Optional category name to scope enriched lookup.
	 * @return array{specs: array<string,string>, locked: string[], matched: bool}
	 */
	private static function apply_enriched_specs( string $title, array $specs, string $category = '' ): array {
		$locked = array();
		if ( ! class_exists( 'Gear_Engine_Gear_Picker' ) || ! method_exists( 'Gear_Engine_Gear_Picker', 'get_enriched_raw_for_title' ) ) {
			return array(
				'specs'   => $specs,
				'locked'  => $locked,
				'matched' => false,
			);
		}

		$enriched = Gear_Engine_Gear_Picker::get_enriched_raw_for_title( $title, $category );
		if ( ! is_array( $enriched ) ) {
			return array(
				'specs'   => $specs,
				'locked'  => $locked,
				'matched' => false,
			);
		}

		$numeric_map = array(
			'speed'    => array( 'label' => 'Toppfart', 'unit' => ' km/t' ),
			'weight'   => array( 'label' => 'Brukervekt', 'unit' => ' kg' ),
			'incline'  => array( 'label' => 'Maks stigning', 'unit' => ' %' ),
			'flywheel' => array( 'label' => 'Svinghjul', 'unit' => ' kg' ),
		);
		foreach ( $numeric_map as $key => $info ) {
			if ( ! array_key_exists( $key, $enriched ) ) {
				continue;
			}
			$label = $info['label'];
			if ( isset( $specs[ $label ] ) ) {
				continue;
			}
			$val = $enriched[ $key ];
			if ( is_numeric( $val ) && (float) $val > 0 ) {
				$num_str         = ( is_int( $val ) || floor( (float) $val ) === (float) $val ) ? (string) (int) $val : (string) $val;
				$specs[ $label ] = $num_str . $info['unit'];
			} else {
				$locked[] = $label;
			}
		}

		if ( array_key_exists( 'foldable', $enriched ) && ! isset( $specs['Sammenleggbar'] ) ) {
			if ( null === $enriched['foldable'] ) {
				$locked[] = 'Sammenleggbar';
			} else {
				$specs['Sammenleggbar'] = $enriched['foldable'] ? 'Ja' : 'Nei';
			}
		}

		$true_flag_map = array(
			'motor_incline' => 'Motorisert stigning',
			'cushion'       => 'Støtdemping',
			'rehab'         => 'Rehabilitering',
			'app'           => 'App-støtte',
			'screen'        => 'Skjerm',
			'low_step'      => 'Lavt innsteg',
			'spinning'      => 'Spinningsykkel',
			'recumbent'     => 'Sittesykkel',
			'magnetic'      => 'Magnetisk motstand',
			'quiet'         => 'Stillegående drift',
			'hinged'        => 'Hengslet skinne',
			'side_support'  => 'Sidestøtte',
			'sleeve'        => 'Kompresjonsstrømpe',
			'patella'       => 'Patellastøtte',
			'wrap'          => 'Justerbar borrelås',
			'shell'         => 'Fast skall',
			'straps'        => 'Stabiliserende stropper',
			'inversion'     => 'Overtråkkbeskyttelse',
		);
		foreach ( $true_flag_map as $key => $label ) {
			if ( ! array_key_exists( $key, $enriched ) || isset( $specs[ $label ] ) ) {
				continue;
			}
			$val = $enriched[ $key ];
			if ( true === $val ) {
				$specs[ $label ] = 'Ja';
			} elseif ( false === $val || null === $val ) {
				$locked[] = $label;
			}
		}

		return array(
			'specs'   => $specs,
			'locked'  => $locked,
			'matched' => true,
		);
	}

	/**
	 * Extract or infer product specifications from title, description and category.
	 *
	 * Ensures that products in the price comparison module always have clean,
	 * structured technical specifications for side-by-side comparison.
	 *
	 * @param string               $title          Product title.
	 * @param string               $description    Product description / content.
	 * @param string               $category       Product category name.
	 * @param float                $price          Product price (used for benchmark estimates).
	 * @param array<string,string> $existing_specs Any existing specs from post meta.
	 * @return array<string,string> Extracted specifications.
	 */
	public static function extract_product_specs( string $title, string $description, string $category, float $price = 0.0, array $existing_specs = array() ): array {
		$specs = is_array( $existing_specs ) ? $existing_specs : array();
		$text  = mb_strtolower( wp_strip_all_tags( $title . ' ' . $description ), 'UTF-8' );
		$cat   = mb_strtolower( $category, 'UTF-8' );

		// 1. Tredemøller (Treadmills)
		if ( false !== strpos( $cat, 'tredemølle' ) || false !== strpos( $cat, 'tredemolle' ) || false !== strpos( $text, 'tredemølle' ) || false !== strpos( $text, 'treadmill' ) ) {
			if ( empty( $specs['Toppfart'] ) ) {
				if ( preg_match( '/(?:toppfart|fart|hastighet|speed)[:\s]*(\d+(?:[.,]\d+)?)\s*(?:km\/t|kmh|km\/h)?/iu', $text, $m ) || preg_match( '/(\d+(?:[.,]\d+)?)\s*(?:km\/t|kmh|km\/h)/iu', $text, $m ) ) {
					$val = (float) str_replace( ',', '.', $m[1] );
					if ( $val >= 3 && $val <= 30 ) {
						$specs['Toppfart'] = str_replace( ',', '.', $m[1] ) . ' km/t';
					}
				}
			}

			if ( empty( $specs['Motor'] ) ) {
				if ( preg_match( '/(?:motor(?:effekt)?|hester|hk)[:\s]*(\d+(?:[.,]\d+)?)\s*(?:hk|hp)?/iu', $text, $m ) || preg_match( '/(\d+(?:[.,]\d+)?)\s*(?:hk|hp)\b/iu', $text, $m ) ) {
					$val = (float) str_replace( ',', '.', $m[1] );
					if ( $val >= 0.5 && $val <= 10 ) {
						$specs['Motor'] = str_replace( ',', '.', $m[1] ) . ' HK';
					}
				}
			}

			if ( empty( $specs['Løpeflate'] ) ) {
				if ( preg_match( '/(?:l[øo]peflate|l[øo]peb[åa]nd|b[åa]ndst[øo]rrelse)[:\s]*(\d{2,3})\s*[xX*]\s*(\d{2,3})\s*(?:cm)?/iu', $text, $m ) || preg_match( '/(\d{2,3})\s*[xX*]\s*(\d{2,3})\s*cm/iu', $text, $m ) ) {
					$specs['Løpeflate'] = $m[1] . ' x ' . $m[2] . ' cm';
				}
			}

			if ( empty( $specs['Maks stigning'] ) && empty( $specs['Stigning'] ) ) {
				$incline_text = (string) preg_replace( '/(?:uten|ingen|ikke|mangler)\s+(?:elektrisk\s+|motorisert\s+)?(?:stigning|helling|incline)/iu', ' ', $text );
				if ( preg_match( '/(?:stigning|incline)[:\s]*(\d+(?:[.,]\d+)?)\s*%?/iu', $incline_text, $m ) || preg_match( '/(\d+)\s*%\s*(?:stigning|incline)/iu', $incline_text, $m ) ) {
					$val = (float) str_replace( ',', '.', $m[1] );
					if ( $val >= 1 && $val <= 45 ) {
						$specs['Maks stigning'] = str_replace( ',', '.', $m[1] ) . ' %';
					}
				}
			}

			if ( empty( $specs['Brukervekt'] ) ) {
				if ( preg_match( '/(?:maks(?:imal)?\s*brukervekt|brukervekt|maks(?:imal)?\s*vekt|maksvekt|personvekt|vektkapasitet)[^0-9]{0,20}?(\d{2,3})\s*(?:kg)?/iu', $text, $m ) || preg_match( '/(\d{2,3})\s*kg\s*(?:maks|brukervekt|personvekt)/iu', $text, $m ) ) {
					$val = (float) $m[1];
					if ( $val >= 50 && $val <= 300 ) {
						$specs['Brukervekt'] = $m[1] . ' kg';
					}
				}
			}

			if ( empty( $specs['Sammenleggbar'] ) ) {
				if ( preg_match( '/(?:ikke[\s-]|uten\s+|ingen\s+)(?:sammenleggbar|foldbar)|(?:kan|lar\s+seg)\s+ikke\s+(?:felles\s+opp|legges\s+sammen|foldes\s+sammen)/iu', $text ) ) {
					$specs['Sammenleggbar'] = 'Nei';
				} elseif ( preg_match( '/(?:sammenleggbar|foldbar|kan\s+felles\s+opp|kan\s+legges\s+sammen|foldes\s+sammen)/iu', $text ) ) {
					$specs['Sammenleggbar'] = 'Ja';
				}
			}

			return $specs;
		}

		// 2. Romaskiner (Rowing machines)
		if ( false !== strpos( $cat, 'romaskin' ) || false !== strpos( $text, 'romaskin' ) || false !== strpos( $text, 'rowerg' ) || false !== strpos( $text, 'rowing' ) ) {
			if ( empty( $specs['Motstand'] ) ) {
				if ( preg_match( '/luftmotstand|air\s*resistance/iu', $text ) ) {
					$specs['Motstand'] = 'Luftmotstand';
				} elseif ( preg_match( '/vannmotstand|water\s*resistance|vannbrems/iu', $text ) ) {
					$specs['Motstand'] = 'Vannmotstand';
				} elseif ( preg_match( '/magnetisk|magnetmotstand|magnetbrems/iu', $text ) ) {
					$specs['Motstand'] = 'Magnetisk motstand';
				}
			}

			if ( empty( $specs['Brukervekt'] ) ) {
				if ( preg_match( '/(?:maks(?:imal)?\s*brukervekt|brukervekt|maksvekt)[:\s]*(\d{2,3})\s*(?:kg)?/iu', $text, $m ) || preg_match( '/(\d{2,3})\s*kg\s*(?:maks|brukervekt)/iu', $text, $m ) ) {
					$val = (float) $m[1];
					if ( $val >= 50 && $val <= 300 ) {
						$specs['Brukervekt'] = $m[1] . ' kg';
					}
				}
			}

			if ( empty( $specs['Skjerm'] ) ) {
				if ( preg_match( '/pm5/iu', $text ) ) {
					$specs['Skjerm'] = 'PM5';
				} elseif ( preg_match( '/touchskjerm|touchscreen|fargeskjerm/iu', $text ) ) {
					$specs['Skjerm'] = 'Touchskjerm';
				}
			}

			if ( empty( $specs['Plassbesparende'] ) && empty( $specs['Sammenleggbar'] ) ) {
				if ( preg_match( '/delt i 2|delbar|høykant|sammenleggbar/iu', $text ) ) {
					$specs['Plassbesparende'] = 'Ja';
				}
			}

			return $specs;
		}

		// 3. Treningssykler & Spinningsykler
		if ( false !== strpos( $cat, 'sykkel' ) || false !== strpos( $text, 'sykkel' ) || false !== strpos( $text, 'spinning' ) || false !== strpos( $text, 'ergometer' ) ) {
			if ( empty( $specs['Svinghjul'] ) ) {
				if ( preg_match( '/(?:svinghjul|flywheel)[:\s]*(\d+(?:[.,]\d+)?)\s*kg/iu', $text, $m ) || preg_match( '/(\d+(?:[.,]\d+)?)\s*kg\s*svinghjul/iu', $text, $m ) ) {
					$val = (float) str_replace( ',', '.', $m[1] );
					if ( $val >= 1 && $val <= 40 ) {
						$specs['Svinghjul'] = str_replace( ',', '.', $m[1] ) . ' kg';
					}
				}
			}

			if ( empty( $specs['Motstand'] ) ) {
				$is_magnetic = ( 1 === preg_match( '/magnetisk|magnetmotstand|magnetbrems/iu', $text ) );
				if ( preg_match( '/(?:motstand|motstandsniv[åa]er|trinn)[:\s]*(\d+)\s*trinn?/iu', $text, $m ) ) {
					$specs['Motstand'] = $is_magnetic ? 'Magnetisk (' . $m[1] . ' trinn)' : $m[1] . ' trinn';
				} elseif ( $is_magnetic ) {
					$specs['Motstand'] = 'Magnetisk motstand';
				} elseif ( preg_match( '/luftmotstand|air\s*resistance/iu', $text ) ) {
					$specs['Motstand'] = 'Luftmotstand';
				}
			}

			if ( empty( $specs['Brukervekt'] ) ) {
				if ( preg_match( '/(?:maks(?:imal)?\s*brukervekt|brukervekt)[:\s]*(\d{2,3})\s*kg/iu', $text, $m ) ) {
					$val = (float) $m[1];
					if ( $val >= 50 && $val <= 300 ) {
						$specs['Brukervekt'] = $m[1] . ' kg';
					}
				}
			}

			if ( empty( $specs['App-støtte'] ) && empty( $specs['Bluetooth'] ) ) {
				$app_text = (string) preg_replace( '/(?:uten|ikke|ingen)\s+(?:støtte\s+for\s+)?(?:bluetooth|zwift|kinomap|ifit|app)/iu', ' ', $text );
				if ( preg_match( '/bluetooth|zwift|kinomap|ifit|\bapp\b/iu', $app_text ) ) {
					$specs['App-støtte'] = 'Ja (Bluetooth)';
				}
			}

			return $specs;
		}

		// 4. Ellipsemaskiner (Crosstrainers)
		if ( false !== strpos( $cat, 'ellipse' ) || false !== strpos( $text, 'ellipse' ) || false !== strpos( $text, 'crosstrainer' ) ) {
			if ( empty( $specs['Steglengde'] ) ) {
				if ( preg_match( '/(?:steglengde|stride)[:\s]*(\d+(?:[.,]\d+)?)\s*cm/iu', $text, $m ) ) {
					$val = (float) str_replace( ',', '.', $m[1] );
					if ( $val >= 20 && $val <= 80 ) {
						$specs['Steglengde'] = str_replace( ',', '.', $m[1] ) . ' cm';
					}
				}
			}
			if ( empty( $specs['Svinghjul'] ) ) {
				if ( preg_match( '/(?:svinghjul|flywheel)[:\s]*(\d+(?:[.,]\d+)?)\s*kg/iu', $text, $m ) || preg_match( '/(\d+(?:[.,]\d+)?)\s*kg\s*svinghjul/iu', $text, $m ) ) {
					$val = (float) str_replace( ',', '.', $m[1] );
					if ( $val >= 1 && $val <= 40 ) {
						$specs['Svinghjul'] = str_replace( ',', '.', $m[1] ) . ' kg';
					}
				}
			}
			if ( empty( $specs['Brukervekt'] ) ) {
				if ( preg_match( '/(?:maks(?:imal)?\s*brukervekt|brukervekt|maksvekt)[:\s]*(\d{2,3})\s*kg/iu', $text, $m ) || preg_match( '/(\d{2,3})\s*kg\s*(?:maks|brukervekt)/iu', $text, $m ) ) {
					$val = (float) $m[1];
					if ( $val >= 50 && $val <= 300 ) {
						$specs['Brukervekt'] = $m[1] . ' kg';
					}
				}
			}
			return $specs;
		}

		// 5. Massasjepistoler & Restitusjon
		if ( false !== strpos( $cat, 'massasje' ) || false !== strpos( $text, 'massasjepistol' ) || false !== strpos( $text, 'theragun' ) || false !== strpos( $text, 'hypervolt' ) ) {
			if ( empty( $specs['Slaglengde'] ) ) {
				if ( preg_match( '/(?:slaglengde|amplitude)[:\s]*(\d+(?:[.,]\d+)?)\s*mm/iu', $text, $m ) || preg_match( '/(\d+(?:[.,]\d+)?)\s*mm\s*(?:slaglengde|amplitude)/iu', $text, $m ) ) {
					$val = (float) str_replace( ',', '.', $m[1] );
					if ( $val >= 4 && $val <= 30 ) {
						$specs['Slaglengde'] = str_replace( ',', '.', $m[1] ) . ' mm';
					}
				}
			}
			if ( empty( $specs['Batteritid'] ) ) {
				if ( preg_match( '/(?:batteritid|batteri)[:\s]*(\d+(?:[.,]\d+)?)\s*(timer?|min(?:utter)?)/iu', $text, $m ) ) {
					$unit = mb_strtolower( $m[2], 'UTF-8' );
					if ( 0 === strpos( $unit, 't' ) ) {
						$specs['Batteritid'] = str_replace( ',', '.', $m[1] ) . ' timer';
					} else {
						$specs['Batteritid'] = $m[1] . ' min';
					}
				}
			}
			if ( empty( $specs['Lydnivå'] ) ) {
				if ( preg_match( '/(\d{2,3})\s*dB\b/i', $text, $m ) ) {
					$specs['Lydnivå'] = $m[1] . ' dB';
				}
			}
			return $specs;
		}

		// 6. Styrke (Manualer, Racks, Vektstenger, Kettlebells)
		if ( false !== strpos( $cat, 'styrke' ) || preg_match( '/manual|kettlebell|vektstang|rack|stativ|benk/iu', $cat . ' ' . $text ) ) {
			if ( empty( $specs['Maksbelastning'] ) && empty( $specs['Vekt'] ) ) {
				if ( preg_match( '/(?:maksbelastning|kapasitet|maksvekt)[:\s]*(\d+)\s*kg/iu', $text, $m ) || preg_match( '/(\d+)\s*kg\s*(?:maks|kapasitet)/iu', $text, $m ) ) {
					$specs['Maksbelastning'] = $m[1] . ' kg';
				} elseif ( preg_match( '/(\d+(?:[.,]\d+)?)\s*kg\b/iu', $title, $m ) ) {
					$specs['Vekt'] = $m[1] . ' kg';
				}
			}
			return $specs;
		}

		return $specs;
	}

	/**
	 * Dynamically resolve a feature page's actual URL on the WordPress site.
	 *
	 * Checks candidate page slugs first, then searches published pages for associated shortcodes,
	 * ensuring links never break if the user used a different slug or permalink structure.
	 *
	 * @param string             $default_slug   Primary expected slug.
	 * @param array<int, string> $slug_aliases   Alternative slugs to test.
	 * @param array<int, string> $shortcode_tags Associated shortcodes to search for.
	 * @return string
	 */
	public static function resolve_page_url( string $default_slug, array $slug_aliases = array(), array $shortcode_tags = array() ): string {
		$candidates = array_merge( array( $default_slug ), $slug_aliases );

		foreach ( $candidates as $slug ) {
			$clean = trim( (string) $slug, '/' );
			if ( '' === $clean ) {
				continue;
			}
			$page = get_page_by_path( $clean );
			if ( $page instanceof WP_Post && 'publish' === $page->post_status ) {
				return (string) get_permalink( $page->ID );
			}
		}

		if ( ! empty( $shortcode_tags ) ) {
			foreach ( $shortcode_tags as $tag ) {
				if ( class_exists( 'Gear_Engine_Shortcode_Guide' ) ) {
					$ids = Gear_Engine_Shortcode_Guide::find_pages_with_shortcode( (string) $tag );
					if ( ! empty( $ids ) ) {
						return (string) get_permalink( $ids[0] );
					}
				} else {
					$posts = get_posts(
						array(
							'post_type'      => array( 'page', 'post' ),
							'post_status'    => 'publish',
							's'              => '[' . $tag,
							'posts_per_page' => 1,
							'no_found_rows'  => true,
						)
					);
					if ( ! empty( $posts ) && has_shortcode( (string) $posts[0]->post_content, (string) $tag ) ) {
						return (string) get_permalink( $posts[0]->ID );
					}
				}
			}
		}

		return home_url( '/' . trim( $default_slug, '/' ) . '/' );
	}

	/**
	 * Whether the standalone price comparison catalog ([gear_engine_price_comparison]) is active.
	 * Note: Omnisearch ([gear_engine_search]), REST search-feed, and the product detail modal
	 * remain active independently so imported feeds always appear in search.
	 *
	 * @return bool
	 */
	public static function is_catalog_enabled(): bool {
		$enabled = true;
		if ( class_exists( 'Gear_Engine_Settings' ) && method_exists( 'Gear_Engine_Settings', 'is_module_enabled' ) ) {
			$enabled = Gear_Engine_Settings::is_module_enabled( 'price_comparison' );
		}
		return (bool) apply_filters( 'gear_engine_catalog_enabled', $enabled );
	}

	/**
	 * Build global omni-search index for tools (triage, chat, guides) and training programs.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_global_search_index(): array {
		$has_settings      = class_exists( 'Gear_Engine_Settings' ) && method_exists( 'Gear_Engine_Settings', 'is_module_enabled' );
		$catalog_enabled   = self::is_catalog_enabled();
		$chat_enabled      = ! $has_settings || Gear_Engine_Settings::is_module_enabled( 'physio_chat' );
		$triage_enabled    = ! $has_settings || Gear_Engine_Settings::is_module_enabled( 'triage' );
		$protocols_enabled = ! $has_settings || Gear_Engine_Settings::is_module_enabled( 'protocols' );
		$flags_sig         = ( $catalog_enabled ? '1' : '0' ) . ( $chat_enabled ? '1' : '0' ) . ( $triage_enabled ? '1' : '0' ) . ( $protocols_enabled ? '1' : '0' );
		$cache_key         = 'gear_engine_global_search_index_v3_' . $flags_sig . '_' . (int) get_option( self::OPTION_CACHE_VERSION, 0 );
		if ( function_exists( 'get_transient' ) ) {
			$cached = get_transient( $cache_key );
			if ( is_array( $cached ) && isset( $cached['tools'], $cached['programs'] ) ) {
				return $cached;
			}
		}

		$triage_base  = class_exists( 'Gear_Engine_Triage' ) ? Gear_Engine_Triage::get_base_path() : 'symptomsjekk';
		$program_base = class_exists( 'Gear_Engine_Protocol_Viewer' ) ? Gear_Engine_Protocol_Viewer::get_page_path() : 'treningsprogram';

		$hub_url = self::resolve_page_url(
			'utstyrsvelgere',
			array( 'utstyrsvelger', 'kjopsveiledere', 'kjopsveileder', 'kjopsguide', 'veiledere', 'kjopshjelp' ),
			array( 'gear_engine_gear_picker_hub', 'gear_engine_gear_picker', 'fysionett_kjopsveileder' )
		);
		$hub_url = (string) apply_filters( 'gear_engine_hub_url', $hub_url );

		$chat_url = '';
		if ( $chat_enabled ) {
			$chat_url = self::resolve_page_url(
				'digital-fysio',
				array( 'fysio-chat', 'ai-chat', 'chat' ),
				array( 'gae_physio_chat' )
			);
		}

		$triage_url = '';
		if ( $triage_enabled ) {
			$triage_url = self::resolve_page_url(
				$triage_base,
				array( 'symptomsjekk', 'symptom-sjekk', 'triage' ),
				array( class_exists( 'Gear_Engine_Triage' ) ? Gear_Engine_Triage::PICKER_SHORTCODE_TAG : 'gear_engine_triage_picker' )
			);
		}

		$priser_url = '';
		if ( $catalog_enabled ) {
			$priser_url = self::resolve_page_url(
				'priser',
				array( 'sammenlign-priser', 'pris-sammenligning', 'prissammenligning', 'prisguide' ),
				array( self::SHORTCODE_TAG, self::SHORTCODE_ALIAS )
			);
			$priser_url = (string) apply_filters( 'gear_engine_priser_url', $priser_url );
		}

		$programs_url = '';
		if ( $protocols_enabled ) {
			$programs_url = self::resolve_page_url(
				$program_base,
				array( 'treningsprogram', 'rehabilitering', 'ovelser' ),
				array( class_exists( 'Gear_Engine_Protocol_Viewer' ) ? Gear_Engine_Protocol_Viewer::SHORTCODE_TAG : 'gear_engine_protocols' )
			);
		}

		$tools = array();
		if ( $chat_enabled ) {
			$tools[] = array(
				'type'     => 'tool',
				'title'    => __( 'Digital fysio (AI-chat)', 'gear-engine' ),
				'subtitle' => __( 'Spør fysio-assistenten om plager, øvelser og utstyr', 'gear-engine' ),
				'keywords' => 'chat ai fysioterapeut spørsmål råd veiledning smerter',
				'icon'     => 'forum',
				'url'      => $chat_url,
			);
		}
		if ( $triage_enabled ) {
			$tools[] = array(
				'type'     => 'tool',
				'title'    => __( 'Symptomsjekker – Velg kroppsdel', 'gear-engine' ),
				'subtitle' => __( 'Interaktiv kartlegging av ledd- og muskelsmerter', 'gear-engine' ),
				'keywords' => 'symptomsjekk triage vondt smerte skade sjekk',
				'icon'     => 'medical_services',
				'url'      => $triage_url,
			);
		}
		$tools[] = array(
			'type'     => 'tool',
			'title'    => __( 'Utstyrsvelgere (Oversikt)', 'gear-engine' ),
			'subtitle' => __( 'Interaktive velgere tilpasset leddbelastning, plass og budsjett', 'gear-engine' ),
			'keywords' => 'utstyrsvelger kjøpsveileder guide anbefaling velger utstyr',
			'icon'     => 'explore',
			'url'      => $hub_url,
		);

		$picker_tools = array();
		if ( class_exists( 'Gear_Engine_Gear_Picker' ) && method_exists( 'Gear_Engine_Gear_Picker', 'get_types' ) && method_exists( 'Gear_Engine_Gear_Picker', 'get_config' ) ) {
			$picker_icon_map = array(
				'treadmill'          => 'directions_run',
				'romaskin'           => 'rowing',
				'ergometersykkel'    => 'pedal_bike',
				'ellipsetrener'      => 'directions_walk',
				'pedaltrener'        => 'pedal_bike',
				'skaansom-kondisjon' => 'favorite',
				'knestotte'          => 'healing',
				'ankelstotte'        => 'healing',
				'balanse'            => 'accessibility_new',
				'rehab-guide'        => 'healing',
				'manualer'           => 'fitness_center',
				'kneboystativ'       => 'fitness_center',
				'treningsbenk'       => 'fitness_center',
				'multigym'           => 'fitness_center',
			);
			foreach ( Gear_Engine_Gear_Picker::get_types() as $picker_type ) {
				$cfg = Gear_Engine_Gear_Picker::get_config( (string) $picker_type );
				if ( is_wp_error( $cfg ) || ! is_array( $cfg ) ) {
					continue;
				}
				$label = isset( $cfg['label'] ) && is_string( $cfg['label'] ) && '' !== trim( $cfg['label'] )
					? trim( $cfg['label'] )
					: ucfirst( str_replace( '-', ' ', (string) $picker_type ) );
				$subtitle = '';
				if ( ! empty( $cfg['ui']['title'] ) && is_string( $cfg['ui']['title'] ) ) {
					$subtitle = trim( $cfg['ui']['title'] );
				} elseif ( ! empty( $cfg['ui']['subtitle'] ) && is_string( $cfg['ui']['subtitle'] ) ) {
					$subtitle = trim( $cfg['ui']['subtitle'] );
				} else {
					$subtitle = __( 'Interaktiv utstyrsvelger tilpasset behov, belastning og budsjett', 'gear-engine' );
				}
				$kw_parts = array( 'utstyrsvelger kjøpsveileder velger guide', $label, (string) $picker_type );
				if ( ! empty( $cfg['match']['include'] ) && is_array( $cfg['match']['include'] ) ) {
					foreach ( $cfg['match']['include'] as $inc ) {
						if ( is_string( $inc ) && '' !== trim( $inc ) ) {
							$kw_parts[] = trim( $inc );
						}
					}
				}
				$keywords = mb_strtolower( implode( ' ', $kw_parts ), 'UTF-8' );
				$icon     = $picker_icon_map[ $picker_type ] ?? 'explore';
				$picker_tools[] = array(
					'type'     => 'tool',
					/* translators: %s: Gear picker label */
					'title'    => sprintf( __( 'Utstyrsvelger: %s', 'gear-engine' ), $label ),
					'subtitle' => $subtitle,
					'keywords' => $keywords,
					'icon'     => $icon,
					'url'      => add_query_arg( array( 'type' => $picker_type ), $hub_url ),
				);
			}
		}

		if ( empty( $picker_tools ) ) {
			$picker_tools = array(
				array(
					'type'     => 'tool',
					'title'    => __( 'Utstyrsvelger: Tredemølle', 'gear-engine' ),
					'subtitle' => __( 'Finn riktig demping, motorstyrke og løpeflate', 'gear-engine' ),
					'keywords' => 'tredemølle utstyrsvelger kjøpsveileder løpebånd kondisjon',
					'icon'     => 'directions_run',
					'url'      => add_query_arg( array( 'type' => 'treadmill' ), $hub_url ),
				),
				array(
					'type'     => 'tool',
					'title'    => __( 'Utstyrsvelger: Romaskin', 'gear-engine' ),
					'subtitle' => __( 'Sammenlign luft-, vann- og magnetmotstand', 'gear-engine' ),
					'keywords' => 'romaskin utstyrsvelger kjøpsveileder roing kondisjon',
					'icon'     => 'rowing',
					'url'      => add_query_arg( array( 'type' => 'romaskin' ), $hub_url ),
				),
				array(
					'type'     => 'tool',
					'title'    => __( 'Utstyrsvelger: Ergometersykkel', 'gear-engine' ),
					'subtitle' => __( 'Skånsom trening for kne og hofte med lavt innsteg', 'gear-engine' ),
					'keywords' => 'ergometersykkel treningssykkel sykkel utstyrsvelger kjøpsveileder kne',
					'icon'     => 'pedal_bike',
					'url'      => add_query_arg( array( 'type' => 'ergometersykkel' ), $hub_url ),
				),
				array(
					'type'     => 'tool',
					'title'    => __( 'Utstyrsvelger: Rehab & Hjelpemidler', 'gear-engine' ),
					'subtitle' => __( 'Støtter, strikker og hjelpemidler ved skade og opptrening', 'gear-engine' ),
					'keywords' => 'rehab rehabilitering hjelpemidler støtte utstyrsvelger kjøpsveileder',
					'icon'     => 'healing',
					'url'      => add_query_arg( array( 'type' => 'rehab-guide' ), $hub_url ),
				),
			);
		}
		$tools = array_merge( $tools, $picker_tools );

		if ( $triage_enabled ) {
			$region_cards = class_exists( 'Gear_Engine_Triage' ) ? Gear_Engine_Triage::get_region_cards() : array(
				array( 'region' => 'kne', 'label' => 'Kne', 'subtitle' => 'Smerter foran, på siden eller inne i kneet' ),
				array( 'region' => 'rygg', 'label' => 'Korsrygg og rygg', 'subtitle' => 'Kink, stivhet eller utstrålende smerter i ryggen' ),
				array( 'region' => 'skulder', 'label' => 'Skulder', 'subtitle' => 'Smerter ved løft, rotasjonsplager eller stiv skulder' ),
				array( 'region' => 'nakke', 'label' => 'Nakke', 'subtitle' => 'Stiv nakke, spenningshodepine eller utstråling i arm' ),
				array( 'region' => 'hofte', 'label' => 'Hofte og lyske', 'subtitle' => 'Smerter på utsiden av hoften, i lysken eller setet' ),
				array( 'region' => 'fot-ankel', 'label' => 'Fot og ankel', 'subtitle' => 'Overtråkk, akillesplager eller smerter under foten' ),
			);

			foreach ( $region_cards as $card ) {
				$region_slug = sanitize_key( (string) ( $card['region'] ?? '' ) );
				if ( '' === $region_slug ) {
					continue;
				}
				$label    = (string) ( $card['label'] ?? ucfirst( $region_slug ) );
				$subtitle = (string) ( $card['subtitle'] ?? __( 'Start symptomsjekk for denne kroppsdelen', 'gear-engine' ) );
				$tools[]  = array(
					'type'     => 'triage',
					'title'    => sprintf( __( 'Symptomsjekk: %s', 'gear-engine' ), $label ),
					'subtitle' => $subtitle,
					'keywords' => 'symptomsjekk triage smerter vondt ' . mb_strtolower( $label . ' ' . $subtitle, 'UTF-8' ),
					'icon'     => 'clinical_notes',
					'url'      => trailingslashit( $triage_url ) . $region_slug . '/',
				);
			}
		}

		$programs = array();
		if ( $protocols_enabled && class_exists( 'Gear_Engine_Protocol_Viewer' ) ) {
			foreach ( Gear_Engine_Protocol_Viewer::get_listed_protocols() as $proto ) {
				$slug        = sanitize_title( (string) ( $proto['slug'] ?? '' ) );
				$name        = (string) ( $proto['name'] ?? '' );
				$description = (string) ( $proto['description'] ?? '' );
				if ( '' === $slug || '' === $name ) {
					continue;
				}
				$subtitle = __( 'Faglig treningsprogram med video og dosering', 'gear-engine' );
				if ( '' !== $description ) {
					$subtitle = function_exists( 'wp_trim_words' ) ? wp_trim_words( $description, 12, '…' ) : $description;
				}
				$programs[] = array(
					'type'     => 'program',
					'title'    => $name,
					'subtitle' => $subtitle,
					'keywords' => 'treningsprogram øvelser opptrening rehabilitering ' . mb_strtolower( $name . ' ' . $description, 'UTF-8' ),
					'icon'     => 'fitness_center',
					'url'      => Gear_Engine_Protocol_Viewer::get_program_url( $slug ),
				);
			}
		}

		if ( $protocols_enabled && empty( $programs ) ) {
			$default_programs = array(
				array(
					'slug'     => 'fremre-knesmerter',
					'title'    => __( 'Fremre knesmerter (Patellofemoralt smertesyndrom)', 'gear-engine' ),
					'subtitle' => __( 'Styrke- og kontrolløvelser for kne og hofte i 3 faser', 'gear-engine' ),
					'keywords' => 'kne knesmerter løpekne hopperkne trapp trening øvelser',
				),
				array(
					'slug'     => 'uspesifikke-korsryggsmerter',
					'title'    => __( 'Korsryggsmerter – Bevegelse og ryggstyrke', 'gear-engine' ),
					'subtitle' => __( 'Trygg opptrening ved akutt kink eller langvarig stivhet i rygg', 'gear-engine' ),
					'keywords' => 'rygg korsrygg kink hekseskudd ryggsmerter øvelser',
				),
				array(
					'slug'     => 'subakromielle-skuldersmerter',
					'title'    => __( 'Skuldersmerter (Rotatorcuff og skulderblad)', 'gear-engine' ),
					'subtitle' => __( 'Opptrening for senebetennelse og inneklemming i skulderen', 'gear-engine' ),
					'keywords' => 'skulder rotatorcuff senebetennelse løft øvelser',
				),
				array(
					'slug'     => 'ankelovertrakk',
					'title'    => __( 'Ankelovertråkk og ustabil ankel', 'gear-engine' ),
					'subtitle' => __( 'Balanse-, styrke- og mobilitetsprogram for fot og ankel', 'gear-engine' ),
					'keywords' => 'ankel fot overtråkk forstuing balanse øvelser',
				),
				array(
					'slug'     => 'nakkesmerter',
					'title'    => __( 'Nakkesmerter og kontorstivhet', 'gear-engine' ),
					'subtitle' => __( 'Avspenning, bevegelighet og dyp nakkestyrke', 'gear-engine' ),
					'keywords' => 'nakke stiv nakke hodepine skuldre kontor øvelser',
				),
				array(
					'slug'     => 'hoftesmerter-gluteal-tendinopati',
					'title'    => __( 'Hoftesmerter og senesmerter på utsiden av hoften', 'gear-engine' ),
					'subtitle' => __( 'Belastningsstyring og styrke for hofte og sete', 'gear-engine' ),
					'keywords' => 'hofte lyske sete slimpose senebetennelse øvelser',
				),
			);

			foreach ( $default_programs as $dp ) {
				$programs[] = array(
					'type'     => 'program',
					'title'    => $dp['title'],
					'subtitle' => $dp['subtitle'],
					'keywords' => 'treningsprogram øvelser opptrening ' . $dp['keywords'],
					'icon'     => 'fitness_center',
					'url'      => rtrim( $programs_url, '/' ) . '/?program=' . rawurlencode( $dp['slug'] ),
				);
			}
		}

		$index = array(
			'catalogEnabled' => $catalog_enabled,
			'priserUrl'      => $priser_url,
			'hubUrl'         => $hub_url,
			'programsUrl'    => $programs_url,
			'siteSearchUrl'  => function_exists( 'home_url' ) ? home_url( '/' ) : '/',
			'tools'          => $tools,
			'programs'       => $programs,
		);
		if ( function_exists( 'set_transient' ) ) {
			set_transient( $cache_key, $index, HOUR_IN_SECONDS );
		}
		return $index;
	}

	/**
	 * Render standalone global omni-search bar shortcode [gear_engine_search].
	 *
	 * @param array<string, mixed> $atts Shortcode attributes.
	 * @return string Rendered HTML.
	 */
	public function render_search_shortcode( $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'placeholder' => __( 'Søk produkter og veileder...', 'gear-engine' ),
				'max_width'   => '560px',
			),
			$atts,
			self::SEARCH_SHORTCODE_TAG
		);

		wp_enqueue_style( 'gear-engine-tokens' );
		wp_enqueue_style( 'gear-engine-omnisearch' );
		wp_enqueue_script( 'gear-engine-omnisearch' );

		$cache_ver            = (int) get_option( self::OPTION_CACHE_VERSION, 0 ) . '_' . (int) get_option( self::OPTION_ARTICLES_CACHE_VERSION, 0 );
		$base_rest_url        = function_exists( 'rest_url' ) ? rest_url( 'gear-engine/v1/search-feed' ) : ( function_exists( 'home_url' ) ? home_url( '/wp-json/gear-engine/v1/search-feed' ) : '/wp-json/gear-engine/v1/search-feed' );
		$feed_rest_url        = add_query_arg( array( 'v' => $cache_ver ), $base_rest_url );
		$search_index         = self::get_global_search_index();
		$encoded_search_index = rawurlencode( (string) wp_json_encode( $search_index ) );
		$placeholder          = sanitize_text_field( (string) $atts['placeholder'] );
		$max_width            = sanitize_text_field( (string) $atts['max_width'] );
		$catalog_enabled      = isset( $search_index['catalogEnabled'] ) ? (bool) $search_index['catalogEnabled'] : self::is_catalog_enabled();
		$priser_url           = ! empty( $search_index['priserUrl'] ) ? (string) $search_index['priserUrl'] : ( function_exists( 'home_url' ) ? home_url( '/priser/' ) : '/priser/' );
		$hub_url              = ! empty( $search_index['hubUrl'] ) ? (string) $search_index['hubUrl'] : ( function_exists( 'home_url' ) ? home_url( '/utstyrsvelgere/' ) : '/utstyrsvelgere/' );
		$form_action          = $catalog_enabled ? $priser_url : $hub_url;
		static $search_instance = 0;
		$search_instance++;
		$listbox_id = 'ge-standalone-suggest-' . $search_instance;

		ob_start();
		?>
		<div class="ge-price-comp-wrapper ge-m3-standalone-search-wrapper" style="max-width: <?php echo esc_attr( $max_width ); ?>;">
			<div
				class="ge-m3-standalone-search"
				data-feed-url="<?php echo esc_url( $feed_rest_url ); ?>"
				data-search-index="<?php echo esc_attr( $encoded_search_index ); ?>"
				data-catalog-enabled="<?php echo esc_attr( $catalog_enabled ? 'true' : 'false' ); ?>"
				data-placeholder="<?php echo esc_attr( $placeholder ); ?>"
			>
				<form class="ge-m3-search-box" role="search" method="get" action="<?php echo esc_url( $form_action ); ?>">
					<span class="ge-m3-search-icon"><span class="material-symbols-outlined" aria-hidden="true">search</span></span>
					<input type="search" name="q" class="ge-m3-search-input" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="<?php echo esc_attr( $listbox_id ); ?>" enterkeyhint="search" autocomplete="off" placeholder="<?php echo esc_attr( $placeholder ); ?>" aria-label="<?php esc_attr_e( 'Søk på hele nettstedet', 'gear-engine' ); ?>">
					<button type="button" class="ge-m3-search-mic ge-m3-icon-btn m3-sl" aria-label="<?php esc_attr_e( 'Søk med stemmen', 'gear-engine' ); ?>" title="<?php esc_attr_e( 'Søk med stemmen', 'gear-engine' ); ?>">
						<svg class="ge-m3-mic-svg" viewBox="0 0 24 24" width="20" height="20" fill="currentColor" aria-hidden="true" focusable="false"><path d="M12 14c1.66 0 3-1.34 3-3V5c0-1.66-1.34-3-3-3S9 3.34 9 5v6c0 1.66 1.34 3 3 3zm-1-9c0-.55.45-1 1-1s1 .45 1 1v6c0 .55-.45 1-1 1s-1-.45-1-1V5zm6 6c0 2.76-2.24 5-5 5s-5-2.24-5-5H5c0 3.53 2.61 6.43 6 6.92V21h2v-3.08c3.39-.49 6-3.39 6-6.92h-2z"/></svg>
					</button>
					<button type="button" class="ge-m3-search-clear ge-m3-icon-btn m3-sl" aria-label="<?php esc_attr_e( 'Tøm søk', 'gear-engine' ); ?>" hidden>
						<span class="material-symbols-outlined" aria-hidden="true">close</span>
					</button>
					<div id="<?php echo esc_attr( $listbox_id ); ?>" class="ge-m3-search-suggest" role="listbox" aria-label="<?php esc_attr_e( 'Søkeforslag', 'gear-engine' ); ?>" hidden></div>
				</form>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Render the price comparison catalog shortcode.
	 *
	 * @param array<string, mixed> $atts Shortcode attributes.
	 * @return string Rendered HTML.
	 */
	public function render( $atts = array() ): string {
		if ( ! self::is_catalog_enabled() ) {
			if ( function_exists( 'current_user_can' ) && current_user_can( 'manage_options' ) ) {
				return '<p class="gear-engine-notice">' . esc_html__( 'Prissammenlignings-katalogen er deaktivert i Gear Engine → Innstillinger.', 'gear-engine' ) . '</p>';
			}
			return '';
		}

		$atts = shortcode_atts(
			array(
				'department' => '',
				'group'      => '',
				'category'   => 'Alle',
				'view'        => 'grid',
				'limit'       => 12,
				'show_guide'  => 'true',
				'show_search' => 'auto',
			),
			$atts,
			self::SHORTCODE_TAG
		);

		wp_enqueue_style( 'gear-engine-tokens' );
		wp_enqueue_style( 'gear-engine-price-comparison' );
		wp_enqueue_script( 'gear-engine-price-comparison' );

		$feed_data = self::get_feed();

		// Encode JSON safely for embedding in data attribute.
		$encoded_feed         = rawurlencode( (string) wp_json_encode( $feed_data ) );
		$encoded_search_index = rawurlencode( (string) wp_json_encode( self::get_global_search_index() ) );

		$initial_category   = sanitize_text_field( $atts['category'] );
		$initial_department = sanitize_key( $atts['department'] ?: $atts['group'] );

		// Detect department from category if not explicitly provided
		if ( empty( $initial_department ) && 'Alle' !== $initial_category ) {
			$cat_lower = mb_strtolower( $initial_category, 'UTF-8' );
			if ( in_array( $cat_lower, array( 'tredemøller', 'romaskiner', 'treningssykler', 'ellipsemaskiner' ), true ) ) {
				$initial_department = 'kondisjon';
			} elseif ( in_array( $cat_lower, array( 'manualer', 'vektstenger', 'kettlebells', 'racks og stativer' ), true ) ) {
				$initial_department = 'styrke';
			} elseif ( in_array( $cat_lower, array( 'knestøtter', 'ankelstøtter', 'ryggbelter', 'treningsstrikker' ), true ) ) {
				$initial_department = 'rehabilitering';
			} elseif ( in_array( $cat_lower, array( 'massasjepistoler', 'massasje', 'foam rollers', 'tens-apparater' ), true ) ) {
				$initial_department = 'restitusjon';
			}
		}

		if ( empty( $initial_department ) ) {
			$initial_department = 'kondisjon';
		}

		$initial_view     = in_array( $atts['view'], array( 'grid', 'list' ), true ) ? $atts['view'] : 'grid';
		$initial_limit    = max( 4, min( 48, absint( $atts['limit'] ) ) );
		$show_guide_link  = 'false' !== strtolower( (string) $atts['show_guide'] );
		$show_search_attr = sanitize_key( (string) $atts['show_search'] );
		$show_search      = 'false' !== $show_search_attr;

		ob_start();
		$template_path = GEAR_ENGINE_PATH . 'modules/price-comparison/templates/price-comparison-container.php';
		if ( file_exists( $template_path ) ) {
			include $template_path;
		}
		return ob_get_clean();
	}
}
