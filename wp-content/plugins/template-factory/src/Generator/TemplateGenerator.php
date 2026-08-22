<?php
/**
 * Template Generator — facade for generating WordPress artifacts from templates.
 *
 * @package TemplateFactory\Generator
 * @since   1.0.0
 */

namespace WPAgency\TemplateFactory\Generator;

use WPAgency\TemplateFactory\Database\Schema;
use WPAgency\TemplateFactory\Registry\TemplateRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Main generator facade.
 *
 * Coordinates sub-generators to produce ACF field groups, Gutenberg blocks,
 * custom post types, page templates, and asset bundles from a template config.
 *
 * @since 1.0.0
 */
class TemplateGenerator {

	/**
	 * Template registry instance.
	 *
	 * @var TemplateRegistry
	 */
	private TemplateRegistry $registry;

	/**
	 * Database schema instance.
	 *
	 * @var Schema
	 */
	private Schema $schema;

	/**
	 * ACF field group generator.
	 *
	 * @var AcfGenerator
	 */
	private AcfGenerator $acf_generator;

	/**
	 * Gutenberg block generator.
	 *
	 * @var BlockTemplateGenerator
	 */
	private BlockTemplateGenerator $block_generator;

	/**
	 * Custom post type generator.
	 *
	 * @var CptGenerator
	 */
	private CptGenerator $cpt_generator;

	/**
	 * Page template file generator.
	 *
	 * @var PageTemplateGenerator
	 */
	private PageTemplateGenerator $page_template_generator;

	/**
	 * Asset bundle generator.
	 *
	 * @var AssetGenerator
	 */
	private AssetGenerator $asset_generator;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param TemplateRegistry $registry Template registry.
	 * @param Schema           $schema   Database schema.
	 */
	public function __construct( TemplateRegistry $registry, Schema $schema ) {
		$this->registry                = $registry;
		$this->schema                  = $schema;
		$this->acf_generator           = new AcfGenerator( $this->registry );
		$this->block_generator         = new BlockTemplateGenerator( $this->registry );
		$this->cpt_generator           = new CptGenerator( $this->registry );
		$this->page_template_generator = new PageTemplateGenerator( $this->registry );
		$this->asset_generator         = new AssetGenerator( $this->registry );
	}

	/**
	 * Generate all artifacts from a template's config.
	 *
	 * Inspects the template config and delegates to the appropriate
	 * sub-generators based on the template type and configuration keys.
	 *
	 * @since 1.0.0
	 * @param int $template_id Template ID.
	 * @return array{acf?:array,blocks?:array,cpt?:array,page_template?:array,assets?:array} Generation results.
	 * @throws \RuntimeException If template not found or config invalid.
	 */
	public function generate( int $template_id ): array {
		$template = $this->registry->get( $template_id );
		if ( ! $template ) {
			throw new \RuntimeException(
				esc_html__( 'Template not found.', 'template-factory' )
			);
		}

		$config  = $template['config'];
		$results = array();

		// Generate ACF field groups.
		if ( ! empty( $config['acf_fields'] ) ) {
			$results['acf'] = $this->acf_generator->generate( $config['acf_fields'], array( 'template_id' => $template_id ) );
		}

		// Generate Gutenberg block definitions.
		if ( ! empty( $config['blocks'] ) ) {
			$results['blocks'] = $this->block_generator->generate( $config['blocks'], array( 'template_id' => $template_id ) );
		}

		// Generate custom post types.
		if ( ! empty( $config['post_types'] ) ) {
			$results['cpt'] = $this->cpt_generator->generate( $config['post_types'], array( 'template_id' => $template_id ) );
		}

		// Generate page template file.
		if ( ! empty( $config['page_template'] ) ) {
			$results['page_template'] = $this->page_template_generator->generate( $config['page_template'], array( 'template_id' => $template_id ) );
		}

		// Register assets.
		if ( ! empty( $config['assets'] ) ) {
			$results['assets'] = $this->asset_generator->generate( $config['assets'], array( 'template_id' => $template_id ) );
		}

		/**
		 * Fires after all artifacts have been generated for a template.
		 *
		 * @since 1.0.0
		 * @param int   $template_id The template ID.
		 * @param array $config      The full template config.
		 * @param array $results     Results from each sub-generator.
		 */
		do_action( 'tfactory_generated', $template_id, $config, $results );

		return $results;
	}

	/**
	 * Generate ACF field groups from template config.
	 *
	 * @since 1.0.0
	 * @param int   $template_id Template ID.
	 * @param array $config      ACF field group configuration.
	 * @return array{field_group_key:string,fields_count:int}|array Empty if ACF not active.
	 */
	public function generate_acf( int $template_id, array $config ): array {
		return $this->acf_generator->generate( $config, array( 'template_id' => $template_id ) );
	}

	/**
	 * Generate Gutenberg block registration from template config.
	 *
	 * @since 1.0.0
	 * @param int   $template_id Template ID.
	 * @param array $config      Block configuration.
	 * @return array Block generation results.
	 */
	public function generate_blocks( int $template_id, array $config ): array {
		return $this->block_generator->generate( $config, array( 'template_id' => $template_id ) );
	}

	/**
	 * Generate custom post type registrations from template config.
	 *
	 * @since 1.0.0
	 * @param int   $template_id Template ID.
	 * @param array $config      CPT configuration.
	 * @return array<int, array> Array of post type generation results.
	 */
	public function generate_cpt( int $template_id, array $config ): array {
		return $this->cpt_generator->generate( $config, array( 'template_id' => $template_id ) );
	}

	/**
	 * Generate a page template PHP file.
	 *
	 * @since 1.0.0
	 * @param int   $template_id Template ID.
	 * @param array $config      Page template configuration.
	 * @return array{path:string,template_name:string}|array Empty array on failure.
	 */
	public function generate_page_template( int $template_id, array $config ): array {
		return $this->page_template_generator->generate( $config, array( 'template_id' => $template_id ) );
	}

	/**
	 * Register CSS/JS assets for a template.
	 *
	 * @since 1.0.0
	 * @param int   $template_id Template ID.
	 * @param array $config      Asset configuration.
	 * @return array<int, array> Asset registration results.
	 */
	public function generate_assets( int $template_id, array $config ): array {
		return $this->asset_generator->generate( $config, array( 'template_id' => $template_id ) );
	}

	/**
	 * Register CPTs on WordPress init.
	 *
	 * Hooked into 'init' by the Plugin class to register post types
	 * defined in published/active templates.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function register_template_post_types(): void {
		list( $templates ) = $this->registry->list( array(
			'status' => 'published',
			'limit'  => 500,
		) );

		foreach ( $templates as $template ) {
			$config = $template['config'];
			if ( ! empty( $config['post_types'] ) && is_array( $config['post_types'] ) ) {
				$this->cpt_generator->register_from_config( $config['post_types'] );
			}
		}
	}

	/**
	 * Get registered post type slugs from all active templates.
	 *
	 * @since 1.0.0
	 * @return array<int, string> List of post type slugs.
	 */
	public function get_registered_post_types(): array {
		$types = array();
		list( $templates ) = $this->registry->list( array( 'limit' => 500 ) );

		foreach ( $templates as $template ) {
			$config = $template['config'];
			if ( ! empty( $config['post_types'] ) ) {
				foreach ( $config['post_types'] as $cpt ) {
					if ( ! empty( $cpt['slug'] ) ) {
						$types[] = sanitize_key( $cpt['slug'] );
					}
				}
			}
		}

		return array_unique( $types );
	}

	/**
	 * Generate pages in bulk from a template.
	 *
	 * @since 1.0.0
	 * @param int   $template_id Template ID.
	 * @param int   $count       Number of pages to generate.
	 * @param array{post_status?:string,post_author?:int,batch_size?:int} $options Generation options.
	 * @return array{success:int,failed:int,page_ids:int[],errors:string[]}
	 */
	public function generate_pages( int $template_id, int $count, array $options = array() ): array {
		$template = $this->registry->get( $template_id );
		if ( ! $template ) {
			throw new \RuntimeException(
				esc_html__( 'Template not found.', 'template-factory' )
			);
		}

		$defaults = array(
			'post_status' => 'draft',
			'post_author' => get_current_user_id(),
			'batch_size'  => 10,
		);
		$options = wp_parse_args( $options, $defaults );

		$config   = $template['config'];
		$results  = array(
			'success'  => 0,
			'failed'   => 0,
			'page_ids' => array(),
			'errors'   => array(),
		);

		$post_type = $config['page_template']['post_type'] ?? 'page';

		for ( $i = 0; $i < $count; $i++ ) {
			$page_title = sprintf(
				/* translators: 1: template name, 2: page number */
				__( '%1$s — Page %2$d', 'template-factory' ),
				$template['name'],
				$i + 1
			);

			$post_data = array(
				'post_title'   => $page_title,
				'post_content' => $config['page_template']['content'] ?? '',
				'post_type'    => $post_type,
				'post_status'  => $options['post_status'],
				'post_author'  => $options['post_author'],
				'meta_input'   => array(
					'_tfactory_template_id' => $template_id,
					'_tfactory_generated'   => current_time( 'mysql' ),
				),
			);

			// Apply ACF field defaults if configured.
			if ( ! empty( $config['acf_fields'] ) && function_exists( 'acf_get_field_group' ) ) {
				$field_defaults = $this->extract_acf_defaults( $config['acf_fields'] );
				foreach ( $field_defaults as $field_name => $default_value ) {
					$post_data['meta_input'][ 'field_' . $field_name ] = $default_value;
				}
			}

			$post_id = wp_insert_post( $post_data, true );

			if ( is_wp_error( $post_id ) ) {
				$results['failed']++;
				$results['errors'][] = $post_id->get_error_message();
			} else {
				$results['success']++;
				$results['page_ids'][] = $post_id;
			}

			// Fail-fast on too many errors.
			if ( $results['failed'] > $count / 2 ) {
				$results['errors'][] = __( 'Aborted: too many failures.', 'template-factory' );
				break;
			}
		}

		return $results;
	}

	/**
	 * Update existing pages that were generated from a template.
	 *
	 * Re-applies the template's content/meta configuration to pages
	 * that have the _tfactory_template_id meta key matching.
	 *
	 * @since 1.0.0
	 * @param int $template_id Template ID.
	 * @return array{updated:int,failed:int,errors:string[]}
	 */
	public function update_pages_from_template( int $template_id ): array {
		$template = $this->registry->get( $template_id );
		if ( ! $template ) {
			throw new \RuntimeException(
				esc_html__( 'Template not found.', 'template-factory' )
			);
		}

		$config = $template['config'];

		$pages = get_posts( array(
			'post_type'      => 'any',
			'posts_per_page' => -1,
			'meta_key'       => '_tfactory_template_id',
			'meta_value'     => (string) $template_id,
			'fields'         => 'ids',
		) );

		$results = array(
			'updated' => 0,
			'failed'  => 0,
			'errors'  => array(),
		);

		foreach ( $pages as $page_id ) {
			$update_data = array(
				'ID'           => $page_id,
				'post_content' => $config['page_template']['content'] ?? '',
			);

			$result = wp_update_post( $update_data, true );

			if ( is_wp_error( $result ) ) {
				$results['failed']++;
				$results['errors'][] = $result->get_error_message();
			} else {
				$results['updated']++;
			}
		}

		return $results;
	}

	/**
	 * Extract default values from ACF field definitions.
	 *
	 * @since 1.0.0
	 * @param array $field_groups ACF field group configuration array.
	 * @return array<string, mixed> Flat map of field name => default value.
	 */
	private function extract_acf_defaults( array $field_groups ): array {
		$defaults = array();

		foreach ( $field_groups as $group ) {
			if ( empty( $group['fields'] ) ) {
				continue;
			}
			foreach ( $group['fields'] as $field ) {
				if ( ! empty( $field['name'] ) && isset( $field['default_value'] ) ) {
					$defaults[ $field['name'] ] = $field['default_value'];
				}
			}
		}

		return $defaults;
	}
}
