<?php
declare(strict_types=1);

namespace Tests\Automation\Mcp;

use AgencyAutomation\Automation\Backup\BackupRunner;
use AgencyAutomation\Automation\Blueprint\BlueprintInterface;
use AgencyAutomation\Automation\Blueprint\BlueprintRepository;
use AgencyAutomation\Automation\Mcp\McpServer;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgencyAutomation\Automation\Mcp\McpServer
 */
class McpServerTest extends TestCase {

	/**
	 * Build an McpServer wired to a stubbed BlueprintRepository (same
	 * approach as GraphQLExecutorTest::makeExecutor()) and a stubbed
	 * BackupRunner factory, so these tests never touch the filesystem-based
	 * auto-discovery in BlueprintRepository::autoDiscover() or attempt a
	 * real S3 call.
	 *
	 * @param array<string, BlueprintInterface> $blueprints Registered-by-slug fixture data.
	 * @param BackupRunner|null                 $backupRunner Optional mocked BackupRunner to return from the factory.
	 * @return McpServer
	 */
	private function makeServer( array $blueprints = [], ?BackupRunner $backupRunner = null ): McpServer {
		$repo = $this->createMock( BlueprintRepository::class );

		$repo->method( 'toArray' )->willReturn(
			array_map( static fn ( BlueprintInterface $b ): array => $b->toArray(), $blueprints )
		);

		if ( null === $backupRunner ) {
			$backupRunner = $this->createMock( BackupRunner::class );
		}

		return new McpServer( $repo, static fn (): BackupRunner => $backupRunner );
	}

	/**
	 * @param array<string, mixed> $data
	 */
	private function makeBlueprint( array $data ): BlueprintInterface {
		$blueprint = $this->createMock( BlueprintInterface::class );
		$blueprint->method( 'toArray' )->willReturn( $data );
		return $blueprint;
	}

	public function testToolsListReturnsExactlyThreeToolsWithValidJsonRpcEnvelope(): void {
		$server = $this->makeServer();

		$response = $server->handle( [ 'jsonrpc' => '2.0', 'id' => 7, 'method' => 'tools/list' ] );

		self::assertSame( '2.0', $response['jsonrpc'] );
		self::assertSame( 7, $response['id'] );
		self::assertArrayHasKey( 'result', $response );
		self::assertArrayHasKey( 'tools', $response['result'] );

		$tools = $response['result']['tools'];
		self::assertCount( 3, $tools );

		$names = array_column( $tools, 'name' );
		self::assertSame( [ 'list_blueprints', 'check_site_status', 'run_backup' ], $names );

		foreach ( $tools as $tool ) {
			self::assertArrayHasKey( 'name', $tool );
			self::assertArrayHasKey( 'description', $tool );
			self::assertArrayHasKey( 'inputSchema', $tool );
			self::assertSame( 'object', $tool['inputSchema']['type'] );
		}
	}

	public function testToolsCallWithUnknownToolNameReturnsMethodNotFoundError(): void {
		$server = $this->makeServer();

		$response = $server->handle( [
			'jsonrpc' => '2.0',
			'id'      => 1,
			'method'  => 'tools/call',
			'params'  => [ 'name' => 'not_a_real_tool', 'arguments' => [] ],
		] );

		self::assertArrayNotHasKey( 'result', $response );
		self::assertArrayHasKey( 'error', $response );
		self::assertSame( -32601, $response['error']['code'] );
		self::assertSame( 'Method not found', $response['error']['message'] );
	}

	public function testToolsCallOnListBlueprintsReturnsRealBlueprintDataInContentText(): void {
		$ecommerce = $this->makeBlueprint( [
			'name' => 'E-Commerce Site',
			'type' => 'ecommerce',
		] );
		$blog = $this->makeBlueprint( [
			'name' => 'Blog',
			'type' => 'blog',
		] );

		$server = $this->makeServer( [ 'ecommerce' => $ecommerce, 'blog' => $blog ] );

		$response = $server->handle( [
			'jsonrpc' => '2.0',
			'id'      => 'abc',
			'method'  => 'tools/call',
			'params'  => [ 'name' => 'list_blueprints', 'arguments' => [] ],
		] );

		self::assertSame( '2.0', $response['jsonrpc'] );
		self::assertSame( 'abc', $response['id'] );
		self::assertArrayHasKey( 'result', $response );

		$content = $response['result']['content'];
		self::assertCount( 1, $content );
		self::assertSame( 'text', $content[0]['type'] );

		$decoded = json_decode( $content[0]['text'], true );

		self::assertSame(
			[
				'ecommerce' => $ecommerce->toArray(),
				'blog'      => $blog->toArray(),
			],
			$decoded
		);
	}

	public function testMalformedRequestMissingJsonrpcReturnsInvalidRequestErrorWithoutThrowing(): void {
		$server = $this->makeServer();

		$response = $server->handle( [ 'method' => 'tools/list' ] );

		self::assertArrayNotHasKey( 'result', $response );
		self::assertArrayHasKey( 'error', $response );
		self::assertSame( -32600, $response['error']['code'] );
	}

	public function testMalformedRequestMissingMethodReturnsInvalidRequestErrorWithoutThrowing(): void {
		$server = $this->makeServer();

		$response = $server->handle( [ 'jsonrpc' => '2.0' ] );

		self::assertArrayNotHasKey( 'result', $response );
		self::assertArrayHasKey( 'error', $response );
		self::assertSame( -32600, $response['error']['code'] );
	}

	public function testUnknownTopLevelMethodReturnsMethodNotFoundError(): void {
		$server = $this->makeServer();

		$response = $server->handle( [ 'jsonrpc' => '2.0', 'id' => 1, 'method' => 'resources/list' ] );

		self::assertArrayHasKey( 'error', $response );
		self::assertSame( -32601, $response['error']['code'] );
	}

	public function testCheckSiteStatusToolReturnsUnknownStatusStub(): void {
		$server = $this->makeServer();

		$response = $server->handle( [
			'jsonrpc' => '2.0',
			'id'      => 1,
			'method'  => 'tools/call',
			'params'  => [ 'name' => 'check_site_status', 'arguments' => [ 'domain' => 'example.com' ] ],
		] );

		$decoded = json_decode( $response['result']['content'][0]['text'], true );

		self::assertSame( 'example.com', $decoded['domain'] );
		self::assertSame( 'unknown', $decoded['status'] );
		self::assertArrayHasKey( 'checkedAt', $decoded );
	}

	public function testRunBackupToolDelegatesToBackupRunnerAndReturnsItsResult(): void {
		$runner = $this->createMock( BackupRunner::class );
		$runner->expects( self::once() )
			->method( 'run' )
			->with( [] )
			->willReturn( [
				'success'  => true,
				'messages' => [ 'Backup complete.' ],
				'errors'   => [],
				'data'     => [ 'key' => 'backups/test.tar.gz', 'size' => 42, 'timestamp' => '20260101-000000' ],
			] );

		$server = $this->makeServer( [], $runner );

		$response = $server->handle( [
			'jsonrpc' => '2.0',
			'id'      => 1,
			'method'  => 'tools/call',
			'params'  => [ 'name' => 'run_backup', 'arguments' => [] ],
		] );

		$decoded = json_decode( $response['result']['content'][0]['text'], true );

		self::assertTrue( $decoded['success'] );
		self::assertSame( 'backups/test.tar.gz', $decoded['data']['key'] );
	}

	public function testExceptionDuringToolCallIsConvertedToServerErrorInsteadOfThrowing(): void {
		$runner = $this->createMock( BackupRunner::class );
		$runner->method( 'run' )->willThrowException( new \RuntimeException( 'S3 unreachable' ) );

		$server = $this->makeServer( [], $runner );

		$response = $server->handle( [
			'jsonrpc' => '2.0',
			'id'      => 1,
			'method'  => 'tools/call',
			'params'  => [ 'name' => 'run_backup', 'arguments' => [] ],
		] );

		self::assertArrayHasKey( 'error', $response );
		self::assertSame( -32000, $response['error']['code'] );
		self::assertSame( 'S3 unreachable', $response['error']['message'] );
	}
}
