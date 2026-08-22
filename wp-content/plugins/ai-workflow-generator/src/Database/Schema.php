<?php
/**
 * Database schema and migration handler.
 *
 * @package AIWorkflowGenerator\Database
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Database;

use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * Manages creation, upgrade, and teardown of custom plugin tables.
 *
 * Tables:
 *   - wfg_workflows          — Workflow definitions
 *   - wfg_workflow_versions  — Version history
 *   - wfg_workflow_triggers  — Trigger registrations
 *   - wfg_workflow_runs      — Execution runs
 *   - wfg_workflow_run_steps — Per-step execution state
 *   - wfg_workflow_logs      — Structured event logs
 *   - wfg_workflow_meta      — Key-value metadata for workflows
 *
 * @since 1.0.0
 */
class Schema {

	/**
	 * Current schema version.
	 *
	 * @var int
	 */
	const DB_VERSION = 1;

	/**
	 * WordPress database abstraction.
	 *
	 * @var wpdb
	 */
	private wpdb $wpdb;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		global $wpdb;
		$this->wpdb = $wpdb;
	}

	/**
	 * Create or migrate custom tables.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function create_tables(): void {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $this->wpdb->get_charset_collate();

		$tables = array(
			$this->get_workflows_table()      => $this->get_workflows_ddl( $charset ),
			$this->get_versions_table()        => $this->get_versions_ddl( $charset ),
			$this->get_triggers_table()        => $this->get_triggers_ddl( $charset ),
			$this->get_runs_table()            => $this->get_runs_ddl( $charset ),
			$this->get_run_steps_table()       => $this->get_run_steps_ddl( $charset ),
			$this->get_logs_table()            => $this->get_logs_ddl( $charset ),
			$this->get_meta_table()            => $this->get_meta_ddl( $charset ),
		);

		foreach ( $tables as $table_name => $ddl ) {
			if ( $this->wpdb->get_var( "SHOW TABLES LIKE '{$table_name}'" ) !== $table_name ) {
				dbDelta( $ddl );
			}
		}

		if ( (int) get_option( WFG_DB_VERSION_OPTION, 0 ) < self::DB_VERSION ) {
			$this->migrate( (int) get_option( WFG_DB_VERSION_OPTION, 0 ) );
		}
	}

	/**
	 * Run incremental migrations.
	 *
	 * @since 1.0.0
	 * @param int $from_version Version to migrate from.
	 * @return void
	 */
	private function migrate( int $from_version ): void {
		// Future migrations: switch ( $from_version ) { case 0: ...; break; }
		$this->set_db_version();
	}

	/**
	 * Persist the current DB version.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function set_db_version(): void {
		update_option( WFG_DB_VERSION_OPTION, self::DB_VERSION );
	}

	// -----------------------------------------------------------------------
	// Table Name Getters
	// -----------------------------------------------------------------------

	/**
	 * Get the workflows table name.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_workflows_table(): string {
		return $this->wpdb->base_prefix . 'wfg_workflows';
	}

	/**
	 * Get the versions table name.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_versions_table(): string {
		return $this->wpdb->base_prefix . 'wfg_workflow_versions';
	}

	/**
	 * Get the triggers table name.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_triggers_table(): string {
		return $this->wpdb->base_prefix . 'wfg_workflow_triggers';
	}

	/**
	 * Get the runs table name.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_runs_table(): string {
		return $this->wpdb->base_prefix . 'wfg_workflow_runs';
	}

	/**
	 * Get the run steps table name.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_run_steps_table(): string {
		return $this->wpdb->base_prefix . 'wfg_workflow_run_steps';
	}

	/**
	 * Get the logs table name.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_logs_table(): string {
		return $this->wpdb->base_prefix . 'wfg_workflow_logs';
	}

	/**
	 * Get the meta table name.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_meta_table(): string {
		return $this->wpdb->base_prefix . 'wfg_workflow_meta';
	}

	/**
	 * Get all table names (for cleanup).
	 *
	 * @since 1.0.0
	 * @return array<int, string>
	 */
	public function get_all_tables(): array {
		return array(
			$this->get_workflows_table(),
			$this->get_versions_table(),
			$this->get_triggers_table(),
			$this->get_runs_table(),
			$this->get_run_steps_table(),
			$this->get_logs_table(),
			$this->get_meta_table(),
		);
	}

	// -----------------------------------------------------------------------
	// DDL Definitions
	// -----------------------------------------------------------------------

	/**
	 * DDL for the workflows registry table.
	 *
	 * @since 1.0.0
	 * @param string $charset Collation string.
	 * @return string
	 */
	private function get_workflows_ddl( string $charset ): string {
		$table = $this->get_workflows_table();

		return "CREATE TABLE {$table} (
			id              BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
			name            VARCHAR(255)     NOT NULL,
			slug            VARCHAR(255)     NOT NULL DEFAULT '',
			description     TEXT             NULL,
			status          VARCHAR(20)      NOT NULL DEFAULT 'draft' COMMENT 'draft|active|archived',
			version         INT UNSIGNED     NOT NULL DEFAULT 1,
			config          LONGTEXT         NULL     COMMENT 'JSON: full workflow definition (steps, conditions, triggers)',
			source_type     VARCHAR(20)      NOT NULL DEFAULT 'db' COMMENT 'db|yaml_file|json_file|ai_generated',
			source_path     VARCHAR(255)     NULL     COMMENT 'File path if source_type is yaml_file or json_file',
			category        VARCHAR(100)     NULL     COMMENT 'Workflow category tag',
			author_id       BIGINT UNSIGNED  NOT NULL DEFAULT 0,
			is_locked       TINYINT(1)       NOT NULL DEFAULT 0,
			run_count       INT UNSIGNED     NOT NULL DEFAULT 0,
			last_run_at     DATETIME         NULL,
			last_run_status VARCHAR(20)      NULL     COMMENT 'success|failed|partial',
			created_at      DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at      DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY uk_wf_slug (slug),
			KEY idx_wf_status (status),
			KEY idx_wf_category (category),
			KEY idx_wf_author (author_id),
			KEY idx_wf_last_run (last_run_at)
		) {$charset};";
	}

	/**
	 * DDL for the workflow versions table.
	 *
	 * @since 1.0.0
	 * @param string $charset Collation string.
	 * @return string
	 */
	private function get_versions_ddl( string $charset ): string {
		$table = $this->get_versions_table();

		return "CREATE TABLE {$table} (
			id              BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
			workflow_id     BIGINT UNSIGNED  NOT NULL,
			version_number  INT UNSIGNED     NOT NULL,
			config_snapshot LONGTEXT         NOT NULL COMMENT 'JSON: complete workflow config snapshot',
			changelog       TEXT             NULL     COMMENT 'Description of changes',
			created_by      BIGINT UNSIGNED  NOT NULL DEFAULT 0,
			created_at      DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY idx_wfv_workflow (workflow_id),
			KEY idx_wfv_number  (workflow_id, version_number)
		) {$charset};";
	}

	/**
	 * DDL for the workflow triggers table.
	 *
	 * @since 1.0.0
	 * @param string $charset Collation string.
	 * @return string
	 */
	private function get_triggers_ddl( string $charset ): string {
		$table = $this->get_triggers_table();

		return "CREATE TABLE {$table} (
			id              BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
			workflow_id     BIGINT UNSIGNED  NOT NULL,
			trigger_type    VARCHAR(50)      NOT NULL COMMENT 'on_publish|on_save_post|on_schedule|on_user_register|on_api_call|manual',
			hook_event      VARCHAR(100)     NULL     COMMENT 'WordPress hook to listen for',
			hook_priority   INT              NOT NULL DEFAULT 10,
			schedule_expr   VARCHAR(100)     NULL     COMMENT 'Cron expression if trigger_type is on_schedule',
			trigger_config  LONGTEXT         NULL     COMMENT 'JSON: additional config for the trigger',
			is_active       TINYINT(1)       NOT NULL DEFAULT 1,
			created_at      DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at      DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY idx_wft_workflow (workflow_id),
			KEY idx_wft_type (trigger_type),
			KEY idx_wft_hook (hook_event),
			KEY idx_wft_active (is_active)
		) {$charset};";
	}

	/**
	 * DDL for the workflow runs table.
	 *
	 * @since 1.0.0
	 * @param string $charset Collation string.
	 * @return string
	 */
	private function get_runs_ddl( string $charset ): string {
		$table = $this->get_runs_table();

		return "CREATE TABLE {$table} (
			id              BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
			workflow_id     BIGINT UNSIGNED  NOT NULL,
			status          VARCHAR(20)      NOT NULL DEFAULT 'pending' COMMENT 'pending|running|paused|completed|failed|cancelled',
			trigger_type    VARCHAR(50)      NULL     COMMENT 'How this run was triggered',
			trigger_source  VARCHAR(255)     NULL     COMMENT 'Entity that triggered (post_id, user_id, api_key, etc.)',
			config_snapshot LONGTEXT         NULL     COMMENT 'JSON: workflow config at time of run',
			context_data    LONGTEXT         NULL     COMMENT 'JSON: mutable context passed between steps',
			started_at      DATETIME         NULL,
			completed_at    DATETIME         NULL,
			duration_ms     INT UNSIGNED     NULL,
			total_steps     INT UNSIGNED     NOT NULL DEFAULT 0,
			completed_steps INT UNSIGNED     NOT NULL DEFAULT 0,
			failed_steps    INT UNSIGNED     NOT NULL DEFAULT 0,
			error_message   TEXT             NULL,
			created_by      BIGINT UNSIGNED  NOT NULL DEFAULT 0,
			created_at      DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY idx_wfr_workflow (workflow_id),
			KEY idx_wfr_status (status),
			KEY idx_wfr_created (created_at),
			KEY idx_wfr_trigger (trigger_type)
		) {$charset};";
	}

	/**
	 * DDL for the workflow run steps table.
	 *
	 * @since 1.0.0
	 * @param string $charset Collation string.
	 * @return string
	 */
	private function get_run_steps_ddl( string $charset ): string {
		$table = $this->get_run_steps_table();

		return "CREATE TABLE {$table} (
			id              BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
			run_id          BIGINT UNSIGNED  NOT NULL,
			step_index      INT UNSIGNED     NOT NULL COMMENT 'Order of step in workflow',
			step_id         VARCHAR(100)     NULL     COMMENT 'Unique step identifier from workflow definition',
			step_type       VARCHAR(50)      NOT NULL COMMENT 'Class/type of step',
			step_config     LONGTEXT         NULL     COMMENT 'JSON: the step parameters from workflow definition',
			status          VARCHAR(20)      NOT NULL DEFAULT 'pending' COMMENT 'pending|running|completed|skipped|failed|retrying',
			parallel_group  INT UNSIGNED     NULL     COMMENT 'Group ID for parallel execution',
			input_data      LONGTEXT         NULL     COMMENT 'JSON: input data passed to this step',
			output_data     LONGTEXT         NULL     COMMENT 'JSON: output data produced by this step',
			started_at      DATETIME         NULL,
			completed_at    DATETIME         NULL,
			duration_ms     INT UNSIGNED     NULL,
			attempt_count   INT UNSIGNED     NOT NULL DEFAULT 1,
			max_attempts    INT UNSIGNED     NOT NULL DEFAULT 1,
			last_error      TEXT             NULL,
			retry_delay_ms  INT UNSIGNED     NULL     COMMENT 'Delay before next retry attempt',
			condition_result VARCHAR(10)     NULL     COMMENT 'passed|failed|not_evaluated',
			PRIMARY KEY  (id),
			KEY idx_wfrs_run (run_id),
			KEY idx_wfrs_status (status),
			KEY idx_wfrs_step_type (step_type),
			KEY idx_wfrs_parallel (run_id, parallel_group)
		) {$charset};";
	}

	/**
	 * DDL for the workflow logs table.
	 *
	 * @since 1.0.0
	 * @param string $charset Collation string.
	 * @return string
	 */
	private function get_logs_ddl( string $charset ): string {
		$table = $this->get_logs_table();

		return "CREATE TABLE {$table} (
			id              BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
			run_id          BIGINT UNSIGNED  NULL,
			workflow_id     BIGINT UNSIGNED  NULL,
			step_id         BIGINT UNSIGNED  NULL     COMMENT 'FK to wfg_workflow_run_steps.id',
			event           VARCHAR(100)     NOT NULL,
			message         TEXT             NOT NULL,
			level           VARCHAR(20)      NOT NULL DEFAULT 'info' COMMENT 'info|warning|error|success|debug',
			context         LONGTEXT         NULL     COMMENT 'JSON: structured event data',
			user_id         BIGINT UNSIGNED  NOT NULL DEFAULT 0,
			created_at      DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY idx_wfl_run (run_id),
			KEY idx_wfl_workflow (workflow_id),
			KEY idx_wfl_event (event),
			KEY idx_wfl_level (level),
			KEY idx_wfl_created (created_at)
		) {$charset};";
	}

	/**
	 * DDL for the workflow meta table.
	 *
	 * @since 1.0.0
	 * @param string $charset Collation string.
	 * @return string
	 */
	private function get_meta_ddl( string $charset ): string {
		$table = $this->get_meta_table();

		return "CREATE TABLE {$table} (
			id              BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
			workflow_id     BIGINT UNSIGNED  NOT NULL,
			meta_key        VARCHAR(255)     NOT NULL,
			meta_value      LONGTEXT         NULL,
			PRIMARY KEY  (id),
			KEY idx_wfm_workflow (workflow_id),
			KEY idx_wfm_key (workflow_id, meta_key(191))
		) {$charset};";
	}
}
