<?php
/**
 * MCP Serve Command
 *
 * Runs a minimal Model Context Protocol (MCP) server over stdio: reads
 * one line of JSON from STDIN per request, dispatches it to McpServer,
 * and writes the JSON-RPC response to STDOUT followed by a newline.
 *
 * This is intentionally a simple, single-threaded, synchronous
 * request/response loop — one line in, one line out, repeat until STDIN
 * is closed (EOF). It is NOT a persistent daemon: there is no
 * concurrency, no request queueing/pipelining, and no reconnect logic.
 * That matches the scope of McpServer itself (see its docblock) and is
 * sufficient for MCP clients that speak line-delimited JSON-RPC over a
 * child process's stdio, which is the standard MCP stdio transport.
 *
 * ## USAGE
 *
 *     wp ai mcp-serve
 *
 * @package AgencyAutomation\Automation\Command
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Command;

use AgencyAutomation\Automation\Backup\BackupRunner;
use AgencyAutomation\Automation\Blueprint\BlueprintRepository;
use AgencyAutomation\Automation\Mcp\McpServer;

// Prevent direct access.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

/**
 * Runs the MCP stdio server loop.
 */
class McpServeCommand {

	/**
	 * Start the MCP stdio server loop.
	 *
	 * Blocks, reading one line of JSON from STDIN at a time, until STDIN
	 * reaches EOF (e.g. the parent MCP client process closes the pipe).
	 *
	 * ## EXAMPLES
	 *
	 *     wp ai mcp-serve
	 */
	public function __invoke( array $args, array $assoc_args ): void {
		$server = new McpServer(
			new BlueprintRepository(),
			static function (): BackupRunner {
				return new BackupRunner(
					getenv( 'BACKUP_S3_BUCKET' ) ?: '',
					getenv( 'BACKUP_S3_REGION' ) ?: 'us-east-1',
					getenv( 'BACKUP_S3_ACCESS_KEY' ) ?: '',
					getenv( 'BACKUP_S3_SECRET_KEY' ) ?: ''
				);
			}
		);

		$this->run( $server );
	}

	/**
	 * The stdin/stdout read-dispatch-write loop, split out from
	 * __invoke() so it can be exercised without WP-CLI's argument
	 * plumbing if ever needed.
	 *
	 * @param McpServer $server MCP server to dispatch requests to.
	 */
	private function run( McpServer $server ): void {
		while ( true ) {
			$line = fgets( STDIN );

			if ( false === $line ) {
				// EOF: STDIN closed by the client.
				break;
			}

			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}

			$decoded = json_decode( $line, true );
			$request = is_array( $decoded ) ? $decoded : [];

			$response = $server->handle( $request );

			fwrite( STDOUT, (string) json_encode( $response ) . "\n" );
		}
	}
}
