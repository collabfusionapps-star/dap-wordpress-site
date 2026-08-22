<?php
/**
 * Plugin activation handler.
 *
 * @package TemplateFactory\Core
 * @since   1.0.0
 */

namespace WPAgency\TemplateFactory\Core;

use WPAgency\TemplateFactory\Database\Schema;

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
		if ( ! get_option( TF_OPTION_NAME ) ) {
			add_option( TF_OPTION_NAME, self::default_settings() );
		}

		// Create the templates directory if it does not exist.
		$templates_dir = TF_PLUGIN_DIR . 'templates';
		if ( ! file_exists( $templates_dir ) ) {
			wp_mkdir_p( $templates_dir );
		}

		// Create the exports directory.
		$exports_dir = TF_PLUGIN_DIR . 'exports';
		if ( ! file_exists( $exports_dir ) ) {
			wp_mkdir_p( $exports_dir );
		}

		// Flush rewrite rules for the template post type.
		$registry = new \WPAgency\TemplateFactory\Registry\TemplateRegistry( $schema );
		$registry->register_post_type();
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
			'default_post_status'        => 'draft',
			'default_post_author'        => get_current_user_id(),
			'image_sizes'                => array( 'full', 'large', 'medium', 'thumbnail' ),
			'seo_enabled'                => true,
			'ai_api_key'                 => '',
			'ai_provider'                => 'openai',
			'ai_model'                   => 'gpt-4',
			'generate_featured_images'   => true,
			'enable_versioning'          => true,
			'max_versions_per_template'  => 25,
		);
	}
}
