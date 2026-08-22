<?php
/**
 * Database Migration Handler
 *
 * Creates, drops, and inspects the six multi-site tables using
 * WordPress's dbDelta() function for safe schema migrations.
 *
 * @package ModernTheme\Database
 * @since   1.0.0
 */

declare(strict_types=1);

namespace ModernTheme\Database;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Migration handler for the multi-site CMS tables.
 *
 * Uses dbDelta() from wp-admin/includes/upgrade.php for safe,
 * idempotent table creation. Tracks schema version via a
 * WordPress option (modern_theme_db_version).
 */
class Migrator {

	/**
	 * Current schema version.
	 *
	 * Increment this when making schema changes so that
	 * the migration runs again.
	 */
	private const SCHEMA_VERSION = '1.0.0';

	/**
	 * WordPress database instance.
	 *
	 * @var \wpdb
	 */
	private \wpdb $wpdb;

	/**
	 * Table prefix.
	 *
	 * @var string
	 */
	private string $prefix;

	/**
	 * List of table names (unprefixed) managed by this migrator.
	 *
	 * @var array<int, string>
	 */
	private array $tables = [
		'multisite_sites',
		'multisite_users',
		'multisite_pages',
		'multisite_media',
		'multisite_settings',
		'multisite_analytics',
	];

	/**
	 * Constructor.
	 */
	public function __construct() {
		global $wpdb;
		$this->wpdb   = $wpdb;
		$this->prefix = $wpdb->prefix;
	}

	/**
	 * Run all migrations: create tables and update schema version.
	 *
	 * Requires wp-admin/includes/upgrade.php for dbDelta().
	 *
	 * @return array{
	 *     success: bool,
	 *     message: string,
	 *     tables_created: int,
	 *     errors: array<int, string>
	 * }
	 */
	public function run(): array {
		$results = [
			'success'        => true,
			'message'        => '',
			'tables_created' => 0,
			'errors'         => [],
		];

		// Safeguard: ensure upgrade.php is loaded for dbDelta().
		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		$sql = $this->get_create_table_sql();

		$delta_result = dbDelta( $sql );

		// dbDelta returns an array of SQL statements that were executed.
		// We count created/altered tables from the output.
		$created = 0;
		foreach ( $delta_result as $message ) {
			if ( preg_match( '/^Created\s+(TABLE|table)/', $message ) ) {
				++$created;
			}
		}

		// Now add foreign key constraints (dbDelta does not handle them well).
		$fk_errors = $this->add_foreign_key_constraints();

		$results['tables_created'] = $created;
		$results['errors']         = $fk_errors;

		if ( ! empty( $fk_errors ) ) {
			$results['success'] = false;
			$results['message'] = sprintf(
				/* translators: %d: number of tables created, %d: number of FK errors */
				__( 'Migration completed: %1$d tables processed, %2$d foreign key errors.', 'modern-theme' ),
				$created,
				count( $fk_errors )
			);
		} else {
			$results['message'] = sprintf(
				/* translators: %d: number of tables created */
				__( 'Migration successful: %d tables processed.', 'modern-theme' ),
				$created
			);
		}

		$this->set_schema_version( self::SCHEMA_VERSION );

		return $results;
	}

	/**
	 * Drop all six multi-site tables (for clean rollback).
	 *
	 * @return array{success: bool, message: string, tables_dropped: int}
	 */
	public function drop_tables(): array {
		$dropped = 0;

		// Drop in reverse dependency order.
		$reverse_order = array_reverse( $this->tables );

		foreach ( $reverse_order as $table ) {
			$full_name = $this->prefix . $table;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.DirectQuery
			$result = $this->wpdb->query( "DROP TABLE IF EXISTS `{$full_name}`" );

			if ( false !== $result ) {
				++$dropped;
			}
		}

		$this->set_schema_version( '0.0.0' );

		return [
			'success'       => $dropped === count( $this->tables ),
			'message'       => sprintf(
				/* translators: %d: number of tables dropped */
				__( 'Dropped %d tables.', 'modern-theme' ),
				$dropped
			),
			'tables_dropped' => $dropped,
		];
	}

	/**
	 * Check whether all six tables exist in the database.
	 *
	 * @return bool True if all tables are present.
	 */
	public function has_tables(): bool {
		$missing = $this->get_missing_tables();

		return empty( $missing );
	}

	/**
	 * Get the status of each table.
	 *
	 * @return array<int, array{table: string, exists: bool, row_count: int}>
	 */
	public function get_table_status(): array {
		$status = [];

		foreach ( $this->tables as $table ) {
			$full_name = $this->prefix . $table;

			$exists = $this->wpdb->get_var(
				$this->wpdb->prepare(
					"SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = %s AND table_name = %s",
					DB_NAME,
					$full_name
				)
			);

			$row_count = 0;
			if ( $exists ) {
				$row_count = (int) $this->wpdb->get_var(
					"SELECT COUNT(*) FROM `{$full_name}`" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				);
			}

			$status[] = [
				'table'     => $table,
				'exists'    => (bool) $exists,
				'row_count' => $row_count,
			];
		}

		return $status;
	}

	/**
	 * Get the stored schema version.
	 *
	 * @return string Current version, or '0.0.0' if not set.
	 */
	public function get_schema_version(): string {
		$version = get_option( 'modern_theme_db_version', '0.0.0' );

		return is_string( $version ) ? $version : '0.0.0';
	}

	/**
	 * Store the schema version.
	 *
	 * @param string $version Semantic version string.
	 * @return void
	 */
	public function set_schema_version( string $version ): void {
		update_option( 'modern_theme_db_version', $version, false );
	}

	/**
	 * Get the array of CREATE TABLE SQL statements for dbDelta.
	 *
	 * Note: dbDelta handles column additions/alterations to existing
	 * tables, but it does not manage foreign keys. FK constraints are
	 * added separately via add_foreign_key_constraints().
	 *
	 * @return array<int, string> Array of CREATE TABLE statements.
	 */
	private function get_create_table_sql(): array {
		$charset = $this->wpdb->get_charset_collate();

		$tables = [];

		// 1. Sites.
		$tables[] = "CREATE TABLE {$this->prefix}multisite_sites (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			domain VARCHAR(255) NOT NULL,
			name VARCHAR(255) NOT NULL,
			description TEXT NULL DEFAULT NULL,
			status ENUM('active','suspended','archived') NOT NULL DEFAULT 'active',
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			INDEX idx_sites_domain (domain),
			INDEX idx_sites_status (status)
		) {$charset};";

		// 2. Users.
		$tables[] = "CREATE TABLE {$this->prefix}multisite_users (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			email VARCHAR(255) NOT NULL,
			password_hash VARCHAR(255) NOT NULL,
			display_name VARCHAR(255) NOT NULL,
			role ENUM('super_admin','admin','editor','author','subscriber') NOT NULL DEFAULT 'subscriber',
			site_id BIGINT UNSIGNED NULL DEFAULT NULL COMMENT 'Null indicates global / super-admin scope',
			status ENUM('active','suspended','pending') NOT NULL DEFAULT 'pending',
			last_login DATETIME NULL DEFAULT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			UNIQUE INDEX idx_users_email (email),
			INDEX idx_users_site_id (site_id),
			INDEX idx_users_role (role),
			INDEX idx_users_status (status)
		) {$charset};";

		// 3. Pages.
		$tables[] = "CREATE TABLE {$this->prefix}multisite_pages (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			site_id BIGINT UNSIGNED NOT NULL,
			slug VARCHAR(200) NOT NULL,
			title TEXT NOT NULL,
			content LONGTEXT NOT NULL,
			excerpt TEXT NULL DEFAULT NULL,
			template VARCHAR(100) NOT NULL DEFAULT 'default',
			status ENUM('draft','publish','trash') NOT NULL DEFAULT 'draft',
			menu_order INT NOT NULL DEFAULT 0,
			author_id BIGINT UNSIGNED NOT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			UNIQUE INDEX idx_pages_site_slug (site_id, slug),
			INDEX idx_pages_site_id (site_id),
			INDEX idx_pages_status (status),
			INDEX idx_pages_author_id (author_id)
		) {$charset};";

		// 4. Media.
		$tables[] = "CREATE TABLE {$this->prefix}multisite_media (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			site_id BIGINT UNSIGNED NOT NULL,
			url VARCHAR(500) NOT NULL,
			type VARCHAR(100) NOT NULL COMMENT 'MIME type (image/jpeg, application/pdf, etc.)',
			file_size INT UNSIGNED NOT NULL DEFAULT 0,
			width INT UNSIGNED NULL DEFAULT NULL,
			height INT UNSIGNED NULL DEFAULT NULL,
			alt_text VARCHAR(255) NULL DEFAULT NULL,
			metadata LONGTEXT NULL DEFAULT NULL COMMENT 'JSON-encoded metadata',
			uploaded_by BIGINT UNSIGNED NOT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			INDEX idx_media_site_id (site_id),
			INDEX idx_media_type (type),
			INDEX idx_media_uploaded_by (uploaded_by)
		) {$charset};";

		// 5. Settings.
		$tables[] = "CREATE TABLE {$this->prefix}multisite_settings (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			site_id BIGINT UNSIGNED NOT NULL,
			setting_key VARCHAR(100) NOT NULL,
			setting_value LONGTEXT NOT NULL,
			autoload TINYINT NOT NULL DEFAULT 1,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			UNIQUE INDEX idx_settings_site_key (site_id, setting_key),
			INDEX idx_settings_autoload (autoload)
		) {$charset};";

		// 6. Analytics.
		$tables[] = "CREATE TABLE {$this->prefix}multisite_analytics (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			site_id BIGINT UNSIGNED NOT NULL,
			page_id BIGINT UNSIGNED NULL DEFAULT NULL,
			visit_date DATE NOT NULL,
			visits INT UNSIGNED NOT NULL DEFAULT 0,
			unique_visitors INT UNSIGNED NOT NULL DEFAULT 0,
			pageviews INT UNSIGNED NOT NULL DEFAULT 0,
			avg_time_on_page DECIMAL(10,2) NULL DEFAULT NULL,
			bounce_rate DECIMAL(5,2) NULL DEFAULT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			UNIQUE INDEX idx_analytics_site_page_date (site_id, page_id, visit_date),
			INDEX idx_analytics_site_id (site_id),
			INDEX idx_analytics_visit_date (visit_date),
			INDEX idx_analytics_page_id (page_id)
		) {$charset};";

		return $tables;
	}

	/**
	 * Add foreign key constraints to tables that have them.
	 *
	 * dbDelta does not manage foreign keys, so we add them separately
	 * with IF NOT EXISTS checks.
	 *
	 * @return array<int, string> Error messages, if any.
	 */
	private function add_foreign_key_constraints(): array {
		$errors = [];

		$constraints = [
			[
				'table'       => "{$this->prefix}multisite_users",
				'name'        => 'fk_users_site',
				'sql'         => "ALTER TABLE {$this->prefix}multisite_users
					ADD CONSTRAINT fk_users_site
					FOREIGN KEY (site_id) REFERENCES {$this->prefix}multisite_sites(id)
					ON DELETE SET NULL ON UPDATE CASCADE",
			],
			[
				'table'       => "{$this->prefix}multisite_pages",
				'name'        => 'fk_pages_site',
				'sql'         => "ALTER TABLE {$this->prefix}multisite_pages
					ADD CONSTRAINT fk_pages_site
					FOREIGN KEY (site_id) REFERENCES {$this->prefix}multisite_sites(id)
					ON DELETE CASCADE ON UPDATE CASCADE",
			],
			[
				'table'       => "{$this->prefix}multisite_pages",
				'name'        => 'fk_pages_author',
				'sql'         => "ALTER TABLE {$this->prefix}multisite_pages
					ADD CONSTRAINT fk_pages_author
					FOREIGN KEY (author_id) REFERENCES {$this->prefix}multisite_users(id)
					ON DELETE CASCADE ON UPDATE CASCADE",
			],
			[
				'table'       => "{$this->prefix}multisite_media",
				'name'        => 'fk_media_site',
				'sql'         => "ALTER TABLE {$this->prefix}multisite_media
					ADD CONSTRAINT fk_media_site
					FOREIGN KEY (site_id) REFERENCES {$this->prefix}multisite_sites(id)
					ON DELETE CASCADE ON UPDATE CASCADE",
			],
			[
				'table'       => "{$this->prefix}multisite_media",
				'name'        => 'fk_media_uploader',
				'sql'         => "ALTER TABLE {$this->prefix}multisite_media
					ADD CONSTRAINT fk_media_uploader
					FOREIGN KEY (uploaded_by) REFERENCES {$this->prefix}multisite_users(id)
					ON DELETE CASCADE ON UPDATE CASCADE",
			],
			[
				'table'       => "{$this->prefix}multisite_settings",
				'name'        => 'fk_settings_site',
				'sql'         => "ALTER TABLE {$this->prefix}multisite_settings
					ADD CONSTRAINT fk_settings_site
					FOREIGN KEY (site_id) REFERENCES {$this->prefix}multisite_sites(id)
					ON DELETE CASCADE ON UPDATE CASCADE",
			],
			[
				'table'       => "{$this->prefix}multisite_analytics",
				'name'        => 'fk_analytics_site',
				'sql'         => "ALTER TABLE {$this->prefix}multisite_analytics
					ADD CONSTRAINT fk_analytics_site
					FOREIGN KEY (site_id) REFERENCES {$this->prefix}multisite_sites(id)
					ON DELETE CASCADE ON UPDATE CASCADE",
			],
			[
				'table'       => "{$this->prefix}multisite_analytics",
				'name'        => 'fk_analytics_page',
				'sql'         => "ALTER TABLE {$this->prefix}multisite_analytics
					ADD CONSTRAINT fk_analytics_page
					FOREIGN KEY (page_id) REFERENCES {$this->prefix}multisite_pages(id)
					ON DELETE SET NULL ON UPDATE CASCADE",
			],
		];

		foreach ( $constraints as $constraint ) {
			// Check if constraint already exists.
			$check = $this->wpdb->get_var(
				$this->wpdb->prepare(
					"SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS
					 WHERE CONSTRAINT_SCHEMA = %s AND CONSTRAINT_NAME = %s AND TABLE_NAME = %s",
					DB_NAME,
					$constraint['name'],
					$constraint['table']
				)
			);

			if ( $check ) {
				continue; // Constraint already exists.
			}

			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
			$result = $this->wpdb->query( $constraint['sql'] );

			if ( false === $result ) {
				$errors[] = sprintf(
					'Failed to add constraint %s on %s: %s',
					$constraint['name'],
					$constraint['table'],
					$this->wpdb->last_error
				);
			}
		}

		return $errors;
	}

	/**
	 * Get table names that do not exist.
	 *
	 * @return array<int, string> Missing table names (prefixed).
	 */
	private function get_missing_tables(): array {
		$missing = [];

		foreach ( $this->tables as $table ) {
			$full_name = $this->prefix . $table;

			$exists = $this->wpdb->get_var(
				$this->wpdb->prepare(
					"SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = %s AND table_name = %s",
					DB_NAME,
					$full_name
				)
			);

			if ( ! $exists ) {
				$missing[] = $full_name;
			}
		}

		return $missing;
	}
}
