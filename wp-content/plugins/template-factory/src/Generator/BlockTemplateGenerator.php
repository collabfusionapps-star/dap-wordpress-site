<?php
/**
 * Gutenberg block template generator.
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
 * Generates Gutenberg block template definitions and registers block categories.
 *
 * Sets block templates (locked or unlocked) on registered post types
 * and registers custom block categories for the template factory.
 *
 * @since 1.0.0
 */
class BlockTemplateGenerator implements GeneratorInterface {

	/**
	 * Template registry instance.
	 *
	 * @var TemplateRegistry
	 */
	private TemplateRegistry $registry;

	/**
	 * Stores registered block categories for rollback.
	 *
	 * @var array<int, array{slug:string,title:string}>
	 */
	private array $registered_categories = array();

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
	 * Generate block template configurations.
	 *
	 * Registers block categories and applies block templates
	 * to post types defined in the template config.
	 *
	 * @since 1.0.0
	 * @param array $template_config Must contain 'blocks' key or 'block_templates' key.
	 * @param array $context         Optional context.
	 * @return array{status:string,message:string,artifacts:array}
	 */
	public function generate( array $template_config, array $context = array() ): array {
		$blocks = $template_config['blocks'] ?? $template_config['block_templates'] ?? array();
		if ( empty( $blocks ) ) {
			return array(
				'status'    => 'skipped',
				'message'   => __( 'No block templates defined.', 'template-factory' ),
				'artifacts' => array(),
			);
		}

		$post_type  = $blocks['post_type'] ?? $context['post_type'] ?? 'page';
		$lock_type  = $blocks['template_lock'] ?? false;
		$templates  = $blocks['blocks'] ?? array();

		// Register custom block category if provided.
		if ( ! empty( $blocks['category'] ) ) {
			$this->register_block_category( $blocks['category'] );
		}

		// Apply block template to post type.
		if ( ! empty( $templates ) && post_type_exists( $post_type ) ) {
			$post_type_obj = get_post_type_object( $post_type );
			if ( $post_type_obj && is_post_type_viewable( $post_type_obj ) ) {
				$post_type_obj->template = $templates;

				if ( $lock_type ) {
					$post_type_obj->template_lock = $lock_type;
				}
			}
		}

		return array(
			'status'    => 'success',
			'message'   => sprintf(
				/* translators: 1: block count, 2: post type */
				__( 'Applied %1$d block template(s) to "%2$s".', 'template-factory' ),
				count( $templates ),
				$post_type
			),
			'artifacts' => array(
				'post_type'     => $post_type,
				'block_count'   => count( $templates ),
				'template_lock' => $lock_type,
			),
		);
	}

	/**
	 * Register a custom block category.
	 *
	 * @since 1.0.0
	 * @param array{slug:string,title:string} $category Category definition.
	 * @return void
	 */
	private function register_block_category( array $category ): void {
		if ( empty( $category['slug'] ) || empty( $category['title'] ) ) {
			return;
		}

		$this->registered_categories[] = $category;

		add_filter(
			'block_categories_all',
			function ( array $categories ) use ( $category ): array {
				// Avoid duplicates.
				foreach ( $categories as $existing ) {
					if ( ( $existing['slug'] ?? '' ) === $category['slug'] ) {
						return $categories;
					}
				}

				return array_merge(
					array(
						array(
							'slug'  => $category['slug'],
							'title' => $category['title'],
						),
					),
					$categories
				);
			},
			10,
			1
		);
	}

	/**
	 * Rollback: unregister block categories.
	 *
	 * @since 1.0.0
	 * @param array $context Context data.
	 * @return bool
	 */
	public function rollback( array $context = array() ): bool {
		// Block categories registered via filter cannot be unregistered,
		// but we clear our tracking array.
		$this->registered_categories = array();
		return true;
	}
}
