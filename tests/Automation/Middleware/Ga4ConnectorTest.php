<?php
declare(strict_types=1);

namespace Tests\Automation\Middleware;

use AgencyAutomation\Automation\Middleware\Ga4Connector;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgencyAutomation\Automation\Middleware\Ga4Connector
 */
class Ga4ConnectorTest extends TestCase {

	protected function tearDown(): void {
		unset( $GLOBALS['_wp_function_overrides']['wp_remote_post'] );
		parent::tearDown();
	}

	private function response( int $code, array $body = [], array $headers = [] ): array {
		return [
			'response' => [ 'code' => $code ],
			'body'     => json_encode( $body ),
			'headers'  => $headers,
		];
	}

	public function testSendSuccessfullyPostsEventToMeasurementProtocol(): void {
		$calls = [];

		$GLOBALS['_wp_function_overrides']['wp_remote_post'] = function ( string $url, array $args ) use ( &$calls ) {
			$calls[] = [ $url, $args ];
			return $this->response( 204 );
		};

		$connector = new Ga4Connector( 'G-FAKE123', 'fake-secret' );
		// Supply clientId explicitly so the test never needs a
		// wp_generate_uuid4() stub (not part of the test bootstrap).
		$result = $connector->send( 'form submitted!', [ 'clientId' => 'client-abc', 'email' => 'test@example.com' ] );

		self::assertTrue( $result['success'] );
		self::assertSame( 204, $result['status'] );

		self::assertCount( 1, $calls );
		[ $url, $args ] = $calls[0];
		self::assertStringStartsWith( 'https://www.google-analytics.com/mp/collect?', $url );
		self::assertStringContainsString( 'measurement_id=G-FAKE123', $url );
		self::assertStringContainsString( 'api_secret=fake-secret', $url );

		$decodedBody = json_decode( $args['body'], true );
		self::assertSame( 'client-abc', $decodedBody['client_id'] );
		// Non-alphanumeric characters in the event name are sanitized to underscores.
		self::assertSame( 'form_submitted_', $decodedBody['events'][0]['name'] );
		self::assertSame( [ 'clientId' => 'client-abc', 'email' => 'test@example.com' ], $decodedBody['events'][0]['params'] );
	}

	public function testSendRetriesOn500ThenSucceeds(): void {
		$calls = 0;

		$GLOBALS['_wp_function_overrides']['wp_remote_post'] = function ( string $url, array $args ) use ( &$calls ) {
			++$calls;
			if ( 1 === $calls ) {
				return $this->response( 500, [ 'error' => 'Transient error' ], [ 'retry-after' => '0' ] );
			}
			return $this->response( 204 );
		};

		$connector = new Ga4Connector( 'G-FAKE123', 'fake-secret', 5, 3 );
		$result    = $connector->send( 'purchase', [ 'clientId' => 'client-abc' ] );

		self::assertTrue( $result['success'] );
		self::assertSame( 2, $calls, 'Expected exactly 2 attempts (500, then success).' );
	}

	public function testSendDoesNotRetryOn400(): void {
		$calls = 0;

		$GLOBALS['_wp_function_overrides']['wp_remote_post'] = function ( string $url, array $args ) use ( &$calls ) {
			++$calls;
			return $this->response( 400, [ 'error' => 'Malformed event' ] );
		};

		$connector = new Ga4Connector( 'G-FAKE123', 'fake-secret', 5, 3 );
		$result    = $connector->send( 'purchase', [ 'clientId' => 'client-abc' ] );

		self::assertFalse( $result['success'] );
		self::assertSame( 400, $result['status'] );
		self::assertSame( 1, $calls, 'A 4xx response must not be retried.' );
	}

	public function testSendReturnsNotConfiguredErrorWithoutMakingHttpCallWhenApiSecretIsEmpty(): void {
		$calls = 0;

		$GLOBALS['_wp_function_overrides']['wp_remote_post'] = function ( string $url, array $args ) use ( &$calls ) {
			++$calls;
			return $this->response( 204 );
		};

		$connector = new Ga4Connector( 'G-FAKE123', '' );

		self::assertFalse( $connector->isConfigured() );

		$result = $connector->send( 'purchase', [ 'clientId' => 'client-abc' ] );

		self::assertFalse( $result['success'] );
		self::assertNull( $result['status'] );
		self::assertNull( $result['data'] );
		self::assertSame( 'GA4 connector not configured', $result['error'] );

		self::assertSame( 0, $calls, 'send() must not make an HTTP call when the connector is not configured.' );
	}
}
