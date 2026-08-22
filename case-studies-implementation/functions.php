<?php
/**
 * Modern Theme Functions
 *
 * @link https://developer.wordpress.org/themes/basics/theme-functions/
 *
 * @package ModernTheme
 * @since   1.0.0
 */

declare(strict_types=1);

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ---------------------------------------------------------------------------
// 1. Autoload (Composer)
// ---------------------------------------------------------------------------
$composer_autoload = __DIR__ . '/vendor/autoload.php';
if ( file_exists( $composer_autoload ) ) {
	require_once $composer_autoload;
}

// ---------------------------------------------------------------------------
// 1b. Performance module bootstrap
// ---------------------------------------------------------------------------
$perf_bootstrap = __DIR__ . '/../src/performance/bootstrap.php';
if ( file_exists( $perf_bootstrap ) ) {
	require_once $perf_bootstrap;
}

// ---------------------------------------------------------------------------
// 1c. AI Automation module bootstrap (site generation, provisioning, etc.)
// ---------------------------------------------------------------------------
$automation_bootstrap = __DIR__ . '/../src/automation/bootstrap.php';
if ( file_exists( $automation_bootstrap ) ) {
	require_once $automation_bootstrap;
}

// ---------------------------------------------------------------------------
// 1d. Schema & Internal Linking module bootstrap
// ---------------------------------------------------------------------------
$schema_bootstrap = __DIR__ . '/../src/schema/bootstrap.php';
if ( file_exists( $schema_bootstrap ) ) {
	require_once $schema_bootstrap;
}

// ---------------------------------------------------------------------------
// 2. Bootstrap the theme class
// ---------------------------------------------------------------------------
if ( ! defined( 'MODERN_THEME_FILE' ) ) {
	define( 'MODERN_THEME_FILE', __FILE__ );
}

if ( ! defined( 'MODERN_THEME_DIR' ) ) {
	define( 'MODERN_THEME_DIR', __DIR__ );
}

if ( ! defined( 'MODERN_THEME_URL' ) ) {
	define( 'MODERN_THEME_URL', get_template_directory_uri() );
}

// Load core classes.
require_once MODERN_THEME_DIR . '/inc/class-theme.php';
require_once MODERN_THEME_DIR . '/inc/class-assets.php';
require_once MODERN_THEME_DIR . '/inc/class-acf-blocks.php';
require_once MODERN_THEME_DIR . '/inc/class-post-types.php';
require_once MODERN_THEME_DIR . '/inc/class-case-study-fields.php';
require_once MODERN_THEME_DIR . '/inc/class-case-study-query.php';
require_once MODERN_THEME_DIR . '/inc/class-taxonomies.php';
require_once MODERN_THEME_DIR . '/inc/class-rest-api.php';
require_once MODERN_THEME_DIR . '/inc/class-cli.php';
require_once MODERN_THEME_DIR . '/inc/helpers.php';
require_once MODERN_THEME_DIR . '/inc/navigation.php';

// ---------------------------------------------------------------------------
// 2b. Bootstrap the multi-site database module
// ---------------------------------------------------------------------------
if ( file_exists( MODERN_THEME_DIR . '/database/index.php' ) ) {
	require_once MODERN_THEME_DIR . '/database/index.php';

	// Register migration hooks so tables are created on theme activation.
	\ModernTheme\Database\register_migration_hooks();
}

// ---------------------------------------------------------------------------
// 3. Kick off the theme
// ---------------------------------------------------------------------------
/**
 * Initialize the theme.
 */
add_action( 'after_setup_theme', [ ModernTheme\Theme::class, 'get_instance' ] );
