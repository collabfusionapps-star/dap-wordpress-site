<?php
/**
 * REST API controller for Template Factory.
 *
 * @package TemplateFactory\Api
 * @since   1.0.0
 */

namespace WPAgency\TemplateFactory\Api;

use WPAgency\TemplateFactory\Registry\TemplateRegistry;
use WPAgency\TemplateFactory\Generator\TemplateGenerator;
use WPAgency\TemplateFactory\Renderer\TemplateRenderer;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * REST API endpoint handler.
 *
 * Namespace: template-factory/v1
 *
 * @since 1.0.0
 */
class TemplateController extends WP_REST_Controller {

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	protected $namespace = 'template-factory/v1';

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
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param TemplateRegistry  $registry  Template registry.
	 * @param TemplateGenerator $generator Template generator.
	 * @param TemplateRenderer  $renderer  Template renderer.
	 */
	public function __construct(
		TemplateRegistry $registry,
		TemplateGenerator $generator,
		TemplateRenderer $renderer
	) {
		$this->registry  = $registry;
		$this->generator = $generator;
		$this->renderer  = $renderer;
	}

	/**
	 * Register REST routes.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function register_routes(): void {
		// GET/POST /templates
		register_rest_route( $this->namespace, '/templates', array(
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

		// GET/PUT/DELETE /templates/{id}
		register_rest_route( $this->namespace, '/templates/(?P<id>\d+)', array(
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

		// POST /templates/{id}/generate
		register_rest_route( $this->namespace, '/templates/(?P<id>\d+)/generate', array(
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'generate_template' ),
			'permission_callback' => array( $this, 'update_item_permissions_check' ),
		) );

		// POST /templates/{id}/pages
		register_rest_route( $this->namespace, '/templates/(?P<id>\d+)/pages', array(
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'generate_pages' ),
			'permission_callback' => array( $this, 'update_item_permissions_check' ),
		) );

		// GET /templates/{id}/versions
		register_rest_route( $this->namespace, '/templates/(?P<id>\d+)/versions', array(
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => array( $this, 'get_versions' ),
			'permission_callback' => array( $this, 'get_item_permissions_check' ),
		) );

		// GET /templates/{id}/assets
		register_rest_route( $this->namespace, '/templates/(?P<id>\d+)/assets', array(
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => array( $this, 'get_assets' ),
			'permission_callback' => array( $this, 'get_item_permissions_check' ),
		) );

		// GET /templates/export/{id}
		register_rest_route( $this->namespace, '/templates/export/(?P<id>\d+)', array(
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => array( $this, 'export_template' ),
			'permission_callback' => array( $this, 'get_item_permissions_check' ),
		) );

		// POST /templates/import
		register_rest_route( $this->namespace, '/templates/import', array(
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'import_template' ),
			'permission_callback' => array( $this, 'create_item_permissions_check' ),
		) );
	}

	/**
	 * Check list permission.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return bool|WP_Error
	 */
	public function get_items_permissions_check( $request ) {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Check read permission.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return bool|WP_Error
	 */
	public function get_item_permissions_check( $request ) {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Check create permission.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return bool|WP_Error
	 */
	public function create_item_permissions_check( $request ) {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Check update permission.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return bool|WP_Error
	 */
	public function update_item_permissions_check( $request ) {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Check delete permission.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return bool|WP_Error
	 */
	public function delete_item_permissions_check( $request ) {
		return current_user_can( 'manage_options' );
	}

	/**
	 * GET /templates — list templates.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_items( $request ): WP_REST_Response {
		list( $templates, $total ) = $this->registry->list( array(
			'type'   => $request->get_param( 'type' ) ?? '',
			'status' => $request->get_param( 'status' ) ?? '',
			'search' => $request->get_param( 'search' ) ?? '',
			'limit'  => (int) ( $request->get_param( 'per_page' ) ?? 20 ),
			'offset' => (int) ( $request->get_param( 'offset' ) ?? 0 ),
		) );

		return rest_ensure_response( array(
			'templates' => $templates,
			'total'     => $total,
		) );
	}

	/**
	 * POST /templates — create template.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_item( $request ) {
		$data = $request->get_json_params();

		if ( empty( $data['name'] ) ) {
			return new WP_Error( 'missing_name', __( 'Template name is required.', 'template-factory' ), array( 'status' => 400 ) );
		}

		try {
			$template_id = $this->registry->create( array(
				'name'        => sanitize_text_field( $data['name'] ),
				'slug'        => sanitize_title( $data['slug'] ?? '' ),
				'description' => sanitize_textarea_field( $data['description'] ?? '' ),
				'type'        => sanitize_key( $data['type'] ?? 'page' ),
				'status'      => sanitize_key( $data['status'] ?? 'draft' ),
				'config'      => is_array( $data['config'] ?? null ) ? $data['config'] : array(),
			) );

			return rest_ensure_response( array(
				'success'     => true,
				'template_id' => $template_id,
				'message'     => __( 'Template created.', 'template-factory' ),
			) );
		} catch ( \Exception $e ) {
			return new WP_Error( 'create_failed', $e->getMessage(), array( 'status' => 500 ) );
		}
	}

	/**
	 * GET /templates/{id} — get single template.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_item( $request ) {
		$template = $this->registry->get( (int) $request->get_param( 'id' ) );

		if ( ! $template ) {
			return new WP_Error( 'not_found', __( 'Template not found.', 'template-factory' ), array( 'status' => 404 ) );
		}

		return rest_ensure_response( array( 'template' => $template ) );
	}

	/**
	 * PUT /templates/{id} — update template.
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
				'message' => __( 'Template updated.', 'template-factory' ),
			) );
		} catch ( \Exception $e ) {
			return new WP_Error( 'update_failed', $e->getMessage(), array( 'status' => 500 ) );
		}
	}

	/**
	 * DELETE /templates/{id} — delete template.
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
				'message' => __( 'Template deleted.', 'template-factory' ),
			) );
		} catch ( \Exception $e ) {
			return new WP_Error( 'delete_failed', $e->getMessage(), array( 'status' => 500 ) );
		}
	}

	/**
	 * POST /templates/{id}/generate — generate template artifacts.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function generate_template( $request ) {
		try {
			$results = $this->generator->generate( (int) $request->get_param( 'id' ) );

			return rest_ensure_response( array(
				'success' => true,
				'results' => $results,
			) );
		} catch ( \Exception $e ) {
			return new WP_Error( 'generate_failed', $e->getMessage(), array( 'status' => 500 ) );
		}
	}

	/**
	 * POST /templates/{id}/pages — generate pages from template.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function generate_pages( $request ) {
		$data  = $request->get_json_params();
		$count = (int) ( $data['count'] ?? 1 );

		try {
			$results = $this->generator->generate_pages(
				(int) $request->get_param( 'id' ),
				min( $count, 500 ),
				array(
					'post_status' => $data['post_status'] ?? 'draft',
				)
			);

			return rest_ensure_response( array(
				'success' => $results,
			) );
		} catch ( \Exception $e ) {
			return new WP_Error( 'generate_failed', $e->getMessage(), array( 'status' => 500 ) );
		}
	}

	/**
	 * GET /templates/{id}/versions — list versions.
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
	 * GET /templates/{id}/assets — list assets.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_assets( $request ): WP_REST_Response {
		$assets = $this->registry->get_assets( (int) $request->get_param( 'id' ) );

		return rest_ensure_response( array( 'assets' => $assets ) );
	}

	/**
	 * GET /templates/export/{id} — export template.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function export_template( $request ) {
		try {
			$template = $this->registry->get( (int) $request->get_param( 'id' ) );
			if ( ! $template ) {
				return new WP_Error( 'not_found', __( 'Template not found.', 'template-factory' ), array( 'status' => 404 ) );
			}

			return rest_ensure_response( array(
				'template' => $template,
				'versions' => $this->registry->get_versions( $template['id'] ),
				'meta'     => $this->registry->get_all_meta( $template['id'] ),
				'assets'   => $this->registry->get_assets( $template['id'] ),
			) );
		} catch ( \Exception $e ) {
			return new WP_Error( 'export_failed', $e->getMessage(), array( 'status' => 500 ) );
		}
	}

	/**
	 * POST /templates/import — import template from JSON body.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function import_template( $request ) {
		$data = $request->get_json_params();

		if ( empty( $data['template'] ) ) {
			return new WP_Error( 'invalid_data', __( 'Invalid template data.', 'template-factory' ), array( 'status' => 400 ) );
		}

		$tpl = $data['template'];

		try {
			$slug = sanitize_title( $tpl['slug'] ?? '' );
			$existing = $this->registry->get_by_slug( $slug );

			if ( $existing && empty( $data['overwrite'] ) ) {
				return new WP_Error( 'exists', __( 'Template with this slug already exists.', 'template-factory' ), array( 'status' => 409 ) );
			}

			if ( $existing && ! empty( $data['overwrite'] ) ) {
				$this->registry->update( $existing['id'], array(
					'name'        => sanitize_text_field( $tpl['name'] ?? '' ),
					'description' => sanitize_textarea_field( $tpl['description'] ?? '' ),
					'config'      => is_array( $tpl['config'] ?? null ) ? $tpl['config'] : array(),
				) );
				$template_id = $existing['id'];
			} else {
				$template_id = $this->registry->create( array(
					'name'        => sanitize_text_field( $tpl['name'] ?? '' ),
					'slug'        => $slug,
					'description' => sanitize_textarea_field( $tpl['description'] ?? '' ),
					'type'        => sanitize_key( $tpl['type'] ?? 'page' ),
					'config'      => is_array( $tpl['config'] ?? null ) ? $tpl['config'] : array(),
				) );
			}

			return rest_ensure_response( array(
				'success'     => true,
				'template_id' => $template_id,
			) );
		} catch ( \Exception $e ) {
			return new WP_Error( 'import_failed', $e->getMessage(), array( 'status' => 500 ) );
		}
	}
}
