<?php
/**
 * Admin diagnostics for the gear pickers: how many products each picker can use, why others
 * are skipped, and plain-language advice on what to do next.
 *
 * @package GearEngine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Class Gear_Engine_Picker_Diagnostics
 */
class Gear_Engine_Picker_Diagnostics {

	public const PAGE_SLUG = 'gear-engine-picker-diagnostics';

	/**
	 * Fewer qualifying products than this makes a picker unreliable.
	 */
	public const MIN_PRODUCTS = 5;

	/**
	 * Hook suffix of the page, set on registration.
	 *
	 * @var string
	 */
	private $hook = '';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_gear_engine_export_missing_specs', array( $this, 'handle_export_missing_specs' ) );
		add_action( 'admin_post_gear_engine_import_specs', array( $this, 'handle_import_specs' ) );
	}

	/**
	 * Register the page under Exercise Gear.
	 *
	 * @return void
	 */
	public function register_page(): void {
		$hook = add_submenu_page(
			'edit.php?post_type=' . Gear_Engine_CPT::POST_TYPE,
			__( 'Gear Pickers Health', 'gear-engine' ),
			__( 'Gear Pickers Health', 'gear-engine' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
		$this->hook = is_string( $hook ) ? $hook : '';
	}

	/**
	 * Load the page stylesheet on this page only.
	 *
	 * @param string $hook Admin page hook suffix.
	 * @return void
	 */
	public function enqueue_assets( $hook ): void {
		if ( '' === $this->hook || $this->hook !== $hook ) {
			return;
		}
		wp_enqueue_style( 'gear-engine-picker-diagnostics', GEAR_ENGINE_URL . 'modules/gear-picker/assets/css/diagnostics.css', array(), GEAR_ENGINE_VERSION );
	}

	/**
	 * Plain-language labels for rejection reasons.
	 *
	 * @param int $min_price Minimum price of the picker type.
	 * @return array<string, array{label:string,help:string}>
	 */
	public static function get_reason_labels( int $min_price = 0 ): array {
		return array(
			'other_type'      => array(
				'label' => __( 'Other kinds of gear', 'gear-engine' ),
				'help'  => __( 'Normal: these simply are not this product type. Look through the examples to make sure no real product of this type is hiding here.', 'gear-engine' ),
			),
			'excluded'        => array(
				'label' => __( 'Looks like an accessory or spare part', 'gear-engine' ),
				'help'  => __( 'Skipped on purpose (mats, belts, spare parts and similar). If a real product shows up in the examples, remove the matching word from "exclude" or "exclude_title" in the setup file.', 'gear-engine' ),
			),
			'below_min_price' => array(
				'label' => sprintf(
					/* translators: %s: minimum price */
					__( 'Priced below %s kr', 'gear-engine' ),
					number_format_i18n( $min_price )
				),
				'help'  => __( 'Usually accessories or wrongly priced items. If real products are cut, lower "min_price" in the setup file.', 'gear-engine' ),
			),
			'out_of_stock'    => array(
				'label' => __( 'Out of stock', 'gear-engine' ),
				'help'  => __( 'Normal. They come back automatically when the feed says they are in stock again.', 'gear-engine' ),
			),
			'no_price'        => array(
				'label' => __( 'Missing price', 'gear-engine' ),
				'help'  => __( 'The feed did not give a price. Open the product and check its price field, or check the feed mapping.', 'gear-engine' ),
			),
			'no_link'         => array(
				'label' => __( 'Missing affiliate link', 'gear-engine' ),
				'help'  => __( 'Without a link there is nothing to send visitors to. Check the feed mapping or add the link on the product.', 'gear-engine' ),
			),
		);
	}

	/**
	 * Count qualifying and rejected products for a picker type.
	 *
	 * @param array<string, mixed> $config Picker config.
	 * @param WP_Post[]            $posts  All gear posts.
	 * @return array<string, mixed>
	 */
	public static function analyze( array $config, array $posts ): array {
		$stats = array(
			'total'     => count( $posts ),
			'qualified' => 0,
			'reasons'   => array(),
			'samples'   => array(),
			'specs'     => array(),
		);

		foreach ( (array) $config['specs'] as $key => $def ) {
			$stats['specs'][ $key ] = array(
				'type'    => (string) ( $def['type'] ?? 'number' ),
				'found'   => 0,
				'guessed' => 0,
				'missing' => 0,
			);
		}

		foreach ( $posts as $post ) {
			$result = Gear_Engine_Gear_Picker::evaluate_post( $post, $config );
			if ( $result['item'] ) {
				++$stats['qualified'];
				self::tally_specs( $stats['specs'], $result['item'] );
				continue;
			}
			$reason                      = $result['reason'];
			$stats['reasons'][ $reason ] = ( $stats['reasons'][ $reason ] ?? 0 ) + 1;
			if ( count( $stats['samples'][ $reason ] ?? array() ) < 5 ) {
				$stats['samples'][ $reason ][] = get_the_title( $post );
			}
		}

		return $stats;
	}

	/**
	 * Add one product to the per-spec coverage counts.
	 *
	 * @param array<string, array<string, mixed>> $specs Coverage counters (by reference).
	 * @param array<string, mixed>                $item  Picker item.
	 * @return void
	 */
	public static function tally_specs( array &$specs, array $item ): void {
		foreach ( $specs as $key => $row ) {
			$value = $item['specs'][ $key ] ?? null;
			if ( in_array( $key, (array) ( $item['est'] ?? array() ), true ) ) {
				++$specs[ $key ]['guessed'];
			} elseif ( null !== $value && false !== $value ) {
				++$specs[ $key ]['found'];
			} else {
				++$specs[ $key ]['missing'];
			}
		}
	}

	/**
	 * Category terms whose name contains one of the picker's include words.
	 *
	 * @param array<int, array{name:string,slug:string,count:int}> $terms   Category terms.
	 * @param string[]                                             $include Include words.
	 * @return array<int, array{name:string,slug:string,count:int}>
	 */
	public static function suggest_categories( array $terms, array $include ): array {
		$found = array();
		foreach ( $terms as $term ) {
			$name = function_exists( 'mb_strtolower' ) ? mb_strtolower( $term['name'], 'UTF-8' ) : strtolower( $term['name'] );
			foreach ( $include as $word ) {
				if ( '' !== $word && false !== strpos( $name, function_exists( 'mb_strtolower' ) ? mb_strtolower( $word, 'UTF-8' ) : strtolower( $word ) ) ) {
					$found[] = $term;
					break;
				}
			}
		}
		return $found;
	}

	/**
	 * Which picker types a piece of content embeds through the shortcode.
	 *
	 * @param string $content Post content.
	 * @return string[]
	 */
	public static function shortcode_types_in( string $content ): array {
		$types = array();
		if ( preg_match_all( '/\[' . preg_quote( Gear_Engine_Gear_Picker::SHORTCODE_TAG, '/' ) . '(\s[^\]]*)?\]/', $content, $matches ) ) {
			foreach ( $matches[1] as $attrs ) {
				$types[] = preg_match( '/\btype\s*=\s*["\']?([a-z0-9_\-]+)/i', (string) $attrs, $m ) ? strtolower( $m[1] ) : 'treadmill';
			}
		}
		return array_values( array_unique( $types ) );
	}

	/**
	 * Turn the numbers into advice a non-technical admin can act on.
	 *
	 * @param array<string, mixed> $stats      Result of analyze().
	 * @param array<int, array>    $categories Suggested categories (see suggest_categories()).
	 * @param int                  $used_on    Number of pages that embed this picker.
	 * @return array<int, array{level:string,text:string}> Levels: ok, tip, warn, bad.
	 */
	public static function advise( array $stats, array $categories = array(), int $used_on = 0 ): array {
		$advice = array();
		$q      = (int) $stats['qualified'];
		$total  = (int) $stats['total'];
		$r      = (array) $stats['reasons'];

		if ( 0 === $total ) {
			return array(
				array(
					'level' => 'bad',
					'text'  => __( 'There are no gear products on the site yet. Run the affiliate feed import first, then reload this page.', 'gear-engine' ),
				),
			);
		}

		if ( 0 === $q ) {
			$advice[] = array(
				'level' => 'bad',
				'text'  => __( 'This picker has no products to recommend, so visitors would see "no results". Follow the steps below.', 'gear-engine' ),
			);
			if ( $categories ) {
				$advice[] = array(
					'level' => 'bad',
					'text'  => sprintf(
						/* translators: %s: shortcode attribute */
						__( 'Your products have a matching category. Try the shortcode with %s so the picker uses that category instead of guessing from product names.', 'gear-engine' ),
						'category="' . $categories[0]['slug'] . '"'
					),
				);
			}
			if ( ! empty( $r['other_type'] ) && $r['other_type'] === $total ) {
				$advice[] = array(
					'level' => 'bad',
					'text'  => __( 'No product name or category contains the words this picker looks for. Check that this kind of product has been imported, or add the words your feed uses to "include" in the setup file.', 'gear-engine' ),
				);
			}
		} elseif ( $q < self::MIN_PRODUCTS ) {
			$advice[] = array(
				'level' => 'warn',
				'text'  => sprintf(
					/* translators: 1: product count, 2: recommended minimum */
					_n( 'Only %1$d product qualifies. The quiz will often show few or no results. Aim for at least %2$d by importing more feeds or loosening the filters.', 'Only %1$d products qualify. The quiz will often show few or no results. Aim for at least %2$d by importing more feeds or loosening the filters.', $q, 'gear-engine' ),
					$q,
					self::MIN_PRODUCTS
				),
			);
			if ( $categories ) {
				$advice[] = array(
					'level' => 'tip',
					'text'  => sprintf(
						/* translators: %s: shortcode attribute */
						__( 'You have a matching category. Using %s can catch products whose names do not mention the product type.', 'gear-engine' ),
						'category="' . $categories[0]['slug'] . '"'
					),
				);
			}
		} else {
			$advice[] = array(
				'level' => 'ok',
				'text'  => __( 'Enough products for good recommendations.', 'gear-engine' ),
			);
		}

		if ( $q > 0 ) {
			foreach ( (array) $stats['specs'] as $key => $row ) {
				if ( 'number' !== $row['type'] ) {
					continue;
				}
				if ( $row['found'] / $q < 0.5 ) {
					$advice[] = array(
						'level' => 'warn',
						'text'  => sprintf(
							/* translators: 1: spec name, 2: products where it was found, 3: product count */
							__( 'Most products do not state "%1$s" in their description (found for %2$d of %3$d). The picker then guesses or skips it, which makes matching less accurate. Fuller descriptions in the feed, or extra patterns for "%1$s" in the setup file, will help.', 'gear-engine' ),
							$key,
							$row['found'],
							$q
						),
					);
				}
			}
		}

		if ( ! empty( $r['excluded'] ) && $q > 0 ) {
			$advice[] = array(
				'level' => 'tip',
				'text'  => sprintf(
					/* translators: %d: number of products */
					_n( '%d product was skipped as an accessory or spare part. Open the details and check it is not a real product.', '%d products were skipped as accessories or spare parts. Open the details and check none of them are real products.', (int) $r['excluded'], 'gear-engine' ),
					(int) $r['excluded']
				),
			);
		}
		if ( ! empty( $r['no_price'] ) || ! empty( $r['no_link'] ) ) {
			$advice[] = array(
				'level' => 'warn',
				'text'  => __( 'Some matching products are missing a price or an affiliate link and are left out. Check the feed mapping or fix them on the product.', 'gear-engine' ),
			);
		}
		if ( 0 === $used_on ) {
			$advice[] = array(
				'level' => 'tip',
				'text'  => __( 'This picker is not on any published page yet. Copy the shortcode above into a page to use it.', 'gear-engine' ),
			);
		}

		return $advice;
	}

	/**
	 * Overall status from advice levels.
	 *
	 * @param array<int, array{level:string,text:string}> $advice Advice list.
	 * @return string ready|attention|broken
	 */
	public static function status( array $advice ): string {
		$levels = array_column( $advice, 'level' );
		if ( in_array( 'bad', $levels, true ) ) {
			return 'broken';
		}
		return in_array( 'warn', $levels, true ) ? 'attention' : 'ready';
	}

	/**
	 * Published pages and posts embedding each picker type.
	 *
	 * @return array<string, array<int, array{title:string,url:string}>>
	 */
	public static function find_usage(): array {
		$usage = array();
		$posts = get_posts(
			array(
				'post_type'      => array( 'page', 'post' ),
				'post_status'    => 'publish',
				's'              => Gear_Engine_Gear_Picker::SHORTCODE_TAG,
				'posts_per_page' => 100,
				'no_found_rows'  => true,
			)
		);
		foreach ( $posts as $post ) {
			foreach ( self::shortcode_types_in( (string) $post->post_content ) as $type ) {
				$usage[ $type ][] = array(
					'title' => get_the_title( $post ),
					'url'   => (string) get_edit_post_link( $post->ID, 'raw' ),
				);
			}
		}
		return $usage;
	}

	/**
	 * Build the merged allowlist of spec keys across all picker configs.
	 *
	 * @return array<string, array{type: string, min: float|null, max: float|null}>
	 */
	public static function get_allowed_spec_definitions(): array {
		$allowed = array(
			'levels' => array(
				'type' => 'number',
				'min'  => 1.0,
				'max'  => 100.0,
			),
		);

		foreach ( Gear_Engine_Gear_Picker::get_types() as $type ) {
			$config = Gear_Engine_Gear_Picker::get_config( $type );
			if ( is_wp_error( $config ) || empty( $config['specs'] ) || ! is_array( $config['specs'] ) ) {
				continue;
			}
			foreach ( $config['specs'] as $raw_key => $def ) {
				$key = sanitize_key( (string) $raw_key );
				if ( '' === $key || ! is_array( $def ) ) {
					continue;
				}
				$spec_type = ( 'flag' === ( $def['type'] ?? 'number' ) ) ? 'flag' : 'number';
				$min       = ( 'number' === $spec_type && isset( $def['min'] ) && is_numeric( $def['min'] ) ) ? (float) $def['min'] : null;
				$max       = ( 'number' === $spec_type && isset( $def['max'] ) && is_numeric( $def['max'] ) ) ? (float) $def['max'] : null;

				if ( ! isset( $allowed[ $key ] ) ) {
					$allowed[ $key ] = array(
						'type' => $spec_type,
						'min'  => $min,
						'max'  => $max,
					);
				} elseif ( 'number' === $allowed[ $key ]['type'] && 'number' === $spec_type ) {
					if ( null === $min || ( null !== $allowed[ $key ]['min'] && $min < $allowed[ $key ]['min'] ) ) {
						$allowed[ $key ]['min'] = $min;
					}
					if ( null === $max || ( null !== $allowed[ $key ]['max'] && $max > $allowed[ $key ]['max'] ) ) {
						$allowed[ $key ]['max'] = $max;
					}
				}
			}
		}

		return $allowed;
	}

	/**
	 * Collect qualifying products that still lack verified specs (after EAN pooling).
	 *
	 * @param WP_Post[] $posts       All gear posts.
	 * @param string    $picker_type Optional picker type filter (empty = all types).
	 * @param int       $limit       Maximum rows to return (0 = unlimited).
	 * @return array<int, array<string, mixed>>
	 */
	public static function collect_missing_specs( array $posts, string $picker_type = '', int $limit = 50 ): array {
		$picker_type = sanitize_key( $picker_type );
		$target_types = '' !== $picker_type ? array( $picker_type ) : Gear_Engine_Gear_Picker::get_types();
		$by_post_id   = array();

		foreach ( $target_types as $type ) {
			$config = Gear_Engine_Gear_Picker::get_config( $type );
			if ( is_wp_error( $config ) || empty( $config['specs'] ) || ! is_array( $config['specs'] ) ) {
				continue;
			}

			$numeric_keys = array();
			$flag_keys    = array();
			foreach ( $config['specs'] as $raw_key => $def ) {
				$key       = sanitize_key( (string) $raw_key );
				$spec_type = is_array( $def ) ? (string) ( $def['type'] ?? 'number' ) : 'number';
				if ( 'flag' === $spec_type ) {
					$flag_keys[] = $key;
				} else {
					$numeric_keys[] = $key;
				}
			}

			$items = array();
			foreach ( $posts as $post ) {
				$res = Gear_Engine_Gear_Picker::evaluate_post( $post, $config );
				if ( ! empty( $res['item'] ) && is_array( $res['item'] ) ) {
					$items[] = $res['item'];
				}
			}
			$items = Gear_Engine_Gear_Picker::dedupe_by_ean( $items );

			foreach ( $items as $item ) {
				$item_specs = isset( $item['specs'] ) && is_array( $item['specs'] ) ? $item['specs'] : array();
				$item_est   = isset( $item['est'] ) && is_array( $item['est'] ) ? $item['est'] : array();
				$is_curated = ! empty( $item['enriched'] );
				$missing    = array();

				if ( ! empty( $numeric_keys ) ) {
					foreach ( $numeric_keys as $k ) {
						$is_est = in_array( $k, $item_est, true );
						$val    = $item_specs[ $k ] ?? null;
						if ( $is_est || ( ! $is_curated && ( null === $val || '' === $val ) ) ) {
							$missing[] = $k;
						}
					}
				} elseif ( ! empty( $flag_keys ) && ! $is_curated ) {
					$has_verified_true = false;
					foreach ( $flag_keys as $fk ) {
						if ( true === ( $item_specs[ $fk ] ?? null ) && ! in_array( $fk, $item_est, true ) ) {
							$has_verified_true = true;
							break;
						}
					}
					if ( ! $has_verified_true ) {
						$missing = $flag_keys;
					}
				}

				if ( empty( $missing ) ) {
					continue;
				}

				$pid = (int) ( $item['id'] ?? 0 );
				if ( $pid <= 0 ) {
					continue;
				}

				if ( ! isset( $by_post_id[ $pid ] ) ) {
					$by_post_id[ $pid ] = array(
						'post_id' => $pid,
						'ean'     => (string) ( $item['ean'] ?? '' ),
						'picker'  => (string) $type,
						'title'   => (string) ( $item['name'] ?? '' ),
						'shop'    => (string) ( $item['shop'] ?? '' ),
						'price'   => (float) ( $item['price'] ?? 0 ),
						'missing' => $missing,
						'specs'   => array_fill_keys( $missing, null ),
					);
				} else {
					foreach ( $missing as $mk ) {
						if ( ! in_array( $mk, $by_post_id[ $pid ]['missing'], true ) ) {
							$by_post_id[ $pid ]['missing'][]     = $mk;
							$by_post_id[ $pid ]['specs'][ $mk ] = null;
						}
					}
				}
			}
		}

		$rows = array_values( $by_post_id );
		usort(
			$rows,
			static function ( array $a, array $b ): int {
				if ( $a['price'] !== $b['price'] ) {
					return $b['price'] <=> $a['price'];
				}
				return $a['post_id'] <=> $b['post_id'];
			}
		);

		if ( $limit > 0 && count( $rows ) > $limit ) {
			$rows = array_slice( $rows, 0, $limit );
		}

		return $rows;
	}

	/**
	 * Validate and persist manually pasted spec JSON to _gear_engine_spec_* post meta.
	 *
	 * Accepts both the exported array-of-objects format and a post_id => specs map.
	 * Flushes picker and price-comparison caches when at least one post is updated.
	 *
	 * @param string         $raw_json             Raw JSON string pasted by admin.
	 * @param WP_Post[]|null $posts_for_ean_lookup Optional pre-loaded posts for EAN sibling matching.
	 * @return array{updated_posts: int, updated_fields: int, skipped_items: int, skipped_fields: int}|WP_Error
	 */
	public static function import_specs_from_json( string $raw_json, ?array $posts_for_ean_lookup = null ) {
		$raw_json = trim( $raw_json );
		if ( '' === $raw_json ) {
			return new WP_Error( 'empty_json', __( 'Paste JSON data before saving.', 'gear-engine' ) );
		}

		$decoded = json_decode( $raw_json, true );
		if ( ! is_array( $decoded ) ) {
			return new WP_Error( 'invalid_json', __( 'Invalid JSON format. Check brackets and quotes and try again.', 'gear-engine' ) );
		}

		$is_list = array_keys( $decoded ) === range( 0, count( $decoded ) - 1 );
		$entries = array();
		$has_ean = false;
		if ( $is_list ) {
			foreach ( $decoded as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$ean = trim( (string) ( $row['ean'] ?? '' ) );
				if ( '' !== $ean ) {
					$has_ean = true;
				}
				$entries[] = array(
					'post_id' => isset( $row['post_id'] ) ? (int) $row['post_id'] : ( isset( $row['id'] ) ? (int) $row['id'] : 0 ),
					'ean'     => $ean,
					'specs'   => isset( $row['specs'] ) && is_array( $row['specs'] ) ? $row['specs'] : array(),
				);
			}
		} else {
			foreach ( $decoded as $map_key => $map_val ) {
				if ( ! is_array( $map_val ) ) {
					continue;
				}
				$entries[] = array(
					'post_id' => ctype_digit( (string) $map_key ) ? (int) $map_key : 0,
					'ean'     => '',
					'specs'   => $map_val,
				);
			}
		}

		$ean_to_post_ids = array();
		if ( $has_ean ) {
			$lookup_posts = $posts_for_ean_lookup;
			if ( null === $lookup_posts && class_exists( 'Gear_Engine_Product_Service' ) && method_exists( 'Gear_Engine_Product_Service', 'get_raw_posts' ) ) {
				$lookup_posts = Gear_Engine_Product_Service::get_raw_posts(
					array(
						'posts_per_page' => (int) apply_filters( 'gear_engine_price_comparison_max_products', 2500 ),
					)
				);
			}
			if ( is_array( $lookup_posts ) ) {
				foreach ( $lookup_posts as $lp ) {
					if ( ! $lp instanceof WP_Post ) {
						continue;
					}
					$lp_ean = trim( (string) get_post_meta( $lp->ID, Gear_Engine_CPT::META_EAN, true ) );
					if ( '' !== $lp_ean ) {
						$ean_to_post_ids[ $lp_ean ][] = (int) $lp->ID;
					}
				}
			}
		}

		$allowed          = self::get_allowed_spec_definitions();
		$updated_post_ids = array();
		$updated_fields   = 0;
		$skipped_items    = 0;
		$skipped_fields   = 0;

		foreach ( $entries as $entry ) {
			$target_ids = array();
			$pid        = (int) $entry['post_id'];
			if ( $pid > 0 && Gear_Engine_CPT::POST_TYPE === get_post_type( $pid ) ) {
				$target_ids[ $pid ] = $pid;
			}
			if ( '' !== $entry['ean'] && ! empty( $ean_to_post_ids[ $entry['ean'] ] ) ) {
				foreach ( $ean_to_post_ids[ $entry['ean'] ] as $ean_pid ) {
					if ( Gear_Engine_CPT::POST_TYPE === get_post_type( $ean_pid ) ) {
						$target_ids[ $ean_pid ] = $ean_pid;
					}
				}
			}

			if ( empty( $target_ids ) || empty( $entry['specs'] ) ) {
				++$skipped_items;
				continue;
			}

			foreach ( $entry['specs'] as $raw_key => $raw_val ) {
				if ( null === $raw_val || '' === $raw_val ) {
					continue;
				}
				$key = sanitize_key( (string) $raw_key );
				if ( ! isset( $allowed[ $key ] ) ) {
					++$skipped_fields;
					continue;
				}
				$def = $allowed[ $key ];
				if ( 'number' === $def['type'] ) {
					if ( is_bool( $raw_val ) || ! is_scalar( $raw_val ) ) {
						++$skipped_fields;
						continue;
					}
					$norm = str_replace( ',', '.', trim( (string) $raw_val ) );
					if ( ! is_numeric( $norm ) ) {
						++$skipped_fields;
						continue;
					}
					$num = (float) $norm;
					if ( ( null !== $def['min'] && $num < $def['min'] ) || ( null !== $def['max'] && $num > $def['max'] ) ) {
						++$skipped_fields;
						continue;
					}
					$meta_val = $num;
				} else {
					if ( is_bool( $raw_val ) ) {
						$meta_val = $raw_val ? '1' : '0';
					} elseif ( is_scalar( $raw_val ) ) {
						$flag_str = strtolower( trim( (string) $raw_val ) );
						if ( in_array( $flag_str, array( '1', 'yes', 'ja', 'true' ), true ) ) {
							$meta_val = '1';
						} elseif ( in_array( $flag_str, array( '0', 'no', 'nei', 'false' ), true ) ) {
							$meta_val = '0';
						} else {
							++$skipped_fields;
							continue;
						}
					} else {
						++$skipped_fields;
						continue;
					}
				}

				foreach ( $target_ids as $target_pid ) {
					update_post_meta( $target_pid, Gear_Engine_CPT::META_SPEC_PREFIX . $key, $meta_val );
					$updated_post_ids[ $target_pid ] = true;
					++$updated_fields;
				}
			}
		}

		if ( ! empty( $updated_post_ids ) ) {
			Gear_Engine_Gear_Picker::flush_cache();
			if ( class_exists( 'Gear_Engine_Price_Comparison' ) && method_exists( 'Gear_Engine_Price_Comparison', 'flush_cache' ) ) {
				Gear_Engine_Price_Comparison::flush_cache();
			}
		}

		return array(
			'updated_posts'  => count( $updated_post_ids ),
			'updated_fields' => $updated_fields,
			'skipped_items'  => $skipped_items,
			'skipped_fields' => $skipped_fields,
		);
	}

	/**
	 * Stream missing-specs JSON download for admins.
	 *
	 * @return void
	 */
	public function handle_export_missing_specs(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'gear-engine' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'gear_engine_export_missing_specs', 'gear_engine_export_nonce' );

		$picker = isset( $_GET['picker'] ) ? sanitize_key( wp_unslash( (string) $_GET['picker'] ) ) : '';
		$posts  = Gear_Engine_Product_Service::get_raw_posts(
			array(
				'posts_per_page' => (int) apply_filters( 'gear_engine_price_comparison_max_products', 2500 ),
			)
		);
		$rows   = self::collect_missing_specs( $posts, $picker, 0 );
		$scope  = '' !== $picker ? $picker : 'all';

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="gear-engine-missing-specs-' . $scope . '.json"' );
		echo wp_json_encode( $rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
		exit;
	}

	/**
	 * Process pasted spec JSON import and redirect back with an admin notice.
	 *
	 * @return void
	 */
	public function handle_import_specs(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'gear-engine' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'gear_engine_import_specs', 'gear_engine_import_specs_nonce' );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated strictly as JSON schema inside import_specs_from_json().
		$raw_json   = isset( $_POST['gear_engine_specs_json'] ) ? (string) wp_unslash( $_POST['gear_engine_specs_json'] ) : '';
		$result     = self::import_specs_from_json( $raw_json );
		$notice_key = 'gear_engine_spec_import_notice_' . get_current_user_id();

		if ( is_wp_error( $result ) ) {
			set_transient(
				$notice_key,
				array(
					'type'    => 'error',
					'message' => $result->get_error_message(),
				),
				60
			);
		} else {
			$msg = sprintf(
				/* translators: 1: updated products, 2: updated fields */
				__( 'Saved %2$d spec values across %1$d products. Cache was cleared.', 'gear-engine' ),
				(int) $result['updated_posts'],
				(int) $result['updated_fields']
			);
			if ( (int) $result['skipped_items'] > 0 || (int) $result['skipped_fields'] > 0 ) {
				$msg .= ' ' . sprintf(
					/* translators: 1: skipped items, 2: skipped fields */
					__( '(Skipped %1$d items and %2$d invalid fields.)', 'gear-engine' ),
					(int) $result['skipped_items'],
					(int) $result['skipped_fields']
				);
			}
			set_transient(
				$notice_key,
				array(
					'type'    => 'success',
					'message' => $msg,
				),
				60
			);
		}

		wp_safe_redirect( admin_url( 'edit.php?post_type=' . Gear_Engine_CPT::POST_TYPE . '&page=' . self::PAGE_SLUG ) );
		exit;
	}

	/**
	 * Build the report for every picker type.
	 *
	 * @param WP_Post[]|null $posts Optional pre-fetched gear posts.
	 * @return array<int, array<string, mixed>>
	 */
	public static function build_report( ?array $posts = null ): array {
		if ( null === $posts ) {
			$posts = Gear_Engine_Product_Service::get_raw_posts(
				array(
					'posts_per_page' => (int) apply_filters( 'gear_engine_price_comparison_max_products', 2500 ),
				)
			);
		}
		$terms = get_terms( array( 'taxonomy' => Gear_Engine_CPT::TAXONOMY, 'hide_empty' => true ) );
		$terms = is_wp_error( $terms ) ? array() : array_map(
			static function ( $t ) {
				return array(
					'name'  => (string) $t->name,
					'slug'  => (string) $t->slug,
					'count' => (int) $t->count,
				);
			},
			$terms
		);
		$usage = self::find_usage();

		$report = array();
		foreach ( Gear_Engine_Gear_Picker::get_types() as $type ) {
			$config = Gear_Engine_Gear_Picker::get_config( $type );
			$row    = array(
				'type'      => $type,
				'shortcode' => '[' . Gear_Engine_Gear_Picker::SHORTCODE_TAG . ' type="' . $type . '"]',
				'usage'     => $usage[ $type ] ?? array(),
			);

			if ( is_wp_error( $config ) ) {
				$row['label']  = $type;
				$row['error']  = $config->get_error_message();
				$row['advice'] = array(
					array(
						'level' => 'bad',
						'text'  => __( 'The setup file for this picker has a problem and the picker is switched off. Fix the file (it must be valid JSON) or ask your developer.', 'gear-engine' ),
					),
				);
				$row['status'] = 'broken';
				$report[]      = $row;
				continue;
			}

			$stats  = self::analyze( $config, $posts );
			$cats   = self::suggest_categories( $terms, (array) ( $config['match']['include'] ?? array() ) );
			$advice = self::advise( $stats, $cats, count( $row['usage'] ) );

			$row['label']      = (string) ( $config['label'] ?? $type );
			$row['stats']      = $stats;
			$row['categories'] = $cats;
			$row['advice']     = $advice;
			$row['status']     = self::status( $advice );
			$row['reasons']    = self::get_reason_labels( (int) ( $config['match']['min_price'] ?? 0 ) );
			$report[]          = $row;
		}

		return $report;
	}

	/**
	 * Render the page.
	 *
	 * @return void
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'gear-engine' ), '', array( 'response' => 403 ) );
		}

		$posts           = Gear_Engine_Product_Service::get_raw_posts(
			array(
				'posts_per_page' => (int) apply_filters( 'gear_engine_price_comparison_max_products', 2500 ),
			)
		);
		$report          = self::build_report( $posts );
		$selected_picker = isset( $_GET['missing_picker'] ) ? sanitize_key( wp_unslash( (string) $_GET['missing_picker'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter.
		$missing_all     = self::collect_missing_specs( $posts, $selected_picker, 0 );
		$missing_total   = count( $missing_all );
		$missing_specs   = array_slice( $missing_all, 0, 50 );
		$notice_key      = 'gear_engine_spec_import_notice_' . get_current_user_id();
		$import_notice   = get_transient( $notice_key );
		if ( false !== $import_notice ) {
			delete_transient( $notice_key );
		}
		$picker_options = array();
		foreach ( $report as $row ) {
			if ( ! empty( $row['type'] ) ) {
				$picker_options[ (string) $row['type'] ] = (string) ( $row['label'] ?? $row['type'] );
			}
		}
		include GEAR_ENGINE_PATH . 'modules/gear-picker/templates/diagnostics.php';
	}
}
