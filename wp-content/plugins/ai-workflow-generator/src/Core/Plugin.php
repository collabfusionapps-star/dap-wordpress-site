<?php
/**
 * Main AI Workflow Generator plugin class.
 *
 * @package AIWorkflowGenerator\Core
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Core;

use WPAgency\WorkflowGenerator\Database\Schema;
use WPAgency\WorkflowGenerator\Logger\WorkflowLogger;
use WPAgency\WorkflowGenerator\Workflow\Registry\WorkflowRegistry;
use WPAgency\WorkflowGenerator\Workflow\Engine\ExecutionEngine;
use WPAgency\WorkflowGenerator\Workflow\Engine\StepExecutor;
use WPAgency\WorkflowGenerator\Workflow\Triggers\TriggerRegistry;
use WPAgency\WorkflowGenerator\Workflow\State\StateManager;
use WPAgency\WorkflowGenerator\Workflow\Conditions\ConditionEvaluator;
use WPAgency\WorkflowGenerator\AI\WorkflowAiIntegration;

defined( 'ABSPATH' ) || exit;

/**
 * Core plugin bootstrapper.
 *
 * Wires together all subsystems — schema, registry, engine, triggers,
 * AI integration, WP-CLI commands, admin pages, and REST API.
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
	 * Logger instance.
	 *
	 * @var WorkflowLogger
	 */
	private WorkflowLogger $logger;

	/**
	 * Workflow registry instance.
	 *
	 * @var WorkflowRegistry
	 */
	private WorkflowRegistry $registry;

	/**
	 * Condition evaluator instance.
	 *
	 * @var ConditionEvaluator
	 */
	private ConditionEvaluator $condition_evaluator;

	/**
	 * Step executor instance.
	 *
	 * @var StepExecutor
	 */
	private StepExecutor $step_executor;

	/**
	 * Execution engine instance.
	 *
	 * @var ExecutionEngine
	 */
	private ExecutionEngine $engine;

	/**
	 * State manager instance.
	 *
	 * @var StateManager
	 */
	private StateManager $state_manager;

	/**
	 * Trigger registry instance.
	 *
	 * @var TriggerRegistry
	 */
	private TriggerRegistry $trigger_registry;

	/**
	 * AI integration instance.
	 *
	 * @var WorkflowAiIntegration
	 */
	private WorkflowAiIntegration $ai;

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
	 * dependencies are available.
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
		$this->init_workflow_system();
		$this->init_triggers();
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
		$this->schema              = new Schema();
		$this->logger              = new WorkflowLogger();
		$this->registry            = new WorkflowRegistry( $this->schema );
		$this->condition_evaluator = new ConditionEvaluator( $this->logger );
		$this->step_executor       = new StepExecutor( $this->registry, $this->condition_evaluator, $this->logger );
		$this->state_manager       = new StateManager( $this->logger );
		$this->engine              = new ExecutionEngine( $this->registry, $this->step_executor, $this->state_manager, $this->logger );
		$this->trigger_registry    = new TriggerRegistry( $this->registry, $this->engine, $this->logger );
		$this->ai                  = new WorkflowAiIntegration( $this->registry );
	}

	/**
	 * Initialize the workflow system — register step types and conditions.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function init_workflow_system(): void {
		// Register built-in step types.
		$step_types = array(
			'create_page'          => 'WPAgency\\WorkflowGenerator\\Workflow\\Steps\\CreatePageStep',
			'add_content'          => 'WPAgency\\WorkflowGenerator\\Workflow\\Steps\\AddContentStep',
			'set_meta'             => 'WPAgency\\WorkflowGenerator\\Workflow\\Steps\\SetMetaStep',
			'publish'              => 'WPAgency\\WorkflowGenerator\\Workflow\\Steps\\PublishStep',
			'create_site'          => 'WPAgency\\WorkflowGenerator\\Workflow\\Steps\\CreateSiteStep',
			'optimize_performance' => 'WPAgency\\WorkflowGenerator\\Workflow\\Steps\\OptimizePerformanceStep',
			'security_setup'       => 'WPAgency\\WorkflowGenerator\\Workflow\\Steps\\SecuritySetupStep',
			'deploy'               => 'WPAgency\\WorkflowGenerator\\Workflow\\Steps\\DeployStep',
			'send_email'           => 'WPAgency\\WorkflowGenerator\\Workflow\\Steps\\SendEmailStep',
			'run_command'          => 'WPAgency\\WorkflowGenerator\\Workflow\\Steps\\RunCommandStep',
			'run_workflow'         => 'WPAgency\\WorkflowGenerator\\Workflow\\Steps\\RunWorkflowStep',
			'wait'                 => 'WPAgency\\WorkflowGenerator\\Workflow\\Steps\\WaitStep',
			'webhook'              => 'WPAgency\\WorkflowGenerator\\Workflow\\Steps\\WebhookStep',
		);

		foreach ( $step_types as $type => $class_name ) {
			$this->step_executor->register_step_type( $type, $class_name );
		}
	}

	/**
	 * Initialize trigger handlers and register WordPress event listeners.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function init_triggers(): void {
		$this->trigger_registry->register_triggers();
	}

	/**
	 * Initialize AI integration layer.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function init_ai(): void {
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
			__( 'AI Workflows', 'workflow-generator' ),
			__( 'AI Workflows', 'workflow-generator' ),
			'manage_options',
			'workflow-generator',
			array( $this, 'render_workflow_list_page' ),
			'dashicons-networking',
			25
		);

		add_submenu_page(
			'workflow-generator',
			__( 'All Workflows', 'workflow-generator' ),
			__( 'All Workflows', 'workflow-generator' ),
			'manage_options',
			'workflow-generator',
			array( $this, 'render_workflow_list_page' )
		);

		add_submenu_page(
			'workflow-generator',
			__( 'Run Log', 'workflow-generator' ),
			__( 'Run Log', 'workflow-generator' ),
			'manage_options',
			'workflow-generator-log',
			array( $this, 'render_run_log_page' )
		);

		add_submenu_page(
			'workflow-generator',
			__( 'AI Settings', 'workflow-generator' ),
			__( 'AI Settings', 'workflow-generator' ),
			'manage_options',
			'workflow-generator-settings',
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
		if ( ! str_starts_with( $hook, 'toplevel_page_workflow-generator' ) && ! str_contains( $hook, 'workflow-generator' ) ) {
			return;
		}

		wp_enqueue_style(
			'wfg-admin',
			WFG_PLUGIN_URL . 'assets/admin.css',
			array(),
			WFG_VERSION
		);

		wp_enqueue_script(
			'wfg-admin',
			WFG_PLUGIN_URL . 'assets/admin.js',
			array( 'jquery', 'wp-api' ),
			WFG_VERSION,
			true
		);

		wp_localize_script(
			'wfg-admin',
			'wfgAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'restUrl' => rest_url( 'workflow-generator/v1' ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
			)
		);
	}

	/**
	 * Render the workflow list admin page.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function render_workflow_list_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions.', 'workflow-generator' ) );
		}
		require WFG_PLUGIN_DIR . 'views/workflow-list.php';
	}

	/**
	 * Render the workflow editor admin page.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function render_workflow_editor_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions.', 'workflow-generator' ) );
		}
		require WFG_PLUGIN_DIR . 'views/workflow-editor.php';
	}

	/**
	 * Render the run log admin page.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function render_run_log_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions.', 'workflow-generator' ) );
		}
		require WFG_PLUGIN_DIR . 'views/workflow-run-log.php';
	}

	/**
	 * Render the settings admin page.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions.', 'workflow-generator' ) );
		}
		require WFG_PLUGIN_DIR . 'views/settings.php';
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
		$workflow_controller = new \WPAgency\WorkflowGenerator\Api\WorkflowController( $this->registry );
		$workflow_controller->register_routes();

		$run_controller = new \WPAgency\WorkflowGenerator\Api\WorkflowRunController( $this->engine, $this->logger );
		$run_controller->register_routes();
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

		\WP_CLI::add_command( 'workflow', new \WPAgency\WorkflowGenerator\CLI\WorkflowCommand( $this->registry, $this->engine, $this->ai ) );
		\WP_CLI::add_command( 'workflow run', new \WPAgency\WorkflowGenerator\CLI\WorkflowRunCommand( $this->engine, $this->logger ) );
	}

	/**
	 * Load text domain for translations.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function init_i18n(): void {
		load_plugin_textdomain(
			'workflow-generator',
			false,
			dirname( plugin_basename( WFG_PLUGIN_DIR . '../ai-workflow-generator.php' ) ) . '/languages'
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
	 * Get the logger instance.
	 *
	 * @since 1.0.0
	 * @return WorkflowLogger
	 */
	public function get_logger(): WorkflowLogger {
		return $this->logger;
	}

	/**
	 * Get the workflow registry instance.
	 *
	 * @since 1.0.0
	 * @return WorkflowRegistry
	 */
	public function get_registry(): WorkflowRegistry {
		return $this->registry;
	}

	/**
	 * Get the execution engine instance.
	 *
	 * @since 1.0.0
	 * @return ExecutionEngine
	 */
	public function get_engine(): ExecutionEngine {
		return $this->engine;
	}

	/**
	 * Get the AI integration instance.
	 *
	 * @since 1.0.0
	 * @return WorkflowAiIntegration
	 */
	public function get_ai(): WorkflowAiIntegration {
		return $this->ai;
	}
}
