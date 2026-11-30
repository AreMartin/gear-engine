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
	 * Check whether a product with this EAN already exists in the catalog.
	 *
	 * @param string $ean Deduplication key.
	 * @return bool
	 */
	public function product_exists( string $ean ): bool {
		if ( '' === $ean ) {
			return false;
		}

		global $wpdb;

		$found = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s LIMIT 1",
				Gear_Engine_CPT::META_EAN,
				$ean
			)
		);

		return ! empty( $found );
	}

	/**
	 * Insert new post or update existing post based on EAN deduplication key.
	 *
	 * Existing products are only written when a field actually changed; the
	 * sync timestamp is always refreshed so staleness stays measurable.
	 *
	 * @param array<string, mixed> $item               Product data.
	 * @param bool                 $prevent_new_insert Whether to prevent inserting if catalog is capped.
	 * @return string 'inserted', 'updated', 'unchanged', 'catalog_capped', or 'failed'
	 */
	public function upsert( array $item, bool $prevent_new_insert = false ): string {
		global $wpdb;

		$ean = (string) $item['ean'];

		// Fast indexed query by EAN meta value.
		$existing_post_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s LIMIT 1",
				Gear_Engine_CPT::META_EAN,
				$ean
			)
		);

		$now = current_time( 'mysql' );

		if ( $existing_post_id ) {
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
					$changed = true;
				}
			}

			// Always re-stamp: records when this product was last seen in a feed.
			update_post_meta( $post_id, Gear_Engine_CPT::META_LAST_SYNCED, $now );

			// Re-sync taxonomy when data changed or the product has no terms yet.
			$existing_terms = wp_get_post_terms( $post_id, Gear_Engine_CPT::TAXONOMY, array( 'fields' => 'ids' ) );
			if ( $changed || empty( $existing_terms ) ) {
				$this->assign_category( $post_id, (string) ( $item['category'] ?? '' ), (string) ( $item['title'] ?? '' ) );
			}

			return $changed ? 'updated' : 'unchanged';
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

		// Assign taxonomy term.
		$this->assign_category( $new_post_id, (string) ( $item['category'] ?? '' ), (string) ( $item['title'] ?? '' ) );

		return 'inserted';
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

		$target_categories = array();
		$search_text       = mb_strtolower( $category . ' ' . $title, 'UTF-8' );

		// 2. Keyword Mapping (Rule A).
		if ( preg_match( '/tredem[øo]lle|treadmill/ui', $search_text ) ) {
			$target_categories[] = 'Tredemøller';
		}
		if ( preg_match( '/romaskin|rowing\s*machine|rowerg/ui', $search_text ) ) {
			$target_categories[] = 'Romaskiner';
		}
		if ( preg_match( '/spinningsykkel|ergometersykkel|treningssykkel|motionscykel/ui', $search_text ) ) {
			$target_categories[] = 'Treningssykler';
		}
		if ( preg_match( '/ellipsemaskin|crosstrainer/ui', $search_text ) ) {
			$target_categories[] = 'Ellipsemaskiner';
		}
		if ( preg_match( '/manual|manualer|dumbbell|dumbell|hantel/ui', $search_text ) ) {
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
		if ( preg_match( '/knest[øo]tte|genutrain|kneskinne/ui', $search_text ) ) {
			$target_categories[] = 'Knestøtter';
		}
		if ( preg_match( '/ankelst[øo]tte|malleotrain/ui', $search_text ) ) {
			$target_categories[] = 'Ankelstøtter';
		}
		if ( preg_match( '/ryggbelte|l[øo]ftebelte|lumbal/ui', $search_text ) ) {
			$target_categories[] = 'Ryggbelter';
		}
		if ( preg_match( '/treningsstrikk|strikk|powerband|miniband|resistance\s*band/ui', $search_text ) ) {
			$target_categories[] = 'Treningsstrikker';
		}
		if ( preg_match( '/massasjepistol|theragun|hypervolt|massage\s*gun/ui', $search_text ) ) {
			$target_categories[] = 'Massasjepistoler';
		}
		if ( preg_match( '/foam\s*roller|foamroller|massasjerulle/ui', $search_text ) ) {
			$target_categories[] = 'Foam Rollers';
		}
		if ( preg_match( '/tens|elektrisk\s*stimulering/ui', $search_text ) ) {
			$target_categories[] = 'TENS-apparater';
		}

		// 3. Non-destructive fallback if no keywords matched.
		if ( empty( $target_categories ) && ! empty( $category ) ) {
			$parts     = explode( '>', $category );
			$leaf_name = sanitize_text_field( trim( end( $parts ) ) );
			if ( ! empty( $leaf_name ) ) {
				$target_categories[] = $leaf_name;
			}
		}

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
