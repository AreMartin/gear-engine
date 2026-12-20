<?php
/**
 * AI REST API & Multi-Variant Transient Caching Module.
 *
 * @package GearEngine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Class Gear_Engine_AI_API
 *
 * Exposes custom REST API endpoints for the "Utstyrsvelger" (Equipment Chooser)
 * and interfaces with Google AI Studio (Gemini) with 30-day multi-variant caching.
 */
class Gear_Engine_AI_API {

	/**
	 * REST API Namespace.
	 */
	public const REST_NAMESPACE = 'gae/v1';

	/**
	 * Cache TTL: 30 days in seconds (30 * 86,400 = 2,592,000).
	 */
	public const CACHE_TTL = 2592000;

	/**
	 * Transient key for caching available models from Google AI Studio.
	 */
	public const MODELS_CACHE_KEY = 'gae_available_gemini_models';

	/**
	 * Models cache duration: 7 days in seconds (7 * 86,400 = 604,800).
	 */
	public const MODELS_CACHE_TTL = 604800;

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
	}

	/**
	 * Permission callback for Gear Engine AI REST endpoints.
	 *
	 * @return bool
	 */
	public function check_rest_permission(): bool {
		$allowed = current_user_can( 'edit_posts' );
		return (bool) apply_filters( 'gear_engine_ai_api_permission', $allowed );
	}

	/**
	 * Register custom REST API routes.
	 *
	 * @return void
	 */
	public function register_rest_routes(): void {
		// 1. Recommendation Pitch endpoint: /wp-json/gae/v1/recommendation.
		register_rest_route(
			self::REST_NAMESPACE,
			'/recommendation',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'handle_recommendation_request' ),
					'permission_callback' => array( $this, 'check_rest_permission' ),
					'args'                => array(
						'context'    => array(
							'required'          => true,
							'description'       => __( 'Quiz answers, training goals, or user constraints.', 'gear-engine' ),
							'validate_callback' => function( $param ) {
								if ( empty( $param ) ) {
									return false;
								}
								$serialized = is_string( $param ) ? $param : wp_json_encode( $param );
								return is_string( $serialized ) && mb_strlen( $serialized, 'UTF-8' ) <= 2000;
							},
						),
						'product_id' => array(
							'required'          => false,
							'type'              => 'integer',
							'description'       => __( 'Target exercise gear post ID.', 'gear-engine' ),
							'sanitize_callback' => 'absint',
						),
						'ean'        => array(
							'required'          => false,
							'type'              => 'string',
							'description'       => __( 'Target exercise gear EAN barcode.', 'gear-engine' ),
							'sanitize_callback' => 'sanitize_text_field',
						),
						'refresh'    => array(
							'required'          => false,
							'type'              => 'boolean',
							'description'       => __( 'Bypass transient cache (admin testing).', 'gear-engine' ),
							'sanitize_callback' => 'rest_sanitize_boolean',
						),
					),
				),
			)
		);

		// 2. Headless Gear Catalog Query endpoint for Utstyrsvelger quiz: /wp-json/gae/v1/gear.
		register_rest_route(
			self::REST_NAMESPACE,
			'/gear',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'handle_gear_catalog_request' ),
					'permission_callback' => array( $this, 'check_rest_permission' ),
					'args'                => array(
						'category'  => array(
							'required'          => false,
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'min_price' => array(
							'required'          => false,
							'type'              => 'number',
							'sanitize_callback' => function( $val ) {
								return floatval( $val );
							},
						),
						'max_price' => array(
							'required'          => false,
							'type'              => 'number',
							'sanitize_callback' => function( $val ) {
								return floatval( $val );
							},
						),
						'in_stock'  => array(
							'required'          => false,
							'type'              => 'boolean',
							'sanitize_callback' => 'rest_sanitize_boolean',
						),
						'limit'     => array(
							'required'          => false,
							'type'              => 'integer',
							'default'           => 12,
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);
	}

	/**
	 * Handle recommendation REST request.
	 *
	 * Checks 30-day multi-variant transient cache, queries Google AI Studio if miss,
	 * stores 3-5 variations, and randomly returns one variation to user.
	 *
	 * @param \WP_REST_Request $request REST request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function handle_recommendation_request( \WP_REST_Request $request ) {
		$context_raw = $request->get_param( 'context' );
		$product_id  = absint( $request->get_param( 'product_id' ) );
		$ean         = sanitize_text_field( (string) $request->get_param( 'ean' ) );
		$refresh     = (bool) $request->get_param( 'refresh' ) && current_user_can( 'manage_options' );

		// Resolve product data.
		$product = null;
		if ( $product_id > 0 ) {
			$product = Gear_Engine_CPT::get_product_data( $product_id );
		} elseif ( ! empty( $ean ) ) {
			$found = Gear_Engine_CPT::get_product_by_ean( $ean );
			if ( $found ) {
				$product = Gear_Engine_CPT::get_product_data( $found );
			}
		}

		if ( ! $product ) {
			return new \WP_Error(
				'gae_product_not_found',
				__( 'Specified exercise gear product was not found.', 'gear-engine' ),
				array( 'status' => 404 )
			);
		}

		// Normalize context string for hash generation.
		$context_str = is_array( $context_raw ) ? (string) wp_json_encode( $context_raw ) : trim( (string) $context_raw );
		$dedup_key   = ! empty( $product['ean'] ) ? $product['ean'] : (string) $product['id'];

		// Multi-Variant Transients Caching: MD5 hash of (context + EAN).
		$cache_key = 'gae_ai_' . md5( $context_str . '_' . $dedup_key );

		// Check cache unless refresh was explicitly requested by an admin.
		if ( ! $refresh ) {
			$cached_variations = get_transient( $cache_key );
			if ( is_array( $cached_variations ) && ! empty( $cached_variations ) ) {
				// Randomly return one variation to the user to bypass API costs on repeated queries.
				$selected_pitch = $cached_variations[ array_rand( $cached_variations ) ];
				return new \WP_REST_Response(
					array(
						'status'           => 'success',
						'cached'           => true,
						'pitch'            => $selected_pitch,
						'total_variations' => count( $cached_variations ),
						'product'          => $product,
					),
					200
				);
			}
		}

		// Cache miss: enforce per-IP rate limit before calling external AI provider.
		if ( ! self::check_recommendation_rate_limit() ) {
			return new \WP_Error(
				'gear_engine_rate_limited',
				__( 'For mange forespørsler akkurat nå. Prøv igjen om noen minutter.', 'gear-engine' ),
				array( 'status' => 429 )
			);
		}

		// Cache miss: Call active AI provider for 3-5 variations.
		$variations = $this->call_google_ai_studio( $product, $context_str );

		// Ensure we have a valid array of variations; never cache fallback responses for 30 days.
		$is_fallback = false;
		if ( empty( $variations ) || ! is_array( $variations ) ) {
			$variations  = $this->generate_fallback_variations( $product, $context_str );
			$is_fallback = true;
		}

		// Store real AI variations in transient for 30 days.
		if ( ! $is_fallback ) {
			set_transient( $cache_key, $variations, self::CACHE_TTL );
		}

		// Randomly return one variation.
		$selected_pitch = $variations[ array_rand( $variations ) ];

		return new \WP_REST_Response(
			array(
				'status'           => 'success',
				'cached'           => false,
				'pitch'            => $selected_pitch,
				'total_variations' => count( $variations ),
				'product'          => $product,
			),
			200
		);
	}

	/**
	 * Per-IP rate limit for cache-miss AI recommendation generation.
	 *
	 * @return bool True if within limit.
	 */
	private static function check_recommendation_rate_limit(): bool {
		if ( ! defined( 'WPINC' ) || ! function_exists( 'get_transient' ) ) {
			return true;
		}
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( '' === $ip ) {
			return true;
		}
		$max_requests = (int) apply_filters( 'gear_engine_recommendation_rate_limit', 20 );
		$key          = 'gear_engine_rec_rl_' . md5( $ip );
		$count        = (int) get_transient( $key );
		if ( $count >= max( 1, $max_requests ) ) {
			return false;
		}
		set_transient( $key, $count + 1, 600 );
		return true;
	}

	/**
	 * Call Google AI Studio (Gemini API) to generate an array of 3-5 tailored pitch variations.
	 *
	 * @param array<string, mixed> $product     Product attributes.
	 * @param string               $context_str User quiz context.
	 * @return string[] Array of pitch variations.
	 */
	public function call_google_ai_studio( array $product, string $context_str ): array {
		$system_instructions = "Du er en ledende personlig trener og ekspert på treningsutstyr for den norske nettsiden Utstyrsvelger. "
			. "Generer nøyaktig 3 til 5 unike, personlig tilpassede og overbevisende produktanbefalinger (varianter) på naturlig norsk. "
			. "Hver variant skal være 2-3 setninger lang, fremheve hvorfor dette spesifikke utstyret løser brukerens behov og mål, og ha en engasjerende, profesjonell tone. "
			. "Svaret MÅ returneres som et gyldig JSON array med strenger, f.eks: [\"variant 1...\", \"variant 2...\", \"variant 3...\"] uten annen tekst eller markdown.";

		$user_prompt = sprintf(
			"PRODUKTINFORMASJON:\n- Navn: %s\n- Pris: %s %s\n- Forhandler: %s\n- Beskrivelse: %s\n\nBRUKERENS QUIZ-SVAR OG BEHOV:\n%s\n\nGenerer nå et JSON-array med 3 til 5 unike anbefalingstekster skreddersydd for denne brukeren.",
			$product['title'],
			$product['price'],
			$product['currency'],
			$product['merchant'],
			$product['excerpt'],
			$context_str
		);

		$result = Gear_Engine_AI_Client::generate(
			array(
				'system'          => $system_instructions,
				'messages'        => array(
					array(
						'role' => 'user',
						'text' => $user_prompt,
					),
				),
				'temperature'     => 0.7,
				'top_p'           => 0.9,
				'max_tokens'      => 800,
				'thinking_level'  => 'LOW',
				'expect_json'     => true,
				'response_schema' => array(
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				),
				'timeout'         => 20,
			)
		);

		if ( empty( $result['ok'] ) || empty( $result['text'] ) ) {
			return array();
		}

		$raw_text = trim( (string) $result['text'] );
		$raw_text = preg_replace( '/^```(?:json)?\s*/i', '', $raw_text );
		$raw_text = preg_replace( '/\s*```$/', '', (string) $raw_text );
		$decoded  = json_decode( (string) $raw_text, true );

		if ( is_array( $decoded ) && ! empty( $decoded ) ) {
			$valid_strings = array();
			foreach ( $decoded as $entry ) {
				if ( is_string( $entry ) && '' !== trim( $entry ) ) {
					$valid_strings[] = sanitize_text_field( trim( $entry ) );
				}
			}
			if ( count( $valid_strings ) >= 2 ) {
				return $valid_strings;
			}
		}

		return array();
	}

	/**
	 * Generate fallback variations when API key is missing or service is unreachable.
	 *
	 * Ensures the frontend Utstyrsvelger quiz never experiences a broken UI.
	 *
	 * @param array<string, mixed> $product     Product data.
	 * @param string               $context_str Quiz context.
	 * @return string[]
	 */
	public function generate_fallback_variations( array $product, string $context_str ): array {
		$title    = $product['title'];
		$merchant = $product['merchant'] ?: __( 'våre partnere', 'gear-engine' );

		return array(
			sprintf(
				/* translators: 1: Product title, 2: Merchant name */
				__( 'Perfekt match for dine treningsmål. %1$s kombinerer førsteklasses stabilitet, stillegående drift og høy byggekvalitet fra %2$s.', 'gear-engine' ),
				$title,
				$merchant
			),
			sprintf(
				/* translators: 1: Product title */
				__( 'Basert på dine preferanser er %1$s et enestående valg. Du får ergonomiske løsninger og slitesterke komponenter som motiverer til jevnlige økter hjemme.', 'gear-engine' ),
				$title
			),
			sprintf(
				/* translators: 1: Product title, 2: Merchant name */
				__( 'Med %1$s investerer du i solid treningsutstyr levert av %2$s, skreddersydd for å gi maksimal effekt innenfor dine oppgitte rammer.', 'gear-engine' ),
				$title,
				$merchant
			),
			sprintf(
				/* translators: 1: Product title */
				__( '%1$s gir deg den ideelle balansen mellom ytelse, komfort og holdbarhet. Et trygt og gjennomtestet valg for treningsrommet.', 'gear-engine' ),
				$title
			),
		);
	}

	/**
	 * Handle catalog search/filtering endpoint for Utstyrsvelger quiz.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function handle_gear_catalog_request( \WP_REST_Request $request ): \WP_REST_Response {
		$category  = sanitize_text_field( (string) $request->get_param( 'category' ) );
		$min_price = floatval( $request->get_param( 'min_price' ) );
		$max_price = floatval( $request->get_param( 'max_price' ) );
		$in_stock  = $request->get_param( 'in_stock' );
		$limit     = min( 50, max( 1, absint( $request->get_param( 'limit' ) ?: 12 ) ) );

		$meta_query = array( 'relation' => 'AND' );

		if ( $min_price > 0 ) {
			$meta_query[] = array(
				'key'     => Gear_Engine_CPT::META_PRICE,
				'value'   => $min_price,
				'type'    => 'NUMERIC',
				'compare' => '>=',
			);
		}

		if ( $max_price > 0 ) {
			$meta_query[] = array(
				'key'     => Gear_Engine_CPT::META_PRICE,
				'value'   => $max_price,
				'type'    => 'NUMERIC',
				'compare' => '<=',
			);
		}

		if ( null !== $in_stock ) {
			$meta_query[] = array(
				'key'     => Gear_Engine_CPT::META_IN_STOCK,
				'value'   => rest_sanitize_boolean( $in_stock ) ? 1 : 0,
				'compare' => '=',
			);
		}

		$query_args = array(
			'post_type'      => Gear_Engine_CPT::POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => $limit,
			'orderby'        => 'meta_value_num',
			'meta_key'       => Gear_Engine_CPT::META_PRICE,
			'order'          => 'ASC',
		);

		if ( count( $meta_query ) > 1 ) {
			$query_args['meta_query'] = $meta_query;
		}

		if ( ! empty( $category ) ) {
			$query_args['tax_query'] = array(
				array(
					'taxonomy' => Gear_Engine_CPT::TAXONOMY,
					'field'    => 'name',
					'terms'    => $category,
				),
			);
		}

		$query = new \WP_Query( $query_args );
		$items = array();

		foreach ( $query->posts as $post ) {
			$data = Gear_Engine_CPT::get_product_data( $post );
			if ( $data ) {
				$items[] = $data;
			}
		}

		return new \WP_REST_Response(
			array(
				'success' => true,
				'total'   => $query->found_posts,
				'items'   => $items,
			),
			200
		);
	}

	/**
	 * Retrieve available Gemini models from Google AI Studio API or cached transient,
	 * with automatic fallback to modern default list including Gemini 3.8 Flash.
	 *
	 * Models are cached in a transient for 7 days to account for new model launches
	 * and deprecations without incurring API calls on every page load.
	 *
	 * @param bool $force_refresh Whether to bypass transient cache.
	 * @return array<string, string> Key: model slug (e.g. gemini-3.8-flash), Value: display label.
	 */
	public static function get_available_models( bool $force_refresh = false ): array {
		if ( ! $force_refresh ) {
			$cached = get_transient( self::MODELS_CACHE_KEY );
			if ( is_array( $cached ) && ! empty( $cached ) ) {
				return $cached;
			}
		}

		$api_key = trim( (string) get_option( 'gae_google_ai_key', '' ) );

		if ( ! empty( $api_key ) ) {
			$endpoint = sprintf( 'https://generativelanguage.googleapis.com/v1beta/models?key=%s', rawurlencode( $api_key ) );
			$response = wp_remote_get( $endpoint, array( 'timeout' => 15 ) );

			if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
				$body = json_decode( wp_remote_retrieve_body( $response ), true );
				if ( ! empty( $body['models'] ) && is_array( $body['models'] ) ) {
					$models = array();

					// Keep curated latest model at top.
					$defaults = self::get_default_models_list();
					if ( isset( $defaults['gemini-3.8-flash'] ) ) {
						$models['gemini-3.8-flash'] = $defaults['gemini-3.8-flash'];
					}

					foreach ( $body['models'] as $m ) {
						// Filter for models supporting generateContent.
						$methods = $m['supportedGenerationMethods'] ?? array();
						if ( ! in_array( 'generateContent', $methods, true ) ) {
							continue;
						}

						// Strip "models/" prefix.
						$model_id = str_replace( 'models/', '', (string) ( $m['name'] ?? '' ) );

						// Filter out non-chat models (e.g. embedding, aqa, text-embedding).
						if ( '' === $model_id || false !== strpos( $model_id, 'embedding' ) || false !== strpos( $model_id, 'aqa' ) ) {
							continue;
						}

						$display_name = ! empty( $m['displayName'] ) ? $m['displayName'] : $model_id;
						$version      = ! empty( $m['version'] ) ? ' (' . $m['version'] . ')' : '';

						if ( ! isset( $models[ $model_id ] ) ) {
							$models[ $model_id ] = sprintf( '%s%s', $display_name, $version );
						}
					}

					// Merge standard fallbacks so essential models remain selectable.
					foreach ( $defaults as $def_key => $def_label ) {
						if ( ! isset( $models[ $def_key ] ) ) {
							$models[ $def_key ] = $def_label;
						}
					}

					if ( ! empty( $models ) ) {
						set_transient( self::MODELS_CACHE_KEY, $models, self::MODELS_CACHE_TTL );
						return $models;
					}
				}
			}
		}

		// Fallback to modern default list.
		$fallback = self::get_default_models_list();
		set_transient( self::MODELS_CACHE_KEY, $fallback, self::MODELS_CACHE_TTL );
		return $fallback;
	}

	/**
	 * Default curated list of Gemini models including latest releases.
	 *
	 * @return array<string, string>
	 */
	public static function get_default_models_list(): array {
		return array(
			'gemini-3.8-flash' => 'Gemini 3.8 Flash (Latest Next-Gen Fast - Recommended)',
			'gemini-2.5-flash' => 'Gemini 2.5 Flash (Ultra Fast Reasoning)',
			'gemini-2.5-pro'   => 'Gemini 2.5 Pro (Deep Reasoning)',
			'gemini-2.0-flash' => 'Gemini 2.0 Flash (Next-Gen Fast)',
			'gemini-3.5-flash-lite' => 'Gemini 3.5 Flash-Lite (Ultra Low Latency)',
			'gemini-3.1-flash-lite' => 'Gemini 3.1 Flash-Lite (Low Cost)',
			'gemini-3.6-flash'      => 'Gemini 3.6 Flash (Fast Reasoning)',
		);
	}
}


// Deprecated alias preserved for backwards compatibility.
if ( ! class_exists( 'GAE_AI_API', false ) ) {
	class_alias( 'Gear_Engine_AI_API', 'GAE_AI_API' );
}

