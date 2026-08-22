<?php
/**
 * Database schema and migration handler.
 *
 * @package TemplateFactory\Database
 * @since   1.0.0
 */

namespace WPAgency\TemplateFactory\Database;

use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * Manages creation, upgrade, and teardown of custom plugin tables.
 *
 * Tables:
 *   - tfactory_templates   — Main template registry
 *   - tfactory_versions    — Template version history
 *   - tfactory_meta        — Template metadata (key-value)
 *   - tfactory_assets      — Associated CSS/JS assets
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
			$this->get_templates_table() => $this->get_templates_ddl( $charset ),
			$this->get_versions_table()  => $this->get_versions_ddl( $charset ),
			$this->get_meta_table()      => $this->get_meta_ddl( $charset ),
			$this->get_assets_table()    => $this->get_assets_ddl( $charset ),
		);

		foreach ( $tables as $table_name => $ddl ) {
			if ( $this->wpdb->get_var( "SHOW TABLES LIKE '{$table_name}'" ) !== $table_name ) {
				dbDelta( $ddl );
			}
		}

		if ( (int) get_option( TF_DB_VERSION_OPTION, 0 ) < self::DB_VERSION ) {
			$this->migrate( (int) get_option( TF_DB_VERSION_OPTION, 0 ) );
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
		update_option( TF_DB_VERSION_OPTION, self::DB_VERSION );
	}

	/**
	 * Get the templates table name.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_templates_table(): string {
		return $this->wpdb->base_prefix . 'tfactory_templates';
	}

	/**
	 * Get the versions table name.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_versions_table(): string {
		return $this->wpdb->base_prefix . 'tfactory_versions';
	}

	/**
	 * Get the meta table name.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_meta_table(): string {
		return $this->wpdb->base_prefix . 'tfactory_meta';
	}

	/**
	 * Get the assets table name.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_assets_table(): string {
		return $this->wpdb->base_prefix . 'tfactory_assets';
	}

	/**
	 * DDL for the templates registry table.
	 *
	 * @since 1.0.0
	 * @param string $charset Collation string.
	 * @return string
	 */
	private function get_templates_ddl( string $charset ): string {
		$table = $this->get_templates_table();

		return "CREATE TABLE {$table} (
			id              BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
			name            VARCHAR(255)     NOT NULL,
			slug            VARCHAR(255)     NOT NULL DEFAULT '',
			description     TEXT             NULL,
			type            VARCHAR(50)      NOT NULL DEFAULT 'page' COMMENT 'page|post|cpt|block|acf_group',
			status          VARCHAR(20)      NOT NULL DEFAULT 'draft' COMMENT 'draft|published|archived',
			version         INT UNSIGNED     NOT NULL DEFAULT 1,
			config          LONGTEXT         NULL     COMMENT 'JSON: full template configuration',
			thumbnail       VARCHAR(255)     NULL     COMMENT 'URL to template preview image',
			author_id       BIGINT UNSIGNED  NOT NULL DEFAULT 0,
			is_locked       TINYINT(1)       NOT NULL DEFAULT 0 COMMENT 'Prevent modifications',
			parent_id       BIGINT UNSIGNED  NULL     COMMENT 'Parent template ID for inheritance',
			created_at      DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at      DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY uk_template_slug (slug),
			KEY idx_template_status (status),
			KEY idx_template_type  (type),
			KEY idx_template_author (author_id),
			KEY idx_template_parent (parent_id)
		) {$charset};";
	}

	/**
	 * DDL for the template versions table.
	 *
	 * @since 1.0.0
	 * @param string $charset Collation string.
	 * @return string
	 */
	private function get_versions_ddl( string $charset ): string {
		$table = $this->get_versions_table();

		return "CREATE TABLE {$table} (
			id              BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
			template_id     BIGINT UNSIGNED  NOT NULL,
			version_number  INT UNSIGNED     NOT NULL,
			config_snapshot LONGTEXT         NOT NULL COMMENT 'JSON: complete template config at this version',
			changelog       TEXT             NULL     COMMENT 'Description of changes',
			created_by      BIGINT UNSIGNED  NOT NULL DEFAULT 0,
			created_at      DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY idx_ver_template (template_id),
			KEY idx_ver_number  (template_id, version_number)
		) {$charset};";
	}

	/**
	 * DDL for the template meta table.
	 *
	 * @since 1.0.0
	 * @param string $charset Collation string.
	 * @return string
	 */
	private function get_meta_ddl( string $charset ): string {
		$table = $this->get_meta_table();

		return "CREATE TABLE {$table} (
			id              BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
			template_id     BIGINT UNSIGNED  NOT NULL,
			meta_key        VARCHAR(255)     NOT NULL,
			meta_value      LONGTEXT         NULL,
			PRIMARY KEY  (id),
			KEY idx_meta_template (template_id),
			KEY idx_meta_key      (template_id, meta_key(191))
		) {$charset};";
	}

	/**
	 * DDL for the template assets table.
	 *
	 * @since 1.0.0
	 * @param string $charset Collation string.
	 * @return string
	 */
	private function get_assets_ddl( string $charset ): string {
		$table = $this->get_assets_table();

		return "CREATE TABLE {$table} (
			id              BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
			template_id     BIGINT UNSIGNED  NOT NULL,
			asset_type      VARCHAR(50)      NOT NULL COMMENT 'css|js|font|image|other',
			asset_key       VARCHAR(255)     NOT NULL COMMENT 'unique identifier within template',
			asset_url       TEXT             NULL     COMMENT 'URL to asset (CDN or local)',
			asset_path      TEXT             NULL     COMMENT 'Local file path',
			asset_content   LONGTEXT         NULL     COMMENT 'Inline CSS/JS content',
			dependencies    TEXT             NULL     COMMENT 'JSON: asset dependency array',
			enqueue_on      VARCHAR(50)      NOT NULL DEFAULT 'both' COMMENT 'frontend|editor|both',
			priority        INT              NOT NULL DEFAULT 10,
			created_at      DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY idx_asst_template (template_id),
			KEY idx_asst_type    (asset_type)
		) {$charset};";
	}
}
