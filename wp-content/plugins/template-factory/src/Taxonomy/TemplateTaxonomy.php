<?php
/**
 * Template taxonomies — categories and tags for templates.
 *
 * @package TemplateFactory\Taxonomy
 * @since   1.0.0
 */

namespace WPAgency\TemplateFactory\Taxonomy;

defined( 'ABSPATH' ) || exit;

/**
 * Registers and manages 'tfactory_category' and 'tfactory_tag' taxonomies.
 *
 * These taxonomies are attached to the 'tfactory_template' CPT for
 * organizing and filtering templates.
 *
 * @since 1.0.0
 */
class TemplateTaxonomy {

	const CATEGORY = 'tfactory_category';
	const TAG      = 'tfactory_tag';

	/**
	 * Register both taxonomies.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function register(): void {
		$this->register_category();
		$this->register_tag();
	}

	/**
	 * Register the hierarchical template category taxonomy.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function register_category(): void {
		$labels = array(
			'name'              => _x( 'Template Categories', 'taxonomy general name', 'template-factory' ),
			'singular_name'     => _x( 'Template Category', 'taxonomy singular name', 'template-factory' ),
			'search_items'      => __( 'Search Categories', 'template-factory' ),
			'all_items'         => __( 'All Categories', 'template-factory' ),
			'parent_item'       => __( 'Parent Category', 'template-factory' ),
			'parent_item_colon' => __( 'Parent Category:', 'template-factory' ),
			'edit_item'         => __( 'Edit Category', 'template-factory' ),
			'update_item'       => __( 'Update Category', 'template-factory' ),
			'add_new_item'      => __( 'Add New Category', 'template-factory' ),
			'new_item_name'     => __( 'New Category Name', 'template-factory' ),
			'menu_name'         => __( 'Categories', 'template-factory' ),
		);

		register_taxonomy( self::CATEGORY, 'tfactory_template', array(
			'labels'            => $labels,
			'hierarchical'      => true,
			'public'            => false,
			'show_ui'           => true,
			'show_admin_column' => true,
			'show_in_rest'      => true,
			'query_var'         => true,
			'rewrite'           => false,
			'capabilities'      => array(
				'manage_terms' => 'manage_options',
				'edit_terms'   => 'manage_options',
				'delete_terms' => 'manage_options',
				'assign_terms' => 'manage_options',
			),
		) );
	}

	/**
	 * Register the non-hierarchical template tag taxonomy.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function register_tag(): void {
		$labels = array(
			'name'          => _x( 'Template Tags', 'taxonomy general name', 'template-factory' ),
			'singular_name' => _x( 'Template Tag', 'taxonomy singular name', 'template-factory' ),
			'search_items'  => __( 'Search Tags', 'template-factory' ),
			'all_items'     => __( 'All Tags', 'template-factory' ),
			'edit_item'     => __( 'Edit Tag', 'template-factory' ),
			'update_item'   => __( 'Update Tag', 'template-factory' ),
			'add_new_item'  => __( 'Add New Tag', 'template-factory' ),
			'new_item_name' => __( 'New Tag Name', 'template-factory' ),
			'menu_name'     => __( 'Tags', 'template-factory' ),
		);

		register_taxonomy( self::TAG, 'tfactory_template', array(
			'labels'            => $labels,
			'hierarchical'      => false,
			'public'            => false,
			'show_ui'           => true,
			'show_admin_column' => true,
			'show_in_rest'      => true,
			'query_var'         => true,
			'rewrite'           => false,
			'capabilities'      => array(
				'manage_terms' => 'manage_options',
				'edit_terms'   => 'manage_options',
				'delete_terms' => 'manage_options',
				'assign_terms' => 'manage_options',
			),
		) );
	}

	/**
	 * Get categories for a template (by its post ID).
	 *
	 * @since 1.0.0
	 * @param int $post_id Template post ID.
	 * @return \WP_Term[] Array of term objects.
	 */
	public function get_categories( int $post_id ): array {
		$terms = wp_get_post_terms( $post_id, self::CATEGORY );
		return is_array( $terms ) ? $terms : array();
	}

	/**
	 * Set categories for a template.
	 *
	 * @since 1.0.0
	 * @param int   $post_id Template post ID.
	 * @param int[] $term_ids Term IDs to set.
	 * @return void
	 */
	public function set_categories( int $post_id, array $term_ids ): void {
		wp_set_post_terms( $post_id, $term_ids, self::CATEGORY );
	}

	/**
	 * Get tags for a template.
	 *
	 * @since 1.0.0
	 * @param int $post_id Template post ID.
	 * @return \WP_Term[] Array of term objects.
	 */
	public function get_tags( int $post_id ): array {
		$terms = wp_get_post_terms( $post_id, self::TAG );
		return is_array( $terms ) ? $terms : array();
	}

	/**
	 * Set tags for a template.
	 *
	 * @since 1.0.0
	 * @param int   $post_id Template post ID.
	 * @param int[] $term_ids Term IDs to set.
	 * @return void
	 */
	public function set_tags( int $post_id, array $term_ids ): void {
		wp_set_post_terms( $post_id, $term_ids, self::TAG );
	}
}
