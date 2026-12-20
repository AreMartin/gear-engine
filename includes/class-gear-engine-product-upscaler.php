<?php
/**
 * Product persistence for Gear Engine.
 *
 * Owns all writes into the `exercise_gear` CPT: EAN-keyed deduplication,
 * insert/update of posts and affiliate meta, and category term assignment.
 *
 * @package GearEngine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Class Gear_Engine_Product_Upscaler
 */
class Gear_Engine_Product_Upscaler {

	/**
	 * In-memory EAN => (normalized_source => post_id) lookup map preloaded for fast bulk syncs.
	 *
	 * @var array<string, array<string, int>>|null
	 */
	private $ean_map = null;

	/**
	 * Normalize a feed source name for composite EAN deduplication keys.
	 *
	 * @param string $source_name Raw feed source name.
	 * @return string Lowercased trimmed source key (empty string when unset).
	 */
	private function normalize_source_key( string $source_name ): string {
		$clean = sanitize_text_field( $source_name );
		if ( '' === $clean ) {
			return '';
		}
		return mb_strtolower( trim( $clean ), 'UTF-8' );
	}

	/**
	 * Preload all published `_product_ean` + `_gear_engine_feed_source` => `post_id` entries into memory.
	 *
	 * @return int Number of indexed (EAN, source) entries.
	 */
	public function preload_ean_index(): int {
		$this->ean_map = array();
		$indexed       = 0;
		global $wpdb;

		if ( isset( $wpdb ) && ! empty( $wpdb->posts ) && method_exists( $wpdb, 'get_results' ) && method_exists( $wpdb, 'prepare' ) ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT p.ID AS post_id, ean.meta_value AS ean, COALESCE(src.meta_value, '') AS feed_source
					 FROM {$wpdb->posts} p
					 INNER JOIN {$wpdb->postmeta} ean
					   ON ean.post_id = p.ID AND ean.meta_key = %s AND ean.meta_value <> ''
					 LEFT JOIN {$wpdb->postmeta} src
					   ON src.post_id = p.ID AND src.meta_key = %s
					 WHERE p.post_type = %s AND p.post_status = 'publish'
					 ORDER BY p.ID ASC",
					Gear_Engine_CPT::META_EAN,
					Gear_Engine_CPT::META_FEED_SOURCE,
					Gear_Engine_CPT::POST_TYPE
				)
			);
			if ( is_array( $rows ) ) {
				foreach ( $rows as $row ) {
					$ean_val = is_object( $row ) ? (string) ( $row->ean ?? '' ) : (string) ( $row['ean'] ?? '' );
					$pid_val = is_object( $row ) ? (int) ( $row->post_id ?? 0 ) : (int) ( $row['post_id'] ?? 0 );
					$src_raw = is_object( $row ) ? (string) ( $row->feed_source ?? '' ) : (string) ( $row['feed_source'] ?? '' );
					$src_key = $this->normalize_source_key( $src_raw );
					if ( '' !== $ean_val && $pid_val > 0 && ! isset( $this->ean_map[ $ean_val ][ $src_key ] ) ) {
						$this->ean_map[ $ean_val ][ $src_key ] = $pid_val;
						$indexed++;
					}
				}
				return $indexed;
			}
		}

		// Standalone unit-test harness fallback where `$wpdb` mocks only `get_var()`.
		if ( isset( $GLOBALS['wp_postmeta'] ) && is_array( $GLOBALS['wp_postmeta'] ) ) {
			foreach ( $GLOBALS['wp_postmeta'] as $pid => $meta ) {
				if ( ! is_array( $meta ) || empty( $meta[ Gear_Engine_CPT::META_EAN ] ) ) {
					continue;
				}
				if ( isset( $GLOBALS['wp_posts'][ $pid ] ) ) {
					$post_obj = $GLOBALS['wp_posts'][ $pid ];
					$pt       = is_object( $post_obj ) ? (string) ( $post_obj->post_type ?? '' ) : (string) ( $post_obj['post_type'] ?? '' );
					$ps       = is_object( $post_obj ) ? (string) ( $post_obj->post_status ?? 'publish' ) : (string) ( $post_obj['post_status'] ?? 'publish' );
					if ( Gear_Engine_CPT::POST_TYPE !== $pt || 'publish' !== $ps ) {
						continue;
					}
				}
				$ean_val = (string) $meta[ Gear_Engine_CPT::META_EAN ];
				$src_key = $this->normalize_source_key( (string) ( $meta[ Gear_Engine_CPT::META_FEED_SOURCE ] ?? '' ) );
				if ( '' !== $ean_val && ! isset( $this->ean_map[ $ean_val ][ $src_key ] ) ) {
					$this->ean_map[ $ean_val ][ $src_key ] = (int) $pid;
					$indexed++;
				}
			}
		}

		return $indexed;
	}

	/**
	 * Clear the in-memory EAN index.
	 *
	 * @return void
	 */
	public function reset_ean_index(): void {
		$this->ean_map = null;
	}

	/**
	 * Find published post ID by EAN (and optional feed source) using in-memory index or DB lookup.
	 *
	 * When `$source_name` is supplied, matches the exact feed source first, or claims a
	 * legacy sourceless post with the same EAN. Posts owned by a different feed are ignored
	 * so multiple merchants can coexist for multi-store price comparison.
	 *
	 * @param string $ean         Deduplication key.
	 * @param string $source_name Optional feed source label.
	 * @return int Post ID or 0 when not found.
	 */
	protected function find_post_id_by_ean( string $ean, string $source_name = '' ): int {
		if ( '' === $ean ) {
			return 0;
		}

		$src_key = $this->normalize_source_key( $source_name );

		if ( null !== $this->ean_map ) {
			if ( empty( $this->ean_map[ $ean ] ) ) {
				return 0;
			}
			$bucket = $this->ean_map[ $ean ];
			if ( '' !== $src_key ) {
				if ( isset( $bucket[ $src_key ] ) ) {
					return (int) $bucket[ $src_key ];
				}
				if ( isset( $bucket[''] ) ) {
					return (int) $bucket[''];
				}
				return 0;
			}
			return isset( $bucket[''] ) ? (int) $bucket[''] : (int) reset( $bucket );
		}

		global $wpdb;

		if ( isset( $wpdb ) && ! empty( $wpdb->posts ) && method_exists( $wpdb, 'get_var' ) && method_exists( $wpdb, 'prepare' ) ) {
			if ( '' !== $src_key ) {
				$found = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT p.ID
						 FROM {$wpdb->posts} p
						 INNER JOIN {$wpdb->postmeta} ean
						   ON ean.post_id = p.ID AND ean.meta_key = %s AND ean.meta_value = %s
						 LEFT JOIN {$wpdb->postmeta} src
						   ON src.post_id = p.ID AND src.meta_key = %s
						 WHERE p.post_type = %s AND p.post_status = 'publish'
						   AND (LOWER(TRIM(COALESCE(src.meta_value, ''))) = %s OR COALESCE(src.meta_value, '') = '')
						 ORDER BY (LOWER(TRIM(COALESCE(src.meta_value, ''))) = %s) DESC, p.ID ASC
						 LIMIT 1",
						Gear_Engine_CPT::META_EAN,
						$ean,
						Gear_Engine_CPT::META_FEED_SOURCE,
						Gear_Engine_CPT::POST_TYPE,
						$src_key,
						$src_key
					)
				);
			} else {
				$found = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT p.ID
						 FROM {$wpdb->posts} p
						 INNER JOIN {$wpdb->postmeta} ean
						   ON ean.post_id = p.ID AND ean.meta_key = %s AND ean.meta_value = %s
						 WHERE p.post_type = %s AND p.post_status = 'publish'
						 ORDER BY p.ID ASC
						 LIMIT 1",
						Gear_Engine_CPT::META_EAN,
						$ean,
						Gear_Engine_CPT::POST_TYPE
					)
				);
			}

			return $found ? (int) $found : 0;
		}

		// Standalone unit-test harness fallback where `$wpdb` mocks only `get_var()` without `$wpdb->posts`.
		if ( isset( $GLOBALS['wp_postmeta'] ) && is_array( $GLOBALS['wp_postmeta'] ) ) {
			$legacy_match = 0;
			$first_match  = 0;
			foreach ( $GLOBALS['wp_postmeta'] as $pid => $meta ) {
				if ( ! is_array( $meta ) || (string) ( $meta[ Gear_Engine_CPT::META_EAN ] ?? '' ) !== $ean ) {
					continue;
				}
				if ( isset( $GLOBALS['wp_posts'][ $pid ] ) ) {
					$post_obj = $GLOBALS['wp_posts'][ $pid ];
					$pt       = is_object( $post_obj ) ? (string) ( $post_obj->post_type ?? '' ) : (string) ( $post_obj['post_type'] ?? '' );
					$ps       = is_object( $post_obj ) ? (string) ( $post_obj->post_status ?? 'publish' ) : (string) ( $post_obj['post_status'] ?? 'publish' );
					if ( Gear_Engine_CPT::POST_TYPE !== $pt || 'publish' !== $ps ) {
						continue;
					}
				}
				$row_src_key = $this->normalize_source_key( (string) ( $meta[ Gear_Engine_CPT::META_FEED_SOURCE ] ?? '' ) );
				if ( 0 === $first_match ) {
					$first_match = (int) $pid;
				}
				if ( '' !== $src_key ) {
					if ( $row_src_key === $src_key ) {
						return (int) $pid;
					}
					if ( '' === $row_src_key && 0 === $legacy_match ) {
						$legacy_match = (int) $pid;
					}
				} elseif ( '' === $row_src_key ) {
					return (int) $pid;
				}
			}
			if ( '' !== $src_key ) {
				return $legacy_match;
			}
			return $first_match;
		}

		$found = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s LIMIT 1",
				Gear_Engine_CPT::META_EAN,
				$ean
			)
		);

		return $found ? (int) $found : 0;
	}

	/**
	 * Check whether a product with this EAN (and optional feed source) already exists in the catalog.
	 *
	 * @param string $ean         Deduplication key.
	 * @param string $source_name Optional feed source label.
	 * @return bool
	 */
	public function product_exists( string $ean, string $source_name = '' ): bool {
		return $this->find_post_id_by_ean( $ean, $source_name ) > 0;
	}

	/**
	 * Insert new post or update existing post based on (EAN, feed source) deduplication key.
	 *
	 * Existing products are only written when a field actually changed; the
	 * sync timestamp is always refreshed so staleness stays measurable.
	 *
	 * @param array<string, mixed> $item               Product data.
	 * @param bool                 $prevent_new_insert Whether to prevent inserting if catalog is capped.
	 * @return string 'inserted', 'updated', 'unchanged', 'catalog_capped', or 'failed'
	 */
	public function upsert( array $item, bool $prevent_new_insert = false ): string {
		$ean              = (string) $item['ean'];
		$mpn              = sanitize_text_field( (string) ( $item['mpn'] ?? '' ) );
		$source_name      = sanitize_text_field( (string) ( $item['source'] ?? '' ) );
		$src_key          = $this->normalize_source_key( $source_name );
		$existing_post_id = $this->find_post_id_by_ean( $ean, $source_name );

		$now = current_time( 'mysql' );

		if ( $existing_post_id > 0 ) {
			$post_id = (int) $existing_post_id;
			$post    = get_post( $post_id );
			$changed = false;

			// Compare post fields, write only what changed.
			$post_updates = array();
			$new_title    = wp_strip_all_tags( $item['title'] );
			if ( $post && (string) $post->post_title !== $new_title ) {
				$post_updates['post_title'] = $new_title;
			}
			if ( $post && ! empty( $item['description'] ) ) {
				$new_content = wp_kses_post( $item['description'] );
				if ( (string) $post->post_content !== $new_content ) {
					$post_updates['post_content'] = $new_content;
					$post_updates['post_excerpt'] = wp_strip_all_tags( wp_trim_words( $item['description'], 35 ) );
				}
			}
			if ( ! empty( $post_updates ) ) {
				$post_updates['ID'] = $post_id;
				wp_update_post( $post_updates );
				$changed = true;
			}

			// Compare affiliate meta, write only what changed.
			$meta_candidates = array(
				Gear_Engine_CPT::META_PRICE         => (float) $item['price'],
				Gear_Engine_CPT::META_REGULAR_PRICE => (float) $item['regular_price'],
				Gear_Engine_CPT::META_IN_STOCK      => $item['in_stock'] ? 1 : 0,
				Gear_Engine_CPT::META_AFFILIATE_URL => esc_url_raw( $item['affiliate_url'] ),
				Gear_Engine_CPT::META_MERCHANT      => sanitize_text_field( $item['merchant'] ),
				Gear_Engine_CPT::META_CURRENCY      => sanitize_text_field( $item['currency'] ),
			);
			if ( ! empty( $item['image_url'] ) ) {
				$meta_candidates[ Gear_Engine_CPT::META_IMAGE_URL ] = esc_url_raw( $item['image_url'] );
			}
			if ( '' !== $source_name ) {
				$meta_candidates[ Gear_Engine_CPT::META_FEED_SOURCE ] = $source_name;
			}
			if ( '' !== $mpn ) {
				$meta_candidates[ Gear_Engine_CPT::META_MPN ] = $mpn;
			}

			foreach ( $meta_candidates as $meta_key => $new_value ) {
				$stored = get_post_meta( $post_id, $meta_key, true );
				if ( is_float( $new_value ) ) {
					$is_same = (float) $stored === $new_value;
				} elseif ( is_int( $new_value ) ) {
					$is_same = (int) $stored === $new_value;
				} else {
					$is_same = (string) $stored === (string) $new_value;
				}
				if ( ! $is_same ) {
					update_post_meta( $post_id, $meta_key, $new_value );
					// Feed source stamping and first-time MPN backfill shouldn't count as a product price/content change.
					$is_silent_backfill = ( Gear_Engine_CPT::META_FEED_SOURCE === $meta_key )
						|| ( Gear_Engine_CPT::META_MPN === $meta_key && '' === (string) $stored );
					if ( ! $is_silent_backfill ) {
						$changed = true;
					}
				}
			}

			// Refresh _last_synced on any product change, or at most once per 24h for unchanged products.
			$write_last_synced = $changed;
			if ( ! $write_last_synced ) {
				$prev_synced = (string) get_post_meta( $post_id, Gear_Engine_CPT::META_LAST_SYNCED, true );
				$prev_ts     = '' !== $prev_synced ? strtotime( $prev_synced ) : false;
				$now_ts      = strtotime( $now );
				$stale_after = defined( 'DAY_IN_SECONDS' ) ? DAY_IN_SECONDS : 86400;
				if ( false === $prev_ts || false === $now_ts || ( $now_ts - $prev_ts ) >= $stale_after ) {
					$write_last_synced = true;
				}
			}
			if ( $write_last_synced ) {
				update_post_meta( $post_id, Gear_Engine_CPT::META_LAST_SYNCED, $now );
			}

			// If a legacy sourceless entry was claimed by this feed, re-key the in-memory index.
			if ( null !== $this->ean_map && '' !== $ean && '' !== $src_key && isset( $this->ean_map[ $ean ][''] ) && (int) $this->ean_map[ $ean ][''] === $post_id ) {
				unset( $this->ean_map[ $ean ][''] );
				$this->ean_map[ $ean ][ $src_key ] = $post_id;
			}

			// Re-sync taxonomy when data changed or the product has no terms yet.
			$existing_terms = wp_get_post_terms( $post_id, Gear_Engine_CPT::TAXONOMY, array( 'fields' => 'ids' ) );
			if ( $changed || empty( $existing_terms ) ) {
				$this->assign_category( $post_id, (string) ( $item['category'] ?? '' ), (string) ( $item['title'] ?? '' ) );
			}

			$result = $changed ? 'updated' : 'unchanged';
			if ( 'updated' === $result && function_exists( 'do_action' ) ) {
				do_action( 'gear_engine_product_synced', $post_id, $result, $item );
			}

			return $result;
		}

		// If catalog cap is reached and this is a new product, block new insert.
		if ( $prevent_new_insert ) {
			return 'catalog_capped';
		}

		// Insert new post.
		$post_args = array(
			'post_type'    => Gear_Engine_CPT::POST_TYPE,
			'post_status'  => 'publish',
			'post_title'   => wp_strip_all_tags( $item['title'] ),
			'post_content' => wp_kses_post( $item['description'] ),
			'post_excerpt' => wp_strip_all_tags( wp_trim_words( $item['description'], 35 ) ),
		);

		$new_post_id = wp_insert_post( $post_args );
		if ( is_wp_error( $new_post_id ) || 0 === $new_post_id ) {
			return 'failed';
		}

		$new_post_id = (int) $new_post_id;

		// Populate all affiliate meta fields.
		update_post_meta( $new_post_id, Gear_Engine_CPT::META_EAN, sanitize_text_field( $ean ) );
		update_post_meta( $new_post_id, Gear_Engine_CPT::META_PRICE, (float) $item['price'] );
		update_post_meta( $new_post_id, Gear_Engine_CPT::META_REGULAR_PRICE, (float) $item['regular_price'] );
		update_post_meta( $new_post_id, Gear_Engine_CPT::META_IN_STOCK, $item['in_stock'] ? 1 : 0 );
		update_post_meta( $new_post_id, Gear_Engine_CPT::META_AFFILIATE_URL, esc_url_raw( $item['affiliate_url'] ) );
		update_post_meta( $new_post_id, Gear_Engine_CPT::META_MERCHANT, sanitize_text_field( $item['merchant'] ) );
		update_post_meta( $new_post_id, Gear_Engine_CPT::META_IMAGE_URL, esc_url_raw( $item['image_url'] ) );
		update_post_meta( $new_post_id, Gear_Engine_CPT::META_CURRENCY, sanitize_text_field( $item['currency'] ) );
		update_post_meta( $new_post_id, Gear_Engine_CPT::META_LAST_SYNCED, $now );
		if ( '' !== $source_name ) {
			update_post_meta( $new_post_id, Gear_Engine_CPT::META_FEED_SOURCE, $source_name );
		}
		if ( '' !== $mpn ) {
			update_post_meta( $new_post_id, Gear_Engine_CPT::META_MPN, $mpn );
		}

		if ( null !== $this->ean_map && '' !== $ean ) {
			$this->ean_map[ $ean ][ $src_key ] = $new_post_id;
		}

		// Assign taxonomy term.
		$this->assign_category( $new_post_id, (string) ( $item['category'] ?? '' ), (string) ( $item['title'] ?? '' ) );

		if ( function_exists( 'do_action' ) ) {
			do_action( 'gear_engine_product_synced', $new_post_id, 'inserted', $item );
		}

		return 'inserted';
	}

	/**
	 * Mark products from a feed whose EAN was not seen during a full uncapped pass as out of stock.
	 *
	 * Never deletes posts so article embeds, manual spec overrides, and product-score links stay intact.
	 *
	 * @param string   $source_name Feed partner/source name stored in META_FEED_SOURCE.
	 * @param string[] $seen_eans   List of EANs seen during the full feed pass.
	 * @return int Number of products marked out of stock.
	 */
	public function mark_missing_out_of_stock( string $source_name, array $seen_eans ): int {
		$source_name = sanitize_text_field( $source_name );
		if ( '' === $source_name || empty( $seen_eans ) ) {
			return 0;
		}

		$seen_map = array_flip( array_map( 'strval', $seen_eans ) );
		$marked   = 0;

		global $wpdb;
		if ( isset( $wpdb ) && method_exists( $wpdb, 'get_results' ) && method_exists( $wpdb, 'prepare' ) ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT p.ID AS post_id, ean.meta_value AS ean, stock.meta_value AS in_stock
					 FROM {$wpdb->posts} p
					 INNER JOIN {$wpdb->postmeta} src
					   ON src.post_id = p.ID AND src.meta_key = %s AND src.meta_value = %s
					 LEFT JOIN {$wpdb->postmeta} ean
					   ON ean.post_id = p.ID AND ean.meta_key = %s
					 LEFT JOIN {$wpdb->postmeta} stock
					   ON stock.post_id = p.ID AND stock.meta_key = %s
					 WHERE p.post_type = %s AND p.post_status = 'publish'",
					Gear_Engine_CPT::META_FEED_SOURCE,
					$source_name,
					Gear_Engine_CPT::META_EAN,
					Gear_Engine_CPT::META_IN_STOCK,
					Gear_Engine_CPT::POST_TYPE
				)
			);

			if ( is_array( $rows ) ) {
				foreach ( $rows as $row ) {
					$pid      = is_object( $row ) ? (int) ( $row->post_id ?? 0 ) : (int) ( $row['post_id'] ?? 0 );
					$ean      = is_object( $row ) ? (string) ( $row->ean ?? '' ) : (string) ( $row['ean'] ?? '' );
					$in_stock = is_object( $row ) ? ( $row->in_stock ?? '' ) : ( $row['in_stock'] ?? '' );
					if ( $pid > 0 && '' !== $ean && ! isset( $seen_map[ $ean ] ) && (int) $in_stock > 0 ) {
						update_post_meta( $pid, Gear_Engine_CPT::META_IN_STOCK, 0 );
						$marked++;
					}
				}
				return $marked;
			}
		}

		// Standalone unit-test harness fallback.
		if ( isset( $GLOBALS['wp_posts'], $GLOBALS['wp_postmeta'] ) && is_array( $GLOBALS['wp_posts'] ) && is_array( $GLOBALS['wp_postmeta'] ) ) {
			foreach ( $GLOBALS['wp_posts'] as $pid => $post ) {
				$post_id = is_object( $post ) ? (int) ( $post->ID ?? $pid ) : (int) ( $post['ID'] ?? $pid );
				$pt      = is_object( $post ) ? ( $post->post_type ?? '' ) : ( $post['post_type'] ?? '' );
				$ps      = is_object( $post ) ? ( $post->post_status ?? 'publish' ) : ( $post['post_status'] ?? 'publish' );
				if ( $pt !== Gear_Engine_CPT::POST_TYPE || 'publish' !== $ps ) {
					continue;
				}
				$meta = $GLOBALS['wp_postmeta'][ $post_id ] ?? array();
				if ( (string) ( $meta[ Gear_Engine_CPT::META_FEED_SOURCE ] ?? '' ) !== $source_name ) {
					continue;
				}
				$ean      = (string) ( $meta[ Gear_Engine_CPT::META_EAN ] ?? '' );
				$in_stock = (int) ( $meta[ Gear_Engine_CPT::META_IN_STOCK ] ?? 0 );
				if ( '' !== $ean && ! isset( $seen_map[ $ean ] ) && $in_stock > 0 ) {
					update_post_meta( $post_id, Gear_Engine_CPT::META_IN_STOCK, 0 );
					$marked++;
				}
			}
		}

		return $marked;
	}

	/**
	 * Infer standardized category names from raw feed category + product title.
	 *
	 * Used both on upsert (`assign_category`) and during dry-run feed previews.
	 *
	 * @param string $category Raw category string from feed.
	 * @param string $title    Product title.
	 * @return string[] Standardized category names.
	 */
	public static function infer_categories( string $category, string $title = '' ): array {
		if ( empty( $category ) && empty( $title ) ) {
			return array();
		}

		$target_categories = array();
		$search_text       = mb_strtolower( $category . ' ' . $title, 'UTF-8' );

		if ( preg_match( '/tredem[øo]lle|treadmill/ui', $search_text ) ) {
			$target_categories[] = 'Tredemøller';
		}
		if ( preg_match( '/romaskin|rowing\s*machine|rowerg/ui', $search_text ) ) {
			$target_categories[] = 'Romaskiner';
		}
		if ( preg_match( '/spinningsykkel|ergometersykkel|treningssykkel|motionscykel|sittesykkel|trimsykkel|recumbent|liggesykkel/ui', $search_text ) ) {
			$target_categories[] = 'Treningssykler';
		}
		if ( preg_match( '/ellipsemaskin|ellipsetrener|crosstrainer/ui', $search_text ) ) {
			$target_categories[] = 'Ellipsemaskiner';
		}
		if ( preg_match( '/\b(?:manualer|manualsett|gummimanual\w*|vektmanual\w*|hex[-\s]?manual\w*|dumbbell\w*|dumbell\w*|hantel|hantler)\b|\bmanual\s*,?\s*\d+(?:[.,]\d+)?\s*kg\b/ui', $search_text ) ) {
			$target_categories[] = 'Manualer';
		}
		if ( preg_match( '/vektstang|vektstenger|barbell|olympiastang/ui', $search_text ) ) {
			$target_categories[] = 'Vektstenger';
		}
		if ( preg_match( '/kettlebell/ui', $search_text ) ) {
			$target_categories[] = 'Kettlebells';
		}
		if ( preg_match( '/power\s*rack|squat\s*rack|kneb[øo]ystativ|treningsstativ|vektstativ/ui', $search_text ) ) {
			$target_categories[] = 'Racks og stativer';
		}
		if ( preg_match( '/knest[øo]tte|genutrain|kneskinne|knebandasje|kneortose|patella/ui', $search_text ) ) {
			$target_categories[] = 'Knestøtter';
		}
		if ( preg_match( '/ankelst[øo]tte|malleotrain|ankelskinne|ankelbandasje|ankelortose/ui', $search_text ) ) {
			$target_categories[] = 'Ankelstøtter';
		}
		if ( preg_match( '/ryggbelte|l[øo]ftebelte|lumbal/ui', $search_text ) ) {
			$target_categories[] = 'Ryggbelter';
		}
		if ( preg_match( '/\b(?:treningsstrikk\w*|motstandsstrikk\w*|gummistrikk\w*|rehabstrikk\w*|strikk(?:er|ene|sett)?|powerband\w*|miniband\w*|resistance\s*bands?)\b/ui', $search_text ) ) {
			$target_categories[] = 'Treningsstrikker';
		}
		if ( preg_match( '/massasjepistol|theragun|hypervolt|massage\s*gun/ui', $search_text ) ) {
			$target_categories[] = 'Massasjepistoler';
		}
		if ( preg_match( '/foam\s*roller|foamroller|massasjerulle/ui', $search_text ) ) {
			$target_categories[] = 'Foam Rollers';
		}
		if ( preg_match( '/\btens\b|tens[- ]?apparat|elektrisk\s*(?:nerve)?stimulering/ui', $search_text ) ) {
			$target_categories[] = 'TENS-apparater';
		}
		if ( preg_match( '/balansebrett|balansepute|bosu|wobble/ui', $search_text ) ) {
			$target_categories[] = 'Balanseutstyr';
		}
		if ( preg_match( '/pedaltrener|sittepedal|mini[- ]?sykkel/ui', $search_text ) ) {
			$target_categories[] = 'Pedaltrener';
		}
		if ( preg_match( '/treningsbenk|skr[åa]benk|flatbenk|weight\s*bench/ui', $search_text ) ) {
			$target_categories[] = 'Treningsbenk';
		}
		if ( preg_match( '/multigym|kabelstasjon|cable\s*crossover|smith[- ]?maskin/ui', $search_text ) ) {
			$target_categories[] = 'Multigym';
		}
		if ( preg_match( '/h[åa]ndleddsst[øo]tte|handleddsstotte|albuest[øo]tte|skulderst[øo]tte|ryggst[øo]tte|tommelst[øo]tte|ortose/ui', $search_text ) ) {
			$target_categories[] = 'Støtte & Bandasje';
		}
		if ( preg_match( '/kuldepakning|ispose|varmepute|varmepakning|hot.?cold/ui', $search_text ) ) {
			$target_categories[] = 'Kulde & Varme';
		}

		// Non-destructive fallback if no keywords matched.
		if ( empty( $target_categories ) && ! empty( $category ) ) {
			$parts     = explode( '>', $category );
			$leaf_name = sanitize_text_field( trim( end( $parts ) ) );
			if ( ! empty( $leaf_name ) ) {
				$target_categories[] = $leaf_name;
			}
		}

		return array_values( array_unique( $target_categories ) );
	}

	/**
	 * Assign category term to the exercise gear post.
	 *
	 * Implements backward-compatible multi-tagging and manual lock (A + C):
	 * - Manual lock: Checks '_gear_engine_lock_categories' meta. If locked, terms are not touched.
	 * - Keyword mapping: Maps keywords in title/category to standardized categories.
	 * - Non-destructive fallback: Uses leaf category from feed if no keywords match.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $category Raw category string from feed.
	 * @param string $title    Product title.
	 * @return void
	 */
	protected function assign_category( int $post_id, string $category, string $title = '' ): void {
		// 1. Manual Lock check (Rule C).
		$is_locked = (bool) get_post_meta( $post_id, Gear_Engine_CPT::META_LOCK_CATEGORIES, true );
		if ( $is_locked ) {
			return;
		}

		if ( empty( $category ) && empty( $title ) ) {
			return;
		}

		static $term_cache = array();

		$target_categories = self::infer_categories( $category, $title );

		if ( empty( $target_categories ) ) {
			return;
		}

		$term_ids = array();
		foreach ( $target_categories as $cat_name ) {
			if ( isset( $term_cache[ $cat_name ] ) ) {
				$term_ids[] = $term_cache[ $cat_name ];
			} else {
				$term = term_exists( $cat_name, Gear_Engine_CPT::TAXONOMY );
				if ( ! $term ) {
					$term = wp_insert_term( $cat_name, Gear_Engine_CPT::TAXONOMY );
				}
				$term_id = ( ! is_wp_error( $term ) && isset( $term['term_id'] ) ) ? (int) $term['term_id'] : 0;
				if ( $term_id > 0 ) {
					$term_cache[ $cat_name ] = $term_id;
					$term_ids[]              = $term_id;
				}
			}
		}

		if ( ! empty( $term_ids ) ) {
			wp_set_object_terms( $post_id, $term_ids, Gear_Engine_CPT::TAXONOMY, false );
		}
	}
}
