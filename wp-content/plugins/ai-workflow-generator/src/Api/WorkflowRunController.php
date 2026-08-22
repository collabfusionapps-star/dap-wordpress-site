<?php
/**
 * REST API controller for workflow run lifecycle.
 *
 * @package AIWorkflowGenerator\Api
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Api;

use WPAgency\WorkflowGenerator\Logger\WorkflowLogger;
use WPAgency\WorkflowGenerator\Workflow\Engine\ExecutionEngine;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * REST API endpoints for starting, monitoring, and managing workflow runs.
 *
 * @since 1.0.0
 */
class WorkflowRunController extends WP_REST_Controller {

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	protected $namespace = 'workflow-generator/v1';

	/**
	 * Execution engine instance.
	 *
	 * @var ExecutionEngine
	 */
	private ExecutionEngine $engine;

	/**
	 * Logger instance.
	 *
	 * @var WorkflowLogger
	 */
	private WorkflowLogger $logger;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param ExecutionEngine $engine Execution engine.
	 * @param WorkflowLogger  $logger Logger.
	 */
	public function __construct( ExecutionEngine $engine, WorkflowLogger $logger ) {
		$this->engine = $engine;
		$this->logger = $logger;
	}

	/**
	 * Register REST routes.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function register_routes(): void {
		// POST /workflows/{id}/run
		register_rest_route( $this->namespace, '/workflows/(?P<id>\d+)/run', array(
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'start_run' ),
			'permission_callback' => array( $this, 'check_permission' ),
		) );

		// GET /runs
		register_rest_route( $this->namespace, '/runs', array(
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => array( $this, 'get_runs' ),
			'permission_callback' => array( $this, 'check_permission' ),
		) );

		// GET/POST /runs/{run_id}
		register_rest_route( $this->namespace, '/runs/(?P<run_id>\d+)', array(
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_run' ),
				'permission_callback' => array( $this, 'check_permission' ),
			),
			array(
				'methods'             => \WP_REST_Server::EDITABLE,
				'callback'            => array( $this, 'update_run' ),
				'permission_callback' => array( $this, 'check_permission' ),
			),
		) );

		// POST /runs/{run_id}/pause
		register_rest_route( $this->namespace, '/runs/(?P<run_id>\d+)/pause', array(
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'pause_run' ),
			'permission_callback' => array( $this, 'check_permission' ),
		) );

		// POST /runs/{run_id}/cancel
		register_rest_route( $this->namespace, '/runs/(?P<run_id>\d+)/cancel', array(
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'cancel_run' ),
			'permission_callback' => array( $this, 'check_permission' ),
		) );

		// POST /runs/{run_id}/resume
		register_rest_route( $this->namespace, '/runs/(?P<run_id>\d+)/resume', array(
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'resume_run' ),
			'permission_callback' => array( $this, 'check_permission' ),
		) );

		// GET /runs/{run_id}/logs
		register_rest_route( $this->namespace, '/runs/(?P<run_id>\d+)/logs', array(
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => array( $this, 'get_run_logs' ),
			'permission_callback' => array( $this, 'check_permission' ),
		) );

		// GET /runs/{run_id}/steps
		register_rest_route( $this->namespace, '/runs/(?P<run_id>\d+)/steps', array(
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => array( $this, 'get_run_steps' ),
			'permission_callback' => array( $this, 'check_permission' ),
		) );
	}

	/**
	 * Permission callback.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return bool
	 */
	public function check_permission( WP_REST_Request $request ): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * POST /workflows/{id}/run — start a new run.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function start_run( WP_REST_Request $request ) {
		$workflow_id     = (int) $request->get_param( 'id' );
		$trigger_type    = $request->get_param( 'trigger_type' ) ?? 'api';
		$context         = $request->get_param( 'context' ) ?? array();
		$sync            = ! empty( $request->get_param( 'sync' ) );

		try {
			$run_id = $this->engine->create_run( $workflow_id, $trigger_type, 'api:' . get_current_user_id(), $context );

			if ( $sync ) {
				$result = $this->engine->execute_run( $run_id, true );
				return rest_ensure_response( $result );
			}

			// Async: dispatch execution.
			$this->engine->execute_run( $run_id, false );

			return rest_ensure_response( array(
				'success' => true,
				'run_id'  => $run_id,
				'status'  => 'dispatched',
				'message' => __( 'Workflow dispatched for execution.', 'workflow-generator' ),
			) );
		} catch ( \Exception $e ) {
			return new WP_Error( 'run_failed', $e->getMessage(), array( 'status' => 500 ) );
		}
	}

	/**
	 * GET /runs — list runs.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_runs( WP_REST_Request $request ): WP_REST_Response {
		$runs = $this->engine->list_runs( array(
			'status'       => $request->get_param( 'status' ) ?? '',
			'workflow_id'  => (int) ( $request->get_param( 'workflow_id' ) ?? 0 ),
			'trigger_type' => $request->get_param( 'trigger_type' ) ?? '',
			'limit'        => (int) ( $request->get_param( 'per_page' ) ?? 20 ),
			'offset'       => (int) ( $request->get_param( 'offset' ) ?? 0 ),
		) );

		return rest_ensure_response( array( 'runs' => $runs ) );
	}

	/**
	 * GET /runs/{run_id} — get run details.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_run( WP_REST_Request $request ) {
		$run = $this->engine->get_run_status( (int) $request->get_param( 'run_id' ) );

		if ( ! $run ) {
			return new WP_Error( 'not_found', __( 'Run not found.', 'workflow-generator' ), array( 'status' => 404 ) );
		}

		return rest_ensure_response( array( 'run' => $run ) );
	}

	/**
	 * POST /runs/{run_id} — update run (e.g., change status manually).
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_run( WP_REST_Request $request ) {
		$run_id = (int) $request->get_param( 'run_id' );
		$action = $request->get_param( 'action' );

		switch ( $action ) {
			case 'pause':
				return $this->pause_run( $request );
			case 'cancel':
				return $this->cancel_run( $request );
			case 'resume':
				return $this->resume_run( $request );
			default:
				return new WP_Error( 'invalid_action', __( 'Invalid action.', 'workflow-generator' ), array( 'status' => 400 ) );
		}
	}

	/**
	 * POST /runs/{run_id}/pause — pause run.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function pause_run( WP_REST_Request $request ) {
		$result = $this->engine->pause_run( (int) $request->get_param( 'run_id' ) );

		if ( ! $result ) {
			return new WP_Error( 'cannot_pause', __( 'Run cannot be paused.', 'workflow-generator' ), array( 'status' => 400 ) );
		}

		return rest_ensure_response( array( 'success' => true, 'message' => __( 'Run paused.', 'workflow-generator' ) ) );
	}

	/**
	 * POST /runs/{run_id}/cancel — cancel run.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function cancel_run( WP_REST_Request $request ) {
		$result = $this->engine->cancel_run( (int) $request->get_param( 'run_id' ) );

		if ( ! $result ) {
			return new WP_Error( 'cannot_cancel', __( 'Run cannot be cancelled.', 'workflow-generator' ), array( 'status' => 400 ) );
		}

		return rest_ensure_response( array( 'success' => true, 'message' => __( 'Run cancelled.', 'workflow-generator' ) ) );
	}

	/**
	 * POST /runs/{run_id}/resume — resume run.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function resume_run( WP_REST_Request $request ) {
		$result = $this->engine->resume_run( (int) $request->get_param( 'run_id' ) );

		if ( ! $result ) {
			return new WP_Error( 'cannot_resume', __( 'Run cannot be resumed.', 'workflow-generator' ), array( 'status' => 400 ) );
		}

		return rest_ensure_response( array( 'success' => true, 'message' => __( 'Run resumed.', 'workflow-generator' ) ) );
	}

	/**
	 * GET /runs/{run_id}/logs — get logs for a run.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_run_logs( WP_REST_Request $request ): WP_REST_Response {
		$run_id = (int) $request->get_param( 'run_id' );

		$logs = $this->logger->query( array(
			'run_id' => $run_id,
			'level'  => $request->get_param( 'level' ) ?? '',
			'event'  => $request->get_param( 'event' ) ?? '',
			'limit'  => (int) ( $request->get_param( 'per_page' ) ?? 50 ),
			'offset' => (int) ( $request->get_param( 'offset' ) ?? 0 ),
		) );

		return rest_ensure_response( array( 'logs' => $logs ) );
	}

	/**
	 * GET /runs/{run_id}/steps — get step results.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_run_steps( WP_REST_Request $request ): WP_REST_Response {
		$run   = $this->engine->get_run_status( (int) $request->get_param( 'run_id' ) );
		$steps = $run['steps'] ?? array();

		return rest_ensure_response( array( 'steps' => $steps ) );
	}
}
