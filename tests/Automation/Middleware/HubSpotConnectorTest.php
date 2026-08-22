<?php
declare(strict_types=1);

namespace Tests\Automation\Middleware;

use AgencyAutomation\Automation\Middleware\HubSpotConnector;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgencyAutomation\Automation\Middleware\HubSpotConnector
 */
class HubSpotConnectorTest extends TestCase {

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

	public function testSendSuccessfullyPostsEventToWebhook(): void {
		$calls = [];

		$GLOBALS['_wp_function_overrides']['wp_remote_post'] = function ( string $url, array $args ) use ( &$calls ) {
			$calls[] = [ $url, $args ];
			return $this->response( 200, [ 'status' => 'ok' ] );
		};

		$connector = new HubSpotConnector( 'https://hooks.hubspot.com/workflow/fake', 'secret-key' );
		$result    = $connector->send( 'form_submitted', [ 'email' => 'test@example.com' ] );

		self::assertTrue( $result['success'] );
		self::assertSame( 200, $result['status'] );
		self::assertSame( [ 'status' => 'ok' ], $result['data'] );
		self::assertNull( $result['error'] );

		self::assertCount( 1, $calls );
		[ $url, $args ] = $calls[0];
		self::assertSame( 'https://hooks.hubspot.com/workflow/fake', $url );
		self::assertSame( 'Bearer secret-key', $args['headers']['Authorization'] );

		$decodedBody = json_decode( $args['body'], true );
		self::assertSame( 'form_submitted', $decodedBody['event'] );
		self::assertSame( [ 'email' => 'test@example.com' ], $decodedBody['payload'] );
		self::assertArrayHasKey( 'timestamp', $decodedBody );
	}

	public function testSendRetriesOn500ThenSucceeds(): void {
		$calls = 0;

		$GLOBALS['_wp_function_overrides']['wp_remote_post'] = function ( string $url, array $args ) use ( &$calls ) {
			++$calls;
			if ( 1 === $calls ) {
				return $this->response( 500, [ 'error' => 'Transient error' ], [ 'retry-after' => '0' ] );
			}
			return $this->response( 200, [ 'status' => 'ok' ] );
		};

		$connector = new HubSpotConnector( 'https://hooks.hubspot.com/workflow/fake', '', 5, 3 );
		$result    = $connector->send( 'form_submitted', [ 'email' => 'test@example.com' ] );

		self::assertTrue( $result['success'] );
		self::assertSame( 2, $calls, 'Expected exactly 2 attempts (500, then success).' );
	}

	public function testSendReturnsNotConfiguredErrorWithoutMakingHttpCallWhenWebhookUrlIsEmpty(): void {
		$calls = 0;

		$GLOBALS['_wp_function_overrides']['wp_remote_post'] = function ( string $url, array $args ) use ( &$calls ) {
			++$calls;
			return $this->response( 200, [ 'status' => 'ok' ] );
		};

		$connector = new HubSpotConnector( '' );

		self::assertFalse( $connector->isConfigured() );

		$result = $connector->send( 'form_submitted', [ 'email' => 'test@example.com' ] );

		self::assertFalse( $result['success'] );
		self::assertNull( $result['status'] );
		self::assertNull( $result['data'] );
		self::assertSame( 'HubSpot connector not configured', $result['error'] );

		self::assertSame( 0, $calls, 'send() must not make an HTTP call when the connector is not configured.' );
	}
}
