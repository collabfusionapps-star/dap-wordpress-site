<?php
/**
 * REST API controller for workflow definitions.
 *
 * @package AIWorkflowGenerator\Api
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Api;

use WPAgency\WorkflowGenerator\Workflow\Registry\WorkflowRegistry;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * REST API endpoint handler for workflow CRUD.
 *
 * Namespace: workflow-generator/v1
 *
 * @since 1.0.0
 */
class WorkflowController extends WP_REST_Controller {

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	protected $namespace = 'workflow-generator/v1';

	/**
	 * Workflow registry instance.
	 *
	 * @var WorkflowRegistry
	 */
	private WorkflowRegistry $registry;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param WorkflowRegistry $registry Workflow registry.
	 */
	public function __construct( WorkflowRegistry $registry ) {
		$this->registry = $registry;
	}

	/**
	 * Register REST routes.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function register_routes(): void {
		// GET/POST /workflows
		register_rest_route( $this->namespace, '/workflows', array(
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_items' ),
				'permission_callback' => array( $this, 'get_items_permissions_check' ),
			),
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_item' ),
				'permission_callback' => array( $this, 'create_item_permissions_check' ),
			),
		) );

		// GET/PUT/DELETE /workflows/{id}
		register_rest_route( $this->namespace, '/workflows/(?P<id>\d+)', array(
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_item' ),
				'permission_callback' => array( $this, 'get_item_permissions_check' ),
			),
			array(
				'methods'             => \WP_REST_Server::EDITABLE,
				'callback'            => array( $this, 'update_item' ),
				'permission_callback' => array( $this, 'update_item_permissions_check' ),
			),
			array(
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'delete_item' ),
				'permission_callback' => array( $this, 'delete_item_permissions_check' ),
			),
		) );

		// POST /workflows/{id}/duplicate
		register_rest_route( $this->namespace, '/workflows/(?P<id>\d+)/duplicate', array(
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'duplicate_workflow' ),
			'permission_callback' => array( $this, 'create_item_permissions_check' ),
		) );

		// GET /workflows/{id}/versions
		register_rest_route( $this->namespace, '/workflows/(?P<id>\d+)/versions', array(
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => array( $this, 'get_versions' ),
			'permission_callback' => array( $this, 'get_item_permissions_check' ),
		) );

		// POST /workflows/{id}/rollback/{version_id}
		register_rest_route( $this->namespace, '/workflows/(?P<id>\d+)/rollback/(?P<version_id>\d+)', array(
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'rollback_workflow' ),
			'permission_callback' => array( $this, 'update_item_permissions_check' ),
		) );

		// Trigger management routes.
		register_rest_route( $this->namespace, '/workflows/(?P<id>\d+)/triggers', array(
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_triggers' ),
				'permission_callback' => array( $this, 'get_item_permissions_check' ),
			),
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'add_trigger' ),
				'permission_callback' => array( $this, 'update_item_permissions_check' ),
			),
		) );

		register_rest_route( $this->namespace, '/workflows/(?P<id>\d+)/triggers/(?P<trigger_id>\d+)', array(
			array(
				'methods'             => \WP_REST_Server::EDITABLE,
				'callback'            => array( $this, 'update_trigger' ),
				'permission_callback' => array( $this, 'update_item_permissions_check' ),
			),
			array(
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'delete_trigger' ),
				'permission_callback' => array( $this, 'update_item_permissions_check' ),
			),
		) );
	}

	/** @return bool */ public function get_items_permissions_check( $request ) { return current_user_can( 'manage_options' ); }
	/** @return bool */ public function get_item_permissions_check( $request ) { return current_user_can( 'manage_options' ); }
	/** @return bool */ public function create_item_permissions_check( $request ) { return current_user_can( 'manage_options' ); }
	/** @return bool */ public function update_item_permissions_check( $request ) { return current_user_can( 'manage_options' ); }
	/** @return bool */ public function delete_item_permissions_check( $request ) { return current_user_can( 'manage_options' ); }

	/**
	 * GET /workflows — list workflows.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_items( $request ): WP_REST_Response {
		list( $workflows, $total ) = $this->registry->list( array(
			'status'      => $request->get_param( 'status' ) ?? '',
			'category'    => $request->get_param( 'category' ) ?? '',
			'source_type' => $request->get_param( 'source_type' ) ?? '',
			'search'      => $request->get_param( 'search' ) ?? '',
			'limit'       => (int) ( $request->get_param( 'per_page' ) ?? 20 ),
			'offset'      => (int) ( $request->get_param( 'offset' ) ?? 0 ),
		) );

		return rest_ensure_response( array(
			'workflows' => $workflows,
			'total'     => $total,
		) );
	}

	/**
	 * POST /workflows — create workflow.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_item( $request ) {
		$data = $request->get_json_params();

		if ( empty( $data['name'] ) ) {
			return new WP_Error( 'missing_name', __( 'Workflow name is required.', 'workflow-generator' ), array( 'status' => 400 ) );
		}

		try {
			$workflow_id = $this->registry->create( array(
				'name'        => sanitize_text_field( $data['name'] ),
				'slug'        => sanitize_title( $data['slug'] ?? '' ),
				'description' => sanitize_textarea_field( $data['description'] ?? '' ),
				'status'      => sanitize_key( $data['status'] ?? 'draft' ),
				'config'      => is_array( $data['config'] ?? null ) ? $data['config'] : array(),
				'category'    => isset( $data['category'] ) ? sanitize_key( $data['category'] ) : null,
				'source_type' => sanitize_key( $data['source_type'] ?? 'db' ),
			) );

			return rest_ensure_response( array(
				'success'     => true,
				'workflow_id' => $workflow_id,
				'message'     => __( 'Workflow created.', 'workflow-generator' ),
			) );
		} catch ( \Exception $e ) {
			return new WP_Error( 'create_failed', $e->getMessage(), array( 'status' => 500 ) );
		}
	}

	/**
	 * GET /workflows/{id} — get single workflow.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_item( $request ) {
		$workflow = $this->registry->get( (int) $request->get_param( 'id' ) );

		if ( ! $workflow ) {
			return new WP_Error( 'not_found', __( 'Workflow not found.', 'workflow-generator' ), array( 'status' => 404 ) );
		}

		return rest_ensure_response( array( 'workflow' => $workflow ) );
	}

	/**
	 * PUT /workflows/{id} — update workflow.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_item( $request ) {
		$data = $request->get_json_params();

		try {
			$this->registry->update( (int) $request->get_param( 'id' ), $data );

			return rest_ensure_response( array(
				'success' => true,
				'message' => __( 'Workflow updated.', 'workflow-generator' ),
			) );
		} catch ( \Exception $e ) {
			return new WP_Error( 'update_failed', $e->getMessage(), array( 'status' => 500 ) );
		}
	}

	/**
	 * DELETE /workflows/{id} — delete workflow.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_item( $request ) {
		try {
			$this->registry->delete( (int) $request->get_param( 'id' ) );

			return rest_ensure_response( array(
				'success' => true,
				'message' => __( 'Workflow deleted.', 'workflow-generator' ),
			) );
		} catch ( \Exception $e ) {
			return new WP_Error( 'delete_failed', $e->getMessage(), array( 'status' => 500 ) );
		}
	}

	/**
	 * POST /workflows/{id}/duplicate — duplicate workflow.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function duplicate_workflow( $request ) {
		try {
			$new_id = $this->registry->duplicate(
				(int) $request->get_param( 'id' ),
				! empty( $request->get_param( 'copy_versions' ) )
			);

			return rest_ensure_response( array(
				'success'      => true,
				'workflow_id'  => $new_id,
				'message'      => __( 'Workflow duplicated.', 'workflow-generator' ),
			) );
		} catch ( \Exception $e ) {
			return new WP_Error( 'duplicate_failed', $e->getMessage(), array( 'status' => 500 ) );
		}
	}

	/**
	 * GET /workflows/{id}/versions — list versions.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_versions( $request ): WP_REST_Response {
		$versions = $this->registry->get_versions( (int) $request->get_param( 'id' ) );

		return rest_ensure_response( array( 'versions' => $versions ) );
	}

	/**
	 * POST /workflows/{id}/rollback/{version_id} — rollback.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function rollback_workflow( $request ) {
		try {
			$this->registry->rollback(
				(int) $request->get_param( 'id' ),
				(int) $request->get_param( 'version_id' ),
				$request->get_param( 'changelog' ) ?? ''
			);

			return rest_ensure_response( array(
				'success' => true,
				'message' => __( 'Workflow rolled back.', 'workflow-generator' ),
			) );
		} catch ( \Exception $e ) {
			return new WP_Error( 'rollback_failed', $e->getMessage(), array( 'status' => 500 ) );
		}
	}

	/**
	 * GET /workflows/{id}/triggers — list triggers.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_triggers( $request ): WP_REST_Response {
		$triggers = $this->registry->get_triggers( (int) $request->get_param( 'id' ) );

		return rest_ensure_response( array( 'triggers' => $triggers ) );
	}

	/**
	 * POST /workflows/{id}/triggers — add trigger.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function add_trigger( $request ) {
		$data = $request->get_json_params();

		if ( empty( $data['trigger_type'] ) ) {
			return new WP_Error( 'missing_trigger_type', __( 'Trigger type is required.', 'workflow-generator' ), array( 'status' => 400 ) );
		}

		$trigger_id = $this->registry->add_trigger(
			(int) $request->get_param( 'id' ),
			$data
		);

		return rest_ensure_response( array(
			'success'    => true,
			'trigger_id' => $trigger_id,
		) );
	}

	/**
	 * PUT /workflows/{id}/triggers/{trigger_id} — update trigger.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_trigger( $request ) {
		$data = $request->get_json_params();

		$this->registry->update_trigger(
			(int) $request->get_param( 'trigger_id' ),
			$data
		);

		return rest_ensure_response( array(
			'success' => true,
			'message' => __( 'Trigger updated.', 'workflow-generator' ),
		) );
	}

	/**
	 * DELETE /workflows/{id}/triggers/{trigger_id} — delete trigger.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_trigger( $request ) {
		$this->registry->remove_trigger( (int) $request->get_param( 'trigger_id' ) );

		return rest_ensure_response( array(
			'success' => true,
			'message' => __( 'Trigger deleted.', 'workflow-generator' ),
		) );
	}
}
