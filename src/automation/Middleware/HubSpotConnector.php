<?php
/**
 * HubSpot Middleware Connector
 *
 * Forwards WordPress-side events to a HubSpot custom webhook — the trigger
 * URL for a HubSpot Workflows "Webhook" action. This is the realistic way
 * an agency syncs WP events (form submits, purchases, signups) into HubSpot
 * without needing full OAuth app scopes: a client creates a Workflow with a
 * webhook trigger, and this connector POSTs event data to it.
 *
 * @package AgencyAutomation\Automation\Middleware
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Middleware;

use AgencyAutomation\Automation\Http\RetryableRequestTrait;

/**
 * Sends events to a configured HubSpot Workflows webhook.
 */
class HubSpotConnector implements MiddlewareConnectorInterface {
	use RetryableRequestTrait;

	private string $webhookUrl;
	private string $apiKey;
	private int $timeout;
	private int $maxRetries;

	/**
	 * @param string $webhookUrl HubSpot Workflows webhook trigger URL.
	 * @param string $apiKey     Optional bearer token, if the webhook is configured to require one.
	 * @param int    $timeout    Per-request timeout in seconds.
	 * @param int    $maxRetries Retries for 429/5xx responses (exponential backoff).
	 */
	public function __construct(
		string $webhookUrl,
		string $apiKey = '',
		int $timeout = 15,
		int $maxRetries = 2
	) {
		$this->webhookUrl = $webhookUrl;
		$this->apiKey     = $apiKey;
		$this->timeout    = $timeout;
		$this->maxRetries = $maxRetries;
	}

	/**
	 * {@inheritDoc}
	 */
	public function send( string $event, array $payload ): array {
		if ( ! $this->isConfigured() ) {
			return array(
				'success' => false,
				'status'  => null,
				'data'    => null,
				'error'   => 'HubSpot connector not configured',
			);
		}

		$headers = array(
			'Content-Type' => 'application/json',
			'Accept'       => 'application/json',
		);

		if ( '' !== $this->apiKey ) {
			$headers['Authorization'] = 'Bearer ' . $this->apiKey;
		}

		$body = array(
			'event'     => $event,
			'payload'   => $payload,
			'timestamp' => gmdate( 'c' ),
		);

		return $this->apiRequest( $this->webhookUrl, $body, $headers );
	}

	/**
	 * {@inheritDoc}
	 */
	public function getName(): string {
		return 'HubSpot';
	}

	/**
	 * {@inheritDoc}
	 */
	public function isConfigured(): bool {
		return '' !== $this->webhookUrl;
	}

	/**
	 * Issue the webhook POST with the same network-error/retry/backoff
	 * handling as WordPressRestClient::request(): network failures return
	 * immediately, 429/5xx are retried with exponential backoff (honoring
	 * Retry-After when present) up to maxRetries, and any other non-2xx is
	 * returned as a structured failure.
	 *
	 * @param string                $url     Webhook URL.
	 * @param array<string, mixed>  $body    JSON body to send.
	 * @param array<string, string> $headers Request headers.
	 * @return array{success: bool, status: int|null, data: array|null, error: string|null}
	 */
	private function apiRequest( string $url, array $body, array $headers ): array {
		$args = array(
			'method'  => 'POST',
			'timeout' => $this->timeout,
			'headers' => $headers,
			'body'    => wp_json_encode( $body ),
		);

		$result = $this->requestWithRetry( $url, function ( string $url ) use ( $args ): array|\WP_Error {
			return wp_remote_post( $url, $args );
		} );

		if ( ! $result['success'] ) {
			$status = $result['status'];

			if ( $status >= 400 ) {
				return [
					'success' => false, 'status' => $status, 'data' => $result['data'],
					'error'   => is_array( $result['data'] ) && isset( $result['data']['message'] )
						? (string) $result['data']['message']
						: $result['error'],
				];
			}

			return $result;
		}

		return [
			'success' => true, 'status' => $result['status'], 'data' => $result['data'], 'error' => null,
		];
	}
}
