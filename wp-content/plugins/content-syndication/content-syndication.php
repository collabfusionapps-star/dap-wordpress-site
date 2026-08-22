<?php
/**
 * Content Syndication
 *
 * @package           ContentSyndication
 * @author            Agency Automation
 * @license           GPL-2.0-or-later
 *
 * @wordpress-plugin
 * Plugin Name:       Content Syndication
 * Plugin URI:        https://agency-automation.example.com/plugins/content-syndication
 * Description:       Pull content from external APIs and create WordPress posts with scheduled imports, duplicate detection, and full admin management.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            Agency Automation
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       content-syndication
 * Domain Path:       /languages
 * Network:           true
 */

defined( 'ABSPATH' ) || exit;

define( 'CSYND_VERSION', '1.0.0' );
define( 'CSYND_PLUGIN_FILE', __FILE__ );
define( 'CSYND_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'CSYND_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * PSR-4 autoloader for plugin classes.
 */
spl_autoload_register( function ( $class ) {
	$prefix = 'ContentSyndication\\';
	$base   = CSYND_PLUGIN_DIR . 'includes/';

	if ( 0 !== strncmp( $prefix, $class, strlen( $prefix ) ) ) {
		return;
	}

	$relative_class = substr( $class, strlen( $prefix ) );
	$file           = $base . str_replace( '\\', '/', $relative_class ) . '.php';

	if ( file_exists( $file ) ) {
		require_once $file;
	}
} );

/**
 * Plugin activation hook.
 */
register_activation_hook( __FILE__, array( 'ContentSyndication\Database\Schema', 'activate' ) );

/**
 * Plugin deactivation hook.
 */
register_deactivation_hook( __FILE__, array( 'ContentSyndication\Cron\Scheduler', 'deactivate' ) );

/**
 * Bootstrap the plugin.
 */
function csynd_init(): void {
	static $initialized = false;
	if ( $initialized ) {
		return;
	}
	$initialized = true;

	$schema    = new ContentSyndication\Database\Schema();
	$logger    = new ContentSyndication\Logger\DatabaseLogger();
	$dedup     = new ContentSyndication\Deduplicator\Deduplicator();
	$source_mgr = new ContentSyndication\Manager\SourceManager( $schema, $logger );
	$scheduler = new ContentSyndication\Cron\Scheduler( $source_mgr, $logger );

	// Wire up admin.
	if ( is_admin() ) {
		new ContentSyndication\Admin\AdminPage( $source_mgr, $logger, $scheduler );
	}

	// Wire up REST API.
	add_action( 'rest_api_init', array( new ContentSyndication\Api\RestController( $source_mgr, $logger, $dedup ), 'register_routes' ) );

	// Wire up cron.
	$scheduler->register_hooks();

	// Load translations.
	load_plugin_textdomain( 'content-syndication', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
add_action( 'plugins_loaded', 'csynd_init' );
