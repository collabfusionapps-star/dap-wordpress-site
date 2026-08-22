<?php
/**
 * REST API controller for AI workflow features.
 *
 * @package AIWorkflowGenerator\Api
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Api;

use WPAgency\WorkflowGenerator\AI\WorkflowAiIntegration;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * REST API endpoints for AI-powered workflow operations.
 *
 * @since 1.0.0
 */
class WorkflowAiController extends WP_REST_Controller {

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	protected $namespace = 'workflow-generator/v1';

	/**
	 * AI integration instance.
	 *
	 * @var WorkflowAiIntegration
	 */
	private WorkflowAiIntegration $ai;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param WorkflowAiIntegration $ai AI integration.
	 */
	public function __construct( WorkflowAiIntegration $ai ) {
		$this->ai = $ai;
	}

	/**
	 * Register REST routes.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route( $this->namespace, '/ai/generate', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'generate' ),
			'permission_callback' => array( $this, 'check_permission' ),
		) );

		register_rest_route( $this->namespace, '/ai/optimize', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'optimize' ),
			'permission_callback' => array( $this, 'check_permission' ),
		) );

		register_rest_route( $this->namespace, '/ai/predict', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'predict' ),
			'permission_callback' => array( $this, 'check_permission' ),
		) );

		register_rest_route( $this->namespace, '/ai/auto-fix', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'auto_fix' ),
			'permission_callback' => array( $this, 'check_permission' ),
		) );
	}

	/**
	 * Permission callback.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return bool|WP_Error
	 */
	public function check_permission( WP_REST_Request $request ) {
		return current_user_can( 'manage_options' );
	}

	/**
	 * POST /ai/generate — generate workflow from description.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function generate( WP_REST_Request $request ) {
		if ( ! $this->ai->is_available() ) {
			return new WP_Error( 'ai_not_configured', __( 'AI provider is not configured.', 'workflow-generator' ), array( 'status' => 400 ) );
		}

		$description = $request->get_param( 'description' );
		if ( empty( $description ) ) {
			return new WP_Error( 'missing_description', __( 'Please provide a description.', 'workflow-generator' ), array( 'status' => 400 ) );
		}

		$hints  = $request->get_param( 'hints' ) ?? array();
		$config = $this->ai->generate_workflow( $description, $hints );

		return rest_ensure_response( array(
			'success' => true,
			'config'  => $config,
		) );
	}

	/**
	 * POST /ai/optimize — optimize workflow steps.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function optimize( WP_REST_Request $request ) {
		if ( ! $this->ai->is_available() ) {
			return new WP_Error( 'ai_not_configured', __( 'AI provider is not configured.', 'workflow-generator' ), array( 'status' => 400 ) );
		}

		$config = $request->get_param( 'config' );
		if ( empty( $config ) ) {
			return new WP_Error( 'missing_config', __( 'Please provide a workflow config.', 'workflow-generator' ), array( 'status' => 400 ) );
		}

		$optimized = $this->ai->optimize_workflow( $config );

		return rest_ensure_response( array(
			'success'  => true,
			'config'   => $optimized,
		) );
	}

	/**
	 * POST /ai/predict — predict workflow outcomes.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function predict( WP_REST_Request $request ) {
		if ( ! $this->ai->is_available() ) {
			return new WP_Error( 'ai_not_configured', __( 'AI provider is not configured.', 'workflow-generator' ), array( 'status' => 400 ) );
		}

		$config  = $request->get_param( 'config' ) ?? array();
		$context = $request->get_param( 'context' ) ?? array();

		$predictions = $this->ai->predict_outcomes( $config, $context );

		return rest_ensure_response( array(
			'success'     => true,
			'predictions' => $predictions,
		) );
	}

	/**
	 * POST /ai/auto-fix — analyze failure and suggest fix.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function auto_fix( WP_REST_Request $request ) {
		if ( ! $this->ai->is_available() ) {
			return new WP_Error( 'ai_not_configured', __( 'AI provider is not configured.', 'workflow-generator' ), array( 'status' => 400 ) );
		}

		$step_config   = $request->get_param( 'step_config' ) ?? array();
		$error_message = $request->get_param( 'error_message' ) ?? '';
		$context       = $request->get_param( 'context' ) ?? array();

		if ( empty( $step_config ) || empty( $error_message ) ) {
			return new WP_Error( 'missing_data', __( 'Please provide step_config and error_message.', 'workflow-generator' ), array( 'status' => 400 ) );
		}

		$fix = $this->ai->auto_fix_step( $step_config, $error_message, $context );

		return rest_ensure_response( array(
			'success' => true,
			'fix'     => $fix,
		) );
	}
}
