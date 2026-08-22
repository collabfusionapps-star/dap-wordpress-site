<?php
/**
 * Template exporter — exports templates to portable JSON.
 *
 * @package TemplateFactory\ImportExport
 * @since   1.0.0
 */

namespace WPAgency\TemplateFactory\ImportExport;

use WPAgency\TemplateFactory\Contracts\ExporterInterface;
use WPAgency\TemplateFactory\Registry\TemplateRegistry;
use WPAgency\TemplateFactory\Exceptions\TemplateException;

defined( 'ABSPATH' ) || exit;

/**
 * Exports a complete template to a portable JSON package.
 *
 * Package includes template registry data, current config, meta,
 * assets, and optionally version history.
 *
 * @since 1.0.0
 */
class TemplateExporter implements ExporterInterface {

	/**
	 * Template registry instance.
	 *
	 * @var TemplateRegistry
	 */
	private TemplateRegistry $registry;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param TemplateRegistry $registry Template registry.
	 */
	public function __construct( TemplateRegistry $registry ) {
		$this->registry = $registry;
	}

	/**
	 * Get the format identifier.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_format(): string {
		return 'json';
	}

	/**
	 * Export a template to a JSON package.
	 *
	 * @since 1.0.0
	 * @param int   $template_id Registry ID.
	 * @param array $options     Export options.
	 * @return ExportedPackage
	 * @throws TemplateException If template not found.
	 */
	public function export( int $template_id, array $options = array() ): ExportedPackage {
		$template = $this->registry->get( $template_id );
		if ( ! $template ) {
			throw new TemplateException(
				sprintf( __( 'Template ID %d not found.', 'template-factory' ), $template_id )
			);
		}

		$include_versions = ! empty( $options['include_versions'] );
		$include_assets   = ! empty( $options['include_assets'] );

		$package = array(
			'_meta' => array(
				'exported_at'      => current_time( 'mysql' ),
				'tfactory_version' => TF_VERSION,
				'format'           => $this->get_format(),
			),
			'template' => array(
				'name'        => $template['name'],
				'slug'        => $template['slug'],
				'description' => $template['description'],
				'type'        => $template['type'],
				'version'     => $template['version'],
				'config'      => $template['config'],
			),
			'meta' => $this->registry->get_all_meta( $template_id ),
		);

		if ( $include_versions ) {
			$package['versions'] = $this->registry->get_versions( $template_id );
		}

		if ( $include_assets ) {
			$package['assets'] = $this->registry->get_assets( $template_id );
		}

		$json       = wp_json_encode( $package, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		$safe_slug  = sanitize_file_name( $template['slug'] );
		$file_path  = $options['output'] ?? ( TF_PLUGIN_DIR . 'exports/' . $safe_slug . '-v' . $template['version'] . '.json' );

		// Ensure the resolved path stays within the expected export directory.
		$real_export_dir = realpath( TF_PLUGIN_DIR . 'exports/' );
		$real_file_path  = realpath( dirname( $file_path ) ) . '/' . basename( $file_path );
		if ( ! $real_export_dir || 0 !== strpos( $real_file_path, $real_export_dir ) ) {
			throw new TemplateException( __( 'Invalid export path: path traversal detected.', 'template-factory' ) );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $real_file_path, $json );

		return new ExportedPackage(
			$file_path,
			hash( 'sha256', $json ),
			array(
				'template' => $template['name'],
				'slug'     => $template['slug'],
				'version'  => $template['version'],
				'assets'   => $include_assets ? count( $package['assets'] ) : 0,
				'versions' => $include_versions ? count( $package['versions'] ) : 0,
			),
			strlen( $json )
		);
	}

	/**
	 * Import a template from a JSON export file.
	 *
	 * @since 1.0.0
	 * @param string $file_path Absolute path to the import file.
	 * @param array  $options   Import options.
	 * @return int New template registry ID.
	 * @throws TemplateException On failure.
	 */
	public function import( string $file_path, array $options = array() ): int {
		if ( ! file_exists( $file_path ) ) {
			throw new TemplateException(
				sprintf( __( 'Import file not found: %s', 'template-factory' ), $file_path )
			);
		}

		$data = json_decode( file_get_contents( $file_path ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( JSON_ERROR_NONE !== json_last_error() || empty( $data['template'] ) ) {
			throw new TemplateException(
				__( 'Invalid template export file.', 'template-factory' )
			);
		}

		$tpl       = $data['template'];
		$overwrite = ! empty( $options['overwrite'] );
		$dry_run   = ! empty( $options['dry_run'] );

		// Check for existing template with same slug.
		$existing = $this->registry->get_by_slug( $tpl['slug'] );

		if ( $existing && ! $overwrite ) {
			throw new TemplateException(
				sprintf(
					__( 'Template "%s" already exists. Use overwrite option.', 'template-factory' ),
					$tpl['slug']
				)
			);
		}

		if ( $dry_run ) {
			return 0;
		}

		if ( $existing && $overwrite ) {
			$this->registry->update( $existing['id'], array(
				'name'        => $tpl['name'],
				'description' => $tpl['description'] ?? '',
				'type'        => $tpl['type'],
				'config'      => $tpl['config'] ?? array(),
			) );
			$template_id = $existing['id'];
		} else {
			$template_id = $this->registry->create( array(
				'name'        => $tpl['name'],
				'slug'        => $tpl['slug'],
				'description' => $tpl['description'] ?? '',
				'type'        => $tpl['type'],
				'config'      => $tpl['config'] ?? array(),
			) );
		}

		// Import meta.
		if ( ! empty( $data['meta'] ) ) {
			foreach ( $data['meta'] as $meta ) {
				$this->registry->set_meta( $template_id, $meta['meta_key'], $meta['meta_value'] );
			}
		}

		// Import assets.
		if ( ! empty( $data['assets'] ) ) {
			foreach ( $data['assets'] as $asset ) {
				$this->registry->add_asset(
					$template_id,
					$asset['asset_type'],
					$asset['asset_key'],
					$asset
				);
			}
		}

		return $template_id;
	}
}
