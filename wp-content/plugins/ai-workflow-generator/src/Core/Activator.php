<?php
/**
 * Plugin activation handler.
 *
 * @package AIWorkflowGenerator\Core
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Core;

use WPAgency\WorkflowGenerator\Database\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Fired during plugin activation.
 *
 * Creates database tables, sets default options, and flushes rewrite rules.
 *
 * @since 1.0.0
 */
class Activator {

	/**
	 * Perform activation tasks.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function activate(): void {
		$schema = new Schema();
		$schema->create_tables();
		$schema->set_db_version();

		// Set default options.
		if ( ! get_option( WFG_OPTION_NAME ) ) {
			add_option( WFG_OPTION_NAME, self::default_settings() );
		}

		// Flush rewrite rules for any custom post types or endpoints.
		flush_rewrite_rules();
	}

	/**
	 * Default plugin settings.
	 *
	 * @since 1.0.0
	 * @return array<string, mixed>
	 */
	private static function default_settings(): array {
		return array(
			'ai_api_key'        => '',
			'ai_provider'       => 'openai',
			'ai_model'          => 'gpt-4',
			'default_retry'     => 3,
			'default_timeout'   => 300,
			'log_retention_days' => 90,
		);
	}
}
