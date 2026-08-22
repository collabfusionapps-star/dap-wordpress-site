<?php
/**
 * Retryable HTTP Request Trait
 *
 * Shared exponential-backoff retry loop with Retry-After support for
 * 429/5xx responses. Extracted from five near-identical copies across
 * BackupRunner, GcpProvisioner, CloudPanelProvisioner, HubSpotConnector,
 * and Ga4Connector.
 *
 * ## Usage
 *
 * Classes that `use RetryableRequestTrait` must supply a `$maxRetries`
 * int property. The trait's `requestWithRetry()` takes a WP `$args` array
 * plus the URL and returns a structured array, but leaves the callable
 * (wp_remote_post vs wp_remote_request, GET vs POST, Auth headers) to
 * the caller — so each class can inject its own HTTP method, auth
 * headers, body encoding, etc., without the trait dictating them.
 *
 * @package AgencyAutomation\Automation\Http
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Http;

/**
 * Provides a requestWithRetry() method for HTTP calls that need
 * exponential backoff on 429 / 5xx responses.
 *
 * The using class MUST declare `private int $maxRetries`.
 */
trait RetryableRequestTrait {

	/**
	 * Execute an HTTP request with retry logic for 429/5xx responses.
	 *
	 * The caller provides a factory closure that returns `$response` on
	 * each attempt. This keeps the trait agnostic about HTTP method,
	 * auth, Content-Type, and body encoding.
	 *
	 * @param string   $url       Request URL.
	 * @param callable $sendFn    function(string $url): array|\WP_Error
	 *                            Invoked once per attempt with $url;
	 *                            must return a wp_remote_*() result.
	 * @return array{success: bool, status: int, body: string, data: ?array, error: ?string, response: ?array}
	 */
	protected function requestWithRetry( string $url, callable $sendFn ): array {
		$attempt  = 0;
		$maxRetries = property_exists( $this, 'maxRetries' ) ? $this->maxRetries : 2;

		while ( true ) {
			$response = $sendFn( $url );

			if ( is_wp_error( $response ) ) {
				return [
					'success'  => false,
					'status'   => 0,
					'body'     => '',
					'data'     => null,
					'error'    => sprintf( 'Network error: %s', $response->get_error_message() ),
					'response' => null,
				];
			}

			$status    = (int) wp_remote_retrieve_response_code( $response );
			$respBody  = wp_remote_retrieve_body( $response );
			$decoded   = '' !== $respBody ? json_decode( $respBody, true ) : null;
			$decoded   = is_array( $decoded ) ? $decoded : null;

			if ( 429 === $status || $status >= 500 ) {
				if ( $attempt < $maxRetries ) {
					$retryAfter = wp_remote_retrieve_header( $response, 'retry-after' );
					$delay      = is_numeric( $retryAfter ) ? (int) $retryAfter : ( 2 ** $attempt );
					usleep( min( $delay, 10 ) * 1_000_000 );
					++$attempt;
					continue;
				}

				return [
					'success'  => false,
					'status'   => $status,
					'body'     => $respBody,
					'data'     => $decoded,
					'error'    => 429 === $status
						? sprintf( 'Rate limited after %d retries.', $maxRetries )
						: sprintf( 'Server error %d after %d retries.', $status, $maxRetries ),
					'response' => $response,
				];
			}

			if ( $status >= 400 ) {
				return [
					'success'  => false,
					'status'   => $status,
					'body'     => $respBody,
					'data'     => $decoded,
					'error'    => sprintf( 'Request failed with HTTP %d.', $status ),
					'response' => $response,
				];
			}

			return [
				'success'  => true,
				'status'   => $status,
				'body'     => $respBody,
				'data'     => $decoded,
				'error'    => null,
				'response' => $response,
			];
		}
	}
}
