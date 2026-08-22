<?php
/**
 * Custom post type generator.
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
 * Generates custom post type registrations from template configuration.
 *
 * @since 1.0.0
 */
class CptGenerator implements GeneratorInterface {

	/**
	 * Template registry instance.
	 *
	 * @var TemplateRegistry
	 */
	private TemplateRegistry $registry;

	/**
	 * Registered post type slugs for rollback tracking.
	 *
	 * @var array<int, string>
	 */
	private array $registered_types = array();

	/**
	 * Registered taxonomy slugs for rollback tracking.
	 *
	 * @var array<int, string>
	 */
	private array $registered_taxonomies = array();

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
	 * Generate custom post types from template config.
	 *
	 * @since 1.0.0
	 * @param array $template_config Must contain 'post_types' key with CPT definitions.
	 * @param array $context         Optional context.
	 * @return array{status:string,message:string,artifacts:array}
	 * @throws GenerationException On registration failure.
	 */
	public function generate( array $template_config, array $context = array() ): array {
		$post_types = $template_config['post_types'] ?? array();

		if ( empty( $post_types ) ) {
			return array(
				'status'    => 'skipped',
				'message'   => __( 'No post types defined.', 'template-factory' ),
				'artifacts' => array(),
			);
		}

		$results = array();

		foreach ( $post_types as $slug => $config ) {
			if ( empty( $slug ) || post_type_exists( $slug ) ) {
				continue;
			}

			$cpt_slug = is_numeric( $slug ) && ! empty( $config['slug'] ) ? $config['slug'] : $slug;
			$cpt_slug = sanitize_key( $cpt_slug );

			if ( empty( $config['labels'] ) ) {
				$config['labels'] = array(
					'name'          => $config['label'] ?? ucfirst( $cpt_slug ),
					'singular_name' => $config['singular'] ?? ucfirst( $cpt_slug ),
				);
			}

			$args = wp_parse_args( $config, array(
				'public'       => true,
				'supports'     => array( 'title', 'editor', 'thumbnail' ),
				'show_in_rest' => true,
			) );

			$result = register_post_type( $cpt_slug, $args );

			if ( is_wp_error( $result ) ) {
				throw new GenerationException(
					esc_html( $result->get_error_message() ),
					'cpt',
					0,
					$result
				);
			}

			$this->registered_types[] = $cpt_slug;
			$results[] = array(
				'slug'  => $cpt_slug,
				'label' => $args['labels']['name'] ?? $cpt_slug,
			);
		}

		// Register taxonomies if defined.
		if ( ! empty( $template_config['taxonomies'] ) ) {
			$tax_results = $this->register_taxonomies( $template_config['taxonomies'], $post_types );
			$results     = array_merge( $results, $tax_results );
		}

		// Flush rewrite rules for new post types.
		if ( ! empty( $this->registered_types ) ) {
			add_action( 'init', function () {
				flush_rewrite_rules();
			}, 100 );
		}

		return array(
			'status'    => 'success',
			'message'   => sprintf(
				/* translators: %d: number of post types registered */
				__( 'Registered %d post type(s).', 'template-factory' ),
				count( $results )
			),
			'artifacts' => $results,
		);
	}

	/**
	 * Register taxonomies from template config.
	 *
	 * @since 1.0.0
	 * @param array $taxonomies Taxonomy definitions.
	 * @param array $post_types Post type slugs to attach taxonomies to.
	 * @return array<int, array> Registration results.
	 */
	private function register_taxonomies( array $taxonomies, array $post_types ): array {
		$results   = array();
		$type_keys = array_keys( $post_types );

		foreach ( $taxonomies as $slug => $config ) {
			if ( empty( $slug ) || taxonomy_exists( $slug ) ) {
				continue;
			}

			$tax_slug = sanitize_key( $slug );

			$args = wp_parse_args( $config, array(
				'public'       => true,
				'hierarchical' => true,
				'show_in_rest' => true,
			) );

			register_taxonomy( $tax_slug, $type_keys, $args );

			$this->registered_taxonomies[] = $tax_slug;
			$results[] = array(
				'type'  => 'taxonomy',
				'slug'  => $tax_slug,
				'label' => $config['label'] ?? $tax_slug,
			);
		}

		return $results;
	}

	/**
	 * Register post types from config at init time.
	 *
	 * Used by TemplateGenerator::register_template_post_types().
	 *
	 * @since 1.0.0
	 * @param array $post_types Array of post type configs.
	 * @return void
	 */
	public function register_from_config( array $post_types ): void {
		foreach ( $post_types as $slug => $config ) {
			if ( empty( $slug ) || post_type_exists( $slug ) ) {
				continue;
			}

			$cpt_slug = sanitize_key( is_numeric( $slug ) ? ( $config['slug'] ?? '' ) : $slug );
			if ( empty( $cpt_slug ) ) {
				continue;
			}

			$args = wp_parse_args( $config, array(
				'public'       => true,
				'supports'     => array( 'title', 'editor', 'thumbnail' ),
				'show_in_rest' => true,
			) );

			register_post_type( $cpt_slug, $args );
		}
	}

	/**
	 * Rollback: unregister post types and taxonomies.
	 *
	 * @since 1.0.0
	 * @param array $context Context data.
	 * @return bool
	 */
	public function rollback( array $context = array() ): bool {
		global $wp_post_types, $wp_taxonomies;

		foreach ( $this->registered_types as $slug ) {
			if ( isset( $wp_post_types[ $slug ] ) ) {
				unset( $wp_post_types[ $slug ] );
			}
		}

		foreach ( $this->registered_taxonomies as $slug ) {
			if ( isset( $wp_taxonomies[ $slug ] ) ) {
				unset( $wp_taxonomies[ $slug ] );
			}
		}

		$this->registered_types       = array();
		$this->registered_taxonomies  = array();
		flush_rewrite_rules();

		return true;
	}
}
