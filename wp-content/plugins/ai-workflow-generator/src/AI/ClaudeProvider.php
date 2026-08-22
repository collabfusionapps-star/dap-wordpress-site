<?php
/**
 * Anthropic Claude provider for the workflow generator's AI facade.
 *
 * @package AIWorkflowGenerator\AI
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\AI;

defined( 'ABSPATH' ) || exit;

/**
 * Anthropic Messages API provider.
 *
 * Mirrors OpenAiProvider's retry/backoff shape and result contract so
 * WorkflowAiIntegration and its consumers (WorkflowGeneratorAi,
 * WorkflowOptimizerAi, OutcomePredictorAi, AutoFixAi) can treat both
 * providers interchangeably.
 *
 * @since 1.0.0
 */
class ClaudeProvider implements AiProviderInterface {

	/**
	 * Anthropic API key.
	 *
	 * @var string
	 */
	private string $api_key;

	/**
	 * Default model name.
	 *
	 * @var string
	 */
	private string $model;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param string $api_key API key.
	 * @param string $model   Model name.
	 */
	public function __construct( string $api_key, string $model = 'claude-sonnet-4-5' ) {
		$this->api_key = $api_key;
		$this->model   = $model;
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available(): bool {
		return ! empty( $this->api_key );
	}

	/**
	 * {@inheritDoc}
	 */
	public function complete( string $prompt, array $parameters = array() ): array {
		$model   = $parameters['model'] ?? $this->model;
		$temp    = $parameters['temperature'] ?? 0.7;
		$max_tok = $parameters['max_tokens'] ?? 2000;

		$empty_result = array( 'content' => '', 'model' => $model, 'input_tokens' => 0, 'output_tokens' => 0, 'success' => false, 'error' => null );
		$max_retries  = 2;
		$attempt      = 0;

		while ( true ) {
			$response = wp_remote_post( 'https://api.anthropic.com/v1/messages', array(
				'headers' => array(
					'x-api-key'         => $this->api_key,
					'anthropic-version' => '2023-06-01',
					'content-type'      => 'application/json',
				),
				'body'    => wp_json_encode( array(
					'model'       => $model,
					'max_tokens'  => $max_tok,
					'temperature' => $temp,
					'messages'    => array(
						array( 'role' => 'user', 'content' => $prompt ),
					),
				) ),
				'timeout' => 60,
			) );

			if ( is_wp_error( $response ) ) {
				$result          = $empty_result;
				$result['error'] = sprintf( 'Network error calling Anthropic: %s', $response->get_error_message() );
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					error_log( 'WorkflowAiIntegration: ' . $result['error'] );
				}
				return $result;
			}

			$status = (int) wp_remote_retrieve_response_code( $response );
			$body   = json_decode( wp_remote_retrieve_body( $response ), true );

			if ( 401 === $status ) {
				$result          = $empty_result;
				$result['error'] = sprintf( 'Anthropic authentication failed (HTTP 401): %s', $body['error']['message'] ?? 'invalid API key' );
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					error_log( 'WorkflowAiIntegration: ' . $result['error'] );
				}
				return $result;
			}

			if ( 429 === $status || $status >= 500 ) {
				if ( $attempt < $max_retries ) {
					$retry_after = wp_remote_retrieve_header( $response, 'retry-after' );
					$delay       = is_numeric( $retry_after ) ? (int) $retry_after : ( 2 ** $attempt );
					usleep( min( $delay, 10 ) * 1_000_000 );
					++$attempt;
					continue;
				}

				$result          = $empty_result;
				$result['error'] = sprintf(
					'%s after %d retries (HTTP %d): %s',
					429 === $status ? 'Anthropic rate limited' : 'Anthropic server error',
					$max_retries,
					$status,
					$body['error']['message'] ?? 'no error detail'
				);
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					error_log( 'WorkflowAiIntegration: ' . $result['error'] );
				}
				return $result;
			}

			if ( $status >= 400 ) {
				$result          = $empty_result;
				$result['error'] = sprintf( 'Anthropic request failed (HTTP %d): %s', $status, $body['error']['message'] ?? 'no error detail' );
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					error_log( 'WorkflowAiIntegration: ' . $result['error'] );
				}
				return $result;
			}

			$text = $body['content'][0]['text'] ?? '';

			return array(
				'content'       => $text,
				'model'         => $model,
				'input_tokens'  => $body['usage']['input_tokens'] ?? 0,
				'output_tokens' => $body['usage']['output_tokens'] ?? 0,
				'success'       => true,
				'error'         => null,
			);
		}
	}
}
