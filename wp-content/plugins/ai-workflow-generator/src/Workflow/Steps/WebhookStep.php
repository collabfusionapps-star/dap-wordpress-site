<?php
/**
 * Step: Call an external webhook or API.
 *
 * @package AIWorkflowGenerator\Workflow\Steps
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Steps;

use WPAgency\WorkflowGenerator\Workflow\State\WorkflowContext;

defined( 'ABSPATH' ) || exit;

/**
 * Sends an HTTP request to an external URL (webhook/API).
 *
 * @since 1.0.0
 */
class WebhookStep extends AbstractStep {

	/**
	 * Get the step type identifier.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_type(): string {
		return 'webhook';
	}

	/**
	 * Execute step: call a webhook.
	 *
	 * @since 1.0.0
	 * @param array          $config  Step configuration.
	 * @param WorkflowContext $context Workflow context.
	 * @return StepResult
	 */
	protected function do_execute( array $config, WorkflowContext $context ): StepResult {
		$url    = $this->resolve_template_vars( $config['url'] ?? '', $context );
		$method = strtoupper( $config['method'] ?? 'POST' );
		$body   = $config['body'] ?? array();
		$headers = $config['headers'] ?? array();

		if ( empty( $url ) ) {
			return StepResult::failure( __( 'Webhook step requires "url".', 'workflow-generator' ) );
		}

		// Resolve template variables in body.
		if ( is_array( $body ) ) {
			array_walk_recursive( $body, function ( &$value ) use ( $context ) {
				if ( is_string( $value ) ) {
					$value = $this->resolve_template_vars( $value, $context );
				}
			} );
		}

		$args = array(
			'method'    => $method,
			'headers'   => $headers,
			'timeout'   => $config['timeout'] ?? 30,
			'blocking'  => ! empty( $config['wait_for_response'] ),
		);

		if ( in_array( $method, array( 'POST', 'PUT', 'PATCH' ), true ) && ! empty( $body ) ) {
			$args['body'] = is_array( $body ) ? wp_json_encode( $body ) : $body;
			if ( empty( $headers['Content-Type'] ) ) {
				$args['headers']['Content-Type'] = 'application/json';
			}
		}

		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			return StepResult::failure(
				$response->get_error_message(),
				true
			);
		}

		$status_code = wp_remote_retrieve_response_code( $response );

		if ( $status_code >= 400 ) {
			return StepResult::failure(
				sprintf(
					/* translators: 1: HTTP status code, 2: URL */
					__( 'Webhook returned status %1$d for %2$s.', 'workflow-generator' ),
					$status_code,
					$url
				),
				$status_code >= 500
			);
		}

		$response_body = wp_remote_retrieve_body( $response );
		$decoded       = json_decode( $response_body, true );

		return StepResult::success( array(
			'url'          => $url,
			'method'       => $method,
			'status_code'  => $status_code,
			'response'     => $decoded ?: $response_body,
		) );
	}

	/**
	 * Validate config.
	 *
	 * @since 1.0.0
	 * @param array $config Step configuration.
	 * @return array<int, string>
	 */
	public function validate_config( array $config ): array {
		$errors = array();

		if ( empty( $config['url'] ) ) {
			$errors[] = __( 'Webhook step requires "url".', 'workflow-generator' );
		}

		return $errors;
	}
}
