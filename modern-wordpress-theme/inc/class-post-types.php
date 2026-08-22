<?php
/**
 * Custom Post Types Class
 *
 * Registers custom post types for the theme:
 *   - Project (project)
 *   - Testimonial (testimonial)
 *   - Team Member (team_member)
 *   - Service (service)
 *   - Portfolio (portfolio)
 *   - Case Study (case_study)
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
 * Custom Post Types manager.
 */
class Post_Types {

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
		// Flush rewrite rules on theme switch.
		add_action( 'after_switch_theme', [ $this, 'flush_rewrites' ] );
	}

	/**
	 * Register all custom post types.
	 */
	public function register_all(): void {
		$this->register_project();
		$this->register_testimonial();
		$this->register_team_member();
		$this->register_service();
		$this->register_portfolio();
		$this->register_case_study();
	}

	/**
	 * Register the "Project" post type.
	 */
	private function register_project(): void {
		$labels = [
			'name'                  => _x( 'Projects', 'Post Type General Name', 'modern-theme' ),
			'singular_name'         => _x( 'Project', 'Post Type Singular Name', 'modern-theme' ),
			'menu_name'             => __( 'Projects', 'modern-theme' ),
			'name_admin_bar'        => __( 'Project', 'modern-theme' ),
			'archives'              => __( 'Project Archives', 'modern-theme' ),
			'attributes'            => __( 'Project Attributes', 'modern-theme' ),
			'all_items'             => __( 'All Projects', 'modern-theme' ),
			'add_new_item'          => __( 'Add New Project', 'modern-theme' ),
			'add_new'               => __( 'Add New', 'modern-theme' ),
			'new_item'              => __( 'New Project', 'modern-theme' ),
			'edit_item'             => __( 'Edit Project', 'modern-theme' ),
			'update_item'           => __( 'Update Project', 'modern-theme' ),
			'view_item'             => __( 'View Project', 'modern-theme' ),
			'view_items'            => __( 'View Projects', 'modern-theme' ),
			'search_items'          => __( 'Search Project', 'modern-theme' ),
			'not_found'             => __( 'Not found', 'modern-theme' ),
			'not_found_in_trash'    => __( 'Not found in Trash', 'modern-theme' ),
			'featured_image'        => __( 'Featured Image', 'modern-theme' ),
			'set_featured_image'    => __( 'Set featured image', 'modern-theme' ),
			'remove_featured_image' => __( 'Remove featured image', 'modern-theme' ),
			'use_featured_image'    => __( 'Use as featured image', 'modern-theme' ),
			'insert_into_item'      => __( 'Insert into project', 'modern-theme' ),
			'uploaded_to_this_item' => __( 'Uploaded to this project', 'modern-theme' ),
			'items_list'            => __( 'Projects list', 'modern-theme' ),
			'items_list_navigation' => __( 'Projects list navigation', 'modern-theme' ),
			'filter_items_list'     => __( 'Filter projects list', 'modern-theme' ),
		];

		$args = [
			'label'               => __( 'Project', 'modern-theme' ),
			'description'         => __( 'Portfolio projects and case studies', 'modern-theme' ),
			'labels'              => $labels,
			'supports'            => [ 'title', 'editor', 'thumbnail', 'excerpt', 'revisions', 'custom-fields', 'page-attributes' ],
			'taxonomies'          => [ 'project_type', 'project_tag' ],
			'hierarchical'        => false,
			'public'              => true,
			'show_ui'             => true,
			'show_in_menu'        => true,
			'menu_position'       => 20,
			'menu_icon'           => 'dashicons-portfolio',
			'show_in_admin_bar'   => true,
			'show_in_nav_menus'   => true,
			'can_export'          => true,
			'has_archive'         => true,
			'exclude_from_search' => false,
			'publicly_queryable'  => true,
			'capability_type'     => 'post',
			'show_in_rest'        => true,
			'rest_base'           => 'projects',
			'rewrite'             => [ 'slug' => 'projects', 'with_front' => true ],
		];

		register_post_type( 'project', $args );
	}

	/**
	 * Register the "Testimonial" post type.
	 */
	private function register_testimonial(): void {
		$labels = [
			'name'               => _x( 'Testimonials', 'Post Type General Name', 'modern-theme' ),
			'singular_name'      => _x( 'Testimonial', 'Post Type Singular Name', 'modern-theme' ),
			'menu_name'          => __( 'Testimonials', 'modern-theme' ),
			'name_admin_bar'     => __( 'Testimonial', 'modern-theme' ),
			'all_items'          => __( 'All Testimonials', 'modern-theme' ),
			'add_new_item'       => __( 'Add New Testimonial', 'modern-theme' ),
			'add_new'            => __( 'Add New', 'modern-theme' ),
			'new_item'           => __( 'New Testimonial', 'modern-theme' ),
			'edit_item'          => __( 'Edit Testimonial', 'modern-theme' ),
			'view_item'          => __( 'View Testimonial', 'modern-theme' ),
			'search_items'       => __( 'Search Testimonials', 'modern-theme' ),
			'not_found'          => __( 'No testimonials found', 'modern-theme' ),
			'not_found_in_trash' => __( 'No testimonials found in Trash', 'modern-theme' ),
		];

		$args = [
			'labels'              => $labels,
			'description'         => __( 'Client testimonials and reviews', 'modern-theme' ),
			'supports'            => [ 'title', 'editor', 'thumbnail', 'custom-fields' ],
			'hierarchical'        => false,
			'public'              => false,
			'show_ui'             => true,
			'show_in_menu'        => true,
			'menu_position'       => 21,
			'menu_icon'           => 'dashicons-testimonial',
			'show_in_admin_bar'   => false,
			'show_in_nav_menus'   => false,
			'can_export'          => true,
			'has_archive'         => false,
			'exclude_from_search' => true,
			'publicly_queryable'  => false,
			'show_in_rest'        => true,
			'rest_base'           => 'testimonials',
		];

		register_post_type( 'testimonial', $args );
	}

	/**
	 * Register the "Team Member" post type.
	 */
	private function register_team_member(): void {
		$labels = [
			'name'               => _x( 'Team Members', 'Post Type General Name', 'modern-theme' ),
			'singular_name'      => _x( 'Team Member', 'Post Type Singular Name', 'modern-theme' ),
			'menu_name'          => __( 'Team', 'modern-theme' ),
			'name_admin_bar'     => __( 'Team Member', 'modern-theme' ),
			'all_items'          => __( 'All Members', 'modern-theme' ),
			'add_new_item'       => __( 'Add New Member', 'modern-theme' ),
			'add_new'            => __( 'Add New', 'modern-theme' ),
			'new_item'           => __( 'New Member', 'modern-theme' ),
			'edit_item'          => __( 'Edit Member', 'modern-theme' ),
			'view_item'          => __( 'View Member', 'modern-theme' ),
			'search_items'       => __( 'Search Members', 'modern-theme' ),
			'not_found'          => __( 'No members found', 'modern-theme' ),
			'not_found_in_trash' => __( 'No members found in Trash', 'modern-theme' ),
		];

		$args = [
			'labels'              => $labels,
			'description'         => __( 'Company team members', 'modern-theme' ),
			'supports'            => [ 'title', 'editor', 'thumbnail', 'excerpt', 'custom-fields', 'page-attributes' ],
			'hierarchical'        => false,
			'public'              => false,
			'show_ui'             => true,
			'show_in_menu'        => true,
			'menu_position'       => 22,
			'menu_icon'           => 'dashicons-groups',
			'show_in_admin_bar'   => false,
			'show_in_nav_menus'   => false,
			'can_export'          => true,
			'has_archive'         => false,
			'exclude_from_search' => true,
			'publicly_queryable'  => false,
			'show_in_rest'        => true,
			'rest_base'           => 'team-members',
		];

		register_post_type( 'team_member', $args );
	}

	/**
	 * Register the "Service" post type.
	 *
	 * Mirrors Blueprint\Types\CorporateBlueprint::getPostTypes()'s 'service'
	 * spec — the blueprint's post type definitions drive ACF field groups
	 * and demo content generation, but registration itself has to be a
	 * permanent 'init' hook (like the other CPTs on this page) rather than
	 * something that only runs at site-generation time, or single service
	 * pages 404 (get_permalink() falls back to `?p=ID`, which the default
	 * `p` query var only resolves against post_type 'post').
	 */
	private function register_service(): void {
		$labels = [
			'name'               => _x( 'Services', 'Post Type General Name', 'modern-theme' ),
			'singular_name'      => _x( 'Service', 'Post Type Singular Name', 'modern-theme' ),
			'menu_name'          => __( 'Services', 'modern-theme' ),
			'name_admin_bar'     => __( 'Service', 'modern-theme' ),
			'all_items'          => __( 'All Services', 'modern-theme' ),
			'add_new_item'       => __( 'Add New Service', 'modern-theme' ),
			'add_new'            => __( 'Add New', 'modern-theme' ),
			'new_item'           => __( 'New Service', 'modern-theme' ),
			'edit_item'          => __( 'Edit Service', 'modern-theme' ),
			'view_item'          => __( 'View Service', 'modern-theme' ),
			'search_items'       => __( 'Search Services', 'modern-theme' ),
			'not_found'          => __( 'No services found', 'modern-theme' ),
			'not_found_in_trash' => __( 'No services found in Trash', 'modern-theme' ),
		];

		$args = [
			'labels'              => $labels,
			'description'         => __( 'Services offered by the company.', 'modern-theme' ),
			'supports'            => [ 'title', 'editor', 'thumbnail', 'excerpt', 'page-attributes' ],
			'hierarchical'        => false,
			'public'              => true,
			'show_ui'             => true,
			'show_in_menu'        => true,
			'menu_position'       => 23,
			'menu_icon'           => 'dashicons-admin-generic',
			'show_in_admin_bar'   => true,
			'show_in_nav_menus'   => true,
			'can_export'          => true,
			'has_archive'         => false,
			'exclude_from_search' => false,
			'publicly_queryable'  => true,
			'capability_type'     => 'post',
			'show_in_rest'        => true,
			'rest_base'           => 'services',
			'rewrite'             => [ 'slug' => 'service', 'with_front' => true ],
		];

		register_post_type( 'service', $args );
	}

	/**
	 * Register the "Portfolio" post type.
	 *
	 * Mirrors Blueprint\Types\CorporateBlueprint::getPostTypes()'s
	 * 'portfolio' spec — see register_service() for why this lives here
	 * rather than only in the blueprint definition. The rewrite slug is
	 * 'portfolio-item', not 'portfolio': the Corporate blueprint also
	 * creates a static Page at the 'portfolio' slug, and WordPress
	 * resolves that collision by 301-redirecting the CPT archive to the
	 * homepage instead of erroring, which silently breaks the Portfolio
	 * page (has_archive is false here for the same reason).
	 */
	private function register_portfolio(): void {
		$labels = [
			'name'               => _x( 'Portfolio', 'Post Type General Name', 'modern-theme' ),
			'singular_name'      => _x( 'Portfolio Item', 'Post Type Singular Name', 'modern-theme' ),
			'menu_name'          => __( 'Portfolio', 'modern-theme' ),
			'name_admin_bar'     => __( 'Portfolio Item', 'modern-theme' ),
			'all_items'          => __( 'All Portfolio Items', 'modern-theme' ),
			'add_new_item'       => __( 'Add New Portfolio Item', 'modern-theme' ),
			'add_new'            => __( 'Add New', 'modern-theme' ),
			'new_item'           => __( 'New Portfolio Item', 'modern-theme' ),
			'edit_item'          => __( 'Edit Portfolio Item', 'modern-theme' ),
			'view_item'          => __( 'View Portfolio Item', 'modern-theme' ),
			'search_items'       => __( 'Search Portfolio', 'modern-theme' ),
			'not_found'          => __( 'No portfolio items found', 'modern-theme' ),
			'not_found_in_trash' => __( 'No portfolio items found in Trash', 'modern-theme' ),
		];

		$args = [
			'labels'              => $labels,
			'description'         => __( 'Showcase of completed projects and work.', 'modern-theme' ),
			'supports'            => [ 'title', 'editor', 'thumbnail', 'excerpt', 'page-attributes' ],
			'hierarchical'        => false,
			'public'              => true,
			'show_ui'             => true,
			'show_in_menu'        => true,
			'menu_position'       => 24,
			'menu_icon'           => 'dashicons-portfolio',
			'show_in_admin_bar'   => true,
			'show_in_nav_menus'   => true,
			'can_export'          => true,
			'has_archive'         => false,
			'exclude_from_search' => false,
			'publicly_queryable'  => true,
			'capability_type'     => 'post',
			'show_in_rest'        => true,
			'rest_base'           => 'portfolio-items',
			'rewrite'             => [ 'slug' => 'portfolio-item', 'with_front' => true ],
		];

		register_post_type( 'portfolio', $args );
	}

	/**
	 * Register the "Case Study" post type.
	 *
	 * Unlike register_portfolio(), 'case-studies' has no matching static-page
	 * slug anywhere in this repo's blueprints, so this is free to use a real
	 * archive (has_archive => true) instead of the portfolio-style
	 * page-template workaround. All display fields (client name, industry,
	 * result headline/body, featured flag) are ACF-owned — see
	 * Case_Study_Fields — so 'editor' is intentionally left out of supports.
	 */
	private function register_case_study(): void {
		$labels = [
			'name'               => _x( 'Case Studies', 'Post Type General Name', 'modern-theme' ),
			'singular_name'      => _x( 'Case Study', 'Post Type Singular Name', 'modern-theme' ),
			'menu_name'          => __( 'Case Studies', 'modern-theme' ),
			'name_admin_bar'     => __( 'Case Study', 'modern-theme' ),
			'archives'           => __( 'Case Study Archives', 'modern-theme' ),
			'all_items'          => __( 'All Case Studies', 'modern-theme' ),
			'add_new_item'       => __( 'Add New Case Study', 'modern-theme' ),
			'add_new'            => __( 'Add New', 'modern-theme' ),
			'new_item'           => __( 'New Case Study', 'modern-theme' ),
			'edit_item'          => __( 'Edit Case Study', 'modern-theme' ),
			'update_item'        => __( 'Update Case Study', 'modern-theme' ),
			'view_item'          => __( 'View Case Study', 'modern-theme' ),
			'view_items'         => __( 'View Case Studies', 'modern-theme' ),
			'search_items'       => __( 'Search Case Studies', 'modern-theme' ),
			'not_found'          => __( 'No case studies found', 'modern-theme' ),
			'not_found_in_trash' => __( 'No case studies found in Trash', 'modern-theme' ),
		];

		$args = [
			'labels'              => $labels,
			'description'         => __( 'Client case studies and results.', 'modern-theme' ),
			'supports'            => [ 'title', 'thumbnail', 'excerpt', 'revisions' ],
			'hierarchical'        => false,
			'public'              => true,
			'show_ui'             => true,
			'show_in_menu'        => true,
			'menu_position'       => 25,
			'menu_icon'           => 'dashicons-chart-line',
			'show_in_admin_bar'   => true,
			'show_in_nav_menus'   => true,
			'can_export'          => true,
			'has_archive'         => true,
			'exclude_from_search' => false,
			'publicly_queryable'  => true,
			'capability_type'     => 'post',
			'show_in_rest'        => true,
			'rest_base'           => 'case-studies',
			'rewrite'             => [ 'slug' => 'case-studies', 'with_front' => true ],
		];

		register_post_type( 'case_study', $args );
	}

	/**
	 * Flush rewrite rules on theme switch.
	 */
	public function flush_rewrites(): void {
		$this->register_all();
		flush_rewrite_rules();
	}
}
