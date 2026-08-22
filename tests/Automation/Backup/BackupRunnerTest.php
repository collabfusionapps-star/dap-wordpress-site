<?php
declare(strict_types=1);

namespace Tests\Automation\Backup;

use AgencyAutomation\Automation\Backup\BackupRunner;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgencyAutomation\Automation\Backup\BackupRunner
 */
class BackupRunnerTest extends TestCase {

	private string $backupDir;

	protected function setUp(): void {
		parent::setUp();
		$this->backupDir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wp-backups-test-' . uniqid( '', true );
	}

	protected function tearDown(): void {
		unset( $GLOBALS['_wp_function_overrides']['wp_remote_request'] );
		$this->rrmdir( $this->backupDir );
		parent::tearDown();
	}

	private function rrmdir( string $dir ): void {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		foreach ( scandir( $dir ) ?: [] as $item ) {
			if ( '.' === $item || '..' === $item ) {
				continue;
			}
			$path = $dir . '/' . $item;
			is_dir( $path ) ? $this->rrmdir( $path ) : unlink( $path );
		}
		rmdir( $dir );
	}

	private function response( int $code, string $body = '', array $headers = [] ): array {
		return [
			'response' => [ 'code' => $code ],
			'body'     => $body,
			'headers'  => $headers,
		];
	}

	/**
	 * signRequest() is private by design (per spec); invoke it via
	 * Reflection rather than weakening encapsulation to expose it.
	 */
	private function invokeSignRequest( BackupRunner $runner, string $method, string $path, array $headers, string $payload, \DateTimeImmutable $now ): array {
		$ref = new \ReflectionMethod( BackupRunner::class, 'signRequest' );
		$ref->setAccessible( true );
		return $ref->invoke( $runner, $method, $path, $headers, $payload, $now );
	}

	/**
	 * SigV4 test approach (documented per task spec): rather than a purely
	 * structural assertion, this cross-checks against a signature
	 * independently derived outside this codebase (a standalone Python
	 * script implementing the same documented AWS SigV4 steps: canonical
	 * request -> hash -> string to sign -> HMAC-SHA256 signing-key chain
	 * -> signature). That script was first validated against AWS's own
	 * published "aws-sig-v4-test-suite" get-vanilla fixture (access key
	 * AKIDEXAMPLE, secret wJalrXUtnFEMI/K7MDENG+bPxRfiCYEXAMPLEKEY,
	 * service=service, 2015-08-30T12:36:00Z) and reproduced its documented
	 * signature exactly (5fa00fa31553b73ebf1942676e86291e8372ff2a2260956d9b8aae1d763fbf31),
	 * confirming the canonical-request and key-derivation logic is correct.
	 * The vector asserted below swaps in service=s3 (what BackupRunner
	 * always signs with) and fixed, deterministic inputs; its expected
	 * signature was computed with that already-validated formula, so this
	 * is a real correctness check against AWS's documented algorithm, not
	 * a test that can only ever agree with a possibly-buggy implementation.
	 */
	public function testSignRequestProducesExpectedSignatureForFixedS3Vector(): void {
		$runner = new BackupRunner(
			'examplebucket',
			'us-east-1',
			'AKIDEXAMPLE',
			'wJalrXUtnFEMI/K7MDENG+bPxRfiCYEXAMPLEKEY',
			$this->backupDir
		);

		$now = new \DateTimeImmutable( '2020-01-01T00:00:00+00:00' );

		$headers = $this->invokeSignRequest(
			$runner,
			'PUT',
			'/backups/db-20200101-000000.tar.gz',
			[],
			'test-payload',
			$now
		);

		self::assertSame(
			'6f06dd0e26608013eff30bb1e951cda7de3fdd9e78e907470e0dd5c0ed25e273',
			$headers['x-amz-content-sha256'],
			'Payload hash must be sha256("test-payload").'
		);
		self::assertSame( '20200101T000000Z', $headers['x-amz-date'] );
		self::assertSame(
			'AWS4-HMAC-SHA256 Credential=AKIDEXAMPLE/20200101/us-east-1/s3/aws4_request, SignedHeaders=host;x-amz-content-sha256;x-amz-date, Signature=18ca6ce83663175c5b108e6a88a2a1bd770884bb2825a4073f3b6fb67094a9d7',
			$headers['Authorization']
		);
	}

	public function testSignRequestIsDeterministicAndStructurallyValid(): void {
		$runner = new BackupRunner( 'bucket', 'us-west-2', 'AKID', 'secret', $this->backupDir );
		$now    = new \DateTimeImmutable( '2026-06-01T12:00:00+00:00' );

		$first  = $this->invokeSignRequest( $runner, 'GET', '/?list-type=2', [], '', $now );
		$second = $this->invokeSignRequest( $runner, 'GET', '/?list-type=2', [], '', $now );

		self::assertSame( $first['Authorization'], $second['Authorization'], 'Same inputs must produce the same signature.' );
		self::assertMatchesRegularExpression(
			'/^AWS4-HMAC-SHA256 Credential=AKID\/\d{8}\/us-west-2\/s3\/aws4_request, SignedHeaders=[a-z0-9;-]+, Signature=[0-9a-f]{64}$/',
			$first['Authorization']
		);
	}

	public function testRunSucceedsAndUploadsArchiveToS3(): void {
		$requests = [];

		$GLOBALS['_wp_function_overrides']['wp_remote_request'] = function ( string $url, array $args ) use ( &$requests ) {
			$requests[] = [ 'url' => $url, 'method' => $args['method'] ];
			return $this->response( 200, '' );
		};

		$runner = new class( 'test-bucket', 'us-east-1', 'AKIDEXAMPLE', 'secret', $this->backupDir ) extends BackupRunner {
			protected function dumpDatabase( string $outputPath, array $config = [] ): bool {
				file_put_contents( $outputPath, "-- fake sql dump --\n" );
				return true;
			}

			protected function createArchive( string $sqlPath, string $archivePath, string $uploadsDir = '' ): bool {
				file_put_contents( $archivePath, 'fake tar.gz contents' );
				return true;
			}
		};

		$result = $runner->run();

		self::assertTrue( $result['success'], implode( '; ', $result['errors'] ) );
		self::assertNotEmpty( $result['data']['key'] );
		self::assertGreaterThan( 0, $result['data']['size'] );
		self::assertNotEmpty( $result['data']['timestamp'] );
		self::assertCount( 1, $requests, 'Exactly one upload PUT should have been made.' );
		self::assertSame( 'PUT', $requests[0]['method'] );
		self::assertStringContainsString( 'test-bucket.s3.us-east-1.amazonaws.com', $requests[0]['url'] );
		self::assertFileExists( $this->backupDir . '/manifest.json' );
	}

	public function testRunFailsWhenDatabaseDumpFails(): void {
		$runner = new class( 'test-bucket', 'us-east-1', 'AKID', 'secret', $this->backupDir ) extends BackupRunner {
			protected function dumpDatabase( string $outputPath, array $config = [] ): bool {
				return false;
			}
		};

		$result = $runner->run();

		self::assertFalse( $result['success'] );
		self::assertNotEmpty( $result['errors'] );
	}

	public function testRunFailsWhenS3UploadFails(): void {
		$GLOBALS['_wp_function_overrides']['wp_remote_request'] = function ( string $url, array $args ) {
			return $this->response( 500, 'Internal error' );
		};

		$runner = new class( 'test-bucket', 'us-east-1', 'AKID', 'secret', $this->backupDir, 5, 0 ) extends BackupRunner {
			protected function dumpDatabase( string $outputPath, array $config = [] ): bool {
				file_put_contents( $outputPath, '-- fake --' );
				return true;
			}

			protected function createArchive( string $sqlPath, string $archivePath, string $uploadsDir = '' ): bool {
				file_put_contents( $archivePath, 'fake archive' );
				return true;
			}
		};

		$result = $runner->run();

		self::assertFalse( $result['success'] );
		self::assertNotEmpty( $result['errors'] );
	}

	public function testVerifyRestoreFailsWhenChecksumDoesNotMatchManifest(): void {
		mkdir( $this->backupDir, 0755, true );
		file_put_contents(
			$this->backupDir . '/manifest.json',
			(string) json_encode(
				[
					'backups/backup-1.tar.gz' => [
						'checksum'  => hash( 'sha256', 'expected-bytes' ),
						'size'      => strlen( 'expected-bytes' ),
						'timestamp' => '20260101-000000',
					],
				]
			)
		);

		$GLOBALS['_wp_function_overrides']['wp_remote_request'] = function ( string $url, array $args ) {
			return $this->response( 200, 'different-bytes-entirely' );
		};

		$runner = new BackupRunner( 'test-bucket', 'us-east-1', 'AKID', 'secret', $this->backupDir );
		$result = $runner->verifyRestore( 'backups/backup-1.tar.gz' );

		self::assertFalse( $result['success'] );
		self::assertNotEmpty( $result['messages'] );
		self::assertStringContainsString( 'Integrity check FAILED', $result['messages'][0] );
	}

	public function testVerifyRestoreSucceedsWhenChecksumMatchesManifest(): void {
		$bytes = 'matching-bytes';

		mkdir( $this->backupDir, 0755, true );
		file_put_contents(
			$this->backupDir . '/manifest.json',
			(string) json_encode(
				[
					'backups/backup-2.tar.gz' => [
						'checksum'  => hash( 'sha256', $bytes ),
						'size'      => strlen( $bytes ),
						'timestamp' => '20260101-000000',
					],
				]
			)
		);

		$GLOBALS['_wp_function_overrides']['wp_remote_request'] = function ( string $url, array $args ) use ( $bytes ) {
			return $this->response( 200, $bytes );
		};

		$runner = new BackupRunner( 'test-bucket', 'us-east-1', 'AKID', 'secret', $this->backupDir );
		$result = $runner->verifyRestore( 'backups/backup-2.tar.gz' );

		self::assertTrue( $result['success'] );
	}

	public function testVerifyRestoreFailsWhenNoManifestEntryExists(): void {
		$runner = new BackupRunner( 'test-bucket', 'us-east-1', 'AKID', 'secret', $this->backupDir );
		$result = $runner->verifyRestore( 'backups/unknown.tar.gz' );

		self::assertFalse( $result['success'] );
		self::assertStringContainsString( 'No manifest entry', $result['messages'][0] );
	}

	public function testListBackupsParsesListObjectsV2Xml(): void {
		$xml = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<ListBucketResult xmlns="http://s3.amazonaws.com/doc/2006-03-01/">
    <Name>test-bucket</Name>
    <Contents>
        <Key>backups/backup-20260101-000000.tar.gz</Key>
        <LastModified>2026-01-01T00:00:00.000Z</LastModified>
        <Size>12345</Size>
    </Contents>
    <Contents>
        <Key>backups/backup-20260102-000000.tar.gz</Key>
        <LastModified>2026-01-02T00:00:00.000Z</LastModified>
        <Size>6789</Size>
    </Contents>
</ListBucketResult>
XML;

		$GLOBALS['_wp_function_overrides']['wp_remote_request'] = function ( string $url, array $args ) use ( $xml ) {
			self::assertStringContainsString( 'list-type=2', $url );
			return $this->response( 200, $xml );
		};

		$runner  = new BackupRunner( 'test-bucket', 'us-east-1', 'AKID', 'secret', $this->backupDir );
		$backups = $runner->listBackups();

		self::assertCount( 2, $backups );
		self::assertSame( 'backups/backup-20260101-000000.tar.gz', $backups[0]['key'] );
		self::assertSame( 12345, $backups[0]['size'] );
		self::assertSame( '2026-01-01T00:00:00.000Z', $backups[0]['lastModified'] );
		self::assertSame( 'backups/backup-20260102-000000.tar.gz', $backups[1]['key'] );
		self::assertSame( 6789, $backups[1]['size'] );
	}

	public function testListBackupsReturnsEmptyArrayOnRequestFailure(): void {
		$GLOBALS['_wp_function_overrides']['wp_remote_request'] = function ( string $url, array $args ) {
			return $this->response( 500, 'Internal error' );
		};

		$runner = new BackupRunner( 'test-bucket', 'us-east-1', 'AKID', 'secret', $this->backupDir, 5, 0 );

		self::assertSame( [], $runner->listBackups() );
	}
}
