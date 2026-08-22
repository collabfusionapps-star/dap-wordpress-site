<?php
/**
 * Security Hardening Suite
 *
 * @package           SHS
 * @author            Your Agency
 * @copyright         2026 Your Agency
 * @license           GPL-2.0-or-later
 *
 * @wordpress-plugin
 * Plugin Name:       Security Hardening Suite
 * Plugin URI:        https://example.com/plugins/security-hardening-suite
 * Description:       Comprehensive WordPress security plugin: hardens configuration, monitors file integrity, detects unauthorized changes, manages security headers, secures logins with 2FA/TOTP, and generates security reports.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Your Agency
 * Author URI:        https://example.com
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       security-hardening-suite
 * Domain Path:       /languages
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
    die;
}

/**
 * Current plugin version.
 */
define( 'SHS_VERSION', '1.0.0' );

/**
 * Plugin base path constant.
 */
define( 'SHS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

/**
 * Plugin base URL constant.
 */
define( 'SHS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Plugin option name for storing settings.
 */
define( 'SHS_OPTION_NAME', 'shs_settings' );

/**
 * Plugin option name for storing integrity hash data.
 */
define( 'SHS_INTEGRITY_OPTION', 'shs_file_integrity' );

/**
 * Plugin option name for storing audit logs.
 */
define( 'SHS_LOG_OPTION', 'shs_audit_log' );

/**
 * Plugin database version option.
 */
define( 'SHS_DB_VERSION_OPTION', 'shs_db_version' );

// ---------------------------------------------------------------------------
// Autoloader
// ---------------------------------------------------------------------------

require_once SHS_PLUGIN_DIR . 'src/Autoloader.php';

\SHS\Autoloader::register();

// ---------------------------------------------------------------------------
// Hook the activation, deactivation, and uninstall actions
// ---------------------------------------------------------------------------

register_activation_hook( __FILE__, array( 'SHS\Core\Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'SHS\Core\Deactivator', 'deactivate' ) );

// ---------------------------------------------------------------------------
// Bootstrap the plugin
// ---------------------------------------------------------------------------

/**
 * Begins execution of the plugin.
 *
 * @since 1.0.0
 * @return \SHS\Core\Plugin
 */
function shs_run(): \SHS\Core\Plugin {
    static $plugin = null;

    if ( null === $plugin ) {
        $plugin = new \SHS\Core\Plugin();
        $plugin->initialize();
    }

    return $plugin;
}

shs_run();
