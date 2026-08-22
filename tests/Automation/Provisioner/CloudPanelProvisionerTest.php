<?php
declare(strict_types=1);

namespace Tests\Automation\Provisioner;

use AgencyAutomation\Automation\Provisioner\CloudPanelProvisioner;
use PHPUnit\Framework\TestCase;

/**
 * Permanent, in-process regression coverage for the retry/backoff and
 * idempotency behavior originally proven live against a fake HTTP server
 * in docker/wp-sandbox/fault-injection/ during Phase 3. That script is
 * still the higher-fidelity, real-network proof (see docs/production-readiness/VERIFICATION.md);
 * this is the fast, CI-friendly version that runs on every change.
 *
 * @covers \AgencyAutomation\Automation\Provisioner\CloudPanelProvisioner
 */
class CloudPanelProvisionerTest extends TestCase {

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

	public function testProvisionRetriesThroughRateLimitAndServerErrorThenSucceeds(): void {
		$calls = [];

		$GLOBALS['_wp_function_overrides']['wp_remote_request'] = function ( string $url, array $args ) use ( &$calls ) {
			$calls[] = $args['method'] . ' ' . $url;

			if ( str_ends_with( $url, '/api/v1/sites/retry-succeeds.example.com' ) ) {
				return $this->response( 404, [ 'error' => 'Site not found' ] );
			}

			// POST /api/v1/sites — 1st call 429, 2nd call 500, 3rd succeeds.
			$attempt = count( array_filter( $calls, fn( $c ) => str_starts_with( $c, 'POST' ) ) );

			if ( 1 === $attempt ) {
				return $this->response( 429, [ 'error' => 'Rate limited' ], [ 'retry-after' => '0' ] );
			}
			if ( 2 === $attempt ) {
				return $this->response( 500, [ 'error' => 'Transient error' ] );
			}
			return $this->response( 201, [ 'site_id' => 'unit-test-site-1' ] );
		};

		$provisioner = new CloudPanelProvisioner( 'http://fake-cloudpanel.test', 'fake-key', 5, 3 );
		$result      = $provisioner->provision( [ 'domain' => 'retry-succeeds.example.com' ] );

		self::assertTrue( $result['success'] );
		self::assertSame( 'unit-test-site-1', $result['data']['site_id'] );

		$postAttempts = count( array_filter( $calls, fn( $c ) => str_starts_with( $c, 'POST' ) ) );
		self::assertSame( 3, $postAttempts, 'Expected exactly 3 POST attempts (429, 500, then success).' );
	}

	public function testProvisionExhaustsRetriesAndReturnsStructuredErrorOn500(): void {
		$postAttempts = 0;

		$GLOBALS['_wp_function_overrides']['wp_remote_request'] = function ( string $url, array $args ) use ( &$postAttempts ) {
			if ( str_starts_with( $args['method'], 'GET' ) ) {
				return $this->response( 404, [ 'error' => 'Site not found' ] );
			}
			++$postAttempts;
			return $this->response( 500, [ 'error' => 'Permanent simulated failure' ] );
		};

		$provisioner = new CloudPanelProvisioner( 'http://fake-cloudpanel.test', 'fake-key', 5, 3 );
		$result      = $provisioner->provision( [ 'domain' => 'always-fails.example.com' ] );

		self::assertFalse( $result['success'] );
		self::assertNotEmpty( $result['errors'] );
		self::assertStringContainsString( 'HTTP 500', $result['errors'][0] );
		// maxRetries=3 means the loop attempts 0,1,2,3 = 4 total calls.
		self::assertSame( 4, $postAttempts );
	}

	public function testProvisionIsIdempotentWhenDomainAlreadyExists(): void {
		$postCalls = 0;

		$GLOBALS['_wp_function_overrides']['wp_remote_request'] = function ( string $url, array $args ) use ( &$postCalls ) {
			if ( str_starts_with( $args['method'], 'GET' ) ) {
				return $this->response( 200, [ 'site_id' => 'pre-existing-site' ] );
			}
			++$postCalls;
			return $this->response( 201, [ 'site_id' => 'should-not-be-created' ] );
		};

		$provisioner = new CloudPanelProvisioner( 'http://fake-cloudpanel.test', 'fake-key', 5, 3 );
		$result      = $provisioner->provision( [ 'domain' => 'already-exists.example.com' ] );

		self::assertTrue( $result['success'] );
		self::assertTrue( $result['data']['already_existed'] );
		self::assertSame( 0, $postCalls, 'provision() must not attempt creation once domainExists() confirms the site is already there.' );
	}

	public function testProvisionAbortsWhenExistenceCheckFails(): void {
		$GLOBALS['_wp_function_overrides']['wp_remote_request'] = function ( string $url, array $args ) {
			return $this->response( 500, [ 'error' => 'Existence check itself failed' ] );
		};

		$provisioner = new CloudPanelProvisioner( 'http://fake-cloudpanel.test', 'fake-key', 5, 0 );
		$result      = $provisioner->provision( [ 'domain' => 'unknown-existence.example.com' ] );

		self::assertFalse( $result['success'] );
		self::assertStringContainsString( 'Could not verify', $result['errors'][0] );
	}

	public function testRollbackTreats404AsSuccessNotFailure(): void {
		$GLOBALS['_wp_function_overrides']['wp_remote_request'] = function ( string $url, array $args ) {
			return $this->response( 404, [ 'error' => 'Already gone' ] );
		};

		$provisioner = new CloudPanelProvisioner( 'http://fake-cloudpanel.test', 'fake-key' );
		$result      = $provisioner->rollback( [ 'domain' => 'already-gone.example.com' ] );

		self::assertTrue( $result['success'] );
	}
}
