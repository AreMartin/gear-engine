<?php
/**
 * Public protocol (training program) page.
 *
 * Renders an approved protocol with its phases and exercises. It is feature-neutral:
 * the triage result page links here, and so can any other page, without sharing code
 * or assets with the AI chat.
 *
 * @package GearEngine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Protocol viewer shortcode and helpers.
 */
class Gear_Engine_Protocol_Viewer {

	public const SHORTCODE_TAG      = 'gear_engine_protocol';
	public const OPTION_PAGE_PATH   = 'gear_engine_program_page_path';
	public const DEFAULT_PAGE_PATH  = 'treningsprogram';
	public const QUERY_VAR          = 'program';
	private const EXERCISE_LIMIT    = 50;
	private const AUTO_LIMIT        = 8;

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'register_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'wp', array( $this, 'register_seo_hooks' ) );
	}

	/**
	 * Sanitize the program page path into slug segments joined by slashes.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_page_path( $value ): string {
		$segments = array_filter( array_map( 'sanitize_title', explode( '/', is_scalar( $value ) ? (string) $value : '' ) ) );
		return $segments ? implode( '/', $segments ) : self::DEFAULT_PAGE_PATH;
	}

	/**
	 * Configured path of the page holding [gear_engine_protocol].
	 *
	 * @return string
	 */
	public static function get_page_path(): string {
		return self::sanitize_page_path( get_option( self::OPTION_PAGE_PATH, self::DEFAULT_PAGE_PATH ) );
	}

	/**
	 * Public URL of a protocol's program page.
	 *
	 * @param string $slug Protocol slug.
	 * @return string
	 */
	public static function get_program_url( string $slug ): string {
		$url = trailingslashit( home_url( self::get_page_path() ) ) . '?' . self::QUERY_VAR . '=' . rawurlencode( sanitize_title( $slug ) );

		/**
		 * Filters the URL of a protocol's program page.
		 *
		 * @param string $url  Default URL.
		 * @param string $slug Protocol slug.
		 */
		return (string) apply_filters( 'gear_engine_program_url', $url, $slug );
	}

	/**
	 * URL of an automatically assembled program for a triage diagnosis.
	 *
	 * @param string $region    Triage region slug.
	 * @param string $diagnosis Diagnosis id within the region config.
	 * @return string
	 */
	public static function get_auto_program_url( string $region, string $diagnosis ): string {
		return trailingslashit( home_url( self::get_page_path() ) ) . '?region=' . rawurlencode( sanitize_key( $region ) ) . '&dx=' . rawurlencode( sanitize_key( $diagnosis ) );
	}

	/**
	 * Resolves the currently requested protocol, if any, from URL query parameters.
	 *
	 * @return array<string, mixed>|null Protocol data array or null if not viewing a specific program.
	 */
	public static function get_current_requested_protocol(): ?array {
		if ( ! empty( $_GET[ self::QUERY_VAR ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$slug     = sanitize_title( wp_unslash( $_GET[ self::QUERY_VAR ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$approved = self::get_approved_protocol( $slug );
			if ( $approved ) {
				return $approved;
			}
		}

		if ( ! empty( $_GET['region'] ) && ! empty( $_GET['dx'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$region = sanitize_key( wp_unslash( $_GET['region'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$dx     = sanitize_key( wp_unslash( $_GET['dx'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$auto   = self::get_auto_program( $region, $dx, 1 );
			if ( $auto && ! empty( $auto['protocol'] ) ) {
				return $auto['protocol'];
			}
		}

		return null;
	}

	/**
	 * Register dynamic SEO and Yoast hooks when viewing a protocol or program.
	 *
	 * @return void
	 */
	public function register_seo_hooks(): void {
		if ( is_admin() ) {
			return;
		}

		$protocol = self::get_current_requested_protocol();
		if ( ! $protocol ) {
			return;
		}

		// WordPress Core document title fallback.
		add_filter( 'document_title_parts', array( $this, 'filter_document_title_parts' ), 20 );

		// Fallback canonical and meta description if no SEO plugin (like Yoast) is active.
		if ( ! defined( 'WPSEO_VERSION' ) ) {
			add_action( 'wp_head', array( $this, 'render_fallback_head_meta' ), 1 );
		}

		// Yoast SEO integration.
		add_filter( 'wpseo_title', array( $this, 'filter_yoast_title' ), 20 );
		add_filter( 'wpseo_metadesc', array( $this, 'filter_yoast_metadesc' ), 20 );
		add_filter( 'wpseo_canonical', array( $this, 'filter_yoast_canonical' ), 20 );
		add_filter( 'wpseo_opengraph_title', array( $this, 'filter_yoast_title' ), 20 );
		add_filter( 'wpseo_opengraph_desc', array( $this, 'filter_yoast_metadesc' ), 20 );
		add_filter( 'wpseo_opengraph_url', array( $this, 'filter_yoast_canonical' ), 20 );
		add_filter( 'wpseo_twitter_title', array( $this, 'filter_yoast_title' ), 20 );
		add_filter( 'wpseo_twitter_description', array( $this, 'filter_yoast_metadesc' ), 20 );
	}

	/**
	 * Filter WordPress document title parts.
	 *
	 * @param array<string, string> $parts Current title parts.
	 * @return array<string, string>
	 */
	public function filter_document_title_parts( array $parts ): array {
		$protocol = self::get_current_requested_protocol();
		if ( $protocol && ! empty( $protocol['name'] ) ) {
			$parts['title'] = sprintf(
				/* translators: %s: Protocol name */
				__( '%s – Treningsprogram og øvelser', 'gear-engine' ),
				$protocol['name']
			);
		}
		return $parts;
	}

	/**
	 * Output fallback canonical link and meta description in head if no SEO plugin is active.
	 *
	 * @return void
	 */
	public function render_fallback_head_meta(): void {
		$protocol = self::get_current_requested_protocol();
		if ( ! $protocol ) {
			return;
		}

		$canonical = $this->filter_yoast_canonical( '' );
		if ( '' !== $canonical ) {
			echo '<link rel="canonical" href="' . esc_url( $canonical ) . "\" />\n";
		}

		$desc = $this->filter_yoast_metadesc( '' );
		if ( '' !== $desc ) {
			echo '<meta name="description" content="' . esc_attr( $desc ) . "\" />\n";
		}
	}

	/**
	 * Filter Yoast SEO meta title.
	 *
	 * @param string $title Default or existing title.
	 * @return string
	 */
	public function filter_yoast_title( string $title ): string {
		$protocol = self::get_current_requested_protocol();
		if ( ! $protocol || empty( $protocol['name'] ) ) {
			return $title;
		}

		$site_name = get_bloginfo( 'name' );
		if ( ! empty( $site_name ) ) {
			return sprintf(
				/* translators: 1: Protocol name, 2: Site name */
				__( '%1$s – Treningsprogram og øvelser | %2$s', 'gear-engine' ),
				$protocol['name'],
				$site_name
			);
		}

		return sprintf(
			/* translators: %s: Protocol name */
			__( '%s – Treningsprogram og øvelser', 'gear-engine' ),
			$protocol['name']
		);
	}

	/**
	 * Filter Yoast SEO meta description.
	 *
	 * @param string $desc Default or existing description.
	 * @return string
	 */
	public function filter_yoast_metadesc( string $desc ): string {
		$protocol = self::get_current_requested_protocol();
		if ( ! $protocol ) {
			return $desc;
		}

		if ( ! empty( $protocol['summary'] ) ) {
			return wp_strip_all_tags( (string) $protocol['summary'] );
		}

		return sprintf(
			/* translators: %s: Protocol name */
			__( 'Skreddersydd treningsprogram og øvelser for %s. Trinn-for-trinn veiledning.', 'gear-engine' ),
			$protocol['name']
		);
	}

	/**
	 * Filter Yoast SEO canonical URL.
	 *
	 * @param string $canonical Default canonical URL.
	 * @return string
	 */
	public function filter_yoast_canonical( string $canonical ): string {
		if ( ! empty( $_GET[ self::QUERY_VAR ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$slug = sanitize_title( wp_unslash( $_GET[ self::QUERY_VAR ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( self::get_approved_protocol( $slug ) ) {
				return self::get_program_url( $slug );
			}
		} elseif ( ! empty( $_GET['region'] ) && ! empty( $_GET['dx'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$region = sanitize_key( wp_unslash( $_GET['region'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$dx     = sanitize_key( wp_unslash( $_GET['dx'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return self::get_auto_program_url( $region, $dx );
		}

		return $canonical;
	}

	/**
	 * Exercise area slug used for a triage region (a config may override it with "area").
	 *
	 * @param string               $region Region slug.
	 * @param array<string, mixed> $config Region config.
	 * @return string
	 */
	public static function get_region_area( string $region, array $config = array() ): string {
		return sanitize_title( (string) ( ! empty( $config['area'] ) ? $config['area'] : $region ) );
	}

	/**
	 * Order exercises so those whose "good for" tags occur in the text come first (stable otherwise).
	 *
	 * @param array<int, array<string, mixed>> $exercises Exercises.
	 * @param string                           $text      Text to match tags against.
	 * @return array<int, array<string, mixed>>
	 */
	public static function rank_exercises( array $exercises, string $text ): array {
		$text   = mb_strtolower( $text, 'UTF-8' );
		$scored = array();
		foreach ( $exercises as $index => $exercise ) {
			$score = 0;
			foreach ( preg_split( '/[;,]/', (string) ( $exercise['good_for'] ?? '' ) ) as $tag ) {
				$tag = mb_strtolower( trim( $tag ), 'UTF-8' );
				if ( mb_strlen( $tag, 'UTF-8' ) >= 3 && false !== mb_strpos( $text, $tag ) ) {
					++$score;
				}
			}
			$scored[] = array( $score, $index, $exercise );
		}
		usort(
			$scored,
			static function ( array $a, array $b ): int {
				return $b[0] <=> $a[0] ?: $a[1] <=> $b[1];
			}
		);
		return array_column( $scored, 2 );
	}

	/**
	 * Whether a region has any exercises that can be used for automatic programs.
	 *
	 * @param string $area Exercise area slug.
	 * @return bool
	 */
	public static function area_has_auto_exercises( string $area ): bool {
		return '' !== $area && (bool) Gear_Engine_Exercise_Service::search_exercises(
			array(
				'area'     => $area,
				'max_risk' => 'moderate',
				'limit'    => 1,
			)
		);
	}

	/**
	 * Allowed answers of the phase questions, in order from most to least limited.
	 *
	 * @return array<string, array<int, string>>
	 */
	public static function get_phase_answers(): array {
		return array(
			'pain'  => array( 'severe', 'moderate', 'mild' ),
			'func'  => array( 'limited', 'partial', 'normal' ),
			'since' => array( 'acute', 'subacute', 'chronic' ),
		);
	}

	/**
	 * Rehab phase (1 calm, 2 build, 3 return to activity) from the phase answers.
	 *
	 * The most limited of pain and daily function decides; a problem younger than two weeks never goes past phase 2.
	 *
	 * @param array<string, string> $answers Keys pain, func, since.
	 * @return int 0 when an answer is missing or invalid.
	 */
	public static function compute_phase( array $answers ): int {
		$levels = array();
		foreach ( self::get_phase_answers() as $key => $allowed ) {
			$index = isset( $answers[ $key ] ) ? array_search( $answers[ $key ], $allowed, true ) : false;
			if ( false === $index ) {
				return 0;
			}
			$levels[ $key ] = (int) $index;
		}

		$phase = min( $levels['pain'], $levels['func'] ) + 1;
		return 0 === $levels['since'] ? min( $phase, 2 ) : $phase;
	}

	/**
	 * Short guidance text for a phase.
	 *
	 * @param int $phase Phase 0-3.
	 * @return string
	 */
	public static function get_phase_summary( int $phase ): string {
		if ( 1 === $phase ) {
			return __( 'Fase 1 – Roe ned: milde, smertelindrende øvelser. Hold deg innenfor det som er komfortabelt.', 'gear-engine' );
		}
		if ( 2 === $phase ) {
			return __( 'Fase 2 – Bygg opp: gradvis økende belastning og bevegelighet. Litt ubehag er greit, men smertene skal ikke øke.', 'gear-engine' );
		}
		if ( 3 === $phase ) {
			return __( 'Fase 3 – Tilbake til aktivitet: mer krevende øvelser for styrke og kontroll. Øk gradvis.', 'gear-engine' );
		}
		return __( 'Et utvalg rolige øvelser for området. Start forsiktig og slutt hvis det gjør vondt verre.', 'gear-engine' );
	}

	/**
	 * Assemble a program from the region's low/moderate risk exercises, ranked by the diagnosis.
	 *
	 * Never produced for high or critical severity diagnoses.
	 *
	 * @param string $region    Triage region slug.
	 * @param string $diagnosis Diagnosis id.
	 * @param int    $phase     Rehab phase 1-3 (0 = not specified): 1 uses low risk exercises only, 3 puts moderate risk first.
	 * @return array{protocol: array<string, mixed>, groups: array<int, array<string, mixed>>}|null
	 */
	public static function get_auto_program( string $region, string $diagnosis, int $phase = 0 ): ?array {
		$region    = sanitize_key( $region );
		$diagnosis = sanitize_key( $diagnosis );
		if ( '' === $region || '' === $diagnosis || ! class_exists( 'Gear_Engine_Triage' ) ) {
			return null;
		}

		$config = Gear_Engine_Triage::get_config( $region );
		if ( is_wp_error( $config ) || empty( $config['diagnoses'][ $diagnosis ] ) ) {
			return null;
		}

		$dx = $config['diagnoses'][ $diagnosis ];
		if ( in_array( $dx['severity'] ?? '', array( 'Kritisk', 'Høy' ), true ) ) {
			return null;
		}

		$exercises = Gear_Engine_Exercise_Service::search_exercises(
			array(
				'area'     => self::get_region_area( $region, $config ),
				'max_risk' => 1 === $phase ? 'low' : 'moderate',
				'limit'    => self::EXERCISE_LIMIT,
			)
		);
		$title     = (string) ( $dx['title'] ?? '' );
		$exercises = self::rank_exercises( $exercises, $title . ' ' . (string) ( $dx['description'] ?? '' ) );

		// Session structure: mobility, activation, strength, stability, recovery.
		// Untagged exercises hold the strength band; within a band phase 3 puts
		// moderate-risk work first, and the diagnosis ranking stays otherwise.
		$scored = array();
		foreach ( $exercises as $index => $exercise ) {
			$band    = Gear_Engine_Exercises_CPT::role_order( (string) ( $exercise['role'] ?? '' ) );
			$heavier = ( 3 === $phase && 'moderate' === ( $exercise['risk'] ?? '' ) ) ? 0 : 1;
			$scored[] = array( $band, $heavier, $index, $exercise );
		}
		usort(
			$scored,
			static function ( array $a, array $b ): int {
				return $a[0] <=> $b[0] ?: $a[1] <=> $b[1] ?: $a[2] <=> $b[2];
			}
		);
		$exercises = array_map(
			static function ( array $row ): array {
				return $row[3];
			},
			$scored
		);
		$exercises = array_slice( $exercises, 0, 1 === $phase ? self::AUTO_LIMIT - 3 : self::AUTO_LIMIT );
		if ( ! $exercises ) {
			return null;
		}

		return array(
			'protocol' => array(
				'slug'      => '',
				'name'      => $title,
				'summary'   => self::get_phase_summary( $phase ),
				'dosage'    => '',
				'red_flags' => __( 'Smertene øker, du får nummenhet, kraftsvikt eller nye symptomer.', 'gear-engine' ),
			),
			'groups'   => array(
				array(
					'name'        => '',
					'description' => '',
					'exercises'   => $exercises,
				),
			),
		);
	}

	/**
	 * Register the program page path setting (shown on the Symptomsjekker settings page).
	 *
	 * @return void
	 */
	public function register_settings(): void {
		register_setting(
			'gear_engine_triage',
			self::OPTION_PAGE_PATH,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( __CLASS__, 'sanitize_page_path' ),
				'default'           => self::DEFAULT_PAGE_PATH,
			)
		);
	}

	/**
	 * Register shortcode.
	 *
	 * @return void
	 */
	public function register_shortcode(): void {
		add_shortcode( self::SHORTCODE_TAG, array( $this, 'render' ) );
	}

	/**
	 * Register client assets.
	 *
	 * @return void
	 */
	public function register_assets(): void {
		$base      = GEAR_ENGINE_URL . 'modules/exercises/assets/';
		$base_path = GEAR_ENGINE_PATH . 'modules/exercises/assets/';
		$css_ver   = file_exists( $base_path . 'css/protocol-viewer.css' ) ? (string) filemtime( $base_path . 'css/protocol-viewer.css' ) : GEAR_ENGINE_VERSION;
		$js_ver    = file_exists( $base_path . 'js/protocol-viewer.js' ) ? (string) filemtime( $base_path . 'js/protocol-viewer.js' ) : GEAR_ENGINE_VERSION;
		wp_register_style( 'gear-engine-protocol-viewer', $base . 'css/protocol-viewer.css', array( 'gear-engine-tokens' ), $css_ver );
		wp_register_script( 'gear-engine-protocol-viewer', $base . 'js/protocol-viewer.js', array(), $js_ver, true );
	}

	/**
	 * Approved, in-date top-level protocol by slug, or null.
	 *
	 * @param string $slug Protocol slug.
	 * @return array<string, mixed>|null
	 */
	public static function get_approved_protocol( string $slug ): ?array {
		$slug = sanitize_title( $slug );
		if ( '' === $slug || ! Gear_Engine_Protocols::is_enabled() ) {
			return null;
		}
		$term = get_term_by( 'slug', $slug, Gear_Engine_Protocols::GEAR_ENGINE_TAXONOMY );
		if ( ! $term || is_wp_error( $term ) || 0 !== (int) $term->parent ) {
			return null;
		}
		if ( Gear_Engine_Protocols::GEAR_ENGINE_STATUS_APPROVED !== Gear_Engine_Protocols::get_status( (int) $term->term_id ) ) {
			return null;
		}
		return Gear_Engine_Protocols::get_protocol_data( $term );
	}

	/**
	 * Exercises of a protocol grouped by phase. Exercises assigned straight to the protocol follow the phases.
	 *
	 * @param array<string, mixed> $protocol Result of get_approved_protocol().
	 * @return array<int, array{name:string,description:string,exercises:array<int,array<string,mixed>>}>
	 */
	public static function get_phase_groups( array $protocol ): array {
		$phases = get_terms(
			array(
				'taxonomy'   => Gear_Engine_Protocols::GEAR_ENGINE_TAXONOMY,
				'hide_empty' => false,
				'parent'     => (int) $protocol['term_id'],
				'orderby'    => 'name',
			)
		);
		$phases = is_array( $phases ) ? $phases : array();

		$seen   = array();
		$groups = array();
		$take   = static function ( string $slug ) use ( &$seen ): array {
			$list = array();
			foreach ( Gear_Engine_Exercise_Service::search_exercises( array( 'protocol' => $slug, 'limit' => self::EXERCISE_LIMIT ) ) as $exercise ) {
				if ( ! isset( $seen[ $exercise['id'] ] ) ) {
					$seen[ $exercise['id'] ] = true;
					$list[]                  = $exercise;
				}
			}
			return $list;
		};

		foreach ( $phases as $phase ) {
			$exercises = $take( (string) $phase->slug );
			if ( $exercises ) {
				$groups[] = array(
					'name'        => (string) $phase->name,
					'description' => (string) $phase->description,
					'exercises'   => $exercises,
				);
			}
		}

		$loose = $take( (string) $protocol['slug'] );
		if ( $loose ) {
			$groups[] = array(
				'name'        => $groups ? __( 'Øvrige øvelser', 'gear-engine' ) : '',
				'description' => '',
				'exercises'   => $loose,
			);
		}

		return $groups;
	}

	/**
	 * Whitelisted embed URL for an exercise video, or an empty string.
	 *
	 * Only Exorlive, YouTube (no-cookie) and Vimeo player URLs are ever returned.
	 *
	 * @param array<string, mixed> $exercise Result of Gear_Engine_Exercise_Service::get_exercise_data().
	 * @return string
	 */
	public static function get_embed_url( array $exercise ): string {
		$exorlive_id = (string) ( $exercise['exorlive_id'] ?? '' );
		if ( preg_match( '/^\d+$/', $exorlive_id ) ) {
			$culture = (string) ( $exercise['video_culture'] ?? 'nb-NO' );
			$culture = preg_match( '/^[a-z]{2}-[A-Z]{2}$/', $culture ) ? $culture : 'nb-NO';
			return 'https://exorlive.com/video/?culture=' . rawurlencode( $culture ) . '&ex=' . rawurlencode( $exorlive_id ) . '&autoplay=true&repeat=true&hd=true';
		}

		$url = (string) ( $exercise['video_url'] ?? '' );
		if ( preg_match( '#^https://player\.vimeo\.com/video/([0-9]+)(?:\?h=([A-Za-z0-9]+))?$#', $url, $m ) ) {
			return 'https://player.vimeo.com/video/' . $m[1] . '?autoplay=1' . ( ! empty( $m[2] ) ? '&h=' . $m[2] : '' );
		}
		if ( preg_match( '#^https://(?:www\.)?(?:youtube\.com/watch\?v=|youtu\.be/)([A-Za-z0-9_-]{11})(?:[&?].*)?$#', $url, $m ) ) {
			return 'https://www.youtube-nocookie.com/embed/' . $m[1] . '?autoplay=1&rel=0';
		}
		return '';
	}

	/**
	 * Return a validated GIF/WebP image URL for an exercise, or an empty string.
	 *
	 * @param array<string, mixed> $exercise Result of Gear_Engine_Exercise_Service::get_exercise_data().
	 * @return string
	 */
	public static function get_image_media_url( array $exercise ): string {
		$url = (string) ( $exercise['video_url'] ?? '' );
		return '' !== $url && Gear_Engine_Exercises_CPT::is_image_media_url( $url ) ? $url : '';
	}

	/**
	 * Return a Norwegian label for a session role slug, or an empty string if unknown.
	 *
	 * @param string $role Session role slug.
	 * @return string
	 */
	public static function get_role_label( string $role ): string {
		$labels = array(
			'mobility'   => __( 'Oppvarming', 'gear-engine' ),
			'activation' => __( 'Aktivering', 'gear-engine' ),
			'strength'   => __( 'Styrke', 'gear-engine' ),
			'stability'  => __( 'Stabilitet', 'gear-engine' ),
			'recovery'   => __( 'Nedtrapping', 'gear-engine' ),
		);

		return $labels[ strtolower( trim( $role ) ) ] ?? '';
	}

	/**
	 * Parse an exercise description or summary into numbered step strings.
	 *
	 * @param array<string, mixed> $exercise Exercise data array.
	 * @return array<int, string>
	 */
	public static function parse_instruction_steps( array $exercise ): array {
		$raw_desc  = '' !== (string) ( $exercise['description'] ?? '' )
			? (string) $exercise['description']
			: (string) ( $exercise['summary'] ?? '' );
		$raw_lines = preg_split( '/(?:\r\n|\r|\n)+/', $raw_desc );
		$lines     = array_values( array_filter( array_map( 'trim', is_array( $raw_lines ) ? $raw_lines : array( $raw_desc ) ) ) );

		if ( 1 === count( $lines ) && strlen( $lines[0] ) > 45 ) {
			$sentences = preg_split( '/(?<=[.!?])\s+(?=[A-ZÆØÅ0-9])/u', $lines[0] );
			if ( is_array( $sentences ) ) {
				$filtered_sentences = array_values( array_filter( array_map( 'trim', $sentences ) ) );
				if ( count( $filtered_sentences ) > 1 ) {
					$lines = $filtered_sentences;
				}
			}
		}

		$steps = array();
		foreach ( $lines as $line ) {
			$clean = trim( (string) preg_replace( '/^[-*•\d\.]+\s*/u', '', $line ) );
			if ( '' !== $clean ) {
				$steps[] = $clean;
			}
		}

		return $steps;
	}

	/**
	 * Whether an equipment record points to an existing, relevant gear picker.
	 *
	 * @param array<string, mixed> $gear_item Equipment metadata entry.
	 * @return bool
	 */
	public static function has_relevant_picker( array $gear_item ): bool {
		$picker_url = trim( (string) ( $gear_item['picker_url'] ?? '' ) );
		if ( '' === $picker_url ) {
			return false;
		}

		$picker_type = sanitize_key( (string) ( $gear_item['picker_type'] ?? '' ) );
		if ( '' === $picker_type ) {
			$parts = wp_parse_url( $picker_url );
			$query = array();
			if ( is_array( $parts ) && ! empty( $parts['query'] ) ) {
				parse_str( (string) $parts['query'], $query );
			}
			$picker_type = sanitize_key( (string) ( $query['type'] ?? '' ) );
		}

		if ( '' === $picker_type ) {
			return false;
		}

		if ( class_exists( 'Gear_Engine_Gear_Picker' ) ) {
			return Gear_Engine_Gear_Picker::has_products( $picker_type );
		}

		return defined( 'GEAR_ENGINE_PATH' ) && is_readable( GEAR_ENGINE_PATH . 'modules/gear-picker/configs/' . $picker_type . '.json' );
	}

	/**
	 * Collect and deduplicate non-bodyweight equipment across all phases and exercises.
	 *
	 * @param array<int, array<string, mixed>> $groups Phase groups from the protocol viewer.
	 * @return array<int, array<string, mixed>>
	 */
	public static function collect_program_equipment( array $groups ): array {
		$collected = array();

		foreach ( $groups as $group ) {
			if ( empty( $group['exercises'] ) || ! is_array( $group['exercises'] ) ) {
				continue;
			}
			foreach ( $group['exercises'] as $exercise ) {
				if ( empty( $exercise['equipment_details'] ) || ! is_array( $exercise['equipment_details'] ) ) {
					continue;
				}
				foreach ( $exercise['equipment_details'] as $gear_item ) {
					if ( ! is_array( $gear_item ) || ! empty( $gear_item['is_bodyweight'] ) || ! self::has_relevant_picker( $gear_item ) ) {
						continue;
					}
					$title = trim( (string) ( $gear_item['title'] ?? '' ) );
					if ( '' === $title ) {
						continue;
					}
					$key = ! empty( $gear_item['key'] )
						? (string) $gear_item['key']
						: mb_strtolower( $title, 'UTF-8' );
					if ( ! isset( $collected[ $key ] ) ) {
						$collected[ $key ] = $gear_item;
					}
				}
			}
		}

		return array_values( $collected );
	}

	/**
	 * Canonical anatomical body areas in top-to-toe order.
	 *
	 * @return array<string, string>
	 */
	public static function get_area_labels(): array {
		return array(
			'nakke'     => __( 'Nakke', 'gear-engine' ),
			'skulder'   => __( 'Skulder', 'gear-engine' ),
			'rygg'      => __( 'Rygg', 'gear-engine' ),
			'hofte'     => __( 'Hofte', 'gear-engine' ),
			'kne'       => __( 'Kne', 'gear-engine' ),
			'fot-ankel' => __( 'Fot og ankel', 'gear-engine' ),
		);
	}

	/**
	 * Return a clean inline SVG icon for a body area.
	 *
	 * @param string $area_slug Canonical body area slug.
	 * @return string SVG markup.
	 */
	public static function get_area_icon( string $area_slug ): string {
		$icons = array(
			'nakke'     => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="5" r="2.5"/><path d="M9 11a4 4 0 0 1 6 0l1.5 6.5h-9L9 11z"/><path d="M12 7.5v2"/></svg>',
			'skulder'   => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="5" r="2"/><path d="M5 9l7 2 7-2"/><path d="M12 11v8"/><path d="M9 21l3-4 3 4"/></svg>',
			'rygg'      => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v18"/><path d="M9 6h6"/><path d="M8.5 10h7"/><path d="M8.5 14h7"/><path d="M9 18h6"/></svg>',
			'hofte'     => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="4.5" r="2"/><path d="M8 10h8l1.5 5-2.5 5.5"/><path d="M8 10l-1.5 5 2.5 5.5"/></svg>',
			'kne'       => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="13" cy="4.5" r="2"/><path d="M10 9l3.5 1.5 2.5 3.5"/><path d="M11 10.5L8.5 15l1.5 5.5"/><path d="M13.5 13l3 2.5-1.5 5"/></svg>',
			'fot-ankel' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 13c-1.5 0-2.5-1.5-2.5-4S6.5 4 8 4s2.5 2 2.5 5-1 4-2.5 4z"/><path d="M7.5 16.5c0 1.2.8 2 1.8 2s1.7-.8 1.7-2"/><path d="M16 15c-1.5 0-2.5-1.5-2.5-4s1-5 2.5-5 2.5 2 2.5 5-1 4-2.5 4z"/><path d="M14.5 18.5c0 1.2.8 2 1.8 2s1.7-.8 1.7-2"/></svg>',
		);

		return $icons[ $area_slug ] ?? '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg>';
	}

	/**
	 * Resolve canonical area slug and label for a protocol from its exercises or metadata.
	 *
	 * @param array<string, mixed>             $protocol  Protocol data array.
	 * @param array<int, array<string, mixed>> $exercises Exercises assigned to the protocol.
	 * @return array{slug: string, label: string}
	 */
	public static function resolve_protocol_area( array $protocol, array $exercises = array() ): array {
		$labels = self::get_area_labels();
		$alias  = array(
			'nakke'        => 'nakke',
			'skulder'      => 'skulder',
			'rygg'         => 'rygg',
			'korsrygg'     => 'rygg',
			'hofte'        => 'hofte',
			'kne'          => 'kne',
			'fot'          => 'fot-ankel',
			'ankel'        => 'fot-ankel',
			'fot-ankel'    => 'fot-ankel',
			'fot-og-ankel' => 'fot-ankel',
		);

		foreach ( $exercises as $ex ) {
			$raw_areas = $ex['area'] ?? array();
			if ( is_string( $raw_areas ) && '' !== $raw_areas ) {
				$raw_areas = array( $raw_areas );
			}
			if ( is_array( $raw_areas ) ) {
				foreach ( $raw_areas as $raw_area ) {
					$key = sanitize_title( (string) $raw_area );
					if ( isset( $alias[ $key ] ) ) {
						$canon = $alias[ $key ];
						return array(
							'slug'  => $canon,
							'label' => $labels[ $canon ],
						);
					}
				}
			}
		}

		$haystack = mb_strtolower(
			(string) ( $protocol['slug'] ?? '' ) . ' ' .
			(string) ( $protocol['name'] ?? '' ) . ' ' .
			(string) ( $protocol['summary'] ?? '' ),
			'UTF-8'
		);

		$keyword_map = array(
			'nakke'     => array( 'nakke', 'cervikal' ),
			'skulder'   => array( 'skulder', 'saps', 'subakromial', 'rotator' ),
			'rygg'      => array( 'rygg', 'lumbago', 'korsrygg', 'isjias' ),
			'hofte'     => array( 'hofte', 'trokanter', 'gtps', 'bekken' ),
			'kne'       => array( 'kne', 'loperkne', 'løperkne', 'patello', 'pfps', 'menisk' ),
			'fot-ankel' => array( 'fot', 'ankel', 'plantar', 'akilles', 'hæl', 'hael' ),
		);

		foreach ( $keyword_map as $canon => $keywords ) {
			foreach ( $keywords as $kw ) {
				if ( false !== mb_strpos( $haystack, $kw ) ) {
					return array(
						'slug'  => $canon,
						'label' => $labels[ $canon ],
					);
				}
			}
		}

		return array(
			'slug'  => 'annet',
			'label' => __( 'Opptreningsprogram', 'gear-engine' ),
		);
	}

	/**
	 * Approved protocols that have at least one exercise (used by the index view).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_listed_protocols(): array {
		if ( ! Gear_Engine_Protocols::is_enabled() ) {
			return array();
		}
		$terms = get_terms(
			array(
				'taxonomy'   => Gear_Engine_Protocols::GEAR_ENGINE_TAXONOMY,
				'hide_empty' => false,
				'parent'     => 0,
				'orderby'    => 'name',
				'meta_key'   => Gear_Engine_Protocols::GEAR_ENGINE_META_STATUS,
				'meta_value' => Gear_Engine_Protocols::GEAR_ENGINE_STATUS_APPROVED,
			)
		);
		$list = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			if ( Gear_Engine_Protocols::GEAR_ENGINE_STATUS_APPROVED !== Gear_Engine_Protocols::get_status( (int) $term->term_id ) ) {
				continue;
			}
			$exercises = Gear_Engine_Exercise_Service::search_exercises(
				array(
					'protocol' => (string) $term->slug,
					'limit'    => self::EXERCISE_LIMIT,
				)
			);
			if ( ! $exercises ) {
				continue;
			}
			$data                   = Gear_Engine_Protocols::get_protocol_data( $term );
			$area                   = self::resolve_protocol_area( $data, $exercises );
			$data['area_slug']      = $area['slug'];
			$data['area_label']     = $area['label'];
			$data['exercise_count'] = count( $exercises );
			$phase_terms            = get_terms(
				array(
					'taxonomy'   => Gear_Engine_Protocols::GEAR_ENGINE_TAXONOMY,
					'hide_empty' => true,
					'parent'     => (int) $term->term_id,
				)
			);
			$data['phase_count']    = is_array( $phase_terms ) ? count( $phase_terms ) : 0;
			$list[]                 = $data;
		}

		// Sort anatomically (top-to-toe) first, then alphabetically by title.
		$area_order = array_flip( array_keys( self::get_area_labels() ) );
		usort(
			$list,
			static function ( array $a, array $b ) use ( $area_order ): int {
				$order_a = $area_order[ $a['area_slug'] ?? '' ] ?? 99;
				$order_b = $area_order[ $b['area_slug'] ?? '' ] ?? 99;
				if ( $order_a !== $order_b ) {
					return $order_a <=> $order_b;
				}
				return strcasecmp( (string) ( $a['name'] ?? '' ), (string) ( $b['name'] ?? '' ) );
			}
		);

		return $list;
	}

	/**
	 * Render [gear_engine_protocol]. With ?program=slug (or slug="...") shows one program, otherwise an index.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public function render( $atts = array() ): string {
		$atts = shortcode_atts( array( 'slug' => '' ), is_array( $atts ) ? $atts : array(), self::SHORTCODE_TAG );
		$slug = sanitize_title( (string) $atts['slug'] );
		if ( '' === $slug && isset( $_GET[ self::QUERY_VAR ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display of public content.
			$slug = sanitize_title( wp_unslash( $_GET[ self::QUERY_VAR ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}

		wp_enqueue_style( 'gear-engine-protocol-viewer' );
		wp_enqueue_script( 'gear-engine-protocol-viewer' );

		$region = '';
		$dx     = '';
		if ( '' === $slug && isset( $_GET['region'], $_GET['dx'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display of public content.
			$region = sanitize_key( wp_unslash( $_GET['region'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$dx     = sanitize_key( wp_unslash( $_GET['dx'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}

		ob_start();
		if ( '' !== $region && '' !== $dx ) {
			$answers = array();
			foreach ( array_keys( self::get_phase_answers() ) as $key ) {
				$answers[ $key ] = isset( $_GET[ $key ] ) ? sanitize_key( wp_unslash( $_GET[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			}
			$phase       = self::compute_phase( $answers );
			$warning_yes = isset( $_GET['warn'] ) && 'yes' === sanitize_key( wp_unslash( $_GET['warn'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$auto        = self::get_auto_program( $region, $dx, $phase );
			$change_url  = '';
			if ( $auto && $warning_yes ) {
				echo '<div class="gear-engine-program"><div class="gear-engine-program__warning" role="alert"><strong>' . esc_html__( 'Ikke start øvelser nå.', 'gear-engine' ) . '</strong><p>' . esc_html__( 'Nummenhet, kraftsvikt eller raskt økende smerter bør vurderes av lege eller fysioterapeut før du trener.', 'gear-engine' ) . '</p></div></div>';
			} elseif ( $auto && 0 === $phase ) {
				$question_title = $auto['protocol']['name'];
				include GEAR_ENGINE_PATH . 'modules/exercises/templates/protocol-phase-questions.php';
			} elseif ( $auto ) {
				$protocol   = $auto['protocol'];
				$groups     = $auto['groups'];
				$change_url = self::get_auto_program_url( $region, $dx );
				include GEAR_ENGINE_PATH . 'modules/exercises/templates/protocol-view.php';
			} elseif ( 1 === $phase && self::get_auto_program( $region, $dx, 2 ) ) {
				echo '<div class="gear-engine-program"><p class="gear-engine-program__empty">' . esc_html__( 'Det finnes ingen skånsomme øvelser for dette området ennå. Hvil og unngå det som provoserer smertene, og ta kontakt med fysioterapeut hvis plagene vedvarer.', 'gear-engine' ) . '</p><p><a href="' . esc_url( self::get_auto_program_url( $region, $dx ) ) . '">' . esc_html__( 'Endre svar', 'gear-engine' ) . '</a></p></div>';
			} else {
				echo '<div class="gear-engine-program"><p class="gear-engine-program__empty">' . esc_html__( 'Dette treningsprogrammet er ikke tilgjengelig.', 'gear-engine' ) . '</p></div>';
			}
		} elseif ( '' === $slug ) {
			$protocols = self::get_listed_protocols();
			include GEAR_ENGINE_PATH . 'modules/exercises/templates/protocol-index.php';
		} else {
			$protocol = self::get_approved_protocol( $slug );
			$groups   = $protocol ? self::get_phase_groups( $protocol ) : array();
			if ( $protocol && $groups ) {
				include GEAR_ENGINE_PATH . 'modules/exercises/templates/protocol-view.php';
			} else {
				echo '<div class="gear-engine-program"><p class="gear-engine-program__empty">' . esc_html__( 'Dette treningsprogrammet er ikke tilgjengelig.', 'gear-engine' ) . '</p></div>';
			}
		}
		return (string) ob_get_clean();
	}
}
