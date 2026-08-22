<?php
/**
 * Template Factory
 *
 * @package           TemplateFactory
 * @author            Agency Automation
 * @copyright         2026 Agency Automation
 * @license           GPL-2.0-or-later
 *
 * @wordpress-plugin
 * Plugin Name:       Template Factory
 * Plugin URI:        https://agency-automation.example.com/plugins/template-factory
 * Description:       WordPress template factory system — scaffold, version, render, and manage templates with ACF, Gutenberg, and WP-CLI integration.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      8.1
 * Author:            Agency Automation
 * Author URI:        https://agency-automation.example.com
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       template-factory
 * Domain Path:       /languages
 */

defined( 'ABSPATH' ) || exit;

/**
 * Current plugin version.
 */
define( 'TF_VERSION', '1.0.0' );

/**
 * Plugin base path constant.
 */
define( 'TF_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

/**
 * Plugin base URL constant.
 */
define( 'TF_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Plugin option name for database version.
 */
define( 'TF_DB_VERSION_OPTION', 'tfactory_db_version' );

/**
 * Plugin option name for storing settings.
 */
define( 'TF_OPTION_NAME', 'tfactory_settings' );

// ---------------------------------------------------------------------------
// Autoloader
// ---------------------------------------------------------------------------

require_once TF_PLUGIN_DIR . 'src/Autoloader.php';

\WPAgency\TemplateFactory\Autoloader::register();

// ---------------------------------------------------------------------------
// Hook the activation, deactivation, and uninstall actions
// ---------------------------------------------------------------------------

register_activation_hook( __FILE__, array( 'WPAgency\TemplateFactory\Core\Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'WPAgency\TemplateFactory\Core\Deactivator', 'deactivate' ) );

// ---------------------------------------------------------------------------
// Bootstrap the plugin
// ---------------------------------------------------------------------------

/**
 * Begins execution of the plugin.
 *
 * @since 1.0.0
 * @return \WPAgency\TemplateFactory\Core\Plugin
 */
function tfactory_run(): \WPAgency\TemplateFactory\Core\Plugin {
	static $plugin = null;

	if ( null === $plugin ) {
		$plugin = new \WPAgency\TemplateFactory\Core\Plugin();
		$plugin->initialize();
	}

	return $plugin;
}

tfactory_run();
