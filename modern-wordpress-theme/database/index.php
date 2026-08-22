<?php
/**
 * Database Module Bootstrap
 *
 * Initializes the multi-site CMS database module, loads all
 * repository classes, and provides helper functions for
 * convenient access to table repositories.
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

// ---------------------------------------------------------------------------
// Module path constant
// ---------------------------------------------------------------------------

if ( ! defined( 'ModernTheme\Database\DATABASE_MODULE_PATH' ) ) {
	define( 'ModernTheme\Database\DATABASE_MODULE_PATH', __DIR__ );
}

// ---------------------------------------------------------------------------
// Load all class files in dependency order
// ---------------------------------------------------------------------------

// 1. Base abstraction.
require_once __DIR__ . '/class-db.php';

// 2. Entity repositories (listed alphabetically; no inter-dependency
//    among them except they all extend DB).
require_once __DIR__ . '/class-sites.php';
require_once __DIR__ . '/class-pages.php';
require_once __DIR__ . '/class-media.php';
require_once __DIR__ . '/class-users.php';
require_once __DIR__ . '/class-settings.php';
require_once __DIR__ . '/class-analytics.php';

// 3. Migration and seed utilities.
require_once __DIR__ . '/class-migrator.php';
require_once __DIR__ . '/class-seeder.php';

// ---------------------------------------------------------------------------
// Repository registry (singleton cache)
// ---------------------------------------------------------------------------

/**
 * Get a database repository instance by table key.
 *
 * Returns the same instance on subsequent calls using a static cache.
 * This is the primary way to access table repositories throughout
 * the theme codebase.
 *
 * Accepted keys:
 *   - 'sites'     => Sites
 *   - 'pages'     => Pages
 *   - 'media'     => Media
 *   - 'users'     => Users
 *   - 'settings'  => Settings
 *   - 'analytics' => Analytics
 *
 * @param  string $key Table identifier.
 * @return DB|null     Repository instance, or null if key is unknown.
 */
function db( string $key ): ?DB {
	static $instances = [];

	if ( isset( $instances[ $key ] ) ) {
		return $instances[ $key ];
	}

	$class_map = [
		'sites'     => Sites::class,
		'pages'     => Pages::class,
		'media'     => Media::class,
		'users'     => Users::class,
		'settings'  => Settings::class,
		'analytics' => Analytics::class,
	];

	if ( ! isset( $class_map[ $key ] ) ) {
		_doing_it_wrong(
			__FUNCTION__,
			esc_html( sprintf( 'Unknown database table key: %s', $key ) ),
			'1.0.0'
		);
		return null;
	}

	$instances[ $key ] = new $class_map[ $key ]();

	return $instances[ $key ];
}

// ---------------------------------------------------------------------------
// Migration hooks
// ---------------------------------------------------------------------------

/**
 * Register hooks so that the database schema is created on theme activation.
 *
 * Call this during theme setup (e.g. in functions.php or the Theme class).
 *
 * @return void
 */
function register_migration_hooks(): void {
	add_action(
		'after_switch_theme',
		function () {
			$migrator = new Migrator();
			$result   = $migrator->run();

			if ( ! $result['success'] && ! empty( $result['errors'] ) ) {
				error_log(
					sprintf(
						'[Modern Theme DB] Migration completed with errors: %s',
						implode( '; ', $result['errors'] )
					)
				);
			}
		}
	);
}

// ---------------------------------------------------------------------------
// Table metadata
// ---------------------------------------------------------------------------

/**
 * Get a list of all database tables managed by this module.
 *
 * Returns an associative array keyed by table identifier with
 * human-readable labels.
 *
 * @return array<string, array{name: string, label: string, description: string}>
 */
function get_database_tables(): array {
	return [
		'sites'    => [
			'name'        => 'multisite_sites',
			'label'       => __( 'Sites', 'modern-theme' ),
			'description' => __( 'Multi-site network site records.', 'modern-theme' ),
		],
		'pages'    => [
			'name'        => 'multisite_pages',
			'label'       => __( 'Pages', 'modern-theme' ),
			'description' => __( 'Multi-site page content with hierarchy.', 'modern-theme' ),
		],
		'media'    => [
			'name'        => 'multisite_media',
			'label'       => __( 'Media', 'modern-theme' ),
			'description' => __( 'Multi-site media/file records.', 'modern-theme' ),
		],
		'users'    => [
			'name'        => 'multisite_users',
			'label'       => __( 'Users', 'modern-theme' ),
			'description' => __( 'Multi-site user accounts with roles.', 'modern-theme' ),
		],
		'settings' => [
			'name'        => 'multisite_settings',
			'label'       => __( 'Settings', 'modern-theme' ),
			'description' => __( 'Multi-site key-value settings store.', 'modern-theme' ),
		],
		'analytics' => [
			'name'        => 'multisite_analytics',
			'label'       => __( 'Analytics', 'modern-theme' ),
			'description' => __( 'Multi-site daily analytics data.', 'modern-theme' ),
		],
	];
}
