<?php
/**
 * ACF field group generator.
 *
 * @package TemplateFactory\Generator
 * @since   1.0.0
 */

namespace WPAgency\TemplateFactory\Generator;

use WPAgency\TemplateFactory\Contracts\GeneratorInterface;
use WPAgency\TemplateFactory\Registry\TemplateRegistry;
use WPAgency\TemplateFactory\Exceptions\GenerationException;

defined( 'ABSPATH' ) || exit;

/**
 * Generates ACF field groups from template configuration.
 *
 * Supports exporting field group definitions to ACF's local JSON
 * and importing them into the database via acf_import_field_group().
 *
 * @since 1.0.0
 */
class AcfGenerator implements GeneratorInterface {

	/**
	 * Template registry instance.
	 *
	 * @var TemplateRegistry
	 */
	private TemplateRegistry $registry;

	/**
	 * Track imported field group keys for rollback.
	 *
	 * @var array<int, string>
	 */
	private array $imported_keys = array();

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
	 * Generate ACF field groups from template config.
	 *
	 * @since 1.0.0
	 * @param array $template_config Must contain 'acf_fields' key with field group definitions.
	 * @param array $context         Optional context.
	 * @return array{status:string,message:string,artifacts:array}
	 * @throws GenerationException If ACF is not active or import fails.
	 */
	public function generate( array $template_config, array $context = array() ): array {
		if ( ! function_exists( 'acf_import_field_group' ) ) {
			throw new GenerationException(
				esc_html__( 'ACF Pro is required to import field groups.', 'template-factory' ),
				'acf',
				0
			);
		}

		$field_groups = $template_config['acf_fields'] ?? array();
		if ( empty( $field_groups ) ) {
			return array(
				'status'    => 'skipped',
				'message'   => __( 'No ACF field groups defined.', 'template-factory' ),
				'artifacts' => array(),
			);
		}

		$imported = array();

		foreach ( $field_groups as $group ) {
			if ( empty( $group['key'] ) || empty( $group['title'] ) ) {
				continue;
			}

			// Ensure minimum required keys for ACF import.
			$group_data = wp_parse_args( $group, array(
				'active'   => true,
				'fields'   => array(),
				'location' => array(
					array(
						array(
							'param'    => 'post_type',
							'operator' => '==',
							'value'    => 'page',
						),
					),
				),
			) );

			$result = acf_import_field_group( $group_data );

			if ( is_array( $result ) && ! empty( $result['key'] ) ) {
				$this->imported_keys[] = $result['key'];
				$imported[] = $result;
			}
		}

		return array(
			'status'    => 'success',
			'message'   => sprintf(
				/* translators: %d: number of field groups imported */
				__( 'Imported %d ACF field group(s).', 'template-factory' ),
				count( $imported )
			),
			'artifacts' => array(
				'field_group_keys' => $this->imported_keys,
				'count'            => count( $imported ),
			),
		);
	}

	/**
	 * Export ACF field group definitions to local JSON.
	 *
	 * @since 1.0.0
	 * @param array $template_config Template config containing 'acf_fields'.
	 * @param array $options         Export options (target_path, etc.).
	 * @return array{path:string,field_groups:array}
	 */
	public function export( array $template_config, array $options = array() ): array {
		$field_groups = $template_config['acf_fields'] ?? array();
		$target_path  = $options['target_path'] ?? TF_PLUGIN_DIR . 'assets/acf-export';

		if ( ! is_dir( $target_path ) ) {
			wp_mkdir_p( $target_path );
		}

		$written = array();

		foreach ( $field_groups as $group ) {
			if ( empty( $group['key'] ) ) {
				continue;
			}

			$filename = sanitize_file_name( $group['key'] ) . '.json';
			$filepath = $target_path . '/' . $filename;

			$written[] = array(
				'key'  => $group['key'],
				'path' => $filepath,
			);

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents(
				$filepath,
				wp_json_encode( $group, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES )
			);
		}

		return array(
			'path'         => $target_path,
			'field_groups' => $written,
		);
	}

	/**
	 * Rollback imported ACF field groups by deactivating them.
	 *
	 * @since 1.0.0
	 * @param array $context Context data.
	 * @return bool
	 */
	public function rollback( array $context = array() ): bool {
		if ( empty( $this->imported_keys ) || ! function_exists( 'acf_get_field_group' ) ) {
			return false;
		}

		foreach ( $this->imported_keys as $key ) {
			$group = acf_get_field_group( $key );
			if ( $group ) {
				$group['active'] = false;
				acf_import_field_group( $group );
			}
		}

		return true;
	}
}
