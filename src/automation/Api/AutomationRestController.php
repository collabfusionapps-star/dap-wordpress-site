<?php
/**
 * Automation REST Controller
 *
 * Exposes the automation module's GraphQL-like query layer (see
 * GraphQLSchema / GraphQLExecutor) over the WordPress REST API at
 * `/wp-json/automation/v1/graphql`.
 *
 * This class only defines `registerRoutes()` — it does not hook itself
 * to `rest_api_init`. Wiring (instantiating this controller with a
 * GraphQLExecutor and calling `registerRoutes()` on `rest_api_init`) is
 * done from bootstrap.php, matching this project's convention of wiring
 * services via hooks in procedural bootstrap files rather than a DI
 * container.
 *
 * @package AgencyAutomation\Automation\Api
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Api;

use AgencyAutomation\Automation\Mcp\McpServer;

/**
 * Registers REST routes for the automation module's query API.
 *
 * Structured so additional routes (e.g. a future MCP endpoint, added via
 * a sibling `registerMcpRoute()` method) can be registered from the same
 * `rest_api_init` callsite without requiring changes to this class'
 * constructor or route namespace. `registerMcpRoute()` / `handleMcpRequest()`
 * below are exactly that: the `/automation/v1/mcp` route this docblock
 * anticipated, added alongside the pre-existing `/graphql` route without
 * changing its behavior.
 */
class AutomationRestController {

	/**
	 * REST route namespace shared by every route this controller
	 * registers.
	 */
	private const ROUTE_NAMESPACE = 'automation/v1';

	/**
	 * GraphQL executor used to run incoming query documents.
	 *
	 * @var GraphQLExecutor
	 */
	private GraphQLExecutor $executor;

	/**
	 * MCP server used to run incoming `/mcp` JSON-RPC requests.
	 *
	 * @var McpServer
	 */
	private McpServer $mcpServer;

	/**
	 * @param GraphQLExecutor $executor  Executor used to run incoming GraphQL-like queries.
	 * @param McpServer       $mcpServer Server used to run incoming MCP JSON-RPC requests.
	 */
	public function __construct( GraphQLExecutor $executor, McpServer $mcpServer ) {
		$this->executor  = $executor;
		$this->mcpServer = $mcpServer;
	}

	/**
	 * Register the `/automation/v1/graphql` route.
	 *
	 * Intended to be hooked to `rest_api_init` by the caller, e.g.:
	 *
	 *     add_action( 'rest_api_init', function () use ( $executor, $mcpServer ): void {
	 *         ( new AutomationRestController( $executor, $mcpServer ) )->registerRoutes();
	 *     } );
	 *
	 * @return void
	 */
	public function registerRoutes(): void {
		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/graphql',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'handleGraphqlRequest' ],
				'permission_callback' => [ $this, 'checkPermission' ],
			]
		);
	}

	/**
	 * Register the `/automation/v1/mcp` route.
	 *
	 * Intended to be hooked to `rest_api_init` alongside registerRoutes(),
	 * from the same callsite in bootstrap.php, e.g.:
	 *
	 *     add_action( 'rest_api_init', function () use ( $executor, $mcpServer ): void {
	 *         $controller = new AutomationRestController( $executor, $mcpServer );
	 *         $controller->registerRoutes();
	 *         $controller->registerMcpRoute();
	 *     } );
	 *
	 * @return void
	 */
	public function registerMcpRoute(): void {
		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/mcp',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'handleMcpRequest' ],
				'permission_callback' => [ $this, 'checkPermission' ],
			]
		);
	}

	/**
	 * Permission callback for all routes registered by this controller.
	 * The query layer exposes automation/agency-management data, so it is
	 * restricted to users who can manage site options, matching the
	 * permission level this codebase's other admin-only REST controllers
	 * use (see TemplateController / WorkflowController).
	 *
	 * Also reused as-is for the `/mcp` route for consistency with `/graphql`.
	 * Note: a production MCP endpoint would more likely use a different
	 * auth scheme (e.g. bearer API tokens), since MCP clients typically
	 * aren't logged-in WordPress users with a session/cookie — gating on
	 * `manage_options` here is a pragmatic stub, not a recommendation.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return bool
	 */
	public function checkPermission( \WP_REST_Request $request ): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * POST /automation/v1/graphql — execute a query document.
	 *
	 * Expects a JSON body: `{"query": "{ blueprints }", "variables": {}}`.
	 * Returns HTTP 200 when the query executed without errors, or HTTP
	 * 400 when the executor reports parse/resolution errors (a malformed
	 * or unknown query is a client error, not a server failure — nothing
	 * here can 500 since GraphQLExecutor::execute() never throws).
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response
	 */
	public function handleGraphqlRequest( \WP_REST_Request $request ): \WP_REST_Response {
		$body = $request->get_json_params();
		$body = is_array( $body ) ? $body : [];

		$query     = isset( $body['query'] ) ? (string) $body['query'] : '';
		$variables = isset( $body['variables'] ) && is_array( $body['variables'] ) ? $body['variables'] : [];

		$result = $this->executor->execute( $query, $variables );

		$status = empty( $result['errors'] ) ? 200 : 400;

		return new \WP_REST_Response( $result, $status );
	}

	/**
	 * POST /automation/v1/mcp — dispatch a JSON-RPC 2.0 MCP request.
	 *
	 * Expects a JSON-RPC 2.0 request body (see McpServer::handle()).
	 * Always returns HTTP 200: per the JSON-RPC-over-HTTP convention,
	 * JSON-RPC carries its own success/error state inside the response
	 * body's `result`/`error` member, not in the HTTP status line —
	 * McpServer::handle() never throws, so there is no distinct
	 * transport-level failure mode to report via HTTP status here.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response
	 */
	public function handleMcpRequest( \WP_REST_Request $request ): \WP_REST_Response {
		$body = $request->get_json_params();
		$body = is_array( $body ) ? $body : [];

		$result = $this->mcpServer->handle( $body );

		return new \WP_REST_Response( $result, 200 );
	}
}
