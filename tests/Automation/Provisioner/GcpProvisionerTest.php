<?php
declare(strict_types=1);

namespace Tests\Automation\Provisioner;

use AgencyAutomation\Automation\Provisioner\GcpProvisioner;
use PHPUnit\Framework\TestCase;

/**
 * In-process regression coverage for GcpProvisioner's OAuth2 JWT-bearer
 * auth flow, retry/backoff behavior, and idempotency, mirroring
 * CloudPanelProvisionerTest's approach: mock wp_remote_request() via
 * $GLOBALS['_wp_function_overrides'] instead of hitting a real network.
 *
 * @covers \AgencyAutomation\Automation\Provisioner\GcpProvisioner
 */
class GcpProvisionerTest extends TestCase {

	private const TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';

	/**
	 * A real (test-only) RSA private key PEM, generated once for the whole
	 * test class. buildSignedJwt() calls the real openssl_sign() against
	 * whatever key the provisioner is constructed with, so a syntactically
	 * valid PEM is required even though no real Google endpoint is ever
	 * contacted.
	 *
	 * @var string
	 */
	private static string $testPrivateKeyPem;

	public static function setUpBeforeClass(): void {
		parent::setUpBeforeClass();

		$key = openssl_pkey_new( [
			'private_key_bits' => 2048,
			'private_key_type' => OPENSSL_KEYTYPE_RSA,
		] );

		self::assertNotFalse( $key, 'Test setup requires the OpenSSL PHP extension to generate a test key pair.' );

		openssl_pkey_export( $key, $pem );
		self::$testPrivateKeyPem = $pem;
	}

	protected function tearDown(): void {
		unset( $GLOBALS['_wp_function_overrides']['wp_remote_request'] );
		parent::tearDown();
	}

	private function response( int $code, array $body = [], array $headers = [] ): array {
		return [
			'response' => [ 'code' => $code ],
			'body'     => json_encode( $body ),
			'headers'  => $headers,
		];
	}

	private function makeProvisioner( int $maxRetries = 3 ): GcpProvisioner {
		return new GcpProvisioner(
			'test-project',
			'us-central1',
			'test-sa@test-project.iam.gserviceaccount.com',
			self::$testPrivateKeyPem,
			5,
			$maxRetries
		);
	}

	private function tokenResponse(): array {
		return $this->response( 200, [ 'access_token' => 'fake-access-token', 'expires_in' => 3600 ] );
	}

	public function testProvisionExchangesTokenAndCreatesServiceOnFirstTry(): void {
		$calls = [];

		$GLOBALS['_wp_function_overrides']['wp_remote_request'] = function ( string $url, array $args ) use ( &$calls ) {
			$calls[] = $args['method'] . ' ' . $url;

			if ( self::TOKEN_ENDPOINT === $url ) {
				return $this->tokenResponse();
			}

			if ( 'GET' === $args['method'] ) {
				// Existence check: service does not exist yet.
				return $this->response( 404, [ 'error' => [ 'message' => 'Service not found' ] ] );
			}

			if ( 'PATCH' === $args['method'] ) {
				return $this->response( 200, [
					'name'     => 'operations/op-1',
					'done'     => true,
					'response' => [ 'uri' => 'https://first-try-service-abc-uc.a.run.app' ],
				] );
			}

			return $this->response( 500, [ 'error' => 'unexpected call' ] );
		};

		$provisioner = $this->makeProvisioner();
		$result      = $provisioner->provision( [
			'serviceName' => 'first-try-service',
			'image'       => 'gcr.io/test-project/first-try-service:latest',
		] );

		self::assertTrue( $result['success'], implode( '; ', $result['errors'] ) );
		self::assertSame( 'first-try-service', $result['data']['service'] );
		self::assertSame( 'https://first-try-service-abc-uc.a.run.app', $result['data']['serviceUrl'] );

		self::assertCount( 1, array_filter( $calls, fn( $c ) => str_starts_with( $c, 'POST ' . self::TOKEN_ENDPOINT ) ), 'Expected exactly one token exchange.' );
		self::assertCount( 1, array_filter( $calls, fn( $c ) => str_starts_with( $c, 'GET' ) ), 'Expected exactly one existence check.' );
		self::assertCount( 1, array_filter( $calls, fn( $c ) => str_starts_with( $c, 'PATCH' ) ), 'Expected exactly one deploy request.' );
	}

	public function testProvisionRetriesAfter429ThenSucceeds(): void {
		$patchAttempts = 0;

		$GLOBALS['_wp_function_overrides']['wp_remote_request'] = function ( string $url, array $args ) use ( &$patchAttempts ) {
			if ( self::TOKEN_ENDPOINT === $url ) {
				return $this->tokenResponse();
			}

			if ( 'GET' === $args['method'] ) {
				return $this->response( 404, [ 'error' => [ 'message' => 'Service not found' ] ] );
			}

			if ( 'PATCH' === $args['method'] ) {
				++$patchAttempts;

				if ( 1 === $patchAttempts ) {
					return $this->response( 429, [ 'error' => 'Rate limited' ], [ 'retry-after' => '0' ] );
				}

				return $this->response( 200, [
					'name'     => 'operations/op-2',
					'done'     => true,
					'response' => [ 'uri' => 'https://retry-service-uc.a.run.app' ],
				] );
			}

			return $this->response( 500, [ 'error' => 'unexpected call' ] );
		};

		$provisioner = $this->makeProvisioner( 3 );
		$result      = $provisioner->provision( [
			'serviceName' => 'retry-service',
			'image'       => 'gcr.io/test-project/retry-service:latest',
		] );

		self::assertTrue( $result['success'], implode( '; ', $result['errors'] ) );
		self::assertSame( 2, $patchAttempts, 'Expected exactly 2 PATCH attempts (429, then success).' );
	}

	public function testProvisionProceedsToUpdateWhenServiceAlreadyExists(): void {
		$patchAttempts = 0;

		$GLOBALS['_wp_function_overrides']['wp_remote_request'] = function ( string $url, array $args ) use ( &$patchAttempts ) {
			if ( self::TOKEN_ENDPOINT === $url ) {
				return $this->tokenResponse();
			}

			if ( 'GET' === $args['method'] ) {
				// Existence check: service already exists (200).
				return $this->response( 200, [ 'name' => 'projects/test-project/locations/us-central1/services/existing-service' ] );
			}

			if ( 'PATCH' === $args['method'] ) {
				++$patchAttempts;
				return $this->response( 200, [
					'name'     => 'operations/op-3',
					'done'     => true,
					'response' => [ 'uri' => 'https://existing-service-uc.a.run.app' ],
				] );
			}

			return $this->response( 500, [ 'error' => 'unexpected call' ] );
		};

		$provisioner = $this->makeProvisioner();
		$result      = $provisioner->provision( [
			'serviceName' => 'existing-service',
			'image'       => 'gcr.io/test-project/existing-service:latest',
		] );

		self::assertTrue( $result['success'], implode( '; ', $result['errors'] ) );
		self::assertSame(
			1,
			$patchAttempts,
			'Cloud Run create-or-update is idempotent, so provision() must still PATCH even when the service already exists (unlike CloudPanel\'s create-only flow).'
		);
	}

	public function testRollbackIssuesDeleteAndReturnsSuccess(): void {
		$calls = [];

		$GLOBALS['_wp_function_overrides']['wp_remote_request'] = function ( string $url, array $args ) use ( &$calls ) {
			$calls[] = $args['method'] . ' ' . $url;

			if ( self::TOKEN_ENDPOINT === $url ) {
				return $this->tokenResponse();
			}

			if ( 'DELETE' === $args['method'] ) {
				return $this->response( 200, [ 'done' => true ] );
			}

			return $this->response( 500, [ 'error' => 'unexpected call' ] );
		};

		$provisioner = $this->makeProvisioner();
		$result      = $provisioner->rollback( [ 'serviceName' => 'doomed-service' ] );

		self::assertTrue( $result['success'] );
		self::assertNotEmpty( $result['messages'] );
		self::assertStringContainsString( 'doomed-service', $result['messages'][0] );
		self::assertCount( 1, array_filter( $calls, fn( $c ) => str_starts_with( $c, 'DELETE' ) ), 'Expected exactly one DELETE request.' );
	}

	public function testValidateFailsWhenPrivateKeyIsNotPemEncoded(): void {
		$provisioner = new GcpProvisioner(
			'test-project',
			'us-central1',
			'test-sa@test-project.iam.gserviceaccount.com',
			'this-is-definitely-not-a-pem-key'
		);

		$result = $provisioner->validate();

		self::assertFalse( $result['success'] );
		self::assertNotEmpty( $result['errors'] );
		self::assertStringContainsString( 'PEM', implode( ' ', $result['errors'] ) );
	}
}
