<?php
/**
 * Custom Taxonomies Class
 *
 * Registers custom taxonomies for the theme:
 *   - Project Type (project_type) — hierarchical, like categories
 *   - Project Tag (project_tag)   — non-hierarchical, like tags
 *
 * @package ModernTheme
 * @since   1.0.0
 */

declare(strict_types=1);

namespace ModernTheme;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Custom Taxonomies manager.
 */
class Taxonomies {

	/**
	 * Instance (singleton).
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Get singleton instance.
	 */
	public static function get_instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->hooks();
	}

	/**
	 * Register hooks.
	 */
	private function hooks(): void {
		add_action( 'init', [ $this, 'register_all' ], 0 );
	}

	/**
	 * Register all custom taxonomies.
	 */
	public function register_all(): void {
		$this->register_project_type();
		$this->register_project_tag();
	}

	/**
	 * Register the "Project Type" hierarchical taxonomy.
	 */
	private function register_project_type(): void {
		$labels = [
			'name'              => _x( 'Project Types', 'Taxonomy General Name', 'modern-theme' ),
			'singular_name'     => _x( 'Project Type', 'Taxonomy Singular Name', 'modern-theme' ),
			'menu_name'         => __( 'Project Types', 'modern-theme' ),
			'all_items'         => __( 'All Project Types', 'modern-theme' ),
			'parent_item'       => __( 'Parent Project Type', 'modern-theme' ),
			'parent_item_colon' => __( 'Parent Project Type:', 'modern-theme' ),
			'new_item_name'     => __( 'New Project Type Name', 'modern-theme' ),
			'add_new_item'      => __( 'Add New Project Type', 'modern-theme' ),
			'edit_item'         => __( 'Edit Project Type', 'modern-theme' ),
			'update_item'       => __( 'Update Project Type', 'modern-theme' ),
			'view_item'         => __( 'View Project Type', 'modern-theme' ),
			'separate_items_with_commas' => __( 'Separate project types with commas', 'modern-theme' ),
			'add_or_remove_items'        => __( 'Add or remove project types', 'modern-theme' ),
			'choose_from_most_used'      => __( 'Choose from the most used', 'modern-theme' ),
			'popular_items'              => __( 'Popular Project Types', 'modern-theme' ),
			'search_items'               => __( 'Search Project Types', 'modern-theme' ),
			'not_found'                  => __( 'Not Found', 'modern-theme' ),
			'no_terms'                   => __( 'No project types', 'modern-theme' ),
			'items_list'                 => __( 'Project types list', 'modern-theme' ),
			'items_list_navigation'      => __( 'Project types list navigation', 'modern-theme' ),
		];

		$args = [
			'labels'            => $labels,
			'description'       => __( 'Categorize projects by service type', 'modern-theme' ),
			'hierarchical'      => true,
			'public'            => true,
			'show_ui'           => true,
			'show_admin_column' => true,
			'show_in_nav_menus' => true,
			'show_tagcloud'     => false,
			'show_in_rest'      => true,
			'rest_base'         => 'project-types',
			'rewrite'           => [ 'slug' => 'project-type', 'with_front' => true ],
		];

		register_taxonomy( 'project_type', [ 'project' ], $args );
	}

	/**
	 * Register the "Project Tag" non-hierarchical taxonomy.
	 */
	private function register_project_tag(): void {
		$labels = [
			'name'                       => _x( 'Project Tags', 'Taxonomy General Name', 'modern-theme' ),
			'singular_name'              => _x( 'Project Tag', 'Taxonomy Singular Name', 'modern-theme' ),
			'menu_name'                  => __( 'Project Tags', 'modern-theme' ),
			'all_items'                  => __( 'All Project Tags', 'modern-theme' ),
			'new_item_name'              => __( 'New Project Tag', 'modern-theme' ),
			'add_new_item'               => __( 'Add New Project Tag', 'modern-theme' ),
			'edit_item'                  => __( 'Edit Project Tag', 'modern-theme' ),
			'update_item'                => __( 'Update Project Tag', 'modern-theme' ),
			'view_item'                  => __( 'View Project Tag', 'modern-theme' ),
			'separate_items_with_commas' => __( 'Separate tags with commas', 'modern-theme' ),
			'add_or_remove_items'        => __( 'Add or remove tags', 'modern-theme' ),
			'choose_from_most_used'      => __( 'Choose from the most used tags', 'modern-theme' ),
			'popular_items'              => __( 'Popular Tags', 'modern-theme' ),
			'search_items'               => __( 'Search Tags', 'modern-theme' ),
			'not_found'                  => __( 'No tags found', 'modern-theme' ),
			'no_terms'                   => __( 'No tags', 'modern-theme' ),
			'items_list'                 => __( 'Tags list', 'modern-theme' ),
			'items_list_navigation'      => __( 'Tags list navigation', 'modern-theme' ),
		];

		$args = [
			'labels'            => $labels,
			'description'       => __( 'Tag projects by technology or feature', 'modern-theme' ),
			'hierarchical'      => false,
			'public'            => true,
			'show_ui'           => true,
			'show_admin_column' => true,
			'show_in_nav_menus' => true,
			'show_tagcloud'     => true,
			'show_in_rest'      => true,
			'rest_base'         => 'project-tags',
			'rewrite'           => [ 'slug' => 'project-tag', 'with_front' => true ],
		];

		register_taxonomy( 'project_tag', [ 'project' ], $args );
	}
}
