<?php
/**
 * REST API controller for Content Syndication.
 *
 * @package ContentSyndication\Api
 */

namespace ContentSyndication\Api;

use ContentSyndication\Cron\Scheduler;
use ContentSyndication\Deduplicator\Deduplicator;
use ContentSyndication\Logger\DatabaseLogger;
use ContentSyndication\Manager\SourceManager;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST API controller.
 *
 * @since 1.0.0
 */
class RestController extends WP_REST_Controller {

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	protected $namespace = 'content-syndication/v1';

	/**
	 * Source manager.
	 *
	 * @var SourceManager
	 */
	private SourceManager $source_manager;

	/**
	 * Logger.
	 *
	 * @var DatabaseLogger
	 */
	private DatabaseLogger $logger;

	/**
	 * Deduplicator.
	 *
	 * @var Deduplicator
	 */
	private Deduplicator $dedup;

	/**
	 * Constructor.
	 *
	 * @param SourceManager  $source_manager Source manager.
	 * @param DatabaseLogger $logger         Logger.
	 * @param Deduplicator   $dedup          Deduplicator.
	 */
	public function __construct( SourceManager $source_manager, DatabaseLogger $logger, Deduplicator $dedup ) {
		$this->source_manager = $source_manager;
		$this->logger         = $logger;
		$this->dedup          = $dedup;
	}

	/**
	 * Register REST routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		// Trigger import for a source.
		register_rest_route( $this->namespace, '/trigger', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'trigger_import' ),
			'permission_callback' => array( $this, 'check_trigger_permission' ),
			'args'                => array(
				'source_id' => array(
					'required'          => true,
					'type'              => 'integer',
					'validate_callback' => function ( $param ) {
						return is_numeric( $param ) && $param > 0;
					},
					'sanitize_callback' => 'absint',
				),
				'token' => array(
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_text_field',
				),
			),
		) );

		// Get sources list.
		register_rest_route( $this->namespace, '/sources', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( $this, 'get_sources' ),
			'permission_callback' => array( $this, 'check_admin_permission' ),
			'args'                => array(
				'page'  => array(
					'type'              => 'integer',
					'default'           => 1,
					'sanitize_callback' => 'absint',
				),
				'per_page' => array(
					'type'              => 'integer',
					'default'           => 20,
					'sanitize_callback' => 'absint',
				),
			),
		) );

		// Get import logs.
		register_rest_route( $this->namespace, '/logs', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( $this, 'get_logs' ),
			'permission_callback' => array( $this, 'check_admin_permission' ),
			'args'                => array(
				'source_id' => array(
					'type'              => 'integer',
					'default'           => 0,
					'sanitize_callback' => 'absint',
				),
				'page'  => array(
					'type'              => 'integer',
					'default'           => 1,
					'sanitize_callback' => 'absint',
				),
			),
		) );
	}

	/**
	 * Permission callback for trigger endpoint.
	 *
	 * Accepts either a valid token (query param or header) or WP admin authentication.
	 *
	 * @param WP_REST_Request $request Request object.
	 *
	 * @return bool|WP_Error
	 */
	public function check_trigger_permission( WP_REST_Request $request ) {
		// Check for API token.
		$token = $request->get_param( 'token' );
		if ( $token ) {
			$stored_token = get_option( 'csynd_api_token', '' );
			if ( ! empty( $stored_token ) && hash_equals( $stored_token, $token ) ) {
				return true;
			}
		}

		// Fall back to WP admin capability.
		return current_user_can( 'manage_options' );
	}

	/**
	 * Permission callback for admin endpoints.
	 *
	 * @param WP_REST_Request $request Request object.
	 *
	 * @return bool|WP_Error
	 */
	public function check_admin_permission( WP_REST_Request $request ) {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Trigger an import for a source.
	 *
	 * @param WP_REST_Request $request Request object.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function trigger_import( WP_REST_Request $request ) {
		$source_id = $request->get_param( 'source_id' );
		$source    = $this->source_manager->get( $source_id );

		if ( ! $source ) {
			return new WP_Error(
				'source_not_found',
				__( 'Source not found.', 'content-syndication' ),
				array( 'status' => 404 )
			);
		}

		if ( ! $source->is_active() ) {
			return new WP_Error(
				'source_inactive',
				__( 'Source is inactive.', 'content-syndication' ),
				array( 'status' => 400 )
			);
		}

		$scheduler = \ContentSyndication\Cron\Scheduler::class;

		try {
			$scheduler = new Scheduler( $this->source_manager, $this->logger );
			$stats     = $scheduler->do_import( $source );

			return new WP_REST_Response( array(
				'success' => true,
				'message' => __( 'Import completed.', 'content-syndication' ),
				'stats'   => $stats,
			), 200 );
		} catch ( \Exception $e ) {
			$this->logger->log(
				$source_id,
				'import_failed',
				$e->getMessage(),
				DatabaseLogger::ERROR
			);

			return new WP_Error(
				'import_failed',
				__( 'An internal error occurred during import.', 'content-syndication' ),
				array( 'status' => 500 )
			);
		}
	}

	/**
	 * Get paginated sources.
	 *
	 * @param WP_REST_Request $request Request object.
	 *
	 * @return WP_REST_Response
	 */
	public function get_sources( WP_REST_Request $request ): WP_REST_Response {
		$page    = $request->get_param( 'page' );
		$per_page = $request->get_param( 'per_page' );

		$sources = $this->source_manager->get_all( array(
			'number' => $per_page,
			'offset' => ( $page - 1 ) * $per_page,
		) );

		$data = array();
		foreach ( $sources as $source ) {
			$arr = $source->to_array();
			// Remove sensitive/internal fields.
			unset( $arr['http_headers'], $arr['http_body'] );
			$data[] = $arr;
		}

		return new WP_REST_Response( array(
			'sources' => $data,
			'total'   => $this->source_manager->count(),
			'page'    => $page,
		), 200 );
	}

	/**
	 * Get import logs.
	 *
	 * @param WP_REST_Request $request Request object.
	 *
	 * @return WP_REST_Response
	 */
	public function get_logs( WP_REST_Request $request ): WP_REST_Response {
		$source_id = $request->get_param( 'source_id' );
		$page      = $request->get_param( 'page' );
		$per_page  = 50;

		$logs = $this->logger->get_logs( $source_id, $per_page, ( $page - 1 ) * $per_page );

		return new WP_REST_Response( array(
			'logs'  => $logs,
			'page'  => $page,
		), 200 );
	}
}
