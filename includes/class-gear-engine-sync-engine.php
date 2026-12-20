<?php
/**
 * Streaming Sync Engine Module.
 *
 * @package GearEngine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Class Gear_Engine_Sync_Engine
 *
 * Implements high-volume streaming XML feed parsing via XMLReader with pre-filtering,
 * EAN deduplication, batch database upserts, and daily WP-Cron scheduling.
 */
class Gear_Engine_Sync_Engine {

	/**
	 * Daily cron hook name.
	 */
	public const CRON_HOOK = 'gae_daily_sync_event';

	/**
	 * Lock transient key to prevent concurrent syncs.
	 */
	public const LOCK_KEY    = 'gae_sync_running_lock';
	public const LOCK_TTL    = 600;
	public const LOCK_OPTION = 'gear_engine_sync_lock_ts';

	/**
	 * Batch size for periodic memory cleanup.
	 */
	public const BATCH_SIZE = 25;

	/**
	 * Follow-up cron hook that resumes a capped feed from its saved cursor.
	 */
	public const CONTINUE_HOOK = 'gae_sync_continue_event';

	/**
	 * Option storing per-feed scan cursors for chunked syncing.
	 */
	public const CURSOR_OPTION        = 'gae_sync_cursor';
	public const FEED_STATS_OPTION    = 'gae_feed_stats';
	public const CHUNK_SESSION_PREFIX = 'gear_engine_chunk_';

	/**
	 * Whether a bulk sync run/chunk is currently in progress.
	 *
	 * @var bool
	 */
	private static $bulk_syncing = false;

	/**
	 * EANs seen during the current feed pass (used for stale out-of-stock marking).
	 *
	 * @var array<string, bool>
	 */
	private $current_seen_eans = array();

	/**
	 * Cached published catalog count during an active sync run/chunk (avoids per-item wp_count_posts).
	 *
	 * @var int|null
	 */
	private $cached_catalog_count = null;

	/**
	 * Whether cached_catalog_count is active for the current run/chunk.
	 *
	 * @var bool
	 */
	private $use_cached_catalog_count = false;

	/**
	 * Whether bulk syncing is currently active (suppresses per-post cache flushes).
	 *
	 * @return bool
	 */
	public static function is_bulk_syncing(): bool {
		return self::$bulk_syncing;
	}

	/**
	 * Toggle bulk syncing flag to suppress per-post cache flushes during bulk operations (e.g. clear catalog).
	 *
	 * @param bool $active Whether a bulk operation is running.
	 * @return void
	 */
	public static function set_bulk_syncing( bool $active ): void {
		self::$bulk_syncing = $active;
	}

	/**
	 * Filter configured feeds by target feed name (exact match first, substring fallback, empty when unmatched).
	 *
	 * @param array<string, string> $feeds       Map of feed label => URL.
	 * @param string                $target_feed Requested target name ('all' or empty returns all feeds).
	 * @return array<string, string>
	 */
	protected function filter_feeds_by_target( array $feeds, string $target_feed ): array {
		$target_trim = trim( $target_feed );
		if ( '' === $target_trim || 'all' === strtolower( $target_trim ) ) {
			return $feeds;
		}

		$target_lower = mb_strtolower( $target_trim, 'UTF-8' );
		$exact        = array();
		$partial      = array();
		foreach ( $feeds as $s_name => $s_url ) {
			$name_lower = mb_strtolower( trim( (string) $s_name ), 'UTF-8' );
			if ( $name_lower === $target_lower ) {
				$exact[ $s_name ] = $s_url;
			} elseif ( false !== mb_stripos( (string) $s_name, $target_trim, 0, 'UTF-8' ) ) {
				$partial[ $s_name ] = $s_url;
			}
		}

		if ( ! empty( $exact ) ) {
			return $exact;
		}
		if ( ! empty( $partial ) ) {
			return $partial;
		}

		return array();
	}

	/**
	 * Flush consumer module caches once after a bulk sync pass or chunk.
	 *
	 * @return void
	 */
	protected function flush_consumer_caches(): void {
		self::$bulk_syncing = false;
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

	/**
	 * Normalize a remote feed URL (including downgrading Adtraction zip=1 to zip=0 so XML is readable).
	 *
	 * @param string $url Raw feed URL.
	 * @return string Normalized URL.
	 */
	public static function normalize_feed_url( string $url ): string {
		$url = html_entity_decode( trim( $url ), ENT_QUOTES, 'UTF-8' );
		$url = str_replace( '&amp;', '&', $url );

		// Adtraction requires the zip query param (omitting it causes HTTP 400); zip=1 returns a .zip archive we cannot stream.
		if ( false !== stripos( $url, 'adtraction.' ) && preg_match( '/([?&])zip=1(&|$)/i', $url ) ) {
			$url = (string) preg_replace( '/([?&])zip=1(&|$)/i', '${1}zip=0${2}', $url );
		}

		return $url;
	}

	/**
	 * Whether the current run was started by a background (cron/queue) hook.
	 *
	 * @var bool
	 */
	private $background_run = false;

	/**
	 * Whether the current run resumes a capped feed from its saved cursor.
	 *
	 * @var bool
	 */
	private $continue_run = false;

	/**
	 * Constructor.
	 */
	public function __construct() {
		// Hook background scheduled tasks.
		add_action( self::CRON_HOOK, array( $this, 'run_background_sync' ) );
		add_action( self::CONTINUE_HOOK, array( $this, 'run_continue_sync' ) );
	}

	/**
	 * Background entry point for the daily scheduled sync.
	 *
	 * @return void
	 */
	public function run_background_sync(): void {
		$this->background_run = true;
		$this->run_sync();
		$this->background_run = false;
	}

	/**
	 * Background entry point that resumes a capped feed from its saved cursor.
	 *
	 * @return void
	 */
	public function run_continue_sync(): void {
		$this->background_run = true;
		$this->continue_run   = true;
		$this->run_sync();
		$this->continue_run   = false;
		$this->background_run = false;
	}

	/**
	 * Main sync coordinator.
	 *
	 * Downloads and streams all configured feeds (Adtraction, TradeTracker) in batches.
	 *
	 * @param array<string, mixed> $override_feeds        Optional feed URLs for manual/test runs.
	 * @param bool                 $force_unlock          Whether to clear any existing lock (e.g. manual admin trigger).
	 * @param array<string, mixed> $override_filter_rules Optional filter rules override (e.g. from dashboard).
	 * @return array<string, mixed> Detailed execution report.
	 */
	public function run_sync( array $override_feeds = array(), bool $force_unlock = false, array $override_filter_rules = array() ): array {
		if ( $force_unlock ) {
			$this->release_lock();
		}

		// Acquire concurrency lock (10-minute TTL).
		if ( ! $this->acquire_lock() ) {
			return array(
				'status'  => 'locked',
				'message' => __( 'A sync process is already currently running.', 'gear-engine' ),
			);
		}

		// Increase runtime execution bounds if permitted.
		$defer_enabled         = false;
		$revision_hook_removed = false;
		$bulk_started          = false;
		$report                = array(
			'time'         => time(),
			'date'         => current_time( 'mysql' ),
			'processed'    => 0,
			'inserted'     => 0,
			'updated'      => 0,
			'unchanged'    => 0,
			'skipped'      => 0,
			'skip_reasons' => array(),
			'errors'       => array(),
		);

		try {
			if ( ! ini_get( 'safe_mode' ) && function_exists( 'set_time_limit' ) ) {
				@set_time_limit( 0 ); // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
			}
			if ( function_exists( 'wp_raise_memory_limit' ) ) {
				wp_raise_memory_limit( 'admin' );
			}

			// Optimization for high-volume batch imports: defer term/comment counting and disable revisions.
			if ( function_exists( 'wp_defer_term_counting' ) ) {
				wp_defer_term_counting( true );
				$defer_enabled = true;
			}
			if ( function_exists( 'wp_defer_comment_counting' ) ) {
				wp_defer_comment_counting( true );
				$defer_enabled = true;
			}
			if ( function_exists( 'remove_action' ) && ( ! function_exists( 'has_action' ) || false !== has_action( 'post_updated', 'wp_save_post_revision' ) ) ) {
				remove_action( 'post_updated', 'wp_save_post_revision', 10 );
				$revision_hook_removed = true;
			}

			// Preload filter criteria from settings once and merge any runtime overrides.
			$filter_rules = $this->load_filter_rules();
			if ( ! empty( $override_filter_rules ) ) {
				$filter_rules = array_merge( $filter_rules, $override_filter_rules );
			}

			// Determine feeds to process.
			$feeds = ! empty( $override_feeds ) ? $override_feeds : $this->get_configured_feeds();

			// If a specific target feed was requested (exact match first, never fall back to all feeds).
			if ( ! empty( $filter_rules['target_feed'] ) && 'all' !== strtolower( trim( (string) $filter_rules['target_feed'] ) ) ) {
				$feeds = $this->filter_feeds_by_target( $feeds, (string) $filter_rules['target_feed'] );
			}

			// Never end a run silently with all zeros: say why nothing happened.
			if ( empty( $feeds ) ) {
				$report['errors'][] = __( 'No active feed URLs found. Add a feed under Settings, tick its Active checkbox and save before syncing.', 'gear-engine' );
				update_option( 'gae_last_sync_report', $report, false );
				return $report;
			}

			// Chunked sync: daily cron cycles start fresh cursors; a continuation
			// run resumes from saved scan offsets so capped feeds eventually finish
			// instead of silently re-processing only their first chunk forever.
			// Continuations are identified by the hook entry point, not by cron
			// state: WordPress removes the single event before firing its action.
			$in_cron         = $this->background_run || ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() );
			$is_continuation = $this->continue_run;

			if ( ! $is_continuation ) {
				$this->cleanup_stale_temp_files();
			}

			$cursor = get_option( self::CURSOR_OPTION, array() );
			if ( ! is_array( $cursor ) ) {
				$cursor = array();
			}
			if ( $in_cron && ! $is_continuation && ! empty( $cursor ) ) {
				foreach ( $cursor as $old_key => $old_entry ) {
					if ( '__completed' === $old_key || ! is_array( $old_entry ) ) {
						continue;
					}
					$old_seen_file = (string) ( $old_entry['seen_eans_file'] ?? '' );
					if ( '' !== $old_seen_file && file_exists( $old_seen_file ) ) {
						@unlink( $old_seen_file ); // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
					}
				}
				delete_option( self::CURSOR_OPTION );
				$cursor = array();
			}

			$completed_feeds = ( $in_cron && $is_continuation && isset( $cursor['__completed'] ) && is_array( $cursor['__completed'] ) )
				? $cursor['__completed']
				: array();

			$this->upscaler()->preload_ean_index();
			self::$bulk_syncing             = true;
			$bulk_started                   = true;
			$this->cached_catalog_count     = null;
			$this->use_cached_catalog_count = true;
			$any_feed_capped                = false;

			foreach ( $feeds as $source_name => $feed_source ) {
				if ( empty( $feed_source ) ) {
					continue;
				}

				// Skip feeds already completed in this cron cycle to prevent starvation of later feeds.
				if ( $in_cron && $is_continuation && isset( $completed_feeds[ $source_name ] ) && ( time() - (int) $completed_feeds[ $source_name ] ) < 6 * HOUR_IN_SECONDS ) {
					continue;
				}

				$this->refresh_lock();

				$feed_rules                 = $filter_rules;
				$feed_config                = $this->resolve_feed_config( (string) $source_name, (string) $feed_source );
				$feed_rules                 = $this->apply_feed_mode_to_rules( $feed_rules, $feed_config );
				$feed_rules['feed_network'] = $feed_config['network'] ? $feed_config['network'] : $this->resolve_feed_network( (string) $source_name, (string) $feed_source );
				$this->current_seen_eans    = array();
				$snap_inserted              = (int) ( $report['inserted'] ?? 0 );
				$snap_updated               = (int) ( $report['updated'] ?? 0 );
				$snap_unchanged             = (int) ( $report['unchanged'] ?? 0 );
				$snap_skipped               = (int) ( $report['skipped'] ?? 0 );
				$snap_errors                = count( $report['errors'] );
				$report['feed_scanned']     = 0;
				$seen_eans_file             = '';
				$prev_had_error             = false;
				$prev_total_capped          = false;
				if ( $in_cron && isset( $cursor[ $source_name ]['scanned'] ) && ( time() - (int) ( $cursor[ $source_name ]['ts'] ?? 0 ) ) < 6 * HOUR_IN_SECONDS ) {
					$feed_rules['start_offset'] = max( 0, (int) $cursor[ $source_name ]['scanned'] );
					if ( $feed_rules['start_offset'] > 0 && (int) ( $feed_rules['max_scan_items'] ?? 0 ) > 0 ) {
						$feed_rules['max_scan_items'] = $feed_rules['start_offset'] + (int) $feed_rules['max_scan_items'];
					}
					$seen_eans_file             = (string) ( $cursor[ $source_name ]['seen_eans_file'] ?? '' );
					$prev_had_error             = ! empty( $cursor[ $source_name ]['had_error'] );
					$prev_total_capped          = ! empty( $cursor[ $source_name ]['total_capped'] );
				}

				try {
					$this->process_feed( $source_name, $feed_source, $feed_rules, $report );
				} catch ( \Throwable $e ) {
					$report['errors'][] = sprintf(
						'[%s] Error: %s',
						$source_name,
						$e->getMessage()
					);
				}

				// A catalog cap only blocks new inserts (tracked via total_capped
				// in the report); already-imported products keep being refreshed.
				$capped            = ! empty( $report['batch_capped'] ) || ! empty( $report['scan_capped'] );
				$feed_error_delta  = count( $report['errors'] ) - $snap_errors;
				$feed_had_error    = $prev_had_error || ( $feed_error_delta > 0 );
				$feed_total_capped = $prev_total_capped || ! empty( $report['total_capped'] );

				// Persist seen EANs to a temp file across continuation chunks so OOS works on capped feeds.
				if ( ! empty( $this->current_seen_eans ) && $in_cron && ( $capped || '' !== $seen_eans_file ) ) {
					if ( '' === $seen_eans_file ) {
						$seen_eans_file = $this->create_seen_eans_file();
					}
					$this->append_seen_eans_to_file( $seen_eans_file, $this->current_seen_eans );
				}

				if ( ! $capped ) {
					$start_offset    = max( 0, (int) ( $feed_rules['start_offset'] ?? 0 ) );
					$feed_marked_oos = 0;
					$all_seen_eans   = ( '' !== $seen_eans_file && is_readable( $seen_eans_file ) )
						? $this->read_seen_eans_from_file( $seen_eans_file )
						: array_keys( $this->current_seen_eans );

					if ( ! $feed_had_error && ! $feed_total_capped && ! empty( $all_seen_eans ) && ( 0 === $start_offset || '' !== $seen_eans_file ) ) {
						$feed_marked_oos               = $this->upscaler()->mark_missing_out_of_stock( (string) $source_name, $all_seen_eans );
						$report['marked_out_of_stock'] = (int) ( $report['marked_out_of_stock'] ?? 0 ) + $feed_marked_oos;
					}

					if ( '' !== $seen_eans_file && file_exists( $seen_eans_file ) ) {
						@unlink( $seen_eans_file ); // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
					}

					$this->update_feed_stat(
						(string) $source_name,
						array(
							'last_synced'         => current_time( 'mysql' ),
							'scanned'             => (int) ( $report['feed_scanned'] ?? 0 ),
							'inserted'            => (int) $report['inserted'] - $snap_inserted,
							'updated'             => (int) $report['updated'] - $snap_updated,
							'unchanged'           => (int) $report['unchanged'] - $snap_unchanged,
							'skipped'             => (int) $report['skipped'] - $snap_skipped,
							'marked_out_of_stock' => $feed_marked_oos,
							'last_error'          => $feed_error_delta > 0 ? (string) end( $report['errors'] ) : '',
						)
					);
					// Feed fully consumed within this cycle: drop its cursor and mark completed for continuation runs.
					unset( $cursor[ $source_name ] );
					if ( $in_cron ) {
						$completed_feeds[ $source_name ] = time();
						$cursor['__completed']           = $completed_feeds;
						update_option( self::CURSOR_OPTION, $cursor, false );
					} elseif ( ! empty( $cursor ) ) {
						update_option( self::CURSOR_OPTION, $cursor, false );
					}
					continue;
				}

				$any_feed_capped = true;

				// Background runs queue a follow-up chunk. Manual dashboard runs
				// keep their one-shot "this run" semantics and touch no cursors.
				if ( $in_cron ) {
					$start_offset     = max( 0, (int) ( $feed_rules['start_offset'] ?? 0 ) );
					$new_scanned      = (int) ( $report['feed_scanned'] ?? 0 );
					$delta_scan       = max( 0, $new_scanned - $start_offset );
					$only_scan_stall  = ( ! empty( $report['scan_capped'] ) && empty( $report['batch_capped'] ) && 0 === $delta_scan );
					if ( ! $only_scan_stall ) {
						$cursor[ $source_name ] = array(
							'scanned'        => $new_scanned,
							'ts'             => time(),
							'seen_eans_file' => $seen_eans_file,
							'had_error'      => $feed_had_error,
							'total_capped'   => $feed_total_capped,
						);
						if ( ! empty( $completed_feeds ) ) {
							$cursor['__completed'] = $completed_feeds;
						}
						update_option( self::CURSOR_OPTION, $cursor, false );
						// Prefer Action Scheduler; fall back to WP-Cron when absent.
						if ( function_exists( 'as_schedule_single_action' ) ) {
							if ( ! function_exists( 'as_next_scheduled_action' ) || ! as_next_scheduled_action( self::CONTINUE_HOOK, array(), 'gear-engine' ) ) {
								as_schedule_single_action( time() + 60, self::CONTINUE_HOOK, array(), 'gear-engine' );
							}
						} elseif ( function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_single_event' ) && ! wp_next_scheduled( self::CONTINUE_HOOK ) ) {
							wp_schedule_single_event( time() + 60, self::CONTINUE_HOOK );
						}
					} else {
						unset( $cursor[ $source_name ] );
						if ( ! empty( $completed_feeds ) ) {
							$cursor['__completed'] = $completed_feeds;
						}
						if ( ! empty( $cursor ) ) {
							update_option( self::CURSOR_OPTION, $cursor, false );
						} else {
							delete_option( self::CURSOR_OPTION );
						}
						$any_feed_capped = false;
					}
				}

				// Total product limit or batch limit was hit: stop this run here.
				break;
			}

			// All feeds in the cron cycle completed cleanly: clear the cursor option.
			if ( $in_cron && ! $any_feed_capped ) {
				delete_option( self::CURSOR_OPTION );
			}

			// Save report for admin dashboard.
			update_option( 'gae_last_sync_report', $report, false );
		} finally {
			$this->cached_catalog_count     = null;
			$this->use_cached_catalog_count = false;
			if ( $bulk_started ) {
				$this->flush_consumer_caches();
			}
			if ( $defer_enabled ) {
				if ( function_exists( 'wp_defer_term_counting' ) ) {
					wp_defer_term_counting( false );
				}
				if ( function_exists( 'wp_defer_comment_counting' ) ) {
					wp_defer_comment_counting( false );
				}
			}
			if ( $revision_hook_removed && function_exists( 'add_action' ) ) {
				add_action( 'post_updated', 'wp_save_post_revision', 10, 1 );
			}
			$this->release_lock();
		}

		// Periodically refresh available AI models lists after releasing the sync lock (cron only).
		if ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) {
			try {
				if ( class_exists( 'Gear_Engine_AI_API' ) ) {
					Gear_Engine_AI_API::get_available_models();
				}
				if ( class_exists( 'Gear_Engine_AI_Client' ) && '' !== Gear_Engine_AI_Client::get_api_key( Gear_Engine_AI_Client::PROVIDER_CLAUDE ) ) {
					Gear_Engine_AI_Client::get_available_claude_models();
				}
			} catch ( \Throwable $e ) {
				// Non-fatal: never fail a completed sync due to model list refresh.
			}
		}

		if ( function_exists( 'do_action' ) ) {
			do_action( 'gear_engine_sync_completed', $report );
		}

		return $report;
	}

	/**
	 * Retrieve configured feed URLs.
	 *
	 * Checks the 5-slot feed table (gae_feeds), falling back to legacy single options.
	 *
	 * @return array<string, string> Associative array of [ 'Feed Name' => 'URL' ].
	 */
	public function get_configured_feeds(): array {
		$feeds_option = get_option( 'gae_feeds', array() );
		$feeds        = array();

		if ( ! empty( $feeds_option ) && is_array( $feeds_option ) ) {
			foreach ( $feeds_option as $index => $slot ) {
				if ( ! is_array( $slot ) ) {
					continue;
				}
				$enabled = ! empty( $slot['enabled'] );
				$url     = trim( (string) ( $slot['url'] ?? '' ) );
				$name    = trim( (string) ( $slot['name'] ?? '' ) );
				if ( empty( $name ) ) {
					$network = trim( (string) ( $slot['network'] ?? 'Feed' ) );
					$name    = sprintf( '%s #%d', $network, (int) $index + 1 );
				}

				if ( $enabled && ! empty( $url ) ) {
					$feeds[ $name ] = $url;
				}
			}
		}

		// Fallback to legacy single options if gae_feeds was never configured or had no active feeds.
		if ( empty( $feeds ) ) {
			$adtraction_url   = trim( (string) get_option( 'gae_adtraction_url', '' ) );
			$tradetracker_url = trim( (string) get_option( 'gae_tradetracker_url', '' ) );

			if ( ! empty( $adtraction_url ) ) {
				$feeds['Adtraction'] = $adtraction_url;
			}
			if ( ! empty( $tradetracker_url ) ) {
				$feeds['TradeTracker'] = $tradetracker_url;
			}
		}

		return $feeds;
	}

	/**
	 * Resolve configured network preset for a feed slot, falling back to URL pattern detection.
	 *
	 * @param string $source_name Feed label used in sync loops.
	 * @param string $feed_source Feed URL or local file path.
	 * @return string Network preset name (e.g. 'Addrevenue', 'TradeDoubler') or empty string.
	 */
	protected function resolve_feed_network( string $source_name, string $feed_source ): string {
		if ( function_exists( 'get_option' ) ) {
			$feeds_option = get_option( 'gae_feeds', array() );
			if ( is_array( $feeds_option ) ) {
				foreach ( $feeds_option as $slot ) {
					if ( is_array( $slot ) && ! empty( $slot['enabled'] ) && trim( (string) ( $slot['url'] ?? '' ) ) === $feed_source && ! empty( $slot['network'] ) ) {
						return trim( (string) $slot['network'] );
					}
				}
				foreach ( $feeds_option as $index => $slot ) {
					if ( ! is_array( $slot ) || empty( $slot['enabled'] ) || empty( $slot['url'] ) ) {
						continue;
					}
					$network   = trim( (string) ( $slot['network'] ?? '' ) );
					$slot_name = trim( (string) ( $slot['name'] ?? '' ) );
					if ( '' === $slot_name ) {
						$slot_name = sprintf( '%s #%d', '' !== $network ? $network : 'Feed', (int) $index + 1 );
					}
					if ( $slot_name === $source_name && '' !== $network ) {
						return $network;
					}
				}
			}
		}

		if ( false !== stripos( $feed_source, 'adtraction.' ) ) {
			return 'Adtraction';
		}
		if ( false !== stripos( $feed_source, 'tradetracker.' ) ) {
			return 'TradeTracker';
		}
		if ( false !== stripos( $feed_source, 'tradedoubler.' ) ) {
			return 'TradeDoubler';
		}
		if ( false !== stripos( $feed_source, 'addrevenue.' ) ) {
			return 'Addrevenue';
		}

		return '';
	}

	/**
	 * Retrieve total count of published exercise gear products in the catalog.
	 *
	 * @return int Total published products.
	 */
	/**
	 * Resolve configured feed metadata (network, import mode, custom keywords).
	 *
	 * @param string $source_name Feed label used in sync loops.
	 * @param string $feed_source Feed URL or local file path.
	 * @return array{network: string, mode: string, keywords: string[]}
	 */
	public function resolve_feed_config( string $source_name, string $feed_source ): array {
		$network  = $this->resolve_feed_network( $source_name, $feed_source );
		$mode     = 'legacy';
		$keywords = array();

		if ( function_exists( 'get_option' ) ) {
			$feeds_option = get_option( 'gae_feeds', array() );
			if ( is_array( $feeds_option ) ) {
				foreach ( $feeds_option as $index => $slot ) {
					if ( ! is_array( $slot ) ) {
						continue;
					}
					$slot_url     = trim( (string) ( $slot['url'] ?? '' ) );
					$slot_network = trim( (string) ( $slot['network'] ?? '' ) );
					$slot_name    = trim( (string) ( $slot['name'] ?? '' ) );
					if ( '' === $slot_name ) {
						$slot_name = sprintf( '%s #%d', '' !== $slot_network ? $slot_network : 'Feed', (int) $index + 1 );
					}

					$matches = ( '' !== $feed_source && $slot_url === $feed_source ) || ( '' !== $source_name && $slot_name === $source_name );
					if ( ! $matches ) {
						continue;
					}

					if ( '' !== $slot_network ) {
						$network = $slot_network;
					}
					$raw_mode = isset( $slot['mode'] ) ? strtolower( trim( (string) $slot['mode'] ) ) : '';
					if ( in_array( $raw_mode, array( 'all', 'filtered' ), true ) ) {
						$mode = $raw_mode;
					}
					if ( ! empty( $slot['keywords'] ) ) {
						$keywords = $this->parse_delimited_list( (string) $slot['keywords'] );
					}
					break;
				}
			}
		}

		return array(
			'network'  => $network,
			'mode'     => $mode,
			'keywords' => $keywords,
		);
	}

	/**
	 * Apply per-feed import mode and optional keywords onto global filter rules.
	 *
	 * - 'all': bypasses allowed_categories and required_keywords while preserving hygiene filters.
	 * - 'filtered': merges feed-specific keywords with global allowed_categories.
	 * - 'legacy': leaves global filter rules untouched (backward compatibility).
	 *
	 * @param array<string, mixed> $base_rules  Base filter rules.
	 * @param array<string, mixed> $feed_config Resolved feed config from resolve_feed_config().
	 * @return array<string, mixed>
	 */
	protected function apply_feed_mode_to_rules( array $base_rules, array $feed_config ): array {
		$rules = $base_rules;
		$mode  = (string) ( $feed_config['mode'] ?? 'legacy' );

		if ( ! empty( $feed_config['network'] ) ) {
			$rules['feed_network'] = (string) $feed_config['network'];
		}

		if ( 'all' === $mode ) {
			$rules['allowed_categories'] = array();
			$rules['required_keywords']  = array();
		} elseif ( 'filtered' === $mode ) {
			$feed_keywords = isset( $feed_config['keywords'] ) && is_array( $feed_config['keywords'] ) ? $feed_config['keywords'] : array();
			if ( ! empty( $feed_keywords ) ) {
				$base_allowed                = isset( $rules['allowed_categories'] ) && is_array( $rules['allowed_categories'] ) ? $rules['allowed_categories'] : array();
				$rules['allowed_categories'] = array_values( array_unique( array_merge( $base_allowed, $feed_keywords ) ) );
			}
		}

		return $rules;
	}

	/**
	 * Persist per-feed sync metrics to the admin stats option.
	 *
	 * @param string               $source_name Feed name.
	 * @param array<string, mixed> $stat        Stats payload.
	 * @return void
	 */
	protected function update_feed_stat( string $source_name, array $stat ): void {
		if ( '' === $source_name || ! function_exists( 'get_option' ) || ! function_exists( 'update_option' ) ) {
			return;
		}
		$all_stats = get_option( self::FEED_STATS_OPTION, array() );
		if ( ! is_array( $all_stats ) ) {
			$all_stats = array();
		}
		$all_stats[ $source_name ] = $stat;
		update_option( self::FEED_STATS_OPTION, $all_stats, false );
	}

	/**
	 * Queue a full background sync using Action Scheduler when available, or WP-Cron fallback.
	 *
	 * @return string Queue backend used ('action_scheduler', 'wp_cron', or 'none').
	 */
	public function queue_background_sync(): string {
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::CRON_HOOK, array(), 'gear-engine' );
			return 'action_scheduler';
		}
		if ( function_exists( 'wp_schedule_single_event' ) ) {
			wp_schedule_single_event( time() + 5, self::CRON_HOOK );
			return 'wp_cron';
		}
		return 'none';
	}

	/**
	 * Ensure the daily recurring sync job is registered (Action Scheduler preferred, WP-Cron fallback).
	 *
	 * @return void
	 */
	public static function ensure_daily_schedule(): void {
		if ( function_exists( 'as_schedule_recurring_action' ) ) {
			if ( ! function_exists( 'as_next_scheduled_action' ) || ! as_next_scheduled_action( self::CRON_HOOK, array(), 'gear-engine' ) ) {
				as_schedule_recurring_action( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, self::CRON_HOOK, array(), 'gear-engine' );
			}
			if ( function_exists( 'wp_clear_scheduled_hook' ) && function_exists( 'wp_next_scheduled' ) && wp_next_scheduled( self::CRON_HOOK ) ) {
				wp_clear_scheduled_hook( self::CRON_HOOK );
			}
			return;
		}
		if ( function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_event' ) && ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Return timestamp of the next scheduled daily sync (Action Scheduler or WP-Cron), or 0 when unscheduled.
	 *
	 * @return int
	 */
	public static function get_next_scheduled_sync(): int {
		if ( function_exists( 'as_next_scheduled_action' ) ) {
			$as_next = as_next_scheduled_action( self::CRON_HOOK );
			if ( is_numeric( $as_next ) && (int) $as_next > 0 ) {
				return (int) $as_next;
			}
		}
		if ( function_exists( 'wp_next_scheduled' ) ) {
			return (int) wp_next_scheduled( self::CRON_HOOK );
		}
		return 0;
	}

	/**
	 * Dry-run preview of a feed without modifying the catalog database.
	 *
	 * Scans up to `$max_scan` feed items, evaluates pre-filters + feed mode,
	 * and aggregates standardized category matches and skip reasons.
	 *
	 * @param string               $feed_source    Remote URL or local file path.
	 * @param string               $source_name    Feed partner label.
	 * @param array<string, mixed> $override_rules Optional filter rules override.
	 * @param int                  $max_scan       Maximum nodes to scan during preview.
	 * @return array<string, mixed>
	 */
	public function preview_feed( string $feed_source, string $source_name, array $override_rules = array(), int $max_scan = 2000 ): array {
		$tmp_file    = '';
		$stream_path = $feed_source;
		$errors      = array();

		if ( preg_match( '#^https?://#i', $feed_source ) ) {
			$download_result = $this->stream_remote_feed_to_file( $feed_source );
			if ( is_wp_error( $download_result ) ) {
				return array(
					'scanned'       => 0,
					'matched'       => 0,
					'skipped'       => 0,
					'categories'    => array(),
					'skip_reasons'  => array(),
					'sample_titles' => array(),
					'errors'        => array( $download_result->get_error_message() ),
					'truncated'     => false,
					'mode'          => 'legacy',
				);
			}
			$tmp_file    = (string) $download_result;
			$stream_path = $tmp_file;
		}

		if ( ! file_exists( $stream_path ) || ! is_readable( $stream_path ) ) {
			if ( $tmp_file && file_exists( $tmp_file ) ) {
				@unlink( $tmp_file ); // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
			}
			return array(
				'scanned'       => 0,
				'matched'       => 0,
				'skipped'       => 0,
				'categories'    => array(),
				'skip_reasons'  => array(),
				'sample_titles' => array(),
				'errors'        => array( sprintf( '[%s] Feed file is unreadable.', $source_name ) ),
				'truncated'     => false,
				'mode'          => 'legacy',
			);
		}

		$base_rules = $this->load_filter_rules();
		if ( ! empty( $override_rules ) ) {
			$base_rules = array_merge( $base_rules, $override_rules );
		}
		$feed_config = $this->resolve_feed_config( $source_name, $feed_source );
		$feed_rules  = $this->apply_feed_mode_to_rules( $base_rules, $feed_config );
		if ( empty( $feed_rules['feed_network'] ) ) {
			$feed_rules['feed_network'] = $this->resolve_feed_network( $source_name, $feed_source );
		}
		$feed_rules['max_items_per_sync'] = 0;
		$feed_rules['max_scan_items']     = max( 1, $max_scan );
		$feed_rules['start_offset']       = 0;

		$preview_stats = array(
			'scanned'       => 0,
			'matched'       => 0,
			'skipped'       => 0,
			'categories'    => array(),
			'skip_reasons'  => array(),
			'sample_titles' => array(),
		);

		$feed_rules['item_callback'] = function ( array $item, array $rules, array &$rep ) use ( &$preview_stats ) {
			$preview_stats['scanned']++;
			$skip_reason = '';
			if ( ! $this->passes_pre_filters( $item, $rules, $skip_reason ) ) {
				$preview_stats['skipped']++;
				if ( '' !== $skip_reason ) {
					$preview_stats['skip_reasons'][ $skip_reason ] = ( $preview_stats['skip_reasons'][ $skip_reason ] ?? 0 ) + 1;
				}
				return;
			}

			$preview_stats['matched']++;
			$cats = Gear_Engine_Product_Upscaler::infer_categories( (string) ( $item['category'] ?? '' ), (string) ( $item['title'] ?? '' ) );
			if ( empty( $cats ) ) {
				$cats = array( 'Ukategorisert' );
			}
			foreach ( $cats as $cat_label ) {
				$preview_stats['categories'][ $cat_label ] = ( $preview_stats['categories'][ $cat_label ] ?? 0 ) + 1;
			}
			if ( count( $preview_stats['sample_titles'] ) < 8 ) {
				$preview_stats['sample_titles'][] = array(
					'title'    => (string) ( $item['title'] ?? '' ),
					'price'    => (float) ( $item['price'] ?? 0 ),
					'category' => $cats[0],
				);
			}
		};

		$dummy_report = array(
			'processed'    => 0,
			'inserted'     => 0,
			'updated'      => 0,
			'unchanged'    => 0,
			'skipped'      => 0,
			'skip_reasons' => array(),
			'errors'       => $errors,
		);

		try {
			$format = $this->detect_feed_format( $stream_path );
			if ( 'json' === $format ) {
				$this->stream_parse_json( $stream_path, $source_name, $feed_rules, $dummy_report );
			} else {
				$this->stream_parse_xml( $stream_path, $source_name, $feed_rules, $dummy_report );
			}
		} finally {
			if ( $tmp_file && file_exists( $tmp_file ) ) {
				@unlink( $tmp_file ); // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
			}
		}

		arsort( $preview_stats['categories'] );
		arsort( $preview_stats['skip_reasons'] );

		return array(
			'scanned'       => $preview_stats['scanned'],
			'matched'       => $preview_stats['matched'],
			'skipped'       => $preview_stats['skipped'],
			'categories'    => $preview_stats['categories'],
			'skip_reasons'  => $preview_stats['skip_reasons'],
			'sample_titles' => $preview_stats['sample_titles'],
			'errors'        => $dummy_report['errors'],
			'truncated'     => ! empty( $dummy_report['scan_capped'] ),
			'mode'          => $feed_config['mode'],
		);
	}

	/**
	 * Execute one fast chunk of a resumable interactive sync session.
	 *
	 * Downloads each remote feed once to a short-lived temp file, processes up to
	 * `chunk_writes` (default 50) or `chunk_scan` (default 600) nodes per call, and
	 * advances across all queued feeds until completion.
	 *
	 * @param string               $session_id Existing session token (empty to start new session).
	 * @param array<string, mixed> $options    Optional settings: target_feed, feeds, override_rules, chunk_scan, chunk_writes, force_unlock, cancel.
	 * @return array<string, mixed> Progress snapshot and completion flag.
	 */
	public function run_sync_chunk( string $session_id = '', array $options = array() ): array {
		$transient_key = '' !== $session_id ? self::CHUNK_SESSION_PREFIX . sanitize_key( $session_id ) : '';
		$busy_key      = '' !== $session_id ? self::CHUNK_SESSION_PREFIX . 'busy_' . sanitize_key( $session_id ) : '';
		$busy_acquired = false;

		// Handle explicit cancellation.
		if ( ! empty( $options['cancel'] ) ) {
			if ( '' !== $transient_key ) {
				$existing = get_transient( $transient_key );
				if ( is_array( $existing ) ) {
					if ( ! empty( $existing['is_tmp'] ) && ! empty( $existing['tmp_file'] ) && file_exists( (string) $existing['tmp_file'] ) ) {
						@unlink( (string) $existing['tmp_file'] ); // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
					}
					if ( ! empty( $existing['seen_eans_file'] ) && file_exists( (string) $existing['seen_eans_file'] ) ) {
						@unlink( (string) $existing['seen_eans_file'] ); // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
					}
				}
				delete_transient( $transient_key );
			}
			if ( '' !== $busy_key ) {
				delete_transient( $busy_key );
			}
			$this->flush_consumer_caches();
			$this->release_lock();
			return array(
				'done'      => true,
				'cancelled' => true,
			);
		}

		if ( ! ini_get( 'safe_mode' ) && function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
		}
		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			wp_raise_memory_limit( 'admin' );
		}

		// Initialize a new chunked sync session.
		if ( '' === $session_id ) {
			if ( ! empty( $options['force_unlock'] ) ) {
				$this->release_lock();
			}
			if ( ! $this->acquire_lock() ) {
				return array(
					'done'   => true,
					'status' => 'locked',
					'errors' => array( __( 'En annen synkronisering kjører allerede.', 'gear-engine' ) ),
				);
			}

			$feeds = ! empty( $options['feeds'] ) && is_array( $options['feeds'] ) ? $options['feeds'] : $this->get_configured_feeds();
			if ( ! empty( $options['target_feed'] ) && 'all' !== strtolower( trim( (string) $options['target_feed'] ) ) ) {
				$feeds = $this->filter_feeds_by_target( $feeds, (string) $options['target_feed'] );
			}

			if ( empty( $feeds ) ) {
				$this->release_lock();
				$empty_msg = ! empty( $options['target_feed'] )
					? sprintf( __( 'Fant ikke aktiv lagret feed «%s». Klikk «Lagre alle innstillinger» før du synkroniserer.', 'gear-engine' ), sanitize_text_field( (string) $options['target_feed'] ) )
					: __( 'Ingen aktive feeder funnet. Aktiver minst én feed og lagre innstillinger først.', 'gear-engine' );
				return array(
					'done'   => true,
					'errors' => array( $empty_msg ),
				);
			}

			$queue = array();
			foreach ( $feeds as $s_name => $s_url ) {
				if ( ! empty( $s_url ) ) {
					$queue[] = array(
						'name' => (string) $s_name,
						'url'  => (string) $s_url,
					);
				}
			}

			$this->cleanup_stale_temp_files();
			$session_id    = function_exists( 'wp_generate_password' ) ? strtolower( (string) wp_generate_password( 16, false, false ) ) : substr( md5( uniqid( '', true ) ), 0, 16 );
			$transient_key = self::CHUNK_SESSION_PREFIX . $session_id;
			$session       = array(
				'session_id'     => $session_id,
				'queue'          => $queue,
				'feed_index'     => 0,
				'offset'         => 0,
				'byte_offset'    => 0,
				'tmp_file'       => '',
				'is_tmp'         => false,
				'seen_eans_file' => '',
				'feed_acc'       => array( 'scanned' => 0, 'inserted' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'errors' => 0, 'last_error' => '' ),
				'override_rules' => isset( $options['override_rules'] ) && is_array( $options['override_rules'] ) ? $options['override_rules'] : array(),
				'totals'         => array(
					'time'                => time(),
					'date'                => current_time( 'mysql' ),
					'scanned'             => 0,
					'processed'           => 0,
					'inserted'            => 0,
					'updated'             => 0,
					'unchanged'           => 0,
					'skipped'             => 0,
					'marked_out_of_stock' => 0,
					'skip_reasons'        => array(),
					'errors'              => array(),
				),
			);
			set_transient( $transient_key, $session, 900 );
		} else {
			if ( '' !== $busy_key && get_transient( $busy_key ) ) {
				return array(
					'done'        => false,
					'status'      => 'busy',
					'session_id'  => $session_id,
					'retry_after' => 3,
					'message'     => __( 'Forrige deljobb pågår fortsatt — venter et øyeblikk...', 'gear-engine' ),
				);
			}
			if ( '' !== $busy_key ) {
				set_transient( $busy_key, time(), 90 );
				$busy_acquired = true;
			}
			$session = get_transient( $transient_key );
			if ( ! is_array( $session ) || empty( $session['queue'] ) ) {
				if ( $busy_acquired && '' !== $busy_key ) {
					delete_transient( $busy_key );
				}
				$this->release_lock();
				return array(
					'done'   => true,
					'errors' => array( __( 'Synk-økten utløp. Start synkroniseringen på nytt.', 'gear-engine' ) ),
				);
			}
			// Extend lock while chunks keep arriving.
			$this->refresh_lock();
		}

		try {

		$chunk_scan   = max( 1, (int) ( $options['chunk_scan'] ?? 600 ) );
		$chunk_writes = max( 1, (int) ( $options['chunk_writes'] ?? 25 ) );
		$time_budget  = isset( $options['time_budget'] ) ? (float) $options['time_budget'] : 8.0;

		$idx = (int) $session['feed_index'];
		if ( ! isset( $session['queue'][ $idx ] ) ) {
			delete_transient( $transient_key );
			$this->release_lock();
			return array_merge(
				$session['totals'],
				array(
					'done'           => true,
					'session_id'     => $session_id,
					'total_products' => $this->get_catalog_product_count(),
				)
			);
		}

		$current_feed = $session['queue'][ $idx ];
		$source_name  = (string) $current_feed['name'];
		$feed_source  = (string) $current_feed['url'];

		// Prepare local feed file once per feed.
		if ( '' === (string) $session['tmp_file'] ) {
			if ( preg_match( '#^https?://#i', $feed_source ) ) {
				$download_result = $this->stream_remote_feed_to_file( $feed_source );
				if ( is_wp_error( $download_result ) ) {
					$err_msg                       = sprintf( '[%s] %s', $source_name, $download_result->get_error_message() );
					$session['totals']['errors'][] = $err_msg;
					$this->update_feed_stat(
						$source_name,
						array(
							'last_synced'         => current_time( 'mysql' ),
							'scanned'             => 0,
							'inserted'            => 0,
							'updated'             => 0,
							'unchanged'           => 0,
							'skipped'             => 0,
							'marked_out_of_stock' => 0,
							'last_error'          => $err_msg,
						)
					);
					$session['feed_index']++;
					$session['offset']      = 0;
					$session['byte_offset'] = 0;
					if ( ! empty( $session['seen_eans_file'] ) && file_exists( (string) $session['seen_eans_file'] ) ) {
						@unlink( (string) $session['seen_eans_file'] ); // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
					}
					$session['seen_eans_file'] = '';
					return $this->finalize_chunk_response( $transient_key, $session );
				}
				$session['tmp_file'] = $this->adopt_temp_file( (string) $download_result );
				$session['is_tmp']   = true;
			} elseif ( 'cli' === PHP_SAPI || ( defined( 'GEAR_ENGINE_TESTING' ) && GEAR_ENGINE_TESTING ) ) {
				$session['tmp_file'] = $feed_source;
				$session['is_tmp']   = false;
			} else {
				$err_msg                       = sprintf( '[%s] Invalid feed URL (only http/https URLs are allowed).', $source_name );
				$session['totals']['errors'][] = $err_msg;
				$this->update_feed_stat(
					$source_name,
					array(
						'last_synced'         => current_time( 'mysql' ),
						'scanned'             => 0,
						'inserted'            => 0,
						'updated'             => 0,
						'unchanged'           => 0,
						'skipped'             => 0,
						'marked_out_of_stock' => 0,
						'last_error'          => $err_msg,
					)
				);
				$session['feed_index']++;
				$session['offset']      = 0;
				$session['byte_offset'] = 0;
				if ( ! empty( $session['seen_eans_file'] ) && file_exists( (string) $session['seen_eans_file'] ) ) {
					@unlink( (string) $session['seen_eans_file'] ); // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
				}
				$session['seen_eans_file'] = '';
				return $this->finalize_chunk_response( $transient_key, $session );
			}
		}

		$stream_path = (string) $session['tmp_file'];
		if ( ! file_exists( $stream_path ) || ! is_readable( $stream_path ) ) {
			$err_msg                       = sprintf( '[%s] Feed file unreadable.', $source_name );
			$session['totals']['errors'][] = $err_msg;
			$session['feed_index']++;
			$session['tmp_file']    = '';
			$session['is_tmp']      = false;
			$session['offset']      = 0;
			$session['byte_offset'] = 0;
			if ( ! empty( $session['seen_eans_file'] ) && file_exists( (string) $session['seen_eans_file'] ) ) {
				@unlink( (string) $session['seen_eans_file'] ); // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
			}
			$session['seen_eans_file'] = '';
			return $this->finalize_chunk_response( $transient_key, $session );
		}

		$base_rules = $this->load_filter_rules();
		if ( ! empty( $session['override_rules'] ) ) {
			$base_rules = array_merge( $base_rules, $session['override_rules'] );
		}
		$feed_config = $this->resolve_feed_config( $source_name, $feed_source );
		$feed_rules  = $this->apply_feed_mode_to_rules( $base_rules, $feed_config );
		if ( empty( $feed_rules['feed_network'] ) ) {
			$feed_rules['feed_network'] = $this->resolve_feed_network( $source_name, $feed_source );
		}

		$global_max_writes = (int) ( $feed_rules['max_items_per_sync'] ?? 100 );
		$global_max_scan   = (int) ( $feed_rules['max_scan_items'] ?? 5000 );
		$total_writes_done = (int) $session['totals']['inserted'] + (int) $session['totals']['updated'];

		$effective_write_cap = $chunk_writes;
		if ( $global_max_writes > 0 ) {
			$remaining_writes    = max( 0, $global_max_writes - $total_writes_done );
			$effective_write_cap = min( $chunk_writes, $remaining_writes );
			if ( 0 === $remaining_writes ) {
				if ( $session['is_tmp'] && file_exists( $stream_path ) ) {
					@unlink( $stream_path ); // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
				}
				$session['feed_index'] = count( $session['queue'] );
				return $this->finalize_chunk_response( $transient_key, $session );
			}
		}

		$start_offset       = (int) $session['offset'];
		$effective_scan_cap = $start_offset + $chunk_scan;
		if ( $global_max_scan > 0 ) {
			$effective_scan_cap = min( $effective_scan_cap, $global_max_scan );
		}

		$feed_rules['start_offset']       = $start_offset;
		$feed_rules['byte_offset']        = max( 0, (int) ( $session['byte_offset'] ?? 0 ) );
		$feed_rules['max_items_per_sync'] = $effective_write_cap;
		$feed_rules['max_scan_items']     = $effective_scan_cap;
		$feed_rules['chunk_deadline']     = ( $time_budget > 0 ) ? ( microtime( true ) + $time_budget ) : 0.0;

		$chunk_report = array(
			'processed'    => 0,
			'inserted'     => 0,
			'updated'      => 0,
			'unchanged'    => 0,
			'skipped'      => 0,
			'feed_scanned' => $start_offset,
			'skip_reasons' => array(),
			'errors'       => array(),
		);

		$this->upscaler()->preload_ean_index();
		self::$bulk_syncing             = true;
		$this->current_seen_eans        = array();
		$this->cached_catalog_count     = null;
		$this->use_cached_catalog_count = true;

		if ( function_exists( 'wp_defer_term_counting' ) ) {
			wp_defer_term_counting( true );
		}
		if ( function_exists( 'wp_defer_comment_counting' ) ) {
			wp_defer_comment_counting( true );
		}

		try {
			$format = $this->detect_feed_format( $stream_path );
			if ( 'json' === $format ) {
				$this->stream_parse_json( $stream_path, $source_name, $feed_rules, $chunk_report );
			} else {
				$this->stream_parse_xml( $stream_path, $source_name, $feed_rules, $chunk_report );
			}
		} finally {
			$this->cached_catalog_count     = null;
			$this->use_cached_catalog_count = false;
			if ( function_exists( 'wp_defer_term_counting' ) ) {
				wp_defer_term_counting( false );
			}
			if ( function_exists( 'wp_defer_comment_counting' ) ) {
				wp_defer_comment_counting( false );
			}
			$this->flush_consumer_caches();
		}

		$new_offset = max( $start_offset, (int) ( $chunk_report['feed_scanned'] ?? $start_offset ) );
		$delta_scan = max( 0, $new_offset - $start_offset );

		if ( ! empty( $this->current_seen_eans ) ) {
			$seen_file = (string) ( $session['seen_eans_file'] ?? '' );
			if ( '' === $seen_file ) {
				$seen_file                 = $this->create_seen_eans_file();
				$session['seen_eans_file'] = $seen_file;
			}
			$this->append_seen_eans_to_file( $seen_file, $this->current_seen_eans );
		}

		$session['totals']['scanned']   += $delta_scan;
		$session['totals']['processed'] += (int) $chunk_report['processed'];
		$session['totals']['inserted']  += (int) $chunk_report['inserted'];
		$session['totals']['updated']   += (int) $chunk_report['updated'];
		$session['totals']['unchanged'] += (int) $chunk_report['unchanged'];
		$session['totals']['skipped']   += (int) $chunk_report['skipped'];
		foreach ( $chunk_report['skip_reasons'] as $r_key => $r_cnt ) {
			$session['totals']['skip_reasons'][ $r_key ] = ( $session['totals']['skip_reasons'][ $r_key ] ?? 0 ) + (int) $r_cnt;
		}
		foreach ( $chunk_report['errors'] as $err ) {
			$session['totals']['errors'][] = $err;
		}

		$session['feed_acc']['scanned']   += $delta_scan;
		$session['feed_acc']['inserted']  += (int) $chunk_report['inserted'];
		$session['feed_acc']['updated']   += (int) $chunk_report['updated'];
		$session['feed_acc']['unchanged'] += (int) $chunk_report['unchanged'];
		$session['feed_acc']['skipped']   += (int) $chunk_report['skipped'];
		$session['feed_acc']['errors']    += count( $chunk_report['errors'] );
		if ( ! empty( $chunk_report['errors'] ) ) {
			$session['feed_acc']['last_error'] = (string) end( $chunk_report['errors'] );
		}

		$total_writes_after = (int) $session['totals']['inserted'] + (int) $session['totals']['updated'];
		$global_writes_hit  = ( $global_max_writes > 0 && $total_writes_after >= $global_max_writes );
		$global_scan_hit    = ( $global_max_scan > 0 && $new_offset >= $global_max_scan );
		$chunk_paused       = ( ! empty( $chunk_report['scan_capped'] ) || ! empty( $chunk_report['batch_capped'] ) || ! empty( $chunk_report['time_capped'] ) ) && ! $global_writes_hit && ! $global_scan_hit && $delta_scan > 0;

		if ( $chunk_paused ) {
			$session['offset']      = $new_offset;
			$session['byte_offset'] = max( 0, (int) ( $chunk_report['byte_offset'] ?? 0 ) );
		} else {
			$feed_marked_oos = 0;
			$seen_file       = (string) ( $session['seen_eans_file'] ?? '' );
			$seen_eans       = '' !== $seen_file ? $this->read_seen_eans_from_file( $seen_file ) : array();
			$full_clean_pass = ( ! $global_scan_hit && ! $global_writes_hit && empty( $chunk_report['total_capped'] ) && 0 === (int) $session['feed_acc']['errors'] && ! empty( $seen_eans ) );
			if ( $full_clean_pass ) {
				$feed_marked_oos                           = $this->upscaler()->mark_missing_out_of_stock( $source_name, $seen_eans );
				$session['totals']['marked_out_of_stock'] += $feed_marked_oos;
				if ( $feed_marked_oos > 0 ) {
					$this->flush_consumer_caches();
				}
			}
			if ( '' !== $seen_file && file_exists( $seen_file ) ) {
				@unlink( $seen_file ); // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
			}

			$this->update_feed_stat(
				$source_name,
				array(
					'last_synced'         => current_time( 'mysql' ),
					'scanned'             => (int) $session['feed_acc']['scanned'],
					'inserted'            => (int) $session['feed_acc']['inserted'],
					'updated'             => (int) $session['feed_acc']['updated'],
					'unchanged'           => (int) $session['feed_acc']['unchanged'],
					'skipped'             => (int) $session['feed_acc']['skipped'],
					'marked_out_of_stock' => $feed_marked_oos,
					'last_error'          => (string) $session['feed_acc']['last_error'],
				)
			);

			if ( $session['is_tmp'] && file_exists( $stream_path ) ) {
				@unlink( $stream_path ); // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
			}

			if ( $global_writes_hit ) {
				$session['feed_index'] = count( $session['queue'] );
			} else {
				$session['feed_index']++;
			}
			$session['offset']         = 0;
			$session['byte_offset']    = 0;
			$session['tmp_file']       = '';
			$session['is_tmp']         = false;
			$session['seen_eans_file'] = '';
			$session['feed_acc']       = array( 'scanned' => 0, 'inserted' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'errors' => 0, 'last_error' => '' );
		}

		return $this->finalize_chunk_response( $transient_key, $session, $source_name );
		} finally {
			if ( $busy_acquired && '' !== $busy_key ) {
				delete_transient( $busy_key );
			}
		}
	}

	/**
	 * Build chunk response payload and finalize queue when all feeds have finished.
	 *
	 * @param string               $transient_key Transient key holding session state.
	 * @param array<string, mixed> $session       Updated session state.
	 * @param string               $active_feed   Name of the feed just processed.
	 * @return array<string, mixed>
	 */
	protected function finalize_chunk_response( string $transient_key, array $session, string $active_feed = '' ): array {
		$total_feeds = count( $session['queue'] );
		$done        = ( (int) $session['feed_index'] >= $total_feeds );

		if ( $done ) {
			delete_transient( $transient_key );
			$report = array_merge(
				$session['totals'],
				array(
					'time' => time(),
					'date' => current_time( 'mysql' ),
				)
			);
			update_option( 'gae_last_sync_report', $report, false );
			$this->release_lock();
			if ( function_exists( 'do_action' ) ) {
				do_action( 'gear_engine_sync_completed', $report );
			}
		} else {
			set_transient( $transient_key, $session, 900 );
		}

		$next_feed = $session['queue'][ (int) $session['feed_index'] ]['name'] ?? $active_feed;

		return array(
			'done'                => $done,
			'session_id'          => (string) $session['session_id'],
			'feed_name'           => $done ? $active_feed : (string) $next_feed,
			'feed_index'          => min( (int) $session['feed_index'] + ( $done ? 0 : 1 ), $total_feeds ),
			'total_feeds'         => $total_feeds,
			'feed_offset'         => (int) $session['offset'],
			'scanned'             => (int) $session['totals']['scanned'],
			'processed'           => (int) $session['totals']['processed'],
			'inserted'            => (int) $session['totals']['inserted'],
			'updated'             => (int) $session['totals']['updated'],
			'unchanged'           => (int) $session['totals']['unchanged'],
			'skipped'             => (int) $session['totals']['skipped'],
			'marked_out_of_stock' => (int) $session['totals']['marked_out_of_stock'],
			'total_products'      => $this->get_catalog_product_count(),
			'errors'              => $session['totals']['errors'],
			'report'              => $done ? $session['totals'] : null,
		);
	}

	public function get_catalog_product_count(): int {
		global $wpdb;

		if ( isset( $wpdb ) && is_object( $wpdb ) && method_exists( $wpdb, 'get_var' ) && method_exists( $wpdb, 'prepare' ) && ! empty( $wpdb->posts ) && ! empty( $wpdb->postmeta ) ) {
			$count = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p
					LEFT JOIN {$wpdb->postmeta} pm ON (p.ID = pm.post_id AND pm.meta_key = %s)
					WHERE p.post_type = %s AND p.post_status = 'publish'
					AND (pm.meta_value IS NULL OR pm.meta_value != '0')",
					Gear_Engine_CPT::META_IN_STOCK,
					Gear_Engine_CPT::POST_TYPE
				)
			);
			return (int) $count;
		}
		if ( isset( $GLOBALS['wp_posts'] ) && is_array( $GLOBALS['wp_posts'] ) ) {
			$count = 0;
			foreach ( $GLOBALS['wp_posts'] as $post ) {
				$pt  = is_object( $post ) ? ( $post->post_type ?? '' ) : ( $post['post_type'] ?? '' );
				$ps  = is_object( $post ) ? ( $post->post_status ?? 'publish' ) : ( $post['post_status'] ?? 'publish' );
				$pid = is_object( $post ) ? (int) ( $post->ID ?? 0 ) : (int) ( $post['ID'] ?? 0 );
				if ( $pt !== Gear_Engine_CPT::POST_TYPE || 'publish' !== $ps ) {
					continue;
				}
				if ( isset( $GLOBALS['wp_postmeta'][ $pid ][ Gear_Engine_CPT::META_IN_STOCK ] ) ) {
					$stock = $GLOBALS['wp_postmeta'][ $pid ][ Gear_Engine_CPT::META_IN_STOCK ];
					if ( '0' === $stock || 0 === $stock || false === $stock ) {
						continue;
					}
				}
				$count++;
			}
			return $count;
		}
		if ( function_exists( 'wp_count_posts' ) ) {
			$counts = wp_count_posts( Gear_Engine_CPT::POST_TYPE );
			return (int) ( $counts->publish ?? 0 );
		}
		return 0;
	}

	/**
	 * Load and normalize pre-filtering criteria from WordPress settings.
	 *
	 * @return array<string, mixed>
	 */
	public function load_filter_rules(): array {
		return array(
			'max_items_per_sync' => (int) get_option( 'gae_max_items_per_sync', 100 ),
			'max_total_products' => (int) get_option( 'gae_max_total_products', 2500 ),
			'max_scan_items'     => (int) get_option( 'gae_max_scan_items', 5000 ),
			'min_price'          => (float) get_option( 'gae_min_price', 0 ),
			'max_price'          => (float) get_option( 'gae_max_price', 0 ),
			'min_discount_pct'   => (float) get_option( 'gae_min_discount_pct', 0 ),
			'only_in_stock'      => (bool) get_option( 'gae_only_in_stock', false ),
			'allowed_categories' => $this->parse_delimited_list( (string) get_option( 'gae_allowed_categories', '' ) ),
			'allowed_merchants'  => $this->parse_delimited_list( (string) get_option( 'gae_allowed_merchants', '' ) ),
			'excluded_merchants' => $this->parse_delimited_list( (string) get_option( 'gae_excluded_merchants', '' ) ),
			'excluded_keywords'  => $this->parse_delimited_list( (string) get_option( 'gae_excluded_keywords', '' ) ),
			'required_keywords'  => $this->parse_delimited_list( (string) get_option( 'gae_required_keywords', '' ) ),
		);
	}

	/**
	 * Parse comma/newline-delimited text into an array of lowercase trimmed strings.
	 *
	 * @param string $raw_text Input string.
	 * @return string[]
	 */
	public function parse_delimited_list( string $raw_text ): array {
		if ( empty( $raw_text ) ) {
			return array();
		}

		$items = preg_split( '/[\r\n,]+/', $raw_text );
		if ( ! is_array( $items ) ) {
			return array();
		}

		$cleaned = array();
		foreach ( $items as $item ) {
			$val = mb_strtolower( trim( $item ), 'UTF-8' );
			if ( '' !== $val ) {
				$cleaned[] = $val;
			}
		}

		return array_unique( $cleaned );
	}

	/**
	 * Process a single feed (either remote URL or local file path).
	 *
	 * Uses streaming to disk to avoid buffering massive feeds into PHP memory.
	 *
	 * @param string               $source_name  Feed label (Adtraction/TradeTracker).
	 * @param string               $feed_source  URL or file path.
	 * @param array<string, mixed> $filter_rules Pre-filter rules.
	 * @param array<string, mixed> $report       Reference to sync report.
	 * @return void
	 */
	public function process_feed( string $source_name, string $feed_source, array $filter_rules, array &$report ): void {
		$tmp_file = '';

		// If feed is a remote HTTP/HTTPS URL, stream it to a temporary file.
		if ( preg_match( '#^https?://#i', $feed_source ) ) {
			$download_result = $this->stream_remote_feed_to_file( $feed_source );
			if ( is_wp_error( $download_result ) ) {
				$report['errors'][] = sprintf( '[%s] Download failed: %s', $source_name, $download_result->get_error_message() );
				return;
			} elseif ( ! $download_result || ! file_exists( $download_result ) ) {
				$report['errors'][] = sprintf( '[%s] Failed to download remote feed from: %s', $source_name, $feed_source );
				return;
			}
			$tmp_file    = $download_result;
			$stream_path = $tmp_file;
		} elseif ( 'cli' === PHP_SAPI || ( defined( 'GEAR_ENGINE_TESTING' ) && GEAR_ENGINE_TESTING ) ) {
			$stream_path = $feed_source;
		} else {
			$report['errors'][] = sprintf( '[%s] Invalid feed URL (only http/https URLs are allowed).', $source_name );
			return;
		}

		if ( ! file_exists( $stream_path ) || ! is_readable( $stream_path ) ) {
			$report['errors'][] = sprintf( '[%s] Feed file is unreadable: %s', $source_name, $stream_path );
			if ( $tmp_file && file_exists( $tmp_file ) ) {
				@unlink( $tmp_file ); // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
			}
			return;
		}

		// Detect whether feed is JSON or XML format and stream-parse accordingly.
		$format = $this->detect_feed_format( $stream_path );
		if ( 'json' === $format ) {
			$this->stream_parse_json( $stream_path, $source_name, $filter_rules, $report );
		} else {
			$this->stream_parse_xml( $stream_path, $source_name, $filter_rules, $report );
		}

		// Clean up temporary download file.
		if ( $tmp_file && file_exists( $tmp_file ) ) {
			@unlink( $tmp_file ); // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
		}
	}

	/**
	 * Check if file has GZIP compression header (\x1f\x8b).
	 *
	 * @param string $file_path Local file path.
	 * @return bool True if gzipped.
	 */
	public function is_gzipped( string $file_path ): bool {
		$handle = @fopen( $file_path, 'rb' ); // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
		if ( ! $handle ) {
			return false;
		}
		$magic = fread( $handle, 2 );
		fclose( $handle );
		return ( "\x1f\x8b" === $magic );
	}

	/**
	 * Detect whether the feed file content is JSON or XML.
	 *
	 * Supports plain or gzip-compressed files.
	 *
	 * @param string $file_path Local feed file path.
	 * @return string 'json' or 'xml'
	 */
	public function detect_feed_format( string $file_path ): string {
		$stream_uri = $this->is_gzipped( $file_path ) ? 'compress.zlib://' . $file_path : $file_path;
		$handle     = @fopen( $stream_uri, 'r' ); // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
		if ( ! $handle ) {
			return 'xml';
		}

		$sample = fread( $handle, 2048 );
		fclose( $handle );

		if ( false === $sample || '' === trim( $sample ) ) {
			return 'xml';
		}

		$sample_trimmed = ltrim( $sample );

		// JSON files begin with '{' (object) or '[' (array).
		if ( in_array( $sample_trimmed[0], array( '{', '[' ), true ) ) {
			return 'json';
		}

		return 'xml';
	}

	/**
	 * Stream remote feed directly into a temporary file on disk using download_url or wp_remote_get.
	 *
	 * Uses streaming to disk chunk by chunk to avoid buffering massive feeds into PHP memory.
	 *
	 * @param string $url Remote feed URL.
	 * @return string|\WP_Error Path to temporary file or WP_Error on failure.
	 */
	protected function stream_remote_feed_to_file( string $url ) {
		// Clean and normalize URL (decode &amp;, trim whitespace, and downgrade Adtraction zip=1 to zip=0).
		$url = self::normalize_feed_url( $url );

		$cooldown_key = 'gear_engine_feed_429_' . md5( $url );
		if ( function_exists( 'get_transient' ) ) {
			$cooldown_until = (int) get_transient( $cooldown_key );
			if ( $cooldown_until > time() ) {
				$mins_left = max( 1, (int) ceil( ( $cooldown_until - time() ) / 60 ) );
				return new \WP_Error(
					'gae_http_429_cooldown',
					sprintf(
						/* translators: %d: minutes remaining in cooldown */
						__( 'Rate-limited (HTTP 429) — paused for %d more min before retrying.', 'gear-engine' ),
						$mins_left
					)
				);
			}
		}

		// Perform a single safe streaming request directly to disk (avoids double-hitting 429/slow servers).
		$tmp_file = $this->get_sync_temp_dir() . DIRECTORY_SEPARATOR . 'gae_feed_' . substr( md5( uniqid( '', true ) ), 0, 16 ) . '.tmp';
		if ( false === @file_put_contents( $tmp_file, '' ) ) { // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
			$tmp_file = function_exists( 'wp_tempnam' ) ? wp_tempnam( 'gae_feed_' ) : tempnam( sys_get_temp_dir(), 'gae_feed_' );
		}
		if ( ! $tmp_file ) {
			return new \WP_Error( 'gae_tmp_failed', __( 'Unable to create local temporary file for feed streaming.', 'gear-engine' ) );
		}

		$timeout = (int) ( function_exists( 'apply_filters' ) ? apply_filters( 'gear_engine_http_timeout', 120, $url ) : 120 );
		$timeout = max( 15, min( 300, $timeout ) );
		$args    = array(
			'timeout'    => $timeout,
			'stream'     => true,
			'filename'   => $tmp_file,
			'sslverify'  => (bool) ( function_exists( 'apply_filters' ) ? apply_filters( 'gear_engine_http_sslverify', true, $url ) : true ),
			'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
		);
		$response = function_exists( 'wp_safe_remote_get' ) ? wp_safe_remote_get( $url, $args ) : wp_remote_get( $url, $args );

		if ( is_wp_error( $response ) ) {
			if ( file_exists( $tmp_file ) ) {
				@unlink( $tmp_file ); // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
			}
			return $response;
		}

		$status_code = wp_remote_retrieve_response_code( $response );
		if ( 200 !== (int) $status_code ) {
			if ( file_exists( $tmp_file ) ) {
				@unlink( $tmp_file ); // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
			}
			if ( 429 === (int) $status_code ) {
				$retry_after = function_exists( 'wp_remote_retrieve_header' ) ? (int) wp_remote_retrieve_header( $response, 'retry-after' ) : 0;
				$cooldown_sec = ( $retry_after >= 60 && $retry_after <= 3600 ) ? $retry_after : 600;
				if ( function_exists( 'set_transient' ) ) {
					set_transient( $cooldown_key, time() + $cooldown_sec, $cooldown_sec );
				}
				return new \WP_Error(
					'gae_http_429',
					sprintf(
						/* translators: %d: cooldown duration in minutes */
						__( 'Remote feed rate-limited (HTTP 429). Paused for %d min to let the server recover.', 'gear-engine' ),
						max( 1, (int) ceil( $cooldown_sec / 60 ) )
					)
				);
			}
			return new \WP_Error( 'gae_http_error', sprintf( 'Remote feed returned HTTP %d', $status_code ) );
		}

		if ( ! file_exists( $tmp_file ) || filesize( $tmp_file ) === 0 ) {
			if ( file_exists( $tmp_file ) ) {
				@unlink( $tmp_file ); // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
			}
			return new \WP_Error( 'gae_empty_feed', __( 'Remote feed returned empty response body.', 'gear-engine' ) );
		}

		$sig_handle = @fopen( $tmp_file, 'rb' ); // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_read_fopen
		if ( $sig_handle ) {
			$magic4 = (string) fread( $sig_handle, 4 );
			fclose( $sig_handle );
			if ( "PK\x03\x04" === $magic4 ) {
				@unlink( $tmp_file ); // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
				return new \WP_Error( 'gae_zip_unsupported', __( 'Remote feed returned a .zip archive, which is not supported directly. Use an uncompressed XML/JSON or GZIP (.gz) feed URL (e.g. zip=0).', 'gear-engine' ) );
			}
		}

		return $tmp_file;
	}

	public function file_sample( string $file_path, int $length = 240 ): string {
		$uri    = $this->is_gzipped( $file_path ) ? 'compress.zlib://' . $file_path : $file_path;
		$handle = @fopen( $uri, 'r' ); // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_read_fopen
		if ( ! $handle ) {
			return '(unreadable)';
		}
		$raw = (string) fread( $handle, $length );
		fclose( $handle );

		$clean = trim( sanitize_text_field( preg_replace( '/\s+/', ' ', $raw ) ) );
		if ( '' === $clean ) {
			$raw_handle = @fopen( $file_path, 'rb' ); // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_read_fopen
			$raw_head   = $raw_handle ? (string) fread( $raw_handle, 48 ) : '';
			if ( $raw_handle ) {
				fclose( $raw_handle );
			}
			return sprintf(
				'(no readable feed text via %1$s; stored file starts with hex %2$s, size %3$d bytes)',
				$uri === $file_path ? 'direct read' : 'zlib decompression',
				substr( (string) bin2hex( $raw_head ), 0, 32 ),
				(int) @filesize( $file_path )
			);
		}
		return $clean;
	}

	/**
	 * Stream-parse an XML file using XMLReader.
	 *
	 * Iterates over product/item elements, applies pre-filters, and upserts into database.
	 *
	 * @param string               $file_path    Local XML file path.
	 * @param string               $source_name  Source identifier.
	 * @param array<string, mixed> $filter_rules Pre-filter rules.
	 * @param array<string, mixed> $report       Reference to report.
	 * @return void
	 */
	public function stream_parse_xml( string $file_path, string $source_name, array $filter_rules, array &$report ): void {
		libxml_use_internal_errors( true );
		$reader = new \XMLReader();

		$open_uri = $this->is_gzipped( $file_path ) ? 'compress.zlib://' . $file_path : $file_path;

		// Open XMLReader with libxml flags to ignore errors and preserve memory.
		if ( ! $reader->open( $open_uri, 'UTF-8', LIBXML_NONET | LIBXML_NOBLANKS ) ) {
			$report['errors'][] = sprintf( '[%s] XMLReader unable to open file: %s', $source_name, $file_path );
			libxml_clear_errors();
			return;
		}

		$batch_counter          = 0;
		$feed_scanned           = 0;
		$start_offset           = max( 0, (int) ( $filter_rules['start_offset'] ?? 0 ) );
		$report['feed_scanned'] = $start_offset;
		$max_limit              = (int) ( $filter_rules['max_items_per_sync'] ?? 100 );
		$max_scan               = (int) ( $filter_rules['max_scan_items'] ?? 5000 );
		$chunk_deadline         = (float) ( $filter_rules['chunk_deadline'] ?? 0.0 );

		// Stream through the XML node by node.
		$has_node = $reader->read();
		while ( $has_node ) {
			if ( $max_scan > 0 && $feed_scanned >= $max_scan ) {
				$report['scan_capped'] = true;
				break;
			}

			// Look for product/item node elements.
			if ( \XMLReader::ELEMENT === $reader->nodeType && in_array( strtolower( $reader->localName ), array( 'product', 'item', 'article' ), true ) ) {
				$feed_scanned++;
				if ( $feed_scanned <= $start_offset ) {
					// Skip the entire element subtree without descending into child nodes.
					$has_node = $reader->next();
					continue;
				}
				if ( $max_limit > 0 && ( $report['inserted'] + $report['updated'] ) >= $max_limit ) {
					$report['batch_capped'] = true;
					break;
				}
				$report['feed_scanned'] = $feed_scanned;

				// Extract outer XML for this node into SimpleXMLElement.
				$raw_node_xml = $reader->readOuterXml();
				$xml_element  = false;

				if ( ! empty( $raw_node_xml ) ) {
					$xml_element = simplexml_load_string( $raw_node_xml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOBLANKS );
				}

				if ( ! $xml_element ) {
					// Fallback to DOM import if readOuterXml is unavailable.
					$doc  = new \DOMDocument( '1.0', 'UTF-8' );
					$node = $reader->expand();
					if ( $node ) {
						$node = $doc->importNode( $node, true );
						$doc->appendChild( $node );
						$xml_element = simplexml_import_dom( $doc );
					}
				}

				if ( ! $xml_element ) {
					$has_node = $reader->next();
					continue;
				}

				// Extract normalized item data.
				$item = $this->extract_item_data( $xml_element, $source_name, (string) ( $filter_rules['feed_network'] ?? '' ) );

				$this->process_single_item( $item, $filter_rules, $report, $batch_counter );

				unset( $xml_element, $node, $item );

				if ( $chunk_deadline > 0 && microtime( true ) >= $chunk_deadline ) {
					$report['time_capped'] = true;
					break;
				}

				// Advance past the entire product element subtree without descending into child tags.
				$has_node = $reader->next();
				continue;
			}

			$has_node = $reader->read();
		}

		$reader->close();
		libxml_clear_errors();

		if ( 0 === $feed_scanned ) {
			$report['errors'][] = sprintf(
				'[%1$s] Feed opened but no <product>/<item>/<article> elements were found (0 nodes scanned). First bytes: %2$s',
				$source_name,
				$this->file_sample( $file_path )
			);
		}
	}

	/**
	 * Stream-parse a JSON feed file.
	 *
	 * Supports standard JSON containers ({"products": [...]}, {"items": [...]}, [{...}])
	 * and Line-Delimited JSON (NDJSON) with O(1) memory usage.
	 *
	 * @param string               $file_path    Local JSON file path.
	 * @param string               $source_name  Feed source label.
	 * @param array<string, mixed> $filter_rules Pre-filter rules.
	 * @param array<string, mixed> $report       Reference to report.
	 * @return void
	 */
	public function stream_parse_json( string $file_path, string $source_name, array $filter_rules, array &$report ): void {
		$is_gzipped = $this->is_gzipped( $file_path );
		$open_uri   = $is_gzipped ? 'compress.zlib://' . $file_path : $file_path;
		$handle     = @fopen( $open_uri, 'r' ); // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
		if ( ! $handle ) {
			$report['errors'][] = sprintf( '[%s] Unable to open JSON feed file: %s', $source_name, $file_path );
			return;
		}

		$batch_counter          = 0;
		$feed_scanned           = 0;
		$start_offset           = max( 0, (int) ( $filter_rules['start_offset'] ?? 0 ) );
		$byte_offset            = ( ! $is_gzipped && ! empty( $filter_rules['byte_offset'] ) ) ? max( 0, (int) $filter_rules['byte_offset'] ) : 0;
		$report['feed_scanned'] = $start_offset;
		$report['byte_offset']  = $byte_offset;
		$max_limit              = (int) ( $filter_rules['max_items_per_sync'] ?? 100 );
		$max_scan               = (int) ( $filter_rules['max_scan_items'] ?? 5000 );
		$chunk_deadline         = (float) ( $filter_rules['chunk_deadline'] ?? 0.0 );
		$depth                  = 0;
		$buffer                 = '';
		$in_string              = false;
		$escape                 = false;
		$in_array               = false;

		// Check if feed is formatted as NDJSON (JSON Lines).
		$first_line = fgets( $handle );
		$is_ndjson  = false;
		if ( false !== $first_line ) {
			$trimmed = trim( $first_line );
			if ( ! empty( $trimmed ) && '{' === $trimmed[0] && '}' === $trimmed[ strlen( $trimmed ) - 1 ] ) {
				$decoded = json_decode( $trimmed, true );
				if ( is_array( $decoded ) && ( isset( $decoded['ean'] ) || isset( $decoded['name'] ) || isset( $decoded['title'] ) || isset( $decoded['price'] ) || isset( $decoded['sku'] ) ) ) {
					$is_ndjson = true;
				}
			}
		}
		rewind( $handle );

		if ( $is_ndjson ) {
			if ( $byte_offset > 0 && 0 === fseek( $handle, $byte_offset ) ) {
				$feed_scanned = $start_offset;
			}
			while ( true ) {
				$line_start_pos = $is_gzipped ? 0 : (int) ftell( $handle );
				$line           = fgets( $handle );
				if ( false === $line ) {
					break;
				}
				if ( $max_scan > 0 && $feed_scanned >= $max_scan ) {
					$report['scan_capped'] = true;
					if ( ! $is_gzipped ) {
						$report['byte_offset'] = $line_start_pos;
					}
					break;
				}
				$line = trim( $line );
				if ( empty( $line ) ) {
					continue;
				}
				if ( $feed_scanned < $start_offset && '{' === $line[0] && '}' === $line[ strlen( $line ) - 1 ] ) {
					$feed_scanned++;
					if ( ! $is_gzipped ) {
						$report['byte_offset'] = (int) ftell( $handle );
					}
					continue;
				}
				$raw = json_decode( $line, true );
				if ( is_array( $raw ) ) {
					$feed_scanned++;
					if ( $feed_scanned <= $start_offset ) {
						if ( ! $is_gzipped ) {
							$report['byte_offset'] = (int) ftell( $handle );
						}
						continue;
					}
					if ( $max_limit > 0 && ( $report['inserted'] + $report['updated'] ) >= $max_limit ) {
						$report['batch_capped'] = true;
						$report['feed_scanned'] = $feed_scanned - 1;
						if ( ! $is_gzipped ) {
							$report['byte_offset'] = $line_start_pos;
						}
						break;
					}
					$report['feed_scanned'] = $feed_scanned;
					$item = $this->extract_json_item_data( $raw, $source_name, (string) ( $filter_rules['feed_network'] ?? '' ) );
					$this->process_single_item( $item, $filter_rules, $report, $batch_counter );
					if ( ! $is_gzipped ) {
						$report['byte_offset'] = (int) ftell( $handle );
					}
					if ( $chunk_deadline > 0 && microtime( true ) >= $chunk_deadline ) {
						$report['time_capped'] = true;
						break;
					}
				}
			}
		} else {
			// Streaming parser for standard JSON array / object container.
			if ( $byte_offset > 0 && 0 === fseek( $handle, $byte_offset ) ) {
				$in_array     = true;
				$depth        = 0;
				$in_string    = false;
				$escape       = false;
				$feed_scanned = $start_offset;
			}
			$skip_current_object = false;
			$obj_start_pos       = 0;
			while ( true ) {
				$chunk_base_pos = $is_gzipped ? 0 : (int) ftell( $handle );
				$chunk          = fread( $handle, 8192 );
				if ( false === $chunk || strlen( $chunk ) === 0 ) {
					break;
				}
				if ( $max_scan > 0 && $feed_scanned >= $max_scan ) {
					$report['scan_capped'] = true;
					break;
				}
				$len = strlen( $chunk );
				for ( $i = 0; $i < $len; $i++ ) {
					$c = $chunk[ $i ];

					if ( $in_string ) {
						if ( $in_array && $depth > 0 && ! $skip_current_object ) {
							$buffer .= $c;
						}
						if ( $escape ) {
							$escape = false;
						} elseif ( '\\' === $c ) {
							$escape = true;
						} elseif ( '"' === $c ) {
							$in_string = false;
						}
					} else {
						if ( '"' === $c ) {
							$in_string = true;
							if ( $in_array && $depth > 0 && ! $skip_current_object ) {
								$buffer .= $c;
							}
						} elseif ( '[' === $c ) {
							// Nested arrays inside an item object must be buffered verbatim;
							// only the container-level array toggles the in_array state.
							if ( $in_array && $depth > 0 ) {
								if ( ! $skip_current_object ) {
									$buffer .= $c;
								}
							} else {
								$in_array = true;
							}
						} elseif ( ']' === $c ) {
							if ( $in_array && $depth > 0 ) {
								if ( ! $skip_current_object ) {
									$buffer .= $c;
								}
							} else {
								$in_array = false;
							}
						} elseif ( '{' === $c && $in_array ) {
							if ( 0 === $depth ) {
								$skip_current_object = ( $feed_scanned < $start_offset );
								$obj_start_pos       = $is_gzipped ? 0 : ( $chunk_base_pos + $i );
							}
							$depth++;
							if ( ! $skip_current_object ) {
								$buffer .= $c;
							}
						} elseif ( '}' === $c && $in_array ) {
							$depth--;
							if ( ! $skip_current_object ) {
								$buffer .= $c;
							}
							if ( 0 === $depth ) {
								$obj_end_pos = $is_gzipped ? 0 : ( $chunk_base_pos + $i + 1 );
								if ( $skip_current_object ) {
									$feed_scanned++;
									$skip_current_object = false;
									$buffer              = '';
									if ( ! $is_gzipped ) {
										$report['byte_offset'] = $obj_end_pos;
									}
									continue;
								}
								if ( ! empty( $buffer ) ) {
									$raw = json_decode( $buffer, true );
									if ( is_array( $raw ) ) {
										$feed_scanned++;
										if ( $feed_scanned <= $start_offset ) {
											$buffer = '';
											if ( ! $is_gzipped ) {
												$report['byte_offset'] = $obj_end_pos;
											}
											continue;
										}
										if ( $max_limit > 0 && ( $report['inserted'] + $report['updated'] ) >= $max_limit ) {
											$report['batch_capped'] = true;
											$report['feed_scanned'] = $feed_scanned - 1;
											if ( ! $is_gzipped && $obj_start_pos > 0 ) {
												$report['byte_offset'] = $obj_start_pos;
											}
											break 2;
										}
										$report['feed_scanned'] = $feed_scanned;
										$item = $this->extract_json_item_data( $raw, $source_name, (string) ( $filter_rules['feed_network'] ?? '' ) );
										$this->process_single_item( $item, $filter_rules, $report, $batch_counter );
										if ( ! $is_gzipped ) {
											$report['byte_offset'] = $obj_end_pos;
										}
										if ( $chunk_deadline > 0 && microtime( true ) >= $chunk_deadline ) {
											$report['time_capped'] = true;
											$buffer                = '';
											break 2;
										}
									}
									$buffer = '';
								}
							}
						} elseif ( $in_array && $depth > 0 && ! $skip_current_object ) {
							$buffer .= $c;
						}
					}
				}
			}
		}

		fclose( $handle );

		if ( 0 === $feed_scanned ) {
			$report['errors'][] = sprintf(
				'[%1$s] JSON feed opened but no item objects were recognised (0 nodes scanned). First bytes: %2$s',
				$source_name,
				$this->file_sample( $file_path )
			);
		}
	}

	/**
	 * Process a single extracted item through pre-filters and database upsert.
	 *
	 * @param array<string, mixed> $item          Normalized product record.
	 * @param array<string, mixed> $filter_rules  Pre-filter criteria.
	 * @param array<string, mixed> $report        Reference to sync report.
	 * @param int                  $batch_counter Reference to batch counter.
	 * @return void
	 */
	public function process_single_item( array $item, array $filter_rules, array &$report, int &$batch_counter ): void {
		if ( ! empty( $filter_rules['item_callback'] ) && is_callable( $filter_rules['item_callback'] ) ) {
			call_user_func_array( $filter_rules['item_callback'], array( $item, $filter_rules, &$report ) );
			return;
		}

		$seen_ean = (string) ( $item['ean'] ?? '' );
		if ( '' !== $seen_ean ) {
			$this->current_seen_eans[ $seen_ean ] = true;
		}
		$report['processed']++;
		$batch_counter++;

		// Apply pre-filters in-memory BEFORE touching the database. Filters gate
		// new intake only: a product already in the catalog is always refreshed,
		// so stale prices cannot survive because a rule stopped matching.
		$skip_reason = '';
		if ( ! $this->passes_pre_filters( $item, $filter_rules, $skip_reason )
			&& ! $this->upscaler()->product_exists( (string) ( $item['ean'] ?? '' ), (string) ( $item['source'] ?? '' ) ) ) {
			$report['skipped']++;
			if ( ! empty( $skip_reason ) ) {
				$report['skip_reasons'][ $skip_reason ] = ( $report['skip_reasons'][ $skip_reason ] ?? 0 ) + 1;
			}
			// Clean up memory cache periodically in batches even when items are filtered/skipped.
			if ( $batch_counter >= self::BATCH_SIZE ) {
				$this->clear_batch_memory( false );
				$batch_counter = 0;
			}
			return;
		}

		// Check total catalog product limit before inserting a brand new product.
		$max_total_limit = (int) ( $filter_rules['max_total_products'] ?? 0 );
		if ( $max_total_limit > 0 ) {
			if ( $this->use_cached_catalog_count ) {
				if ( null === $this->cached_catalog_count ) {
					$this->cached_catalog_count = $this->get_catalog_product_count();
				}
				$catalog_count = $this->cached_catalog_count;
			} else {
				$catalog_count = $this->get_catalog_product_count();
			}
			$at_catalog_cap = ( $catalog_count >= $max_total_limit );
		} else {
			$at_catalog_cap = false;
		}

		// Upsert product into WordPress database based on (EAN, feed source) deduplication key.
		$result = $this->upsert_product( $item, $at_catalog_cap );
		if ( 'inserted' === $result ) {
			$report['inserted']++;
			if ( $this->use_cached_catalog_count && null !== $this->cached_catalog_count ) {
				$this->cached_catalog_count++;
			}
		} elseif ( 'updated' === $result ) {
			$report['updated']++;
		} elseif ( 'unchanged' === $result ) {
			// Seen in the feed but no field changed: cheap, and not counted as work.
			$report['unchanged'] = ( $report['unchanged'] ?? 0 ) + 1;
		} elseif ( 'catalog_capped' === $result ) {
			$report['skipped']++;
			$report['total_capped'] = true;
			$report['skip_reasons']['Catalog limit reached'] = ( $report['skip_reasons']['Catalog limit reached'] ?? 0 ) + 1;
		} else {
			$report['skipped']++;
		}

		// Clean up memory cache periodically in batches.
		if ( $batch_counter >= self::BATCH_SIZE ) {
			$this->clear_batch_memory();
			$batch_counter = 0;
		}
	}

	/**
	 * Return true when a feed property/attribute key is pure catalog metadata (not a technical spec).
	 *
	 * @param string $key Raw attribute or property key.
	 * @return bool
	 */
	protected function is_metadata_spec_key( string $key ): bool {
		$normalized = (string) preg_replace( '/[^a-z0-9]/', '', strtolower( $key ) );
		if ( '' === $normalized ) {
			return true;
		}
		static $skip_keys = array(
			'id',
			'sku',
			'ean',
			'gtin',
			'mpn',
			'url',
			'link',
			'producturl',
			'trackingurl',
			'originallink',
			'deeplink',
			'image',
			'imageurl',
			'imageurllarge',
			'imagelink',
			'price',
			'fromprice',
			'regularprice',
			'oldprice',
			'saleprice',
			'currentprice',
			'previousprice',
			'currency',
			'stock',
			'instock',
			'availability',
			'quantity',
			'brand',
			'manufacturer',
			'merchant',
			'merchantname',
			'programname',
			'shop',
			'shopname',
			'category',
			'categorypath',
			'categoryname',
			'producttype',
			'googleproductcategory',
			'deliverytime',
			'delivery',
			'shipping',
			'shippingcost',
			'color',
			'colour',
			'size',
			'gender',
			'agegroup',
			'condition',
			'title',
			'name',
			'description',
			'longdescription',
			'summary',
			'desc',
			'content',
		);
		return in_array( $normalized, $skip_keys, true );
	}

	/**
	 * Append unique, non-URL technical spec/description fragments to the base description.
	 *
	 * Leaves $base_description completely unchanged when no new spec text is found.
	 *
	 * @param string   $base_description Primary feed description.
	 * @param string[] $extra_parts      Extra text/property fragments.
	 * @return string
	 */
	protected function append_extra_spec_text( string $base_description, array $extra_parts ): string {
		if ( empty( $extra_parts ) ) {
			return $base_description;
		}

		$base_trim  = trim( $base_description );
		$base_lower = function_exists( 'mb_strtolower' ) ? mb_strtolower( $base_trim, 'UTF-8' ) : strtolower( $base_trim );
		$unique     = array();
		$seen_lower = array();
		$appended   = 0;
		$max_len    = 1500;

		foreach ( $extra_parts as $raw_part ) {
			$part = trim( (string) $raw_part );
			if ( '' === $part || 1 === preg_match( '#^https?://#i', $part ) ) {
				continue;
			}
			$part_lower = function_exists( 'mb_strtolower' ) ? mb_strtolower( $part, 'UTF-8' ) : strtolower( $part );
			if ( isset( $seen_lower[ $part_lower ] ) ) {
				continue;
			}
			if ( '' !== $base_lower && false !== strpos( $base_lower, $part_lower ) ) {
				continue;
			}
			$part_len = strlen( $part );
			if ( $appended + $part_len > $max_len ) {
				$remaining = $max_len - $appended;
				if ( $remaining < 20 ) {
					break;
				}
				$part = substr( $part, 0, $remaining );
			}
			$seen_lower[ $part_lower ] = true;
			$unique[]                  = $part;
			$appended                 += strlen( $part ) + 1;
		}

		if ( empty( $unique ) ) {
			return $base_description;
		}

		return ( '' !== $base_trim ? $base_trim . "\n" : '' ) . implode( "\n", $unique );
	}

	/**
	 * Extract and normalize product data from JSON arrays or objects.
	 *
	 * @param array<string, mixed> $raw          Raw product data from JSON.
	 * @param string               $source_name  Feed source label.
	 * @param string               $feed_network Optional network preset ('Adtraction', 'TradeTracker', 'TradeDoubler', 'Addrevenue', 'Generic').
	 * @return array<string, mixed> Normalized product record.
	 */
	public function extract_json_item_data( array $raw, string $source_name, string $feed_network = '' ): array {
		$find_key = static function( array $keys ) use ( $raw ): string {
			foreach ( $keys as $k ) {
				if ( isset( $raw[ $k ] ) && is_scalar( $raw[ $k ] ) && '' !== trim( (string) $raw[ $k ] ) ) {
					return trim( (string) $raw[ $k ] );
				}
				$lower = strtolower( $k );
				foreach ( $raw as $rk => $rv ) {
					if ( strtolower( (string) $rk ) === $lower && is_scalar( $rv ) && '' !== trim( (string) $rv ) ) {
						return trim( (string) $rv );
					}
				}
			}
			return '';
		};

		// Scalar reader for nested objects such as {"url": "..."} or {"value": "...", "currency": "..."}.
		$json_value = static function( $value ): string {
			if ( is_scalar( $value ) ) {
				return trim( (string) $value );
			}
			if ( is_array( $value ) ) {
				foreach ( array( 'url', 'imageUrl', 'image_url', 'value', 'amount' ) as $k ) {
					if ( isset( $value[ $k ] ) && is_scalar( $value[ $k ] ) && '' !== trim( (string) $value[ $k ] ) ) {
						return trim( (string) $value[ $k ] );
					}
				}
			}
			return '';
		};

		// TradeDoubler-style JSON nests price, link, availability and program data inside
		// offers[]. Pick the cheapest priced offer as the nested source object.
		$offer = array();
		if ( isset( $raw['offers'] ) && is_array( $raw['offers'] ) && ! empty( $raw['offers'] ) ) {
			$best       = null;
			$best_price = null;
			foreach ( $raw['offers'] as $cand_offer ) {
				if ( ! is_array( $cand_offer ) ) {
					continue;
				}
				$cand_price = $this->json_offer_price( $cand_offer );
				if ( null === $best ) {
					$best       = $cand_offer;
					$best_price = $cand_price;
				} elseif ( $cand_price > 0 && ( null === $best_price || $best_price <= 0 || $cand_price < $best_price ) ) {
					$best       = $cand_offer;
					$best_price = $cand_price;
				}
			}
			if ( is_array( $best ) ) {
				$offer = $best;
			}
		}
		$offer_get = static function( array $keys ) use ( $offer ): string {
			foreach ( $keys as $k ) {
				if ( isset( $offer[ $k ] ) && is_scalar( $offer[ $k ] ) && '' !== trim( (string) $offer[ $k ] ) ) {
					return trim( (string) $offer[ $k ] );
				}
				$lower = strtolower( $k );
				foreach ( $offer as $rk => $rv ) {
					if ( strtolower( (string) $rk ) === $lower && is_scalar( $rv ) && '' !== trim( (string) $rv ) ) {
						return trim( (string) $rv );
					}
				}
			}
			return '';
		};

		// 1. EAN / Barcode / Unique Identifier.
		$ean = $find_key( array( 'ean', 'EAN', 'gtin', 'GTIN', 'barcode', 'sku', 'SKU', 'product_id', 'productId', 'productID', 'article_number', 'articleNumber', 'article_id', 'id', 'ID' ) );
		$ean = preg_replace( '/[^A-Za-z0-9_-]/', '', $ean ) ?? '';
		if ( '' === $ean && isset( $raw['identifiers'] ) && is_array( $raw['identifiers'] ) ) {
			foreach ( array( 'ean', 'gtin', 'sku', 'upc', 'mpn', 'isbn' ) as $id_key ) {
				$ean = preg_replace( '/[^A-Za-z0-9_-]/', '', $json_value( $raw['identifiers'][ $id_key ] ?? null ) ) ?? '';
				if ( '' !== $ean ) {
					break;
				}
			}
		}
		if ( '' === $ean && ! empty( $offer ) ) {
			$ean = preg_replace( '/[^A-Za-z0-9_-]/', '', $offer_get( array( 'sourceProductId', 'source_product_id', 'spId', 'id' ) ) ) ?? '';
		}

		// 1b. Separate MPN / manufacturer part number for cross-merchant matching.
		$mpn = $find_key( array( 'mpn', 'MPN', 'manufacturer_part_number', 'part_number', 'articleNumber', 'article_number', 'artno', 'art_no' ) );
		if ( '' === $mpn && isset( $raw['identifiers'] ) && is_array( $raw['identifiers'] ) ) {
			$mpn = $json_value( $raw['identifiers']['mpn'] ?? null );
		}
		$mpn = preg_replace( '/[^A-Za-z0-9_.-]/', '', $mpn ) ?? '';

		// 2. Title.
		$title = $find_key( array( 'name', 'title', 'product_name', 'productName', 'article_name' ) );

		// 3. Description (+ extra spec/highlight fields when present in the JSON feed).
		$description = $find_key( array( 'description', 'summary', 'desc', 'long_description', 'content' ) );
		$extra_desc  = array();
		$long_desc   = $find_key( array( 'long_description', 'longDescription', 'full_description', 'fullDescription', 'detailed_description' ) );
		if ( '' !== $long_desc ) {
			$extra_desc[] = $long_desc;
		}
		foreach ( array( 'product_highlight', 'productHighlight', 'highlights' ) as $hl_key ) {
			if ( ! isset( $raw[ $hl_key ] ) ) {
				continue;
			}
			if ( is_string( $raw[ $hl_key ] ) ) {
				$extra_desc[] = $raw[ $hl_key ];
			} elseif ( is_array( $raw[ $hl_key ] ) ) {
				foreach ( $raw[ $hl_key ] as $hl_item ) {
					if ( is_scalar( $hl_item ) ) {
						$extra_desc[] = (string) $hl_item;
					}
				}
			}
		}
		foreach ( array( 'product_detail', 'productDetail', 'specifications', 'specs', 'attributes', 'fields', 'properties' ) as $spec_key ) {
			if ( ! isset( $raw[ $spec_key ] ) || ! is_array( $raw[ $spec_key ] ) ) {
				continue;
			}
			foreach ( $raw[ $spec_key ] as $entry_key => $entry_val ) {
				if ( is_string( $entry_key ) && is_scalar( $entry_val ) ) {
					$v_str = trim( (string) $entry_val );
					if ( '' !== $v_str && ! $this->is_metadata_spec_key( $entry_key ) ) {
						$extra_desc[] = trim( $entry_key ) . ': ' . $v_str;
					}
				} elseif ( is_array( $entry_val ) ) {
					$s_name = trim( (string) ( $entry_val['attribute_name'] ?? $entry_val['name'] ?? $entry_val['key'] ?? $entry_val['label'] ?? '' ) );
					$s_val  = $entry_val['attribute_value'] ?? $entry_val['value'] ?? $entry_val['val'] ?? '';
					$s_val  = is_scalar( $s_val ) ? trim( (string) $s_val ) : '';
					if ( '' !== $s_name && '' !== $s_val && ! $this->is_metadata_spec_key( $s_name ) ) {
						$extra_desc[] = $s_name . ': ' . $s_val;
					}
				}
			}
		}
		$description = $this->append_extra_spec_text( $description, $extra_desc );

		// 4. Prices.
		$raw_price = $find_key( array( 'price', 'current_price', 'product_price', 'productPrice', 'sale_price' ) );
		$price     = $this->clean_price( $raw_price );
		if ( $price <= 0 ) {
			$price = $this->clean_price( $json_value( $raw['price'] ?? $raw['Price'] ?? null ) );
		}
		if ( $price <= 0 && ! empty( $offer ) ) {
			$price = $this->json_offer_price( $offer );
		}

		$raw_regular = $find_key( array( 'fromPrice', 'from_price', 'regular_price', 'old_price', 'original_price', 'retail_price', 'rrp', 'price_old', 'previousPrice' ) );
		$regular     = $this->clean_price( $raw_regular );
		if ( $regular <= 0 && ! empty( $offer ) ) {
			$regular = $this->clean_price( $offer_get( array( 'previousPrice', 'previous_price', 'regularPrice', 'oldPrice' ) ) );
		}
		if ( $regular <= 0 || $regular < $price ) {
			$regular = $price;
		}

		// 5. Affiliate URL.
		$affiliate_url = $find_key( array( 'URL', 'url', 'productUrl', 'product_url', 'trackingUrl', 'affiliate_url', 'link', 'deep_link' ) );
		if ( '' === $affiliate_url && ! empty( $offer ) ) {
			$affiliate_url = $offer_get( array( 'productUrl', 'product_url', 'URL', 'url', 'link', 'trackingUrl', 'affiliate_url', 'deep_link', 'sourceProductUrl', 'source_product_url' ) );
		}
		if ( ! empty( $affiliate_url ) ) {
			$affiliate_url = html_entity_decode( $affiliate_url, ENT_QUOTES, 'UTF-8' );
		}

		// 6. Image URL.
		$image_url = '';
		if ( isset( $raw['images'] ) && is_array( $raw['images'] ) && ! empty( $raw['images'] ) ) {
			$first_img = reset( $raw['images'] );
			$image_url = is_string( $first_img ) ? trim( $first_img ) : (string) ( $first_img['url'] ?? $first_img['image'] ?? '' );
		}
		if ( empty( $image_url ) ) {
			$image_url = $find_key( array( 'imageURL_large', 'imageUrl', 'image_url', 'image', 'largeImageUrl', 'product_image_url', 'image_link', 'productImage', 'product_image' ) );
		}
		if ( empty( $image_url ) ) {
			$image_url = $json_value( $raw['productImage'] ?? $raw['product_image'] ?? $raw['image'] ?? null );
		}

		// 7. Merchant.
		$brand    = $find_key( array( 'brand', 'manufacturer', 'merke' ) );
		$merchant = $find_key( array( 'merchant', 'merchant_name', 'programName', 'program_name', 'shop', 'shop_name' ) );
		if ( '' === $merchant && ! empty( $offer ) ) {
			$merchant = $offer_get( array( 'programName', 'program_name', 'merchant', 'merchant_name', 'shop', 'shop_name' ) );
		}

		// Derive the shop name from the affiliate URL (or original_link fallback for Addrevenue feeds).
		$original_link = $find_key( array( 'original_link', 'originalLink', 'original_url', 'originalUrl' ) );
		$store_name    = $this->derive_store_name( $affiliate_url );
		if ( '' === $store_name && '' !== $original_link ) {
			$store_name = $this->derive_store_name( html_entity_decode( $original_link, ENT_QUOTES, 'UTF-8' ) );
		}

		$allow_title_brand = $this->allows_title_brand_guessing( $feed_network, $source_name, $affiliate_url, ! empty( $offer ) || '' !== $original_link );
		if ( '' === $brand && ! $allow_title_brand ) {
			$brand = $this->detect_known_brand( $title, $description );
		}
		$merchant          = $this->resolve_merchant_label( $brand, $merchant, $store_name, $title, $source_name, $allow_title_brand );

		// 8. Stock Status.
		$raw_stock = $find_key( array( 'availability', 'instock', 'in_stock', 'stock', 'inStock', 'quantity' ) );
		if ( '' === $raw_stock && ! empty( $offer ) ) {
			$raw_stock = $offer_get( array( 'availability', 'inStock', 'in_stock', 'stock', 'instock', 'quantity' ) );
		}
		$in_stock = $this->parse_stock_status( $raw_stock );

		// 9. Category.
		$category = $find_key( array( 'categoryPath', 'category_path', 'category', 'category_name', 'product_category', 'department' ) );
		if ( isset( $raw['categories'] ) && is_array( $raw['categories'] ) && ! empty( $raw['categories'] ) ) {
			$cat_list = array();
			foreach ( $raw['categories'] as $cat_entry ) {
				if ( is_scalar( $cat_entry ) ) {
					$cat_list[] = trim( (string) $cat_entry );
				} elseif ( is_array( $cat_entry ) ) {
					$cat_name = trim( (string) ( $cat_entry['name'] ?? $cat_entry['tdCategoryName'] ?? '' ) );
					if ( '' !== $cat_name ) {
						$cat_list[] = $cat_name;
					}
				}
			}
			if ( ! empty( $cat_list ) ) {
				$category = implode( ' > ', array_filter( $cat_list ) );
			}
		}

		// 10. Currency.
		$currency = $find_key( array( 'currency', 'price_currency' ) );
		if ( empty( $currency ) ) {
			if ( isset( $raw['price'] ) && is_array( $raw['price'] ) ) {
				$currency = trim( (string) ( $raw['price']['currency'] ?? '' ) );
			}
			if ( empty( $currency ) && ! empty( $offer ) ) {
				if ( isset( $offer['price'] ) && is_array( $offer['price'] ) ) {
					$currency = trim( (string) ( $offer['price']['currency'] ?? '' ) );
				}
				if ( empty( $currency ) ) {
					$currency = $offer_get( array( 'currency', 'price_currency' ) );
				}
			}
		}
		if ( empty( $currency ) ) {
			$currency = 'kr';
		}
		if ( 'NOK' === strtoupper( $currency ) ) {
			$currency = 'kr';
		}

		// Fallback: If no explicit EAN/ID was present, generate a deterministic deduplication key
		// from the affiliate URL or merchant + title so products are never dropped.
		if ( empty( $ean ) ) {
			if ( ! empty( $affiliate_url ) ) {
				$ean = 'url_' . substr( md5( $affiliate_url ), 0, 16 );
			} elseif ( ! empty( $title ) ) {
				$ean = 'item_' . substr( md5( $source_name . '_' . $title ), 0, 16 );
			}
		}

		return array(
			'ean'           => $ean,
			'mpn'           => $mpn,
			'title'         => $title,
			'description'   => $description,
			'price'         => $price,
			'regular_price' => $regular,
			'affiliate_url' => $affiliate_url,
			'image_url'     => $image_url,
			'merchant'      => $merchant,
			'in_stock'      => $in_stock,
			'category'      => $category,
			'currency'      => $currency,
			'source'        => $source_name,
		);
	}

	/**
	 * Resolve the current price from a nested JSON offer object.
	 *
	 * Handles TradeDoubler-style offers where price is a float, a
	 * {"value": "...", "currency": "..."} object, or only present as the
	 * latest entry of a priceHistory list.
	 *
	 * @param array<string, mixed> $offer Single offer array from the feed.
	 * @return float Cleaned price value.
	 */
	private function json_offer_price( array $offer ): float {
		$price = $offer['price'] ?? $offer['Price'] ?? null;
		if ( is_array( $price ) ) {
			$price = $price['value'] ?? $price['amount'] ?? null;
		}
		if ( is_scalar( $price ) && '' !== trim( (string) $price ) ) {
			return $this->clean_price( (string) $price );
		}
		if ( isset( $offer['priceHistory'] ) && is_array( $offer['priceHistory'] ) && ! empty( $offer['priceHistory'] ) ) {
			$last_entry = null;
			foreach ( $offer['priceHistory'] as $history_entry ) {
				if ( is_array( $history_entry ) ) {
					$last_entry = $history_entry;
				}
			}
			if ( is_array( $last_entry ) ) {
				$history_price = $last_entry['price'] ?? null;
				if ( is_array( $history_price ) ) {
					$history_price = $history_price['value'] ?? $history_price['amount'] ?? null;
				}
				if ( is_scalar( $history_price ) && '' !== trim( (string) $history_price ) ) {
					return $this->clean_price( (string) $history_price );
				}
			}
		}
		return 0.0;
	}

	/**
	 * Derive a human-readable store name from an affiliate/tracking URL.
	 *
	 * Handles Adtraction/TradeTracker `url=`/`u=` redirect parameters (plain and
	 * percent-encoded), TradeDoubler `url(...)` click syntax (single and double
	 * percent-encoding), and plain hostnames. Affiliate network hosts resolve to an
	 * empty string so the merchant label never shows the network instead of the shop.
	 *
	 * @param string $affiliate_url Raw affiliate/tracking URL.
	 * @return string Store name candidate (e.g. "Loepeshop") or empty string.
	 */
	public function derive_store_name( string $affiliate_url ): string {
		$affiliate_url = trim( $affiliate_url );
		if ( '' === $affiliate_url ) {
			return '';
		}

		$domain = '';

		if ( preg_match( '#(?:url|u)=https?(?:%3A%2F%2F|%253A%252F%252F|://)([^%&/?\']+)(?=%|&|\?|/|\x27|$)#i', $affiliate_url, $u_matches ) ) {
			$domain = $u_matches[1];
		} elseif ( preg_match( '#(?:^|[)&(])url\((?:https?(?:%3A%2F%2F|%253A%252F%252F|://))?([^%&/?\']+)(?=%|&|\?|\)|/|\x27|$)#i', $affiliate_url, $u_matches ) ) {
			$domain = $u_matches[1];
		} else {
			$host   = function_exists( 'wp_parse_url' ) ? wp_parse_url( $affiliate_url, PHP_URL_HOST ) : parse_url( $affiliate_url, PHP_URL_HOST );
			$domain = (string) $host;
		}

		$domain = strtolower( trim( (string) $domain ) );
		if ( '' === $domain ) {
			return '';
		}

		// Drop tracking/network subdomains before reading the shop label.
		$domain = preg_replace( '/^(?:do\.|partner\.|www\.|click\.|pdt\.|imp\.|secure\.|api\.|track\.|redirect\.|links\.|link\.|t\.|s\.|go\.|offer\.|image\.|images\.)+/', '', $domain ) ?? '';

		$parts = explode( '.', $domain );
		$first = $parts[0];

		// Affiliate networks are not shops: never surface the network as merchant.
		$networks = array( 'tradedoubler', 'tradetracker', 'adtraction', 'addrevenue', 'awin', 'awin1', 'webgains', 'zanox', 'affilinet', 'doinmedia', 'perfion', 'rakuten', 'cj', 'commissionjunction', 'commission-junction', 'shareasale', 'tradelabz', 'sovent' );
		if ( '' === $first || in_array( $first, $networks, true ) ) {
			return '';
		}

		return ucfirst( $first );
	}

	/**
	 * Determine whether legacy title-prefix brand guessing ("Brand - Model") applies.
	 *
	 * Preserved for Adtraction and TradeTracker feeds; disabled for Addrevenue,
	 * TradeDoubler, and Generic feeds where titles use hyphens for variants/sizes
	 * and combining two shop strings would misplace the shop into the brand slot.
	 *
	 * @param string $feed_network                     Configured network preset or empty string.
	 * @param string $source_name                      Feed label.
	 * @param string $affiliate_url                    Tracking URL.
	 * @param bool   $has_structured_non_legacy_fields Whether Addrevenue/TradeDoubler-specific fields were found.
	 * @return bool
	 */
	protected function allows_title_brand_guessing( string $feed_network, string $source_name, string $affiliate_url, bool $has_structured_non_legacy_fields = false ): bool {
		$network_lower = strtolower( trim( $feed_network ) );
		if ( in_array( $network_lower, array( 'adtraction', 'tradetracker' ), true ) ) {
			return true;
		}
		if ( in_array( $network_lower, array( 'addrevenue', 'tradedoubler', 'generic' ), true ) ) {
			return false;
		}

		if ( false !== stripos( $affiliate_url, 'addrevenue.' ) || false !== stripos( $affiliate_url, 'tradedoubler.' ) ) {
			return false;
		}

		if ( $has_structured_non_legacy_fields ) {
			return false;
		}

		$source_lower = strtolower( trim( $source_name ) );
		if ( false !== strpos( $source_lower, 'addrevenue' ) || false !== strpos( $source_lower, 'tradedoubler' ) || 'generic' === $source_lower ) {
			return false;
		}

		return true;
	}

	/**
	 * Detect a known manufacturer from product text for feeds that omit the brand field.
	 *
	 * Curated word-boundary dictionary only — never free-form title guessing.
	 * Runs only for feeds where title-prefix brand guessing is disabled
	 * (Addrevenue/TradeDoubler-style), so Adtraction/TradeTracker parsing stays
	 * byte-for-byte on the legacy path. The earliest mention in the title wins;
	 * otherwise the earliest mention in the description, where product intros
	 * typically name their own brand first.
	 *
	 * @param string $title       Product title.
	 * @param string $description Product description.
	 * @return string Matched brand display name, or empty string.
	 */
	protected function detect_known_brand( string $title, string $description ): string {
		/**
		 * Filter the curated brand dictionary used at extraction time.
		 *
		 * @param string[] $brands Brand display names, checked in order.
		 */
		$dictionary = (array) apply_filters( 'gear_engine_brand_dictionary', array( 'Acutop', 'Biofrost', 'Falke', 'FootGel', 'Kilde', 'LP Support', 'Orthoteh', 'OS1st', 'Ottobock', 'Reflexwear', 'Sorbothane', 'Zamst' ) );

		foreach ( array( $title, wp_strip_all_tags( $description ) ) as $text ) {
			$text = (string) $text;
			if ( '' === $text ) {
				continue;
			}

			$best_name = '';
			$best_pos  = PHP_INT_MAX;
			foreach ( $dictionary as $brand_name ) {
				$brand_name = trim( (string) $brand_name );
				if ( '' === $brand_name ) {
					continue;
				}
				if ( preg_match( '/\b' . preg_quote( $brand_name, '/' ) . '\b/iu', $text, $offset_match, PREG_OFFSET_CAPTURE ) && $offset_match[0][1] < $best_pos ) {
					$best_pos  = $offset_match[0][1];
					$best_name = $brand_name;
				}
			}
			if ( '' !== $best_name ) {
				return $best_name;
			}
		}

		return '';
	}

	/**
	 * Build normalized merchant string ("Brand (Shop)" when brand exists, otherwise clean shop name).
	 *
	 * @param string $brand             Explicit brand/manufacturer tag from feed.
	 * @param string $merchant          Explicit shop/programName tag from feed.
	 * @param string $store_name        Store name derived from URL.
	 * @param string $title             Product title.
	 * @param string $source_name       Feed source fallback label.
	 * @param bool   $allow_title_brand Whether legacy Adtraction/TradeTracker heuristics apply.
	 * @return string
	 */
	protected function resolve_merchant_label(
		string $brand,
		string $merchant,
		string $store_name,
		string $title,
		string $source_name,
		bool $allow_title_brand = true
	): string {
		$brand_effective = $brand;
		if ( '' === $brand_effective && $allow_title_brand && '' !== $title && false !== strpos( $title, ' - ' ) ) {
			$title_parts     = explode( ' - ', $title );
			$brand_effective = trim( $title_parts[0] );
		}

		if ( '' !== $brand_effective && '' !== $merchant && 0 !== strcasecmp( $brand_effective, $merchant ) ) {
			return $brand_effective . ' (' . $merchant . ')';
		}
		if ( '' !== $brand_effective && '' !== $store_name && 0 !== strcasecmp( $brand_effective, $store_name ) ) {
			return $brand_effective . ' (' . $store_name . ')';
		}
		if ( $allow_title_brand && '' !== $merchant && '' !== $store_name && 0 !== strcasecmp( $merchant, $store_name ) ) {
			return $merchant . ' (' . $store_name . ')';
		}
		if ( '' !== $merchant ) {
			return $merchant;
		}
		if ( '' !== $store_name ) {
			return $store_name;
		}
		if ( '' !== $brand_effective ) {
			return $brand_effective;
		}

		return $source_name;
	}

	/**
	 * Extract and normalize product data from SimpleXMLElement across feed formats.
	 *
	 * @param \SimpleXMLElement $xml          Product XML node.
	 * @param string            $source_name  Source label.
	 * @param string            $feed_network Optional network preset ('Adtraction', 'TradeTracker', 'TradeDoubler', 'Addrevenue', 'Generic').
	 * @return array<string, mixed> Normalized product record.
	 */
	public function extract_item_data( \SimpleXMLElement $xml, string $source_name, string $feed_network = '' ): array {
		// Helper closure to find matching values from child elements, XML attributes, or namespaces.
		// Accepts an optional node so nested containers (e.g. TradeDoubler <offers><offer>) can be searched too.
		$find_tag = static function( array $tags, $node = null ) use ( $xml ): string {
			$node = $node instanceof \SimpleXMLElement ? $node : $xml;

			// 1. Check direct child elements.
			foreach ( $tags as $tag ) {
				if ( false !== strpos( $tag, 'property:' ) ) {
					$prop_name = substr( $tag, 9 );
					if ( isset( $node->properties ) ) {
						foreach ( $node->properties->property as $prop ) {
							if ( strcasecmp( (string) $prop['name'], $prop_name ) === 0 ) {
								return trim( (string) $prop->value );
							}
						}
					}
				}

				if ( isset( $node->{$tag} ) && '' !== trim( (string) $node->{$tag} ) ) {
					return trim( (string) $node->{$tag} );
				}
			}

			// 2. Check XML element attributes on the node (e.g. <product id="123">).
			foreach ( $tags as $tag ) {
				if ( isset( $node[ $tag ] ) && '' !== trim( (string) $node[ $tag ] ) ) {
					return trim( (string) $node[ $tag ] );
				}
			}

			// 3. Check case-insensitive child elements.
			$lower_map = array();
			foreach ( $tags as $t ) {
				$lower_map[ strtolower( $t ) ] = true;
			}
			foreach ( $node->children() as $child_name => $child_val ) {
				if ( isset( $lower_map[ strtolower( (string) $child_name ) ] ) && '' !== trim( (string) $child_val ) ) {
					return trim( (string) $child_val );
				}
			}

			// 4. Check namespaced tags (e.g. Google Shopping <g:id>, TradeDoubler <ns2:productUrl>).
			$namespaces = $node->getNamespaces( true );
			foreach ( $namespaces as $prefix => $ns_url ) {
				$ns_children = $node->children( $prefix, true );
				foreach ( $tags as $tag ) {
					$clean_tag = str_replace( array( 'g:', 'c:', 'p:' ), '', $tag );
					if ( isset( $ns_children->{$clean_tag} ) && '' !== trim( (string) $ns_children->{$clean_tag} ) ) {
						return trim( (string) $ns_children->{$clean_tag} );
					}
				}
			}

			return '';
		};

		// Helper: all direct children matching a local name (namespace-aware), so the
		// latest <price> entry of a TradeDoubler <priceHistory> can be picked.
		// NOTE: matches are collected without early return — returning mid-iteration
		// leaves SimpleXML's internal node cursor stale and breaks later child reads.
		$local_children = static function( $node, string $local ): array {
			$list = array();
			if ( ! $node instanceof \SimpleXMLElement ) {
				return $list;
			}
			foreach ( $node->children() as $child_name => $child ) {
				if ( 0 === strcasecmp( (string) $child_name, $local ) ) {
					$list[] = $child;
				}
			}
			foreach ( $node->getNamespaces( true ) as $prefix => $ns_url ) {
				if ( '' === $prefix ) {
					continue;
				}
				foreach ( $node->children( $prefix, true ) as $child_name => $child ) {
					if ( 0 === strcasecmp( (string) $child_name, $local ) ) {
						$list[] = $child;
					}
				}
			}
			return $list;
		};

		// Helper: first direct child matching a local name, regardless of namespace prefix.
		$local_child = static function( $node, string $local ) use ( $local_children ) {
			$matches = $local_children( $node, $local );
			return ! empty( $matches ) ? $matches[0] : null;
		};

		// Helper: read an attribute from a possibly namespaced element. Array-offset
		// access ($node['attr']) silently fails on prefixed elements (e.g. <ns2:price>),
		// so attributes() is used instead.
		$attr = static function( $node, string $name ): string {
			if ( ! $node instanceof \SimpleXMLElement ) {
				return '';
			}
			$attrs = $node->attributes();
			if ( isset( $attrs[ $name ] ) && '' !== trim( (string) $attrs[ $name ] ) ) {
				return trim( (string) $attrs[ $name ] );
			}
			foreach ( $node->getNamespaces( true ) as $prefix => $ns_url ) {
				if ( '' === $prefix ) {
					continue;
				}
				$ns_attrs = $node->attributes( $prefix, true );
				if ( isset( $ns_attrs[ $name ] ) && '' !== trim( (string) $ns_attrs[ $name ] ) ) {
					return trim( (string) $ns_attrs[ $name ] );
				}
			}
			return '';
		};

		// TradeDoubler-style feeds nest price, link, availability and program data inside
		// <offers><offer>. Pick the cheapest priced offer as the nested source node.
		$offer       = null;
		$offers_node = $local_child( $xml, 'offers' );
		if ( $offers_node instanceof \SimpleXMLElement ) {
			$best_offer_price = null;
			foreach ( $offers_node->children() as $offer_name => $offer_node ) {
				if ( 0 !== strcasecmp( (string) $offer_name, 'offer' ) ) {
					continue;
				}
				$cand_price = 0.0;
				$price_list = $local_children( $offer_node, 'price' );
				if ( empty( $price_list ) ) {
					$history    = $local_child( $offer_node, 'priceHistory' );
					$price_list = $history instanceof \SimpleXMLElement ? $local_children( $history, 'price' ) : array();
				}
				if ( ! empty( $price_list ) ) {
					$last_price   = end( $price_list );
					$cand_price   = $this->clean_price( trim( (string) $last_price ) );
				}
				if ( null === $best_offer_price ) {
					$offer            = $offer_node;
					$best_offer_price = $cand_price;
				} elseif ( $cand_price > 0 && ( $best_offer_price <= 0 || $cand_price < $best_offer_price ) ) {
					$offer            = $offer_node;
					$best_offer_price = $cand_price;
				}
			}
		}

		// 1. EAN / Barcode / Unique Identifier.
		$ean = $find_tag( array(
			'ean', 'EAN', 'gtin', 'GTIN', 'barcode', 'property:ean', 'property:gtin', 'property:productid',
			'sku', 'SKU', 'productID', 'productId', 'product_id', 'Product_ID',
			'articleNumber', 'article_number', 'article_id', 'articleId', 'artno', 'art_no',
			'mpn', 'MPN', 'model', 'g:id', 'g:gtin',
		) );
		if ( '' === $ean ) {
			// TradeDoubler: identifiers may arrive as <ns2:fields><ns2:field name="gtin">value</ns2:field>.
			$fields_node = $local_child( $xml, 'fields' );
			if ( $fields_node instanceof \SimpleXMLElement ) {
				foreach ( $local_children( $fields_node, 'field' ) as $field_node ) {
					$field_name = strtolower( $attr( $field_node, 'name' ) );
					if ( in_array( $field_name, array( 'ean', 'gtin', 'mpn', 'sku', 'upc', 'isbn' ), true ) ) {
						$ean = trim( (string) $field_node );
						if ( '' !== $ean ) {
							break;
						}
					}
				}
			}
		}
		if ( '' === $ean ) {
			$ids_node = $local_child( $xml, 'identifiers' );
			if ( $ids_node instanceof \SimpleXMLElement ) {
				$ean = $find_tag( array( 'ean', 'gtin', 'sku', 'upc', 'mpn', 'isbn' ), $ids_node );
			}
		}
		if ( '' === $ean ) {
			$ean = $find_tag( array( 'id', 'ID', 'item_id', 'itemId' ) );
		}
		if ( '' === $ean && $offer instanceof \SimpleXMLElement ) {
			$ean = $attr( $offer, 'sourceProductId' );
			if ( '' === $ean ) {
				$ean = $attr( $offer, 'id' );
			}
		}
		$ean = preg_replace( '/[^A-Za-z0-9_-]/', '', $ean ) ?? '';

		// 1b. Separate MPN / manufacturer part number for cross-merchant matching.
		$mpn = $find_tag( array( 'mpn', 'MPN', 'g:mpn', 'property:mpn', 'manufacturer_part_number', 'part_number', 'articleNumber', 'article_number', 'artno', 'art_no' ) );
		if ( '' === $mpn ) {
			$fields_node = $local_child( $xml, 'fields' );
			if ( $fields_node instanceof \SimpleXMLElement ) {
				foreach ( $local_children( $fields_node, 'field' ) as $field_node ) {
					if ( 'mpn' === strtolower( $attr( $field_node, 'name' ) ) ) {
						$mpn = trim( (string) $field_node );
						if ( '' !== $mpn ) {
							break;
						}
					}
				}
			}
		}
		if ( '' === $mpn ) {
			$ids_node = $local_child( $xml, 'identifiers' );
			if ( $ids_node instanceof \SimpleXMLElement ) {
				$mpn = $find_tag( array( 'mpn', 'MPN' ), $ids_node );
			}
		}
		$mpn = preg_replace( '/[^A-Za-z0-9_.-]/', '', $mpn ) ?? '';

		// 2. Title / Name.
		$title = $find_tag( array( 'name', 'title', 'product_name', 'productName', 'article_name', 'g:title' ) );

		// 3. Description (+ extra spec/highlight fields when present in XML feed).
		$description = $find_tag( array( 'description', 'summary', 'desc', 'long_description', 'content', 'g:description' ) );
		$extra_desc  = array();
		$long_desc   = $find_tag( array( 'long_description', 'longDescription', 'full_description', 'fullDescription' ) );
		if ( '' !== $long_desc ) {
			$extra_desc[] = $long_desc;
		}
		$doc_namespaces = $xml->getDocNamespaces( true );
		$has_g_ns       = is_array( $doc_namespaces ) && array_key_exists( 'g', $doc_namespaces );
		if ( $has_g_ns ) {
			$g_children = $xml->children( 'g', true );
			if ( $g_children instanceof \SimpleXMLElement ) {
				if ( isset( $g_children->product_highlight ) ) {
					foreach ( $g_children->product_highlight as $hl_node ) {
						$extra_desc[] = (string) $hl_node;
					}
				}
				if ( isset( $g_children->product_detail ) ) {
					foreach ( $g_children->product_detail as $detail_node ) {
						$d_g     = $detail_node->children( 'g', true );
						$d_name  = trim( (string) ( $d_g->attribute_name ?? $detail_node->attribute_name ?? '' ) );
						$d_value = trim( (string) ( $d_g->attribute_value ?? $detail_node->attribute_value ?? '' ) );
						if ( '' !== $d_name && '' !== $d_value && ! $this->is_metadata_spec_key( $d_name ) ) {
							$extra_desc[] = $d_name . ': ' . $d_value;
						}
					}
				}
			}
		}
		foreach ( $local_children( $xml, 'product_highlight' ) as $hl_node ) {
			$extra_desc[] = (string) $hl_node;
		}
		foreach ( $local_children( $xml, 'product_detail' ) as $detail_node ) {
			$d_name  = $find_tag( array( 'attribute_name', 'g:attribute_name', 'name' ), $detail_node );
			$d_value = $find_tag( array( 'attribute_value', 'g:attribute_value', 'value' ), $detail_node );
			if ( '' !== $d_name && '' !== $d_value && ! $this->is_metadata_spec_key( $d_name ) ) {
				$extra_desc[] = $d_name . ': ' . $d_value;
			}
		}
		if ( isset( $xml->properties ) && isset( $xml->properties->property ) ) {
			foreach ( $xml->properties->property as $prop ) {
				$prop_name = trim( (string) ( $prop['name'] ?? '' ) );
				$prop_val  = isset( $prop->value ) ? trim( (string) $prop->value ) : trim( (string) $prop );
				if ( '' !== $prop_name && '' !== $prop_val && ! $this->is_metadata_spec_key( $prop_name ) ) {
					$extra_desc[] = $prop_name . ': ' . $prop_val;
				}
			}
		}
		$fields_node = $local_child( $xml, 'fields' );
		if ( $fields_node instanceof \SimpleXMLElement ) {
			foreach ( $local_children( $fields_node, 'field' ) as $field_node ) {
				$f_name = trim( $attr( $field_node, 'name' ) );
				$f_val  = trim( (string) $field_node );
				if ( '' === $f_val ) {
					$f_val = trim( $attr( $field_node, 'value' ) );
				}
				if ( '' !== $f_name && '' !== $f_val && ! $this->is_metadata_spec_key( $f_name ) ) {
					$extra_desc[] = $f_name . ': ' . $f_val;
				}
			}
		}
		$description = $this->append_extra_spec_text( $description, $extra_desc );

		// 4. Prices & Discounts.
		$raw_sale_price = $find_tag( array( 'sale_price', 'g:sale_price', 'salePrice', 'discount_price' ) );
		$raw_price      = $find_tag( array( 'price', 'g:price', 'current_price', 'product_price', 'productPrice' ) );

		$raw_regular = '';
		// Check TradeTracker <property name="fromPrice">
		if ( isset( $xml->properties ) ) {
			foreach ( $xml->properties->property as $prop ) {
				$prop_name = strtolower( (string) $prop['name'] );
				if ( in_array( $prop_name, array( 'fromprice', 'regularprice', 'oldprice', 'regular_price' ), true ) && '' !== trim( (string) $prop->value ) ) {
					$raw_regular = trim( (string) $prop->value );
					break;
				}
			}
		}
		if ( empty( $raw_regular ) ) {
			$raw_regular = $find_tag( array( 'regular_price', 'old_price', 'original_price', 'retail_price', 'rrp', 'price_old', 'g:regular_price' ) );
		}

		// TradeDoubler: the current price lives inside <offers><offer> as <price> or the
		// latest <priceHistory> entry. Fall back to the picked offer when nothing was found.
		$offer_price_currency = '';
		if ( '' === $raw_price && '' === $raw_sale_price && $offer instanceof \SimpleXMLElement ) {
			$price_list = $local_children( $offer, 'price' );
			if ( empty( $price_list ) ) {
				$history    = $local_child( $offer, 'priceHistory' );
				$price_list = $history instanceof \SimpleXMLElement ? $local_children( $history, 'price' ) : array();
			}
			if ( ! empty( $price_list ) ) {
				$last_price           = end( $price_list );
				$raw_price            = trim( (string) $last_price );
				$offer_price_currency = $attr( $last_price, 'currency' );
			}
		}

		if ( ! empty( $raw_sale_price ) && $this->clean_price( $raw_sale_price ) > 0 ) {
			// In Google Shopping feeds (Adtraction), sale_price is current price and price is regular price.
			$price   = $this->clean_price( $raw_sale_price );
			$regular = ! empty( $raw_price ) ? $this->clean_price( $raw_price ) : $price;
			if ( $regular <= 0 || $regular < $price ) {
				$regular = $price;
			}
		} else {
			$price   = $this->clean_price( $raw_price );
			$regular = ! empty( $raw_regular ) ? $this->clean_price( $raw_regular ) : $price;
			if ( $regular <= 0 || $regular < $price ) {
				$regular = $price;
			}
		}

		// 5. Affiliate Link.
		$affiliate_url = $find_tag( array( 'link', 'g:link', 'URL', 'url', 'productUrl', 'product_url', 'trackingUrl', 'affiliate_url', 'deep_link' ) );
		if ( '' === $affiliate_url && $offer instanceof \SimpleXMLElement ) {
			$affiliate_url = $find_tag( array( 'productUrl', 'product_url', 'URL', 'url', 'link', 'trackingUrl', 'affiliate_url', 'deep_link', 'sourceProductUrl', 'source_product_url' ), $offer );
		}
		if ( ! empty( $affiliate_url ) ) {
			$affiliate_url = html_entity_decode( $affiliate_url, ENT_QUOTES, 'UTF-8' );
		}

		// 6. Image Link.
		$image_url = '';
		// Check TradeTracker <images><image>...</image></images>
		if ( isset( $xml->images->image ) && '' !== trim( (string) $xml->images->image ) ) {
			$image_url = trim( (string) $xml->images->image );
		}
		// Check TradeTracker <property name="imageURL_large"> or <property name="imageURL">
		if ( empty( $image_url ) && isset( $xml->properties ) ) {
			foreach ( $xml->properties->property as $prop ) {
				$prop_name = strtolower( (string) $prop['name'] );
				if ( in_array( $prop_name, array( 'imageurl_large', 'imageurl', 'image_url', 'image' ), true ) && '' !== trim( (string) $prop->value ) ) {
					$image_url = trim( (string) $prop->value );
					break;
				}
			}
		}
		if ( empty( $image_url ) ) {
			$image_url = $find_tag( array( 'image_link', 'g:image_link', 'imageUrl', 'image_url', 'image', 'largeImageUrl', 'product_image_url', 'productImage', 'product_image' ) );
		}

		// 7. Merchant / Brand.
		$brand = $find_tag( array( 'brand', 'g:brand', 'merke' ) );
		if ( '' === $brand && isset( $xml->properties ) ) {
			foreach ( $xml->properties->property as $prop ) {
				if ( 'brand' === strtolower( (string) $prop['name'] ) && '' !== trim( (string) $prop->value ) ) {
					$brand = trim( (string) $prop->value );
					break;
				}
			}
		}

		$merchant = $find_tag( array( 'merchant', 'merchant_name', 'programName', 'program_name', 'shop', 'shop_name' ) );
		if ( '' === $merchant && $offer instanceof \SimpleXMLElement ) {
			$merchant = $find_tag( array( 'programName', 'program_name', 'merchant', 'merchant_name', 'shop', 'shop_name' ), $offer );
		}
		if ( '' === $merchant && isset( $xml->properties ) ) {
			foreach ( $xml->properties->property as $prop ) {
				$prop_name = strtolower( (string) $prop['name'] );
				if ( in_array( $prop_name, array( 'merchant', 'shop', 'programname' ), true ) && '' !== trim( (string) $prop->value ) ) {
					$merchant = trim( (string) $prop->value );
					break;
				}
			}
		}

		// Derive the shop name from the affiliate URL (or original_link fallback for Addrevenue feeds).
		$original_link = $find_tag( array( 'original_link', 'originalLink', 'original_url', 'originalUrl' ) );
		$store_name    = $this->derive_store_name( $affiliate_url );
		if ( '' === $store_name && '' !== $original_link ) {
			$store_name = $this->derive_store_name( html_entity_decode( $original_link, ENT_QUOTES, 'UTF-8' ) );
		}

		$allow_title_brand = $this->allows_title_brand_guessing( $feed_network, $source_name, $affiliate_url, ( $offer instanceof \SimpleXMLElement ) || '' !== $original_link );
		if ( '' === $brand && ! $allow_title_brand ) {
			$brand = $this->detect_known_brand( $title, $description );
		}
		$merchant = $this->resolve_merchant_label( $brand, $merchant, $store_name, $title, $source_name, $allow_title_brand );

		// 8. Stock Status.
		$raw_stock = '';
		if ( isset( $xml->properties ) ) {
			foreach ( $xml->properties->property as $prop ) {
				$prop_name = strtolower( (string) $prop['name'] );
				if ( in_array( $prop_name, array( 'availability', 'stock', 'instock' ), true ) && '' !== trim( (string) $prop->value ) ) {
					$raw_stock = trim( (string) $prop->value );
					break;
				}
			}
		}
		if ( empty( $raw_stock ) ) {
			$raw_stock = $find_tag( array( 'availability', 'g:availability', 'instock', 'in_stock', 'stock', 'inStock', 'quantity' ) );
		}
		if ( '' === $raw_stock && $offer instanceof \SimpleXMLElement ) {
			$raw_stock = $find_tag( array( 'availability', 'inStock', 'in_stock', 'stock', 'instock', 'quantity' ), $offer );
		}
		$in_stock = $this->parse_stock_status( $raw_stock );

		// 9. Category.
		$category = '';
		// Check TradeTracker <property name="categoryPath">
		if ( isset( $xml->properties ) ) {
			foreach ( $xml->properties->property as $prop ) {
				if ( strcasecmp( (string) $prop['name'], 'categoryPath' ) === 0 && '' !== trim( (string) $prop->value ) ) {
					$category = trim( (string) $prop->value );
					break;
				}
			}
		}
		// If nested categories like <categories><category path="...">
		if ( empty( $category ) && isset( $xml->categories->category ) ) {
			$cat_list = array();
			foreach ( $xml->categories->category as $c ) {
				$cat_list[] = trim( (string) $c );
			}
			if ( ! empty( $cat_list ) ) {
				$category = implode( ' > ', $cat_list );
			}
		}
		if ( empty( $category ) ) {
			$category = $find_tag( array( 'product_type', 'g:product_type', 'category', 'category_name', 'categories', 'google_product_category', 'g:google_product_category', 'department' ) );
		}
		// TradeDoubler: <ns2:categories><ns2:category name="..."/></ns2:categories> with namespaced attribute values.
		if ( '' === $category ) {
			$cats_node = $local_child( $xml, 'categories' );
			if ( $cats_node instanceof \SimpleXMLElement ) {
				$cat_list = array();
				foreach ( $local_children( $cats_node, 'category' ) as $cat_child ) {
					$cat_val = trim( (string) $cat_child );
					if ( '' === $cat_val ) {
						$cat_val = $attr( $cat_child, 'name' );
					}
					if ( '' === $cat_val ) {
						$cat_val = $attr( $cat_child, 'tdCategoryName' );
					}
					if ( '' !== $cat_val ) {
						$cat_list[] = $cat_val;
					}
				}
				if ( ! empty( $cat_list ) ) {
					$category = implode( ' > ', $cat_list );
				}
			}
		}

		// 10. Currency.
		$currency = '';
		if ( isset( $xml->price['currency'] ) && '' !== trim( (string) $xml->price['currency'] ) ) {
			$currency = trim( (string) $xml->price['currency'] );
		}
		if ( empty( $currency ) && '' !== $offer_price_currency ) {
			$currency = $offer_price_currency;
		}
		if ( empty( $currency ) ) {
			if ( preg_match( '/\b([A-Za-z]{3})\b/', $raw_price, $c_matches ) ) {
				$currency = strtoupper( $c_matches[1] );
			} elseif ( preg_match( '/\b([A-Za-z]{3})\b/', $raw_sale_price, $c_matches ) ) {
				$currency = strtoupper( $c_matches[1] );
			}
		}
		if ( empty( $currency ) ) {
			$currency = $find_tag( array( 'currency', 'price_currency' ) );
		}
		if ( empty( $currency ) || 'NOK' === strtoupper( $currency ) ) {
			$currency = 'kr';
		}

		// Fallback: If no explicit EAN/ID was present, generate a deterministic deduplication key
		// from the affiliate URL or merchant + title so products are never dropped.
		if ( empty( $ean ) ) {
			if ( ! empty( $affiliate_url ) ) {
				$ean = 'url_' . substr( md5( $affiliate_url ), 0, 16 );
			} elseif ( ! empty( $title ) ) {
				$ean = 'item_' . substr( md5( $source_name . '_' . $title ), 0, 16 );
			}
		}

		return array(
			'ean'           => $ean,
			'mpn'           => $mpn,
			'title'         => $title,
			'description'   => $description,
			'price'         => $price,
			'regular_price' => $regular,
			'affiliate_url' => $affiliate_url,
			'image_url'     => $image_url,
			'merchant'      => $merchant,
			'in_stock'      => $in_stock,
			'category'      => $category,
			'currency'      => $currency,
			'source'        => $source_name,
		);
	}

	/**
	 * Convert price string with commas/spaces/currency symbols to a clean float.
	 *
	 * @param string $val Raw price.
	 * @return float
	 */
	public function clean_price( string $val ): float {
		if ( empty( $val ) ) {
			return 0.0;
		}

		// Remove non-numeric characters except comma and period.
		$val = preg_replace( '/[^\d,\.]/', '', $val ) ?? '';

		// Convert European comma decimal to period if appropriate.
		if ( false !== strpos( $val, ',' ) && false === strpos( $val, '.' ) ) {
			$val = str_replace( ',', '.', $val );
		} elseif ( false !== strpos( $val, ',' ) && false !== strpos( $val, '.' ) ) {
			// If both comma and dot exist (e.g. 1.499,00 or 1,499.00).
			if ( strrpos( $val, ',' ) > strrpos( $val, '.' ) ) {
				// 1.499,00
				$val = str_replace( '.', '', $val );
				$val = str_replace( ',', '.', $val );
			} else {
				// 1,499.00
				$val = str_replace( ',', '', $val );
			}
		}

		return (float) $val;
	}

	/**
	 * Parse string stock representations into boolean.
	 *
	 * @param string $raw Raw stock text.
	 * @return bool
	 */
	public function parse_stock_status( string $raw ): bool {
		if ( '' === $raw ) {
			return true; // Default to in-stock if unspecified.
		}

		$raw_lower = strtolower( trim( $raw ) );

		if ( in_array( $raw_lower, array( '0', 'no', 'false', 'out of stock', 'outofstock', 'out_of_stock', 'not in stock', 'unavailable', 'tomt', 'ikke på lager', 'utsolgt' ), true ) ) {
			return false;
		}

		if ( is_numeric( $raw_lower ) && (int) $raw_lower <= 0 ) {
			return false;
		}

		return true;
	}

	/**
	 * Evaluate all settings pre-filters before interacting with the database.
	 *
	 * @param array<string, mixed> $item         Product data.
	 * @param array<string, mixed> $filter_rules Pre-filter criteria.
	 * @param string               $reason       Output variable for skip reason.
	 * @return bool True if product passes all filters, false to skip.
	 */
	public function passes_pre_filters( array $item, array $filter_rules, string &$reason = '' ): bool {
		return $this->rules()->passes_pre_filters( $item, $filter_rules, $reason );
	}

	/**
	 * Insert new post or update existing post based on EAN deduplication key.
	 *
	 * @param array<string, mixed> $item               Product data.
	 * @param bool                 $prevent_new_insert Whether to prevent inserting if catalog is capped.
	 * @return string 'inserted', 'updated', 'unchanged', 'catalog_capped', or 'failed'
	 */
	public function upsert_product( array $item, bool $prevent_new_insert = false ): string {
		return $this->upscaler()->upsert( $item, $prevent_new_insert );
	}

	/**
	 * Clear WordPress internal caches to avoid memory leaks during batch streaming.
	 *
	 * @param bool $flush_object_cache Whether to flush the in-process runtime object cache.
	 * @return void
	 */
	protected function clear_batch_memory( bool $flush_object_cache = true ): void {
		global $wpdb, $wp_object_cache;

		if ( function_exists( 'libxml_clear_errors' ) ) {
			libxml_clear_errors();
		}

		if ( $flush_object_cache ) {
			// Prefer core runtime object-cache flush when available.
			if ( function_exists( 'wp_cache_flush_runtime' ) ) {
				wp_cache_flush_runtime();
			} elseif ( ! ( function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() ) && is_object( $wp_object_cache ) ) {
				foreach ( array( 'group_ops', 'stats', 'memcache_debug', 'cache' ) as $prop ) {
					if ( property_exists( $wp_object_cache, $prop ) ) {
						$wp_object_cache->{$prop} = array();
					}
				}
			}
		}

		// Clear query log if SAVEQUERIES was active.
		if ( isset( $wpdb ) && property_exists( $wpdb, 'queries' ) ) {
			$wpdb->queries = array();
		}

		// Trigger PHP garbage collector.
		if ( function_exists( 'gc_collect_cycles' ) ) {
			gc_collect_cycles();
		}

		if ( $this->is_locked() ) {
			$this->refresh_lock();
		}
	}

	/**
	 * Return dedicated temp directory for managed sync feed files and seen-EAN lists.
	 *
	 * @return string
	 */
	public function get_sync_temp_dir(): string {
		$base = function_exists( 'get_temp_dir' ) ? get_temp_dir() : sys_get_temp_dir();
		$dir  = rtrim( (string) $base, '/\\' ) . DIRECTORY_SEPARATOR . 'gear-engine-sync';
		if ( ! is_dir( $dir ) ) {
			if ( function_exists( 'wp_mkdir_p' ) ) {
				wp_mkdir_p( $dir );
			} else {
				@mkdir( $dir, 0755, true ); // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
			}
		}
		if ( is_dir( $dir ) && is_writable( $dir ) ) {
			return $dir;
		}
		return rtrim( (string) $base, '/\\' );
	}

	/**
	 * Create a temporary file for persisting seen EANs across chunks/continuations.
	 *
	 * @return string File path or empty string on failure.
	 */
	protected function create_seen_eans_file(): string {
		$path = $this->get_sync_temp_dir() . DIRECTORY_SEPARATOR . 'gae_seen_' . substr( md5( uniqid( '', true ) ), 0, 16 ) . '.txt';
		$ok   = @file_put_contents( $path, '' ); // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
		return false !== $ok ? $path : '';
	}

	/**
	 * Append seen EAN keys to a temporary tracking file.
	 *
	 * @param string              $file_path Target file path.
	 * @param array<string, bool> $eans      Map of EAN => true.
	 * @return void
	 */
	protected function append_seen_eans_to_file( string $file_path, array $eans ): void {
		if ( '' === $file_path || empty( $eans ) ) {
			return;
		}
		$lines = implode( "\n", array_keys( $eans ) ) . "\n";
		@file_put_contents( $file_path, $lines, FILE_APPEND | LOCK_EX ); // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
	}

	/**
	 * Read unique seen EAN strings back from a temporary tracking file.
	 *
	 * @param string $file_path Source file path.
	 * @return string[]
	 */
	protected function read_seen_eans_from_file( string $file_path ): array {
		if ( '' === $file_path || ! is_readable( $file_path ) ) {
			return array();
		}
		$lines = @file( $file_path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ); // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
		if ( ! is_array( $lines ) ) {
			return array();
		}
		return array_values( array_unique( array_map( 'strval', $lines ) ) );
	}

	/**
	 * Move a downloaded feed temp file into the managed sync temp directory.
	 *
	 * @param string $tmp_path Downloaded temp file path.
	 * @return string Managed file path (or original path if move fails).
	 */
	protected function adopt_temp_file( string $tmp_path ): string {
		if ( '' === $tmp_path || ! file_exists( $tmp_path ) ) {
			return $tmp_path;
		}
		$dir = $this->get_sync_temp_dir();
		if ( 0 === strpos( $tmp_path, $dir . DIRECTORY_SEPARATOR ) ) {
			return $tmp_path;
		}
		$dest = $dir . DIRECTORY_SEPARATOR . 'gae_feed_' . substr( md5( uniqid( '', true ) ), 0, 16 ) . '.tmp';
		if ( @rename( $tmp_path, $dest ) ) { // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
			return $dest;
		}
		return $tmp_path;
	}

	/**
	 * Remove orphaned `gae_*` temp files older than `$max_age_seconds` from the managed sync directory.
	 *
	 * @param int $max_age_seconds Minimum age in seconds before deletion (default 6 hours).
	 * @return int Number of deleted files.
	 */
	public function cleanup_stale_temp_files( int $max_age_seconds = 21600 ): int {
		$dir    = $this->get_sync_temp_dir();
		$files  = glob( $dir . DIRECTORY_SEPARATOR . 'gae_*' );
		$cutoff = time() - max( 0, $max_age_seconds );
		$count  = 0;

		if ( ! is_array( $files ) ) {
			return 0;
		}

		foreach ( $files as $file ) {
			if ( is_file( $file ) ) {
				$mtime = @filemtime( $file ); // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
				if ( false !== $mtime && $mtime < $cutoff && @unlink( $file ) ) { // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged
					$count++;
				}
			}
		}

		return $count;
	}

	/**
	 * Acquire sync lock atomically (object cache add, DB add_option + CAS, or transient fallback).
	 *
	 * @return bool
	 */
	protected function acquire_lock(): bool {
		$now = time();

		if ( function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() && function_exists( 'wp_cache_add' ) ) {
			return (bool) wp_cache_add( self::LOCK_KEY, $now, 'gear_engine_locks', self::LOCK_TTL );
		}

		if ( function_exists( 'add_option' ) ) {
			if ( add_option( self::LOCK_OPTION, (string) $now, '', false ) ) {
				return true;
			}
			$existing = (int) get_option( self::LOCK_OPTION, 0 );
			if ( $existing > 0 && ( $now - $existing ) < self::LOCK_TTL ) {
				return false;
			}

			global $wpdb;
			if ( isset( $wpdb ) && ! empty( $wpdb->options ) && method_exists( $wpdb, 'query' ) && method_exists( $wpdb, 'prepare' ) ) {
				$updated = $wpdb->query(
					$wpdb->prepare(
						"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
						(string) $now,
						self::LOCK_OPTION,
						(string) $existing
					)
				);
				if ( 1 === (int) $updated ) {
					if ( function_exists( 'wp_cache_delete' ) ) {
						wp_cache_delete( self::LOCK_OPTION, 'options' );
					}
					return true;
				}
				return false;
			}

			if ( function_exists( 'delete_option' ) ) {
				delete_option( self::LOCK_OPTION );
			}
			return (bool) add_option( self::LOCK_OPTION, (string) $now, '', false );
		}

		$existing = (int) get_transient( self::LOCK_KEY );
		if ( $existing > 0 && ( $now - $existing ) < self::LOCK_TTL ) {
			return false;
		}
		return (bool) set_transient( self::LOCK_KEY, $now, self::LOCK_TTL );
	}

	/**
	 * Refresh the active sync lock timestamp while work is progressing.
	 *
	 * @return void
	 */
	protected function refresh_lock(): void {
		$now = time();

		if ( function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() && function_exists( 'wp_cache_set' ) ) {
			wp_cache_set( self::LOCK_KEY, $now, 'gear_engine_locks', self::LOCK_TTL );
			return;
		}
		if ( function_exists( 'add_option' ) && function_exists( 'update_option' ) ) {
			update_option( self::LOCK_OPTION, (string) $now, false );
			return;
		}
		if ( function_exists( 'set_transient' ) ) {
			set_transient( self::LOCK_KEY, $now, self::LOCK_TTL );
		}
	}

	/**
	 * Check whether a non-expired sync lock is currently held.
	 *
	 * @return bool
	 */
	public function is_locked(): bool {
		$now = time();

		if ( function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() && function_exists( 'wp_cache_get' ) ) {
			$val = (int) wp_cache_get( self::LOCK_KEY, 'gear_engine_locks' );
			return $val > 0 && ( $now - $val ) < self::LOCK_TTL;
		}
		if ( function_exists( 'add_option' ) && function_exists( 'get_option' ) ) {
			$val = (int) get_option( self::LOCK_OPTION, 0 );
			return $val > 0 && ( $now - $val ) < self::LOCK_TTL;
		}
		$val = (int) get_transient( self::LOCK_KEY );
		return $val > 0 && ( $now - $val ) < self::LOCK_TTL;
	}

	/**
	 * Release sync lock across all supported backends.
	 *
	 * @return void
	 */
	protected function release_lock(): void {
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( self::LOCK_KEY, 'gear_engine_locks' );
		}
		if ( function_exists( 'delete_option' ) ) {
			delete_option( self::LOCK_OPTION );
		}
		if ( function_exists( 'delete_transient' ) ) {
			delete_transient( self::LOCK_KEY );
		}
	}

	/**
	 * Shared pre-filter rule evaluator.
	 *
	 * @return Gear_Engine_Sync_Rules
	 */
	private function rules(): Gear_Engine_Sync_Rules {
		static $instance;
		if ( null === $instance ) {
			$instance = new Gear_Engine_Sync_Rules();
		}
		return $instance;
	}

	/**
	 * Shared product persistence helper.
	 *
	 * @return Gear_Engine_Product_Upscaler
	 */
	private function upscaler(): Gear_Engine_Product_Upscaler {
		static $instance;
		if ( null === $instance ) {
			$instance = new Gear_Engine_Product_Upscaler();
		}
		return $instance;
	}
}


// Deprecated alias preserved for backwards compatibility.
if ( ! class_exists( 'GAE_Sync_Engine', false ) ) {
	class_alias( 'Gear_Engine_Sync_Engine', 'GAE_Sync_Engine' );
}

