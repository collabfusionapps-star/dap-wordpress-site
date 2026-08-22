<?php
/**
 * WP-CLI commands for template management.
 *
 * @package TemplateFactory\CLI
 * @since   1.0.0
 */

namespace WPAgency\TemplateFactory\CLI;

use WPAgency\TemplateFactory\Registry\TemplateRegistry;
use WPAgency\TemplateFactory\Generator\TemplateGenerator;

defined( 'ABSPATH' ) || exit;

/**
 * WP-CLI command: wp factory template <action>
 *
 * Manages templates — create, list, info, export, import.
 *
 * ## EXAMPLE
 *
 *     wp factory template list
 *     wp factory template create "Landing Page" --type=page --status=published
 *     wp factory template export landing-page
 *
 * @since 1.0.0
 */
class TemplateCommand {

	/**
	 * Template registry instance.
	 *
	 * @var TemplateRegistry
	 */
	private TemplateRegistry $registry;

	/**
	 * Template generator instance.
	 *
	 * @var TemplateGenerator
	 */
	private TemplateGenerator $generator;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param TemplateRegistry  $registry  Template registry.
	 * @param TemplateGenerator $generator Template generator.
	 */
	public function __construct( TemplateRegistry $registry, TemplateGenerator $generator ) {
		$this->registry  = $registry;
		$this->generator = $generator;
	}

	/**
	 * Create a new template from a config file or inline parameters.
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : The template name (human-readable).
	 *
	 * [--slug=<slug>]
	 * : URL-friendly slug. Auto-generated from name if omitted.
	 *
	 * [--type=<type>]
	 * : Template type. One of: page, post, cpt, block, partial. Default: page.
	 *
	 * [--status=<status>]
	 * : Initial status. One of: draft, published. Default: draft.
	 *
	 * [--parent=<parent_id>]
	 * : Parent template ID for inheritance.
	 *
	 * [--config=<file>]
	 * : Path to a JSON config file defining the template.
	 *
	 * [--from-description=<description>]
	 * : Generate template config from natural language via AI (requires AI provider config).
	 *
	 * ## EXAMPLES
	 *
	 *     wp factory template create "Landing Page" --type=page --status=published
	 *     wp factory template create "Services" --config=./services-template.json
	 *
	 * @since 1.0.0
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative flags.
	 * @return void
	 */
	public function create( array $args, array $assoc_args ): void {
		$name = $args[0] ?? '';

		if ( empty( $name ) ) {
			\WP_CLI::error( __( 'Please provide a template name.', 'template-factory' ) );
		}

		$config = array();

		// Load config from file if provided.
		if ( ! empty( $assoc_args['config'] ) ) {
			$file_path = $assoc_args['config'];
			if ( ! file_exists( $file_path ) ) {
				\WP_CLI::error( sprintf( __( 'Config file not found: %s', 'template-factory' ), $file_path ) );
			}
			$config = json_decode( file_get_contents( $file_path ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( JSON_ERROR_NONE !== json_last_error() ) {
				\WP_CLI::error( __( 'Invalid JSON in config file.', 'template-factory' ) );
			}
		}

		// Generate from description via AI if provided.
		if ( ! empty( $assoc_args['from-description'] ) ) {
			$ai = tfactory_run()->get_ai();
			if ( ! $ai->is_available() ) {
				\WP_CLI::warning( __( 'AI provider is not configured. Creating empty template.', 'template-factory' ) );
			} else {
				\WP_CLI::line( __( 'Generating template from description...', 'template-factory' ) );
				$suggested = $ai->suggest_template_config( $assoc_args['from-description'] );
				$config    = array_merge( $config, $suggested );
			}
		}

		try {
			$template_id = $this->registry->create( array(
				'name'        => $name,
				'slug'        => $assoc_args['slug'] ?? '',
				'type'        => $assoc_args['type'] ?? 'page',
				'status'      => $assoc_args['status'] ?? 'draft',
				'parent_id'   => ! empty( $assoc_args['parent'] ) ? (int) $assoc_args['parent'] : null,
				'description' => $config['description'] ?? '',
				'config'      => $config,
			) );

			\WP_CLI::success(
				sprintf( __( 'Template "%s" created (ID: %d).', 'template-factory' ), $name, $template_id )
			);
		} catch ( \Exception $e ) {
			\WP_CLI::error( $e->getMessage() );
		}
	}

	/**
	 * List all registered templates.
	 *
	 * ## OPTIONS
	 *
	 * [--status=<status>]
	 * : Filter by status: draft, published, archived.
	 *
	 * [--type=<type>]
	 * : Filter by type: page, post, cpt, block, partial.
	 *
	 * [--search=<search>]
	 * : Search templates by name/slug.
	 *
	 * [--format=<format>]
	 * : Output format. One of: table, json, csv. Default: table.
	 *
	 * ## EXAMPLES
	 *
	 *     wp factory template list
	 *     wp factory template list --status=published --type=page --format=json
	 *
	 * @since 1.0.0
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative flags.
	 * @return void
	 */
	public function list( array $args, array $assoc_args ): void {
		list( $templates, $total ) = $this->registry->list( array(
			'status' => $assoc_args['status'] ?? '',
			'type'   => $assoc_args['type'] ?? '',
			'search' => $assoc_args['search'] ?? '',
			'limit'  => 500,
		) );

		if ( empty( $templates ) ) {
			\WP_CLI::warning( __( 'No templates found.', 'template-factory' ) );
			return;
		}

		$items = array();
		foreach ( $templates as $tpl ) {
			$items[] = array(
				'ID'         => $tpl['id'],
				'Name'       => $tpl['name'],
				'Slug'       => $tpl['slug'],
				'Type'       => $tpl['type'],
				'Status'     => $tpl['status'],
				'Version'    => $tpl['version'],
				'Updated'    => $tpl['updated_at'],
			);
		}

		\WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $items, array( 'ID', 'Name', 'Slug', 'Type', 'Status', 'Version', 'Updated' ) );
		\WP_CLI::line( sprintf( __( 'Total: %d template(s)', 'template-factory' ), $total ) );
	}

	/**
	 * Show detailed information about a template.
	 *
	 * ## OPTIONS
	 *
	 * <template>
	 * : Template ID or slug.
	 *
	 * [--show-config]
	 * : Show the full template configuration JSON.
	 *
	 * [--show-versions]
	 * : List all version history entries.
	 *
	 * [--show-assets]
	 * : List registered assets.
	 *
	 * ## EXAMPLES
	 *
	 *     wp factory template info landing-page
	 *     wp factory template info 7 --show-config
	 *
	 * @since 1.0.0
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative flags.
	 * @return void
	 */
	public function info( array $args, array $assoc_args ): void {
		$identifier = $args[0] ?? '';
		if ( empty( $identifier ) ) {
			\WP_CLI::error( __( 'Please provide a template ID or slug.', 'template-factory' ) );
		}

		$template = is_numeric( $identifier )
			? $this->registry->get( (int) $identifier )
			: $this->registry->get_by_slug( $identifier );

		if ( ! $template ) {
			\WP_CLI::error( sprintf( __( 'Template "%s" not found.', 'template-factory' ), $identifier ) );
		}

		\WP_CLI::line( sprintf( __( 'Name:        %s', 'template-factory' ), $template['name'] ) );
		\WP_CLI::line( sprintf( __( 'Slug:        %s', 'template-factory' ), $template['slug'] ) );
		\WP_CLI::line( sprintf( __( 'Type:        %s', 'template-factory' ), $template['type'] ) );
		\WP_CLI::line( sprintf( __( 'Status:      %s', 'template-factory' ), $template['status'] ) );
		\WP_CLI::line( sprintf( __( 'Version:     %d', 'template-factory' ), $template['version'] ) );
		\WP_CLI::line( sprintf( __( 'Author ID:   %d', 'template-factory' ), $template['author_id'] ) );
		\WP_CLI::line( sprintf( __( 'Parent ID:   %s', 'template-factory' ), $template['parent_id'] ?? '—' ) );
		\WP_CLI::line( sprintf( __( 'Created:     %s', 'template-factory' ), $template['created_at'] ) );
		\WP_CLI::line( sprintf( __( 'Updated:     %s', 'template-factory' ), $template['updated_at'] ) );

		if ( ! empty( $assoc_args['show-config'] ) && ! empty( $template['config'] ) ) {
			\WP_CLI::line( "\n" . __( 'Configuration:', 'template-factory' ) );
			\WP_CLI::line( wp_json_encode( $template['config'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
		}

		if ( ! empty( $assoc_args['show-versions'] ) ) {
			$versions = $this->registry->get_versions( $template['id'] );
			if ( ! empty( $versions ) ) {
				\WP_CLI::line( "\n" . __( 'Version History:', 'template-factory' ) );
				$version_items = array();
				foreach ( $versions as $ver ) {
					$version_items[] = array(
						'ID'      => $ver['id'],
						'Version' => $ver['version_number'],
						'Changelog' => $ver['changelog'] ?? '—',
						'Created' => $ver['created_at'],
					);
				}
				\WP_CLI\Utils\format_items( 'table', $version_items, array( 'ID', 'Version', 'Changelog', 'Created' ) );
			}
		}

		if ( ! empty( $assoc_args['show-assets'] ) ) {
			$assets = $this->registry->get_assets( $template['id'] );
			if ( ! empty( $assets ) ) {
				\WP_CLI::line( "\n" . __( 'Assets:', 'template-factory' ) );
				$asset_items = array();
				foreach ( $assets as $asset ) {
					$asset_items[] = array(
						'Handle' => $asset['asset_key'],
						'Type'   => $asset['asset_type'],
						'URL'    => $asset['asset_url'] ?? '(inline)',
					);
				}
				\WP_CLI\Utils\format_items( 'table', $asset_items, array( 'Handle', 'Type', 'URL' ) );
			}
		}
	}

	/**
	 * Export a template to a portable JSON file.
	 *
	 * ## OPTIONS
	 *
	 * <template>
	 * : Template ID or slug.
	 *
	 * [--output=<file>]
	 * : Output file path. Default: exports/{slug}-v{version}.json
	 *
	 * [--include-versions]
	 * : Include all version snapshots (not just current).
	 *
	 * ## EXAMPLES
	 *
	 *     wp factory template export landing-page
	 *     wp factory template export 7 --output=./exports/landing.json
	 *
	 * @since 1.0.0
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative flags.
	 * @return void
	 */
	public function export( array $args, array $assoc_args ): void {
		$identifier = $args[0] ?? '';
		if ( empty( $identifier ) ) {
			\WP_CLI::error( __( 'Please provide a template ID or slug.', 'template-factory' ) );
		}

		$template = is_numeric( $identifier )
			? $this->registry->get( (int) $identifier )
			: $this->registry->get_by_slug( $identifier );

		if ( ! $template ) {
			\WP_CLI::error( sprintf( __( 'Template "%s" not found.', 'template-factory' ), $identifier ) );
		}

		$export_data = array(
			'_meta' => array(
				'exported_at'    => current_time( 'mysql' ),
				'tfactory_version' => TF_VERSION,
				'exported_by'    => get_current_user_id(),
			),
			'template' => array(
				'name'        => $template['name'],
				'slug'        => $template['slug'],
				'description' => $template['description'],
				'type'        => $template['type'],
				'config'      => $template['config'],
			),
		);

		if ( ! empty( $assoc_args['include-versions'] ) ) {
			$export_data['versions'] = $this->registry->get_versions( $template['id'] );
		}

		$default_file = TF_PLUGIN_DIR . 'exports/' . $template['slug'] . '-v' . $template['version'] . '.json';
		$output_file  = $assoc_args['output'] ?? $default_file;

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents(
			$output_file,
			wp_json_encode( $export_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES )
		);

		\WP_CLI::success( sprintf( __( 'Template exported to: %s', 'template-factory' ), $output_file ) );
	}

	/**
	 * Import a template from a JSON export file.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Path to the JSON export file.
	 *
	 * [--overwrite]
	 * : If a template with the same slug exists, overwrite it.
	 *
	 * [--dry-run]
	 * : Validate the import file without making changes.
	 *
	 * ## EXAMPLES
	 *
	 *     wp factory template import ./exports/landing.json
	 *     wp factory template import ./exports/landing.json --overwrite
	 *
	 * @since 1.0.0
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative flags.
	 * @return void
	 */
	public function import( array $args, array $assoc_args ): void {
		$file_path = $args[0] ?? '';
		if ( empty( $file_path ) || ! file_exists( $file_path ) ) {
			\WP_CLI::error( sprintf( __( 'File not found: %s', 'template-factory' ), $file_path ) );
		}

		$data = json_decode( file_get_contents( $file_path ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( JSON_ERROR_NONE !== json_last_error() || empty( $data['template'] ) ) {
			\WP_CLI::error( __( 'Invalid template export file.', 'template-factory' ) );
		}

		$tpl       = $data['template'];
		$overwrite = ! empty( $assoc_args['overwrite'] );

		// Check for existing template with same slug.
		$existing = $this->registry->get_by_slug( $tpl['slug'] );

		if ( $existing && ! $overwrite ) {
			\WP_CLI::error(
				sprintf(
					__( 'Template "%s" already exists. Use --overwrite to replace it.', 'template-factory' ),
					$tpl['slug']
				)
			);
		}

		if ( ! empty( $assoc_args['dry-run'] ) ) {
			\WP_CLI::line( __( 'Dry run — no changes made.', 'template-factory' ) );
			\WP_CLI::line( sprintf( __( 'Would import: %s (%s)', 'template-factory' ), $tpl['name'], $tpl['type'] ) );
			return;
		}

		try {
			if ( $existing && $overwrite ) {
				$this->registry->update( $existing['id'], array(
					'name'        => $tpl['name'],
					'description' => $tpl['description'] ?? '',
					'type'        => $tpl['type'],
					'config'      => $tpl['config'] ?? array(),
				) );
				\WP_CLI::success( sprintf( __( 'Template "%s" updated (ID: %d).', 'template-factory' ), $tpl['name'], $existing['id'] ) );
			} else {
				$template_id = $this->registry->create( array(
					'name'        => $tpl['name'],
					'slug'        => $tpl['slug'],
					'description' => $tpl['description'] ?? '',
					'type'        => $tpl['type'],
					'config'      => $tpl['config'] ?? array(),
				) );
				\WP_CLI::success( sprintf( __( 'Template "%s" imported (ID: %d).', 'template-factory' ), $tpl['name'], $template_id ) );
			}
		} catch ( \Exception $e ) {
			\WP_CLI::error( $e->getMessage() );
		}
	}

	/**
	 * Delete a template.
	 *
	 * ## OPTIONS
	 *
	 * <template>
	 * : Template ID or slug.
	 *
	 * [--force]
	 * : Skip confirmation prompt.
	 *
	 * @since 1.0.0
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative flags.
	 * @return void
	 */
	public function delete( array $args, array $assoc_args ): void {
		$identifier = $args[0] ?? '';
		if ( empty( $identifier ) ) {
			\WP_CLI::error( __( 'Please provide a template ID or slug.', 'template-factory' ) );
		}

		$template = is_numeric( $identifier )
			? $this->registry->get( (int) $identifier )
			: $this->registry->get_by_slug( $identifier );

		if ( ! $template ) {
			\WP_CLI::error( sprintf( __( 'Template "%s" not found.', 'template-factory' ), $identifier ) );
		}

		\WP_CLI::confirm( sprintf( __( 'Delete template "%s"?', 'template-factory' ), $template['name'] ), $assoc_args );

		try {
			$this->registry->delete( $template['id'] );
			\WP_CLI::success( sprintf( __( 'Template "%s" deleted.', 'template-factory' ), $template['name'] ) );
		} catch ( \Exception $e ) {
			\WP_CLI::error( $e->getMessage() );
		}
	}
}
