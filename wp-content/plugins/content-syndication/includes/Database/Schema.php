<?php
/**
 * Database schema and migration handler.
 *
 * @package ContentSyndication\Database
 */

namespace ContentSyndication\Database;

use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * Class Schema
 *
 * Manages creation, upgrade, and teardown of custom plugin tables.
 *
 * @since 1.0.0
 */
class Schema {

	/**
	 * Database version key.
	 *
	 * @var string
	 */
	const DB_VERSION_KEY = 'csynd_db_version';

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
	 */
	public function __construct() {
		global $wpdb;
		$this->wpdb = $wpdb;
	}

	/**
	 * Run on plugin activation. Creates tables and sets DB version.
	 *
	 * @return void
	 */
	public static function activate(): void {
		$schema = new self();
		$schema->create_tables();
		$schema->set_db_version();
	}

	/**
	 * Create or migrate custom tables.
	 *
	 * @return void
	 */
	public function create_tables(): void {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $this->wpdb->get_charset_collate();

		$tables = array(
			$this->get_sources_table() => $this->get_sources_ddl( $charset ),
			$this->get_log_table()     => $this->get_log_ddl( $charset ),
			$this->get_hash_table()    => $this->get_hash_ddl( $charset ),
		);

		foreach ( $tables as $table_name => $ddl ) {
			dbDelta( $ddl );
		}

		if ( get_option( self::DB_VERSION_KEY, 0 ) < self::DB_VERSION ) {
			$this->migrate( (int) get_option( self::DB_VERSION_KEY, 0 ) );
		}
	}

	/**
	 * Run incremental migrations.
	 *
	 * @param int $from_version Version to migrate from.
	 *
	 * @return void
	 */
	private function migrate( int $from_version ): void {
		switch ( $from_version ) {
			case 0:
				// Starting fresh — no migration needed, schema is created by create_tables().
				break;
			default:
				// Future: case 1: ... ; break;
				break;
		}
		$this->set_db_version();
	}

	/**
	 * Get the sources table name.
	 *
	 * @return string
	 */
	public function get_sources_table(): string {
		$prefix = $this->wpdb->base_prefix;
		return "{$prefix}csynd_sources";
	}

	/**
	 * Get the import logs table name.
	 *
	 * @return string
	 */
	public function get_log_table(): string {
		$prefix = $this->wpdb->base_prefix;
		return "{$prefix}csynd_import_logs";
	}

	/**
	 * Get the dedup hash table name.
	 *
	 * @return string
	 */
	public function get_hash_table(): string {
		$prefix = $this->wpdb->base_prefix;
		return "{$prefix}csynd_dedup_hashes";
	}

	/**
	 * DDL for sources table.
	 *
	 * @param string $charset Collation string.
	 *
	 * @return string
	 */
	private function get_sources_ddl( string $charset ): string {
		$table = $this->get_sources_table();

		return "CREATE TABLE {$table} (
			id              BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
			name            VARCHAR(255)     NOT NULL,
			feed_url        TEXT             NOT NULL,
			source_type     VARCHAR(50)      NOT NULL DEFAULT 'json',
			post_type       VARCHAR(50)      NOT NULL DEFAULT 'post',
			post_status     VARCHAR(50)      NOT NULL DEFAULT 'draft',
			post_author     BIGINT UNSIGNED  NOT NULL DEFAULT 0,
			field_mapping   LONGTEXT         NULL     COMMENT 'JSON: field mapping config',
			schedule        VARCHAR(50)      NULL     COMMENT 'cron interval or manual',
			http_headers    TEXT             NULL     COMMENT 'JSON: custom HTTP headers',
			http_body       TEXT             NULL     COMMENT 'JSON: POST body template',
			retry_limit     INT UNSIGNED     NOT NULL DEFAULT 3,
			timeout         INT UNSIGNED     NOT NULL DEFAULT 30,
			dedup_strategy  VARCHAR(50)      NOT NULL DEFAULT 'content_hash',
			dedup_scope     VARCHAR(20)      NOT NULL DEFAULT 'source' COMMENT 'source|global',
			is_active       TINYINT(1)       NOT NULL DEFAULT 1,
			last_import_at  DATETIME         NULL,
			created_at      DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at      DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY idx_source_active (is_active),
			KEY idx_source_type  (source_type)
		) {$charset};";
	}

	/**
	 * DDL for import logs table.
	 *
	 * @param string $charset Collation string.
	 *
	 * @return string
	 */
	private function get_log_ddl( string $charset ): string {
		$table = $this->get_log_table();

		return "CREATE TABLE {$table} (
			id              BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
			source_id       BIGINT UNSIGNED  NOT NULL,
			status          VARCHAR(20)      NOT NULL DEFAULT 'running' COMMENT 'running|success|partial|failed',
			items_fetched   INT UNSIGNED     NOT NULL DEFAULT 0,
			items_imported  INT UNSIGNED     NOT NULL DEFAULT 0,
			items_skipped   INT UNSIGNED     NOT NULL DEFAULT 0,
			items_failed    INT UNSIGNED     NOT NULL DEFAULT 0,
			error_message   TEXT             NULL,
			started_at      DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
			completed_at    DATETIME         NULL,
			PRIMARY KEY  (id),
			KEY idx_log_source  (source_id),
			KEY idx_log_status  (status),
			KEY idx_log_started (started_at)
		) {$charset};";
	}

	/**
	 * DDL for dedup hashes table.
	 *
	 * @param string $charset Collation string.
	 *
	 * @return string
	 */
	private function get_hash_ddl( string $charset ): string {
		$table = $this->get_hash_table();

		return "CREATE TABLE {$table} (
			id              BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
			source_id       BIGINT UNSIGNED  NOT NULL,
			content_hash    VARCHAR(64)      NOT NULL COMMENT 'SHA-256 of content',
			post_id         BIGINT UNSIGNED  NOT NULL,
			created_at      DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY idx_hash_source (source_id),
			KEY idx_hash_value  (content_hash)
		) {$charset};";
	}

	/**
	 * Persist the current DB version.
	 *
	 * @return void
	 */
	public function set_db_version(): void {
		update_option( self::DB_VERSION_KEY, self::DB_VERSION );
	}
}
