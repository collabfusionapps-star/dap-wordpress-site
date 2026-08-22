<?php
/**
 * Database logger for import events.
 *
 * @package ContentSyndication\Logger
 */

namespace ContentSyndication\Logger;

use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * Logs import events to the database.
 *
 * @since 1.0.0
 */
class DatabaseLogger {

	/**
	 * Log levels.
	 */
	const INFO    = 'info';
	const WARNING = 'warning';
	const ERROR   = 'error';
	const SUCCESS = 'success';

	/**
	 * WordPress database.
	 *
	 * @var wpdb
	 */
	private wpdb $wpdb;

	/**
	 * Log table name.
	 *
	 * @var string
	 */
	private string $table;

	/**
	 * Constructor.
	 */
	public function __construct() {
		global $wpdb;
		$this->wpdb  = $wpdb;
		$this->table = $wpdb->base_prefix . 'csynd_import_logs';
	}

	/**
	 * Log an import event.
	 *
	 * @param int    $source_id     Source ID.
	 * @param string $event         Event type (import_started, import_completed, import_failed, etc.).
	 * @param string $message       Human-readable message.
	 * @param string $level         Severity level.
	 * @param array  $context       Optional context data (items_fetched, items_imported, etc.).
	 *
	 * @return int Log entry ID.
	 */
	public function log( int $source_id, string $event, string $message, string $level = self::INFO, array $context = array() ): int {
		$this->wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$this->table,
			array(
				'source_id'    => $source_id,
				'status'       => $this->map_event_to_status( $event ),
				'error_message' => $message,
				'items_fetched'  => (int) ( $context['items_fetched'] ?? 0 ),
				'items_imported' => (int) ( $context['items_imported'] ?? 0 ),
				'items_skipped'  => (int) ( $context['items_skipped'] ?? 0 ),
				'items_failed'   => (int) ( $context['items_failed'] ?? 0 ),
			),
			array( '%d', '%s', '%s', '%d', '%d', '%d', '%d' )
		);

		return (int) $this->wpdb->insert_id;
	}

	/**
	 * Create an import run log entry.
	 *
	 * @param int $source_id Source ID.
	 *
	 * @return int Log entry ID.
	 */
	public function start_import( int $source_id ): int {
		return $this->log( $source_id, 'import_started', __( 'Import started.', 'content-syndication' ) );
	}

	/**
	 * Complete an import run.
	 *
	 * @param int   $log_id  Log entry ID.
	 * @param array $stats   Import stats.
	 *
	 * @return void
	 */
	public function complete_import( int $log_id, array $stats = array() ): void {
		$this->wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$this->table,
			array(
				'status'         => $stats['status'] ?? 'success',
				'items_fetched'  => (int) ( $stats['items_fetched'] ?? 0 ),
				'items_imported' => (int) ( $stats['items_imported'] ?? 0 ),
				'items_skipped'  => (int) ( $stats['items_skipped'] ?? 0 ),
				'items_failed'   => (int) ( $stats['items_failed'] ?? 0 ),
				'error_message'  => $stats['error_message'] ?? null,
				'completed_at'   => current_time( 'mysql' ),
			),
			array( 'id' => $log_id ),
			array( '%s', '%d', '%d', '%d', '%d', '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Get recent log entries.
	 *
	 * @param int      $source_id Filter by source ID.
	 * @param int      $limit     Number of entries.
	 * @param int      $offset    Offset.
	 * @param string   $status    Filter by status.
	 *
	 * @return array
	 */
	public function get_logs( int $source_id = 0, int $limit = 50, int $offset = 0, string $status = '' ): array {
		$where   = '1=1';
		$prepared = array();

		if ( $source_id > 0 ) {
			$where .= ' AND source_id = %d';
			$prepared[] = $source_id;
		}

		if ( ! empty( $status ) ) {
			$where .= ' AND status = %s';
			$prepared[] = $status;
		}

		$sql = "SELECT * FROM {$this->table} WHERE {$where} ORDER BY started_at DESC LIMIT %d OFFSET %d"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$prepared[] = $limit;
		$prepared[] = $offset;

		return $this->wpdb->get_results( $this->wpdb->prepare( $sql, ...$prepared ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery
	}

	/**
	 * Purge logs older than the retention period.
	 *
	 * @param int $days Number of days to retain.
	 *
	 * @return int Number of purged rows.
	 */
	public function purge( int $days = 90 ): int {
		$cutoff = gmdate( 'Y-m-d H:i:s', strtotime( "-{$days} days" ) );

		$deleted = $this->wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$this->wpdb->prepare(
				"DELETE FROM {$this->table} WHERE started_at < %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$cutoff
			)
		);

		return (int) $deleted;
	}

	/**
	 * Map event type to status.
	 *
	 * @param string $event Event type.
	 *
	 * @return string
	 */
	private function map_event_to_status( string $event ): string {
		$map = array(
			'import_started'  => 'running',
			'import_completed' => 'success',
			'import_partial'  => 'partial',
			'import_failed'   => 'failed',
			'source_created'  => 'info',
			'source_updated'  => 'info',
			'source_deleted'  => 'info',
		);

		return $map[ $event ] ?? 'info';
	}
}
