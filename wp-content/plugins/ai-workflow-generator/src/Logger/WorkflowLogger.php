<?php
/**
 * Structured workflow event logger.
 *
 * @package AIWorkflowGenerator\Logger
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Logger;

use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * Logs structured workflow events to the database with JSON context.
 *
 * Tracks workflow runs, step execution, errors, retries, and AI interactions.
 *
 * @since 1.0.0
 */
class WorkflowLogger {

	const INFO    = 'info';
	const WARNING = 'warning';
	const ERROR   = 'error';
	const SUCCESS = 'success';
	const DEBUG   = 'debug';

	/**
	 * WordPress database abstraction.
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
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		global $wpdb;
		$this->wpdb  = $wpdb;
		$this->table = $wpdb->base_prefix . 'wfg_workflow_logs';
	}

	/**
	 * Ensure the log table exists.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function ensure_table(): void {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		if ( $this->wpdb->get_var( "SHOW TABLES LIKE '{$this->table}'" ) === $this->table ) {
			return;
		}

		$charset = $this->wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$this->table} (
				id          BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
				run_id      BIGINT UNSIGNED  NULL,
				workflow_id BIGINT UNSIGNED  NULL,
				step_id     BIGINT UNSIGNED  NULL     COMMENT 'FK to wfg_workflow_run_steps.id',
				event       VARCHAR(100)     NOT NULL,
				message     TEXT             NOT NULL,
				level       VARCHAR(20)      NOT NULL DEFAULT 'info',
				context     LONGTEXT         NULL     COMMENT 'JSON context data',
				user_id     BIGINT UNSIGNED  NOT NULL DEFAULT 0,
				created_at  DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
				PRIMARY KEY  (id),
				KEY idx_wfl_run (run_id),
				KEY idx_wfl_workflow (workflow_id),
				KEY idx_wfl_event (event),
				KEY idx_wfl_level (level),
				KEY idx_wfl_created (created_at)
			) {$charset}"
		);
	}

	/**
	 * Log an event.
	 *
	 * @since 1.0.0
	 * @param string   $event    Event type (workflow_started, step_completed, etc.).
	 * @param string   $message  Human-readable description.
	 * @param string   $level    Severity level (INFO, WARNING, ERROR, SUCCESS, DEBUG).
	 * @param array    $context  Structured data (run_id, step_id, timing, etc.).
	 * @param int|null $run_id   Optional run ID for the log.
	 * @param int|null $workflow_id Optional workflow ID for the log.
	 * @param int|null $step_id  Optional step run ID for the log.
	 * @return int Log entry ID.
	 */
	public function log(
		string $event,
		string $message,
		string $level = self::INFO,
		array $context = array(),
		?int $run_id = null,
		?int $workflow_id = null,
		?int $step_id = null
	): int {
		$this->ensure_table();

		$this->wpdb->insert(
			$this->table,
			array(
				'run_id'      => $run_id,
				'workflow_id' => $workflow_id,
				'step_id'     => $step_id,
				'event'       => sanitize_key( $event ),
				'message'     => $message,
				'level'       => sanitize_key( $level ),
				'context'     => ! empty( $context ) ? wp_json_encode( $context, JSON_UNESCAPED_SLASHES ) : null,
				'user_id'     => get_current_user_id(),
			),
			array( '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%d' )
		);

		return (int) $this->wpdb->insert_id;
	}

	/**
	 * Query logs with optional filters.
	 *
	 * @since 1.0.0
	 * @param array{event?:string,level?:string,run_id?:int,workflow_id?:int,date_from?:string,date_to?:string,limit?:int,offset?:int} $filters Query filters.
	 * @return array<int, array> Log entries with decoded context.
	 */
	public function query( array $filters = array() ): array {
		$where  = array( '1=1' );
		$values = array();

		if ( ! empty( $filters['event'] ) ) {
			$where[]  = 'event = %s';
			$values[] = $filters['event'];
		}

		if ( ! empty( $filters['level'] ) ) {
			$where[]  = 'level = %s';
			$values[] = $filters['level'];
		}

		if ( ! empty( $filters['run_id'] ) ) {
			$where[]  = 'run_id = %d';
			$values[] = (int) $filters['run_id'];
		}

		if ( ! empty( $filters['workflow_id'] ) ) {
			$where[]  = 'workflow_id = %d';
			$values[] = (int) $filters['workflow_id'];
		}

		if ( ! empty( $filters['date_from'] ) ) {
			$where[]  = 'created_at >= %s';
			$values[] = $filters['date_from'];
		}

		if ( ! empty( $filters['date_to'] ) ) {
			$where[]  = 'created_at <= %s';
			$values[] = $filters['date_to'];
		}

		$limit  = min( (int) ( $filters['limit'] ?? 50 ), 500 );
		$offset = max( 0, (int) ( $filters['offset'] ?? 0 ) );

		$where_sql = implode( ' AND ', $where );
		$values[]  = $limit;
		$values[]  = $offset;

		$rows = $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT * FROM {$this->table} WHERE {$where_sql} ORDER BY created_at DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$values
			),
			ARRAY_A
		);

		foreach ( $rows as &$row ) {
			$row['context'] = $row['context'] ? json_decode( $row['context'], true ) : array();
		}

		return $rows ?: array();
	}

	/**
	 * Purge logs older than N days.
	 *
	 * @since 1.0.0
	 * @param int $days Age threshold in days.
	 * @return int Number of purged entries.
	 */
	public function purge( int $days = 90 ): int {
		$this->wpdb->query(
			$this->wpdb->prepare(
				"DELETE FROM {$this->table} WHERE created_at < DATE_SUB(NOW(), INTERVAL %d DAY)",
				$days
			)
		);

		return (int) $this->wpdb->rows_affected;
	}
}
