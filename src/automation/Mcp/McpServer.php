<?php
/**
 * MCP Server
 *
 * A minimal Model Context Protocol (MCP) server implementing only the
 * "tools" half of the MCP spec — `tools/list` and `tools/call` — over
 * JSON-RPC 2.0. This is intentionally NOT a spec-complete MCP server:
 * there is no `initialize` handshake, no `resources/*` or `prompts/*`
 * methods, and no transport-level framing beyond "one JSON-RPC object
 * in, one JSON-RPC object out" (see McpServeCommand and
 * AutomationRestController::handleMcpRequest() for the two transports
 * this ships with). It exists to give this codebase a concrete,
 * honestly-scoped MCP integration point, wiring three of its existing
 * automation capabilities up as MCP "tools":
 *
 * - `list_blueprints`   — wraps BlueprintRepository::toArray().
 * - `check_site_status` — a documented stub (reuses the same 'unknown'
 *   shape as GraphQLSchema's `siteStatus` resolver; see the docblock
 *   there for why this is a stub and what a real implementation needs).
 * - `run_backup`        — wraps BackupRunner::run().
 *
 * @package AgencyAutomation\Automation\Mcp
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Mcp;

use AgencyAutomation\Automation\Backup\BackupRunner;
use AgencyAutomation\Automation\Blueprint\BlueprintRepository;

/**
 * Dispatches JSON-RPC 2.0 `tools/list` and `tools/call` requests against
 * a small, fixed set of MCP tools backed by this codebase's automation
 * services.
 */
class McpServer {

	/**
	 * JSON-RPC error code for a malformed/invalid request object
	 * (missing/invalid `jsonrpc` or `method`).
	 */
	private const ERROR_INVALID_REQUEST = -32600;

	/**
	 * JSON-RPC error code for an unknown `method`, and — per MCP
	 * convention — also used for an unknown tool name passed to
	 * `tools/call` (the tool name is effectively a sub-method).
	 */
	private const ERROR_METHOD_NOT_FOUND = -32601;

	/**
	 * JSON-RPC error code for an otherwise-uncaught server-side failure
	 * (e.g. a tool implementation throwing).
	 */
	private const ERROR_SERVER_ERROR = -32000;

	/**
	 * Repository used to back the `list_blueprints` tool.
	 *
	 * @var BlueprintRepository
	 */
	private BlueprintRepository $blueprintRepository;

	/**
	 * Factory that lazily builds a BackupRunner for the `run_backup` tool.
	 *
	 * BackupRunner requires S3 credentials at construction time
	 * (BACKUP_S3_BUCKET / BACKUP_S3_REGION / BACKUP_S3_ACCESS_KEY /
	 * BACKUP_S3_SECRET_KEY) which may not be configured in every
	 * environment this server runs in (e.g. `tools/list` should still
	 * work, and be testable, without S3 credentials present). Accepting a
	 * factory closure instead of a constructed BackupRunner defers that
	 * requirement to the moment `run_backup` is actually invoked, and lets
	 * callers (McpServeCommand, tests) control exactly how the runner is
	 * built — the same `getenv()`-based pattern BackupCommand already
	 * uses, or a mock for testing.
	 *
	 * @var \Closure(): BackupRunner
	 */
	private \Closure $backupRunnerFactory;

	/**
	 * @param BlueprintRepository  $blueprintRepository Repository backing the `list_blueprints` tool.
	 * @param \Closure(): BackupRunner $backupRunnerFactory  Factory invoked lazily to construct a BackupRunner
	 *                                                        only when the `run_backup` tool is called.
	 */
	public function __construct( BlueprintRepository $blueprintRepository, \Closure $backupRunnerFactory ) {
		$this->blueprintRepository = $blueprintRepository;
		$this->backupRunnerFactory = $backupRunnerFactory;
	}

	/**
	 * Handle a single JSON-RPC 2.0 request and return a JSON-RPC 2.0
	 * response array. Never throws — any exception raised while
	 * dispatching a tool call is caught and converted into a JSON-RPC
	 * "Server error" (-32000) response.
	 *
	 * @param array<string, mixed> $jsonRpcRequest Decoded JSON-RPC request body.
	 * @return array<string, mixed> JSON-RPC response body.
	 */
	public function handle( array $jsonRpcRequest ): array {
		$id = $jsonRpcRequest['id'] ?? null;

		if ( ! $this->isWellFormed( $jsonRpcRequest ) ) {
			return $this->errorResponse( $id, self::ERROR_INVALID_REQUEST, 'Invalid Request' );
		}

		$method = (string) $jsonRpcRequest['method'];

		try {
			switch ( $method ) {
				case 'tools/list':
					return $this->successResponse( $id, [ 'tools' => $this->listTools() ] );

				case 'tools/call':
					$params    = isset( $jsonRpcRequest['params'] ) && is_array( $jsonRpcRequest['params'] ) ? $jsonRpcRequest['params'] : [];
					$toolName  = isset( $params['name'] ) ? (string) $params['name'] : '';
					$arguments = isset( $params['arguments'] ) && is_array( $params['arguments'] ) ? $params['arguments'] : [];

					if ( ! $this->isKnownTool( $toolName ) ) {
						return $this->errorResponse( $id, self::ERROR_METHOD_NOT_FOUND, 'Method not found' );
					}

					$result = $this->callTool( $toolName, $arguments );

					return $this->successResponse(
						$id,
						[
							'content' => [
								[
									'type' => 'text',
									'text' => (string) json_encode( $result ),
								],
							],
						]
					);

				default:
					return $this->errorResponse( $id, self::ERROR_METHOD_NOT_FOUND, 'Method not found' );
			}
		} catch ( \Throwable $e ) {
			return $this->errorResponse( $id, self::ERROR_SERVER_ERROR, $e->getMessage() );
		}
	}

	/**
	 * Whether a decoded request body satisfies the minimal shape this
	 * server requires: `jsonrpc === '2.0'` and a `method` key present.
	 *
	 * @param array<string, mixed> $request Decoded JSON-RPC request body.
	 * @return bool
	 */
	private function isWellFormed( array $request ): bool {
		return isset( $request['jsonrpc'] ) && '2.0' === $request['jsonrpc'] && isset( $request['method'] );
	}

	/**
	 * @param string $toolName Tool name from `params.name`.
	 * @return bool
	 */
	private function isKnownTool( string $toolName ): bool {
		return in_array( $toolName, [ 'list_blueprints', 'check_site_status', 'run_backup' ], true );
	}

	/**
	 * MCP tool definitions exposed by `tools/list`.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function listTools(): array {
		return [
			[
				'name'        => 'list_blueprints',
				'description' => 'List every registered site blueprint (slug, label, description, pages, plugins, ...).',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
			],
			[
				'name'        => 'check_site_status',
				'description' => 'STUB: Check the live status of a site by domain. Always returns status "unknown" — '
					. 'there is no live-check provisioner wired up in this codebase yet (mirrors GraphQLSchema\'s '
					. '`siteStatus` resolver).',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'domain' => [
							'type'        => 'string',
							'description' => 'Domain to check, e.g. "example.com".',
						],
					],
					'required'   => [ 'domain' ],
				],
			],
			[
				'name'        => 'run_backup',
				'description' => 'Run a full WordPress backup (database dump + uploads archive) and upload it to S3.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => new \stdClass(),
				],
			],
		];
	}

	/**
	 * Dispatch a known tool name to its implementation.
	 *
	 * @param string               $toolName  One of the names returned by listTools().
	 * @param array<string, mixed> $arguments Tool arguments from `params.arguments`.
	 * @return mixed Plain, JSON-encodable tool result.
	 */
	private function callTool( string $toolName, array $arguments ) {
		switch ( $toolName ) {
			case 'list_blueprints':
				return $this->blueprintRepository->toArray();

			case 'check_site_status':
				return $this->checkSiteStatus( $arguments );

			case 'run_backup':
				$runner = ( $this->backupRunnerFactory )();
				return $runner->run( $arguments );

			default:
				// Unreachable: isKnownTool() already gates callers of this method.
				throw new \RuntimeException( sprintf( 'Unknown tool "%s".', $toolName ) );
		}
	}

	/**
	 * `check_site_status` tool implementation — STUB. See listTools()'s
	 * description and GraphQLSchema::getResolvers()'s `siteStatus` entry
	 * for why this always reports 'unknown'.
	 *
	 * @param array<string, mixed> $arguments Tool arguments (`domain`).
	 * @return array{domain: string, status: string, checkedAt: string}
	 */
	private function checkSiteStatus( array $arguments ): array {
		$domain = isset( $arguments['domain'] ) ? (string) $arguments['domain'] : '';

		return [
			'domain'    => $domain,
			'status'    => 'unknown',
			'checkedAt' => gmdate( 'c' ),
		];
	}

	/**
	 * Build a JSON-RPC 2.0 success envelope.
	 *
	 * @param mixed                $id     Request id, echoed back verbatim.
	 * @param array<string, mixed> $result Method result payload.
	 * @return array<string, mixed>
	 */
	private function successResponse( $id, array $result ): array {
		return [
			'jsonrpc' => '2.0',
			'id'      => $id,
			'result'  => $result,
		];
	}

	/**
	 * Build a JSON-RPC 2.0 error envelope.
	 *
	 * @param mixed  $id      Request id, echoed back verbatim (null when the request itself was malformed).
	 * @param int    $code    JSON-RPC error code.
	 * @param string $message Error message.
	 * @return array<string, mixed>
	 */
	private function errorResponse( $id, int $code, string $message ): array {
		return [
			'jsonrpc' => '2.0',
			'id'      => $id,
			'error'   => [
				'code'    => $code,
				'message' => $message,
			],
		];
	}
}
