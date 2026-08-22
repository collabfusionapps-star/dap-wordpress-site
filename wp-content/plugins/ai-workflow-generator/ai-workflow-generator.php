<?php
/**
 * AI Workflow Generator
 *
 * @package           AIWorkflowGenerator
 * @author            Agency Automation
 * @copyright         2026 Agency Automation
 * @license           GPL-2.0-or-later
 *
 * @wordpress-plugin
 * Plugin Name:       AI Workflow Generator
 * Plugin URI:        https://agency-automation.example.com/plugins/ai-workflow-generator
 * Description:       Define, execute, and monitor multi-step WordPress workflows with AI-powered generation, optimization, and self-healing. Automate site scaffolding, content pipelines, and maintenance tasks.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      8.1
 * Author:            Agency Automation
 * Author URI:        https://agency-automation.example.com
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       workflow-generator
 * Domain Path:       /languages
 */

defined( 'ABSPATH' ) || exit;

/**
 * Current plugin version.
 */
define( 'WFG_VERSION', '1.0.0' );

/**
 * Plugin base path constant.
 */
define( 'WFG_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

/**
 * Plugin base URL constant.
 */
define( 'WFG_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Plugin option name for database version.
 */
define( 'WFG_DB_VERSION_OPTION', 'wfg_db_version' );

/**
 * Plugin option name for storing settings.
 */
define( 'WFG_OPTION_NAME', 'wfg_settings' );

// ---------------------------------------------------------------------------
// Autoloader
// ---------------------------------------------------------------------------

require_once WFG_PLUGIN_DIR . 'src/Autoloader.php';

\WPAgency\WorkflowGenerator\Autoloader::register();

// ---------------------------------------------------------------------------
// Hook the activation, deactivation, and uninstall actions
// ---------------------------------------------------------------------------

register_activation_hook( __FILE__, array( 'WPAgency\WorkflowGenerator\Core\Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'WPAgency\WorkflowGenerator\Core\Deactivator', 'deactivate' ) );

// ---------------------------------------------------------------------------
// Bootstrap the plugin
// ---------------------------------------------------------------------------

/**
 * Begins execution of the plugin.
 *
 * @since 1.0.0
 * @return \WPAgency\WorkflowGenerator\Core\Plugin
 */
function wfg_run(): \WPAgency\WorkflowGenerator\Core\Plugin {
	static $plugin = null;

	if ( null === $plugin ) {
		$plugin = new \WPAgency\WorkflowGenerator\Core\Plugin();
		$plugin->initialize();
	}

	return $plugin;
}

wfg_run();
