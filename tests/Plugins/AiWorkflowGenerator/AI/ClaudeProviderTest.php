<?php
declare(strict_types=1);

namespace Tests\Plugins\AiWorkflowGenerator\AI;

use PHPUnit\Framework\TestCase;
use WPAgency\WorkflowGenerator\AI\ClaudeProvider;

// The ai-workflow-generator plugin ships its own PSR-4 autoloader
// (src/Autoloader.php) that only registers once the plugin bootstraps
// inside WordPress (it needs the WFG_PLUGIN_DIR constant). Standalone
// PHPUnit runs never load the plugin bootstrap, so the classes under
// test are required directly here, mirroring how tests/bootstrap.php
// stubs WordPress rather than loading it.
require_once __DIR__ . '/../../../../wp-content/plugins/ai-workflow-generator/src/AI/AiProviderInterface.php';
require_once __DIR__ . '/../../../../wp-content/plugins/ai-workflow-generator/src/AI/ClaudeProvider.php';

/**
 * @covers \WPAgency\WorkflowGenerator\AI\ClaudeProvider
 */
class ClaudeProviderTest extends TestCase {

	protected function tearDown(): void {
		unset( $GLOBALS['_wp_function_overrides']['wp_remote_post'] );
		parent::tearDown();
	}

	/**
	 * Builds a fake wp_remote_post()-shaped response array.
	 *
	 * @param int   $code    HTTP status code.
	 * @param array $body    Decoded JSON body.
	 * @param array $headers Response headers.
	 * @return array
	 */
	private function response( int $code, array $body = array(), array $headers = array() ): array {
		return array(
			'response' => array( 'code' => $code ),
			'body'     => json_encode( $body ),
			'headers'  => $headers,
		);
	}

	public function testSuccessfulResponseMapsContentAndUsage(): void {
		$captured = array();

		$GLOBALS['_wp_function_overrides']['wp_remote_post'] = function ( string $url, array $args ) use ( &$captured ) {
			$captured['url']  = $url;
			$captured['args'] = $args;

			return $this->response(
				200,
				array(
					'content' => array(
						array(
							'type' => 'text',
							'text' => 'Hello from Claude',
						),
					),
					'usage'   => array(
						'input_tokens'  => 12,
						'output_tokens' => 34,
					),
				)
			);
		};

		$provider = new ClaudeProvider( 'fake-key', 'claude-sonnet-4-5' );
		$result   = $provider->complete( 'Say hello', array() );

		self::assertTrue( $result['success'] );
		self::assertSame( 'Hello from Claude', $result['content'] );
		self::assertSame( 'claude-sonnet-4-5', $result['model'] );
		self::assertSame( 12, $result['input_tokens'] );
		self::assertSame( 34, $result['output_tokens'] );
		self::assertNull( $result['error'] );

		self::assertSame( 'https://api.anthropic.com/v1/messages', $captured['url'] );
		self::assertSame( 'fake-key', $captured['args']['headers']['x-api-key'] );
		self::assertSame( '2023-06-01', $captured['args']['headers']['anthropic-version'] );
	}

	public function testRateLimitIsRetriedThenSucceeds(): void {
		$attempts = 0;

		$GLOBALS['_wp_function_overrides']['wp_remote_post'] = function ( string $url, array $args ) use ( &$attempts ) {
			++$attempts;

			if ( 1 === $attempts ) {
				return $this->response( 429, array( 'error' => array( 'message' => 'Rate limited' ) ), array( 'retry-after' => '0' ) );
			}

			return $this->response(
				200,
				array(
					'content' => array( array( 'type' => 'text', 'text' => 'Recovered' ) ),
					'usage'   => array(
						'input_tokens'  => 5,
						'output_tokens' => 7,
					),
				)
			);
		};

		$provider = new ClaudeProvider( 'fake-key' );
		$result   = $provider->complete( 'Retry me' );

		self::assertTrue( $result['success'] );
		self::assertSame( 'Recovered', $result['content'] );
		self::assertSame( 2, $attempts, 'Expected exactly one retry (429 then success).' );
	}

	public function testAuthErrorReturnsFailureWithoutThrowing(): void {
		$GLOBALS['_wp_function_overrides']['wp_remote_post'] = function ( string $url, array $args ) {
			return $this->response( 401, array( 'error' => array( 'message' => 'invalid x-api-key' ) ) );
		};

		$provider = new ClaudeProvider( 'bad-key' );
		$result   = $provider->complete( 'Should not throw' );

		self::assertFalse( $result['success'] );
		self::assertNotEmpty( $result['error'] );
		self::assertStringContainsString( '401', $result['error'] );
	}
}
