<?php
declare(strict_types=1);

namespace Tests\Plugins\AiWorkflowGenerator\AI;

use PHPUnit\Framework\TestCase;
use WPAgency\WorkflowGenerator\AI\OpenAiProvider;

// See ClaudeProviderTest for why these are required directly rather than
// relying on the plugin's own (WordPress-bootstrap-dependent) autoloader.
require_once __DIR__ . '/../../../../wp-content/plugins/ai-workflow-generator/src/AI/AiProviderInterface.php';
require_once __DIR__ . '/../../../../wp-content/plugins/ai-workflow-generator/src/AI/OpenAiProvider.php';

/**
 * Proves that extracting OpenAI's anonymous class (formerly inline in
 * WorkflowAiIntegration::create_openai_provider()) into a named,
 * AiProviderInterface-implementing class did not change its behavior.
 *
 * @covers \WPAgency\WorkflowGenerator\AI\OpenAiProvider
 */
class OpenAiProviderTest extends TestCase {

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
					'choices' => array(
						array(
							'message' => array( 'content' => 'Hello from GPT' ),
						),
					),
					'usage'   => array(
						'prompt_tokens'     => 10,
						'completion_tokens' => 20,
					),
				)
			);
		};

		$provider = new OpenAiProvider( 'fake-key', 'gpt-4' );
		$result   = $provider->complete( 'Say hello', array() );

		self::assertTrue( $result['success'] );
		self::assertSame( 'Hello from GPT', $result['content'] );
		self::assertSame( 'gpt-4', $result['model'] );
		self::assertSame( 10, $result['input_tokens'] );
		self::assertSame( 20, $result['output_tokens'] );
		self::assertNull( $result['error'] );

		self::assertSame( 'https://api.openai.com/v1/chat/completions', $captured['url'] );
		self::assertSame( 'Bearer fake-key', $captured['args']['headers']['Authorization'] );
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
					'choices' => array(
						array( 'message' => array( 'content' => 'Recovered' ) ),
					),
					'usage'   => array(
						'prompt_tokens'     => 3,
						'completion_tokens' => 4,
					),
				)
			);
		};

		$provider = new OpenAiProvider( 'fake-key', 'gpt-4' );
		$result   = $provider->complete( 'Retry me' );

		self::assertTrue( $result['success'] );
		self::assertSame( 'Recovered', $result['content'] );
		self::assertSame( 2, $attempts, 'Expected exactly one retry (429 then success).' );
	}

	public function testAuthErrorReturnsFailureWithoutThrowing(): void {
		$GLOBALS['_wp_function_overrides']['wp_remote_post'] = function ( string $url, array $args ) {
			return $this->response( 401, array( 'error' => array( 'message' => 'Incorrect API key provided' ) ) );
		};

		$provider = new OpenAiProvider( 'bad-key', 'gpt-4' );
		$result   = $provider->complete( 'Should not throw' );

		self::assertFalse( $result['success'] );
		self::assertNotEmpty( $result['error'] );
		self::assertStringContainsString( '401', $result['error'] );
	}
}
