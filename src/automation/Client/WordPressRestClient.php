<?php
/**
 * WordPress REST API Client
 *
 * Authenticates to a WordPress site's own REST API (wp-json/wp/v2/...)
 * using an Application Password (Basic Auth), as opposed to the rest of
 * this automation layer, which runs in-process via WP-CLI against the
 * WordPress install it's executing inside of. This client is for talking
 * to a WordPress instance from *outside* it — a separate process, a CI
 * runner, or a remote agency-managed site.
 *
 * @package AgencyAutomation\Automation\Client
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Client;

/**
 * Minimal REST client for the WordPress core REST API using Application
 * Password (Basic Auth) authentication.
 */
class WordPressRestClient {

	private string $siteUrl;
	private string $username;
	private string $applicationPassword;
	private int $timeout;
	private int $maxRetries;

	/**
	 * @param string $siteUrl             Base site URL, e.g. http://localhost:8085.
	 * @param string $username            WordPress username.
	 * @param string $applicationPassword Application Password (with or without spaces).
	 * @param int    $timeout             Per-request timeout in seconds.
	 * @param int    $maxRetries          Retries for 429/5xx responses (exponential backoff).
	 */
	public function __construct(
		string $siteUrl,
		string $username,
		string $applicationPassword,
		int $timeout = 15,
		int $maxRetries = 2
	) {
		$this->siteUrl             = rtrim( $siteUrl, '/' );
		$this->username            = $username;
		$this->applicationPassword = str_replace( ' ', '', $applicationPassword );
		$this->timeout              = $timeout;
		$this->maxRetries           = $maxRetries;
	}

	/**
	 * GET /wp-json/wp/v2/users/me — also serves as an auth check.
	 *
	 * @return array{success: bool, status: int, data: ?array, error: ?string}
	 */
	public function getCurrentUser(): array {
		return $this->request( 'GET', '/wp-json/wp/v2/users/me', array( 'context' => 'edit' ) );
	}

	/**
	 * @param array $data Post fields (title, content, status, etc.).
	 * @return array{success: bool, status: int, data: ?array, error: ?string}
	 */
	public function createPost( array $data ): array {
		return $this->request( 'POST', '/wp-json/wp/v2/posts', $data );
	}

	/**
	 * @return array{success: bool, status: int, data: ?array, error: ?string}
	 */
	public function getPost( int $id ): array {
		return $this->request( 'GET', "/wp-json/wp/v2/posts/{$id}", array( 'context' => 'edit' ) );
	}

	/**
	 * @param array $data Fields to update.
	 * @return array{success: bool, status: int, data: ?array, error: ?string}
	 */
	public function updatePost( int $id, array $data ): array {
		return $this->request( 'POST', "/wp-json/wp/v2/posts/{$id}", $data );
	}

	/**
	 * @return array{success: bool, status: int, data: ?array, error: ?string}
	 */
	public function deletePost( int $id, bool $force = true ): array {
		return $this->request( 'DELETE', "/wp-json/wp/v2/posts/{$id}", array( 'force' => $force ) );
	}

	/**
	 * Issue an authenticated REST request with explicit handling for the
	 * WP REST failure modes that matter in practice: network/timeout
	 * failures, 401/403 (bad or expired application password), 404
	 * (missing resource), 429 (rate limited — retried with backoff,
	 * honoring Retry-After when present), and 5xx (retried with backoff).
	 *
	 * @param string $method HTTP method.
	 * @param string $path   Path beginning with /wp-json/...
	 * @param array  $data   Query args for GET/DELETE, JSON body for POST/PUT.
	 * @return array{success: bool, status: int, data: ?array, error: ?string}
	 */
	private function request( string $method, string $path, array $data = array() ): array {
		$url = $this->siteUrl . $path;

		if ( 'GET' === $method || 'DELETE' === $method ) {
			if ( ! empty( $data ) ) {
				$url .= ( str_contains( $url, '?' ) ? '&' : '?' ) . http_build_query( $data );
			}
			$body = null;
		} else {
			$body = wp_json_encode( $data );
		}

		$args = array(
			'method'  => $method,
			'timeout' => $this->timeout,
			'headers' => array(
				'Authorization' => 'Basic ' . base64_encode( $this->username . ':' . $this->applicationPassword ),
				'Content-Type'  => 'application/json',
				'Accept'        => 'application/json',
			),
		);

		if ( null !== $body ) {
			$args['body'] = $body;
		}

		$attempt = 0;

		while ( true ) {
			$response = wp_remote_request( $url, $args );

			if ( is_wp_error( $response ) ) {
				return array(
					'success' => false,
					'status'  => 0,
					'data'    => null,
					'error'   => sprintf( 'Network error: %s', $response->get_error_message() ),
				);
			}

			$status       = (int) wp_remote_retrieve_response_code( $response );
			$responseBody = wp_remote_retrieve_body( $response );
			$decoded      = '' !== $responseBody ? json_decode( $responseBody, true ) : null;

			if ( 429 === $status || $status >= 500 ) {
				if ( $attempt < $this->maxRetries ) {
					$retryAfter = wp_remote_retrieve_header( $response, 'retry-after' );
					$delay      = is_numeric( $retryAfter ) ? (int) $retryAfter : ( 2 ** $attempt );
					usleep( min( $delay, 5 ) * 1_000_000 );
					++$attempt;
					continue;
				}

				return array(
					'success' => false,
					'status'  => $status,
					'data'    => is_array( $decoded ) ? $decoded : null,
					'error'   => 429 === $status
						? 'Rate limited after retries exhausted.'
						: sprintf( 'Server error %d after retries exhausted.', $status ),
				);
			}

			if ( 401 === $status || 403 === $status ) {
				return array(
					'success' => false,
					'status'  => $status,
					'data'    => is_array( $decoded ) ? $decoded : null,
					'error'   => sprintf( 'Authentication/authorization failed (HTTP %d) — check username and Application Password.', $status ),
				);
			}

			if ( 404 === $status ) {
				return array(
					'success' => false,
					'status'  => 404,
					'data'    => is_array( $decoded ) ? $decoded : null,
					'error'   => 'Resource not found.',
				);
			}

			if ( $status >= 400 ) {
				return array(
					'success' => false,
					'status'  => $status,
					'data'    => is_array( $decoded ) ? $decoded : null,
					'error'   => is_array( $decoded ) && isset( $decoded['message'] )
						? (string) $decoded['message']
						: sprintf( 'Request failed with HTTP %d.', $status ),
				);
			}

			return array(
				'success' => true,
				'status'  => $status,
				'data'    => is_array( $decoded ) ? $decoded : null,
				'error'   => null,
			);
		}
	}
}
