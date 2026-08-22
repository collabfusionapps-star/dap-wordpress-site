<?php
/**
 * Main Theme Class
 *
 * Sets up theme support, menus, sidebars, and initializes all modules.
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
 * Theme class — the central hub of the theme.
 */
class Theme {

	/**
	 * Theme instance (singleton).
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Registered module instances.
	 *
	 * @var array<string, object>
	 */
	private array $modules = [];

	/**
	 * Get the singleton instance.
	 */
	public static function get_instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor — private to enforce singleton.
	 */
	private function __construct() {
		$this->setup_theme_support();
		$this->register_nav_menus();
		$this->register_sidebars();
		$this->init_modules();
		$this->hooks();
	}

	/**
	 * Register theme support features.
	 */
	private function setup_theme_support(): void {
		add_action(
			'after_setup_theme',
			function () {
				// Core WordPress features.
				add_theme_support( 'title-tag' );
				add_theme_support( 'post-thumbnails' );
				add_theme_support( 'custom-logo' );
				add_theme_support( 'html5', [ 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script' ] );
				add_theme_support( 'responsive-embeds' );
				add_theme_support( 'align-wide' );
				add_theme_support( 'wp-block-styles' );
				add_theme_support( 'editor-styles' );

				// Custom image sizes.
				add_image_size( 'card-md', 768, 512, true );
				add_image_size( 'card-lg', 1200, 675, true );

				// Set content width (used by embeds).
				if ( ! isset( $GLOBALS['content_width'] ) ) {
					$GLOBALS['content_width'] = 1200;
				}

				// Load text domain.
				load_theme_textdomain( 'modern-theme', MODERN_THEME_DIR . '/languages' );
			},
			0
		);
	}

	/**
	 * Register navigation menus.
	 */
	private function register_nav_menus(): void {
		add_action(
			'after_setup_theme',
			function () {
				register_nav_menus(
					[
						'primary' => __( 'Primary Navigation', 'modern-theme' ),
						'footer'  => __( 'Footer Navigation', 'modern-theme' ),
					]
				);
			}
		);
	}

	/**
	 * Register widget areas.
	 */
	private function register_sidebars(): void {
		add_action(
			'widgets_init',
			function () {
				// Main sidebar.
				register_sidebar(
					[
						'name'          => __( 'Sidebar', 'modern-theme' ),
						'id'            => 'sidebar-1',
						'description'   => __( 'Main sidebar widget area.', 'modern-theme' ),
						'before_widget' => '<div id="%1$s" class="widget %2$s mb-8">',
						'after_widget'  => '</div>',
						'before_title'  => '<h3 class="widget-title text-lg font-semibold mb-3">',
						'after_title'   => '</h3>',
					]
				);

				// Footer widget areas.
				for ( $i = 1; $i <= 4; $i++ ) {
					register_sidebar(
						[
							'name'          => sprintf( __( 'Footer %d', 'modern-theme' ), $i ),
							'id'            => "footer-{$i}",
							'description'   => sprintf( __( 'Footer widget area %d.', 'modern-theme' ), $i ),
							'before_widget' => '<div id="%1$s" class="widget %2$s mb-6">',
							'after_widget'  => '</div>',
							'before_title'  => '<h3 class="widget-title text-lg font-semibold mb-3">',
							'after_title'   => '</h3>',
						]
					);
				}
			}
		);
	}

	/**
	 * Initialize all modules.
	 */
	private function init_modules(): void {
		$this->modules['assets']    = Assets::get_instance();
		$this->modules['acf']       = ACF_Blocks::get_instance();
		$this->modules['post_types'] = Post_Types::get_instance();
		$this->modules['case_study_fields'] = Case_Study_Fields::get_instance();
		$this->modules['taxonomies'] = Taxonomies::get_instance();
		$this->modules['rest_api']  = REST_API::get_instance();
		$this->modules['cli']       = CLI::get_instance();
	}

	/**
	 * Register general WordPress hooks.
	 */
	private function hooks(): void {
		// Disable admin bar on the frontend for non-administrators.
		add_filter(
			'show_admin_bar',
			function ( bool $show ): bool {
				return current_user_can( 'administrator' ) ? $show : false;
			}
		);

		// Custom body classes.
		add_filter(
			'body_class',
			function ( array $classes ): array {
				if ( is_singular() ) {
					$classes[] = 'singular';
				}
				return $classes;
			}
		);

		// Exclude pages from search results by default.
		add_filter(
			'pre_get_posts',
			function ( \WP_Query $query ) {
				if ( $query->is_search && $query->is_main_query() ) {
					$query->set( 'post_type', [ 'post', 'project', 'case_study' ] );
				}
			}
		);

		// Case Studies is the only public section of the site — route the
		// front page straight to its archive rather than a static "home" page.
		add_action(
			'template_redirect',
			function () {
				if ( is_front_page() ) {
					wp_safe_redirect( home_url( '/case-studies/' ), 301 );
					exit;
				}
			}
		);
	}
}
