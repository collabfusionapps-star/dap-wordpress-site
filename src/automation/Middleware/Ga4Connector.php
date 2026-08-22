<?php
/**
 * GA4 Measurement Protocol Connector
 *
 * Forwards WordPress-side events to Google Analytics 4 via the Measurement
 * Protocol (server-side event collection — no gtag.js/GTM in the browser
 * required). This is the CRM/analytics middleware counterpart to
 * HubSpotConnector: same interface, different destination.
 *
 * @package AgencyAutomation\Automation\Middleware
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Middleware;

use AgencyAutomation\Automation\Http\RetryableRequestTrait;

/**
 * Sends events to GA4 via the Measurement Protocol.
 */
class Ga4Connector implements MiddlewareConnectorInterface {
	use RetryableRequestTrait;

	private const ENDPOINT = 'https://www.google-analytics.com/mp/collect';

	private string $measurementId;
	private string $apiSecret;
	private int $timeout;
	private int $maxRetries;

	/**
	 * @param string $measurementId GA4 Measurement ID, e.g. G-XXXXXXX.
	 * @param string $apiSecret     Measurement Protocol API secret.
	 * @param int    $timeout       Per-request timeout in seconds.
	 * @param int    $maxRetries    Retries for 5xx responses (exponential backoff). 4xx is never retried.
	 */
	public function __construct(
		string $measurementId,
		string $apiSecret,
		int $timeout = 15,
		int $maxRetries = 2
	) {
		$this->measurementId = $measurementId;
		$this->apiSecret     = $apiSecret;
		$this->timeout       = $timeout;
		$this->maxRetries    = $maxRetries;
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
				'error'   => 'GA4 connector not configured',
			);
		}

		// GA4 event names must be alphanumeric/underscore (snake_case by
		// convention); scrub anything else so a caller-supplied event name
		// can't produce a silently-dropped or malformed event.
		$sanitizedEvent = (string) preg_replace( '/[^a-zA-Z0-9_]/', '_', $event );

		$url = sprintf(
			'%s?measurement_id=%s&api_secret=%s',
			self::ENDPOINT,
			rawurlencode( $this->measurementId ),
			rawurlencode( $this->apiSecret )
		);

		$body = array(
			'client_id' => $payload['clientId'] ?? wp_generate_uuid4(),
			'events'    => array(
				array(
					'name'   => $sanitizedEvent,
					'params' => $payload,
				),
			),
		);

		return $this->apiRequest( $url, $body );
	}

	/**
	 * {@inheritDoc}
	 */
	public function getName(): string {
		return 'GA4';
	}

	/**
	 * {@inheritDoc}
	 */
	public function isConfigured(): bool {
		return '' !== $this->measurementId && '' !== $this->apiSecret;
	}

	/**
	 * Issue the Measurement Protocol POST. Network failures return
	 * immediately. 5xx (transient server error) is retried with
	 * exponential backoff up to maxRetries, same as WordPressRestClient.
	 * 4xx is deliberately NOT retried: GA4 is a fire-and-forget, no-response-
	 * body collection endpoint, and a 4xx there means the event itself is
	 * malformed (bad measurement_id/api_secret, invalid event schema) —
	 * retrying the exact same malformed payload will never succeed, so we
	 * just report the failure once and move on.
	 *
	 * @param string               $url  Measurement Protocol collect URL.
	 * @param array<string, mixed> $body JSON body to send.
	 * @return array{success: bool, status: int|null, data: array|null, error: string|null}
	 */
	private function apiRequest( string $url, array $body ): array {
		$args = array(
			'method'  => 'POST',
			'timeout' => $this->timeout,
			'headers' => array(
				'Content-Type' => 'application/json',
			),
			'body'    => wp_json_encode( $body ),
		);

		$result = $this->requestWithRetry( $url, function ( string $url ) use ( $args ): array|\WP_Error {
			return wp_remote_post( $url, $args );
		} );

		if ( ! $result['success'] ) {
			$status = $result['status'];

			if ( $status >= 500 ) {
				return [
					'success' => false, 'status' => $status, 'data' => $result['data'],
					'error'   => sprintf( 'Server error %d after retries exhausted.', $status ),
				];
			}

			if ( $status >= 400 ) {
				return [
					'success' => false, 'status' => $status, 'data' => $result['data'],
					'error'   => sprintf( 'Request failed with HTTP %d (not retried — malformed event).', $status ),
				];
			}

			return $result;
		}

		return [
			'success' => true, 'status' => $result['status'], 'data' => $result['data'], 'error' => null,
		];
	}
}
