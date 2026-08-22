<?php
/**
 * Main Template Factory plugin class.
 *
 * @package TemplateFactory\Core
 * @since   1.0.0
 */

namespace WPAgency\TemplateFactory\Core;

use WPAgency\TemplateFactory\Database\Schema;
use WPAgency\TemplateFactory\Registry\TemplateRegistry;
use WPAgency\TemplateFactory\Generator\TemplateGenerator;
use WPAgency\TemplateFactory\Renderer\TemplateRenderer;
use WPAgency\TemplateFactory\CLI\TemplateCommand;
use WPAgency\TemplateFactory\CLI\PageCommand;
use WPAgency\TemplateFactory\AI\AiIntegration;

defined( 'ABSPATH' ) || exit;

/**
 * Core plugin bootstrapper.
 *
 * Wires together all subsystems — schema, registry, generator,
 * renderer, WP-CLI commands, admin pages, and REST API.
 *
 * @since 1.0.0
 */
class Plugin {

	/**
	 * Schema instance.
	 *
	 * @var Schema
	 */
	private Schema $schema;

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
	 * Template renderer instance.
	 *
	 * @var TemplateRenderer
	 */
	private TemplateRenderer $renderer;

	/**
	 * AI integration instance.
	 *
	 * @var AiIntegration
	 */
	private AiIntegration $ai;

	/**
	 * Whether the plugin has been initialized.
	 *
	 * @var bool
	 */
	private static bool $initialized = false;

	/**
	 * Initialize the plugin.
	 *
	 * Hooks into WordPress at the plugins_loaded action so all
	 * dependencies (ACF, WP-CLI, etc.) are available.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function initialize(): void {
		if ( self::$initialized ) {
			return;
		}
		self::$initialized = true;

		add_action( 'plugins_loaded', array( $this, 'bootstrap' ), 10 );
	}

	/**
	 * Bootstrap all subsystems.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function bootstrap(): void {
		$this->init_dependencies();
		$this->init_registry();
		$this->init_generator();
		$this->init_renderer();
		$this->init_ai();
		$this->init_admin();
		$this->init_rest_api();
		$this->init_cli();
		$this->init_i18n();
	}

	/**
	 * Instantiate core dependencies.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function init_dependencies(): void {
		$this->schema    = new Schema();
		$this->registry  = new TemplateRegistry( $this->schema );
		$this->generator = new TemplateGenerator( $this->registry, $this->schema );
		$this->renderer  = new TemplateRenderer( $this->registry );
		$this->ai        = new AiIntegration( $this->registry );
	}

	/**
	 * Initialize the template registry.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function init_registry(): void {
		// Register template post type and taxonomies.
		add_action( 'init', array( $this->registry, 'register_post_type' ), 0 );
		add_action( 'init', array( $this->registry, 'register_taxonomies' ), 0 );
	}

	/**
	 * Initialize the template generator.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function init_generator(): void {
		// Hook generator into WordPress init for CPT registrations.
		add_action( 'init', array( $this->generator, 'register_template_post_types' ), 5 );
	}

	/**
	 * Initialize the template renderer.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function init_renderer(): void {
		add_action( 'wp', array( $this->renderer, 'setup_render_hooks' ) );
	}

	/**
	 * Initialize AI integration layer.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function init_ai(): void {
		// AI hooks are registered on demand via REST.
		add_action( 'rest_api_init', array( $this->ai, 'register_rest_routes' ) );
	}

	/**
	 * Initialize admin pages.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function init_admin(): void {
		if ( ! is_admin() ) {
			return;
		}

		add_action( 'admin_menu', array( $this, 'register_admin_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
	}

	/**
	 * Register admin menu pages.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function register_admin_menu(): void {
		add_menu_page(
			__( 'Template Factory', 'template-factory' ),
			__( 'Template Factory', 'template-factory' ),
			'manage_options',
			'template-factory',
			array( $this, 'render_admin_page' ),
			'dashicons-layout',
			30
		);

		add_submenu_page(
			'template-factory',
			__( 'All Templates', 'template-factory' ),
			__( 'All Templates', 'template-factory' ),
			'manage_options',
			'template-factory',
			array( $this, 'render_admin_page' )
		);

		add_submenu_page(
			'template-factory',
			__( 'Generate Pages', 'template-factory' ),
			__( 'Generate Pages', 'template-factory' ),
			'manage_options',
			'template-factory-generate',
			array( $this, 'render_generate_page' )
		);

		add_submenu_page(
			'template-factory',
			__( 'Settings', 'template-factory' ),
			__( 'Settings', 'template-factory' ),
			'manage_options',
			'template-factory-settings',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Enqueue admin assets.
	 *
	 * @since 1.0.0
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue_admin_assets( string $hook ): void {
		if ( ! str_starts_with( $hook, 'toplevel_page_template-factory' ) && ! str_contains( $hook, 'template-factory' ) ) {
			return;
		}

		wp_enqueue_style(
			'tfactory-admin',
			TF_PLUGIN_URL . 'assets/admin.css',
			array(),
			TF_VERSION
		);

		wp_enqueue_script(
			'tfactory-admin',
			TF_PLUGIN_URL . 'assets/admin.js',
			array( 'jquery', 'wp-api' ),
			TF_VERSION,
			true
		);

		wp_localize_script(
			'tfactory-admin',
			'tfactoryAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'restUrl' => rest_url( 'template-factory/v1' ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
			)
		);
	}

	/**
	 * Render the main admin page.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function render_admin_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions.', 'template-factory' ) );
		}
		require TF_PLUGIN_DIR . 'src/Core/admin-templates-page.php';
	}

	/**
	 * Render the generate pages admin page.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function render_generate_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions.', 'template-factory' ) );
		}
		require TF_PLUGIN_DIR . 'src/Core/admin-generate-page.php';
	}

	/**
	 * Render the settings admin page.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions.', 'template-factory' ) );
		}
		require TF_PLUGIN_DIR . 'src/Core/admin-settings-page.php';
	}

	/**
	 * Initialize REST API routes.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function init_rest_api(): void {
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
	}

	/**
	 * Register REST API routes.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function register_rest_routes(): void {
		$controller = new \WPAgency\TemplateFactory\Api\TemplateController( $this->registry, $this->generator, $this->renderer );
		$controller->register_routes();
	}

	/**
	 * Initialize WP-CLI commands.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function init_cli(): void {
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
			return;
		}

		\WP_CLI::add_command( 'factory template', new TemplateCommand( $this->registry, $this->generator ) );
		\WP_CLI::add_command( 'factory page', new PageCommand( $this->registry, $this->generator, $this->renderer ) );
	}

	/**
	 * Load text domain for translations.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function init_i18n(): void {
		load_plugin_textdomain(
			'template-factory',
			false,
			dirname( plugin_basename( TF_PLUGIN_DIR . '../template-factory.php' ) ) . '/languages'
		);
	}

	// -----------------------------------------------------------------------
	// Public accessors (for dependency injection)
	// -----------------------------------------------------------------------

	/**
	 * Get the schema instance.
	 *
	 * @since 1.0.0
	 * @return Schema
	 */
	public function get_schema(): Schema {
		return $this->schema;
	}

	/**
	 * Get the template registry instance.
	 *
	 * @since 1.0.0
	 * @return TemplateRegistry
	 */
	public function get_registry(): TemplateRegistry {
		return $this->registry;
	}

	/**
	 * Get the template generator instance.
	 *
	 * @since 1.0.0
	 * @return TemplateGenerator
	 */
	public function get_generator(): TemplateGenerator {
		return $this->generator;
	}

	/**
	 * Get the template renderer instance.
	 *
	 * @since 1.0.0
	 * @return TemplateRenderer
	 */
	public function get_renderer(): TemplateRenderer {
		return $this->renderer;
	}

	/**
	 * Get the AI integration instance.
	 *
	 * @since 1.0.0
	 * @return AiIntegration
	 */
	public function get_ai(): AiIntegration {
		return $this->ai;
	}
}
