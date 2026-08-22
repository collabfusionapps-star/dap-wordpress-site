<?php
/**
 * Cron scheduler for recurring imports.
 *
 * @package ContentSyndication\Cron
 */

namespace ContentSyndication\Cron;

use ContentSyndication\Exceptions\ImportException;
use ContentSyndication\Fetcher\CachedFetcher;
use ContentSyndication\Fetcher\HttpFetcher;
use ContentSyndication\Logger\DatabaseLogger;
use ContentSyndication\Manager\SourceManager;
use ContentSyndication\Parser\JsonParser;
use ContentSyndication\Post\PostFactory;
use ContentSyndication\Deduplicator\Deduplicator;
use ContentSyndication\Models\Source;

defined( 'ABSPATH' ) || exit;

/**
 * Manages WP-Cron hooks for scheduled imports.
 *
 * @since 1.0.0
 */
class Scheduler {

	/**
	 * Source manager.
	 *
	 * @var SourceManager
	 */
	private SourceManager $source_manager;

	/**
	 * Logger.
	 *
	 * @var DatabaseLogger
	 */
	private DatabaseLogger $logger;

	/**
	 * Registered cron hook.
	 */
	const CRON_HOOK = 'csynd_run_import';

	/**
	 * Constructor.
	 *
	 * @param SourceManager  $source_manager Source manager.
	 * @param DatabaseLogger $logger         Logger.
	 */
	public function __construct( SourceManager $source_manager, DatabaseLogger $logger ) {
		$this->source_manager = $source_manager;
		$this->logger         = $logger;
	}

	/**
	 * Register cron hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( self::CRON_HOOK, array( $this, 'run_import' ) );
		add_filter( 'cron_schedules', array( $this, 'add_schedules' ) );
	}

	/**
	 * Add custom cron schedules.
	 *
	 * @param array $schedules Existing schedules.
	 *
	 * @return array
	 */
	public function add_schedules( array $schedules ): array {
		$schedules['csynd_every_15m'] = array(
			'interval' => 15 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every 15 minutes', 'content-syndication' ),
		);
		$schedules['csynd_every_30m'] = array(
			'interval' => 30 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every 30 minutes', 'content-syndication' ),
		);
		$schedules['csynd_hourly'] = array(
			'interval' => HOUR_IN_SECONDS,
			'display'  => __( 'Every hour', 'content-syndication' ),
		);
		$schedules['csynd_every_6h'] = array(
			'interval' => 6 * HOUR_IN_SECONDS,
			'display'  => __( 'Every 6 hours', 'content-syndication' ),
		);
		$schedules['csynd_daily'] = array(
			'interval' => DAY_IN_SECONDS,
			'display'  => __( 'Daily', 'content-syndication' ),
		);

		return $schedules;
	}

	/**
	 * Schedule or update the cron event for a source.
	 *
	 * @param int    $source_id Source ID.
	 * @param string $interval  Cron interval (manual, csynd_every_15m, csynd_hourly, etc.).
	 *
	 * @return void
	 */
	public function schedule_source( int $source_id, string $interval ): void {
		$hook = self::CRON_HOOK;
		$args = array( 'source_id' => $source_id );

		// Clear any existing schedule for this source.
		$this->unschedule_source( $source_id );

		if ( 'manual' === $interval || empty( $interval ) ) {
			return;
		}

		if ( ! wp_next_scheduled( $hook, $args ) ) {
			wp_schedule_event( time(), $interval, $hook, $args );
		}
	}

	/**
	 * Unschedule all cron events for a source.
	 *
	 * @param int $source_id Source ID.
	 *
	 * @return void
	 */
	public function unschedule_source( int $source_id ): void {
		$hook = self::CRON_HOOK;
		$args = array( 'source_id' => $source_id );

		$timestamp = wp_next_scheduled( $hook, $args );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, $hook, $args );
		}
	}

	/**
	 * Run import for a specific source (cron callback).
	 *
	 * @param array $args Cron event args.
	 *
	 * @return void
	 */
	public function run_import( array $args ): void {
		$source_id = (int) ( $args['source_id'] ?? 0 );

		if ( $source_id <= 0 ) {
			return;
		}

		$source = $this->source_manager->get( $source_id );

		if ( ! $source || ! $source->is_active() ) {
			return;
		}

		// Prevent overlapping runs via transient lock.
		$lock_key = 'csynd_import_lock_' . $source_id;
		if ( get_transient( $lock_key ) ) {
			$this->logger->log( $source_id, 'import_skipped', __( 'Import skipped: already running.', 'content-syndication' ), DatabaseLogger::WARNING );
			return;
		}
		set_transient( $lock_key, true, 15 * MINUTE_IN_SECONDS );

		try {
			$this->do_import( $source );
		} catch ( ImportException $e ) {
			$this->logger->log( $source_id, 'import_failed', $e->getMessage(), DatabaseLogger::ERROR );
		} finally {
			delete_transient( $lock_key );
		}
	}

	/**
	 * Execute the full import pipeline for a source.
	 *
	 * Public so it can be triggered from the admin page or REST API.
	 *
	 * @param Source $source The source to import from.
	 *
	 * @return array Import stats.
	 *
	 * @throws ImportException On critical failure.
	 */
	public function do_import( Source $source ): array {
		$log_id    = $this->logger->start_import( $source->get_id() );
		$fetcher   = new CachedFetcher( new HttpFetcher( $source->get_timeout(), $source->get_retry_limit() ), 300 );
		$parser    = new JsonParser();
		$post_factory = new PostFactory();
		$dedup     = new Deduplicator();

		$stats = array(
			'items_fetched'  => 0,
			'items_imported' => 0,
			'items_skipped'  => 0,
			'items_failed'   => 0,
		);

		try {
			$raw = $fetcher->fetch(
				$source->get_feed_url(),
				$source->get_http_headers(),
				$source->get_http_body()
			);
		} catch ( ImportException $e ) {
			$this->logger->complete_import( $log_id, array_merge( $stats, array(
				'status'        => 'failed',
				'error_message' => $e->getMessage(),
			) ) );
			throw $e;
		}

		$field_mapping = $source->get_field_mapping() ?? array();
		$parsed = $parser->parse( $raw, $field_mapping );

		$stats['items_fetched'] = count( $parsed );

		if ( empty( $parsed ) ) {
			$this->source_manager->update( $source->get_id(), array(
				'last_import_at' => current_time( 'mysql' ),
			) );
			$this->logger->complete_import( $log_id, $stats );
			return $stats;
		}

		$post_args = array(
			'post_type'   => $source->get_post_type(),
			'post_status' => $source->get_post_status(),
			'post_author' => $source->get_post_author(),
		);

		foreach ( $parsed as $item ) {
			$post_data = array_merge( $post_args, $item );

			// Check for duplicates before inserting — check_only does NOT register a hash yet.
			$dedup_content = $item['_csynd_source_url'] ?? $item['post_content'] ?? '';
			$is_duplicate  = $dedup->check_only( $dedup_content, $source );

			if ( $is_duplicate ) {
				++$stats['items_skipped'];
				continue;
			}

			try {
				$post_id = $post_factory->create( $post_data, $source->get_id() );

				// Register the hash with the real post ID.
				$dedup->check_and_register( $dedup_content, $source, $post_id );

				++$stats['items_imported'];
			} catch ( ImportException $e ) {
				++$stats['items_failed'];
				$this->logger->log( $source->get_id(), 'import_item_failed', $e->getMessage(), DatabaseLogger::ERROR );
			}
		}

		$overall_status = 'success';
		if ( $stats['items_failed'] > 0 && $stats['items_imported'] === 0 ) {
			$overall_status = 'failed';
		} elseif ( $stats['items_failed'] > 0 ) {
			$overall_status = 'partial';
		}

		$this->source_manager->update( $source->get_id(), array(
			'last_import_at' => current_time( 'mysql' ),
		) );

		$this->logger->complete_import( $log_id, array_merge( $stats, array(
			'status' => $overall_status,
		) ) );

		return array_merge( $stats, array( 'status' => $overall_status ) );
	}

	/**
	 * On deactivation, clear all scheduled cron events for this plugin.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		$hook = self::CRON_HOOK;

		$crons = _get_cron_array();
		if ( empty( $crons ) ) {
			return;
		}

		foreach ( $crons as $timestamp => $cron ) {
			if ( isset( $cron[ $hook ] ) ) {
				foreach ( $cron[ $hook ] as $key => $args ) {
					wp_unschedule_event( $timestamp, $hook, $args['args'] );
				}
			}
		}
	}
}
