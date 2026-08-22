<?php
/**
 * GCP Cloud Run Provisioner
 *
 * Deploys a single WordPress (or any containerized) service to Google
 * Cloud Run via the Cloud Run Admin API v2. Authenticates as a service
 * account by minting a short-lived OAuth2 bearer token from a signed JWT
 * (RFC 7523 JWT Bearer flow) — no external Google client library
 * dependency, consistent with the rest of this codebase's "plain wpdb /
 * wp_remote_request" style.
 *
 * @package AgencyAutomation\Automation\Provisioner
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Provisioner;

use AgencyAutomation\Automation\Http\RetryableRequestTrait;

/**
 * Provisioner for Google Cloud Run deployments.
 */
class GcpProvisioner implements ProvisionerInterface {
	use RetryableRequestTrait;

	/**
	 * Cloud Run Admin API base URL (v2).
	 *
	 * @var string
	 */
	private const API_BASE = 'https://run.googleapis.com/v2';

	/**
	 * Google OAuth2 token endpoint.
	 *
	 * @var string
	 */
	private const TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';

	/**
	 * GCP project ID.
	 *
	 * @var string
	 */
	private string $projectId;

	/**
	 * GCP region (e.g. us-central1).
	 *
	 * @var string
	 */
	private string $region;

	/**
	 * Service account email (the "iss"/"client_email" of the key).
	 *
	 * @var string
	 */
	private string $serviceAccountEmail;

	/**
	 * Service account private key, PEM-encoded.
	 *
	 * @var string
	 */
	private string $serviceAccountPrivateKey;

	/**
	 * HTTP request timeout in seconds.
	 *
	 * @var int
	 */
	private int $timeout;

	/**
	 * Retries for 429/5xx responses before giving up. Also used to bound
	 * the number of operation-status polls after a deploy.
	 *
	 * @var int
	 */
	private int $maxRetries;

	/**
	 * Cached OAuth2 bearer token for the lifetime of this instance, so a
	 * single provision()/rollback() call that makes several API requests
	 * (existence check, deploy, operation poll) doesn't re-authenticate
	 * for every request.
	 *
	 * @var string|null
	 */
	private ?string $accessToken = null;

	/**
	 * Unix timestamp when the cached access token expires.
	 *
	 * @var int
	 */
	private int $tokenExpiresAt = 0;

	/**
	 * Constructor.
	 *
	 * @param string $projectId                GCP project ID.
	 * @param string $region                   GCP region (e.g. us-central1).
	 * @param string $serviceAccountEmail      Service account email address.
	 * @param string $serviceAccountPrivateKey PEM-encoded service account private key.
	 * @param int    $timeout                  Request timeout in seconds.
	 * @param int    $maxRetries               Retries for 429/5xx responses (exponential backoff);
	 *                                          also bounds the operation poll loop in provision().
	 */
	public function __construct(
		string $projectId,
		string $region,
		string $serviceAccountEmail,
		string $serviceAccountPrivateKey,
		int $timeout = 60,
		int $maxRetries = 3
	) {
		$this->projectId                = $projectId;
		$this->region                   = $region;
		$this->serviceAccountEmail      = $serviceAccountEmail;
		$this->serviceAccountPrivateKey = $serviceAccountPrivateKey;
		$this->timeout                  = $timeout;
		$this->maxRetries               = $maxRetries;
	}

	/**
	 * Validate the provisioner configuration.
	 *
	 * @return array{success: bool, errors: array<int, string>}
	 */
	public function validate(): array {
		$errors = [];

		if ( '' === $this->projectId ) {
			$errors[] = 'GCP project ID is not configured. Set GCP_PROJECT_ID.';
		}

		if ( '' === $this->region ) {
			$errors[] = 'GCP region is not configured. Set GCP_REGION.';
		}

		if ( '' === $this->serviceAccountEmail ) {
			$errors[] = 'GCP service account email is not configured. Set GCP_SERVICE_ACCOUNT_EMAIL.';
		}

		if ( '' === $this->serviceAccountPrivateKey ) {
			$errors[] = 'GCP service account private key is not configured. Set GCP_SERVICE_ACCOUNT_PRIVATE_KEY.';
		} elseif ( ! str_starts_with( trim( $this->serviceAccountPrivateKey ), '-----BEGIN' ) ) {
			$errors[] = 'GCP service account private key does not look like a PEM-encoded key (expected to start with "-----BEGIN").';
		}

		return [
			'success' => empty( $errors ),
			'errors'  => $errors,
		];
	}

	/**
	 * Deploy a single Cloud Run service.
	 *
	 * ## Config parameters:
	 * - serviceName: string (required) — Cloud Run service name.
	 * - image: string (required) — Container image URL (e.g. gcr.io/project/image:tag).
	 * - envVars: array<string, string> (optional) — Environment variables for the container.
	 * - cloudSqlInstance: string (optional) — Cloud SQL connection name
	 *   (PROJECT:REGION:INSTANCE) to attach via the `run.googleapis.com/cloudsql-instances`
	 *   annotation.
	 *
	 * Uses PATCH .../services/{serviceName}?allowMissing=true, which Cloud Run v2
	 * treats as create-or-update — this is what makes redeploying an existing
	 * service idempotent rather than an error, unlike CloudPanel's POST-only
	 * site creation, which is why this provisioner does not skip deployment
	 * when the service already exists (see provision() below).
	 *
	 * @param array<string, mixed> $config Deployment configuration.
	 * @return array{success: bool, messages: array<int, string>, errors: array<int, string>, data?: array}
	 */
	public function provision( array $config = [] ): array {
		$serviceName      = $config['serviceName'] ?? '';
		$image            = $config['image'] ?? '';
		$envVars          = $config['envVars'] ?? [];
		$cloudSqlInstance = $config['cloudSqlInstance'] ?? '';

		if ( '' === $serviceName || '' === $image ) {
			return [
				'success'  => false,
				'messages' => [],
				'errors'   => [ 'Both serviceName and image are required to deploy a Cloud Run service.' ],
			];
		}

		$messages = [];
		$errors   = [];

		// Idempotency pre-check: distinguish "confirmed doesn't exist" (404)
		// from "unknown due to network/5xx error" — abort on unknown rather
		// than deploy blind. Unlike CloudPanelProvisioner::provision(), a
		// confirmed "exists" does NOT short-circuit here, because Cloud
		// Run's create-or-update PATCH is itself idempotent; this check
		// only exists to produce an accurate log message and to still
		// abort on a genuinely unknown state.
		$exists = $this->serviceExists( $serviceName );

		if ( null === $exists ) {
			$errors[] = sprintf(
				'Could not verify whether Cloud Run service %s already exists before deploying; aborting rather than risk an inconsistent deploy. Retry once GCP connectivity is confirmed.',
				$serviceName
			);
			return [ 'success' => false, 'messages' => $messages, 'errors' => $errors ];
		}

		$messages[] = $exists
			? sprintf( 'Cloud Run service %s already exists — deploying an update.', $serviceName )
			: sprintf( 'Cloud Run service %s does not exist yet — creating it.', $serviceName );

		$containerEnv = [];
		foreach ( $envVars as $key => $value ) {
			$containerEnv[] = [ 'name' => (string) $key, 'value' => (string) $value ];
		}

		$template = [
			'containers' => [
				[
					'image' => $image,
					'env'   => $containerEnv,
				],
			],
		];

		if ( '' !== $cloudSqlInstance ) {
			// Cloud Run v2 supports Cloud SQL either via a Cloud SQL volume
			// or (still honored) the classic annotation. The annotation is
			// used here as the simpler, well-documented single-line option.
			$template['annotations'] = [
				'run.googleapis.com/cloudsql-instances' => $cloudSqlInstance,
			];
		}

		$serviceUrl = sprintf( '%s/projects/%s/locations/%s/services/%s', self::API_BASE, $this->projectId, $this->region, $serviceName );

		$result = $this->apiRequest( 'PATCH', $serviceUrl . '?allowMissing=true', [ 'template' => $template ] );

		if ( ! $result['success'] ) {
			$errors[] = sprintf( 'Failed to deploy Cloud Run service %s (HTTP %d): %s', $serviceName, $result['status'], $result['error'] );
			return [ 'success' => false, 'messages' => $messages, 'errors' => $errors ];
		}

		$messages[] = sprintf( 'Deploy request accepted for %s.', $serviceName );

		$data           = [ 'service' => $serviceName ];
		$operationName  = $result['data']['name'] ?? '';
		$operationDone  = (bool) ( $result['data']['done'] ?? false );
		$operationReply = $result['data']['response'] ?? [];

		// The PATCH response is a long-running Operation. If it's already
		// done (common for small, fast deploys) use it directly. Otherwise
		// do ONE bounded poll loop (at most $maxRetries short-interval
		// checks) rather than waiting indefinitely — a real production
		// version would hand this off to a longer-lived polling job instead
		// of blocking a WP-CLI invocation for however long a Cloud Run
		// rollout actually takes.
		if ( ! $operationDone && '' !== $operationName ) {
			for ( $poll = 0; $poll < $this->maxRetries; $poll++ ) {
				usleep( 500_000 );

				$opResult = $this->apiRequest( 'GET', self::API_BASE . '/' . ltrim( $operationName, '/' ) );

				if ( $opResult['success'] && ! empty( $opResult['data']['done'] ) ) {
					$operationDone  = true;
					$operationReply = $opResult['data']['response'] ?? [];
					$messages[]     = sprintf( 'Deploy operation completed after %d additional poll(s).', $poll + 1 );
					break;
				}
			}

			if ( ! $operationDone ) {
				$messages[] = sprintf(
					'Deploy operation for %s was still running after %d bounded poll(s); check the Cloud Run console for final status. A production version of this provisioner should poll longer via a background job rather than blocking here.',
					$serviceName,
					$this->maxRetries
				);
			}
		}

		if ( ! empty( $operationReply['uri'] ) ) {
			$data['serviceUrl'] = $operationReply['uri'];
		} elseif ( ! empty( $result['data']['uri'] ) ) {
			// Some responses return the Service resource directly rather
			// than wrapping it in an Operation (e.g. certain no-op updates).
			$data['serviceUrl'] = $result['data']['uri'];
		}

		return [
			'success'  => true,
			'messages' => $messages,
			'errors'   => $errors,
			'data'     => $data,
		];
	}

	/**
	 * Rollback: delete the Cloud Run service.
	 *
	 * @param array<string, mixed> $config Config matching provision() (needs serviceName).
	 * @return array{success: bool, messages: array<int, string>}
	 */
	public function rollback( array $config = [] ): array {
		$serviceName = $config['serviceName'] ?? '';

		if ( '' === $serviceName ) {
			return [ 'success' => false, 'messages' => [ 'No serviceName provided for rollback.' ] ];
		}

		$serviceUrl = sprintf( '%s/projects/%s/locations/%s/services/%s', self::API_BASE, $this->projectId, $this->region, $serviceName );
		$result     = $this->apiRequest( 'DELETE', $serviceUrl );

		// A 404 here means the service is already gone — rollback is
		// idempotent, so that's success, not failure.
		if ( ! $result['success'] && 404 !== $result['status'] ) {
			return [
				'success'  => false,
				'messages' => [ sprintf( 'Failed to delete Cloud Run service %s (HTTP %d): %s', $serviceName, $result['status'], $result['error'] ) ],
			];
		}

		return [ 'success' => true, 'messages' => [ sprintf( 'Cloud Run service %s removed.', $serviceName ) ] ];
	}

	/**
	 * Get the name.
	 *
	 * @return string
	 */
	public function getName(): string {
		return 'GCP Cloud Run Provisioner';
	}

	/**
	 * Get the description.
	 *
	 * @return string
	 */
	public function getDescription(): string {
		return 'Deploys and manages containerized services on Google Cloud Run via the Cloud Run Admin API v2.';
	}

	/**
	 * Check if a Cloud Run service already exists.
	 *
	 * @param string $serviceName The service name to check.
	 * @return bool|null True if it exists, false if confirmed not to exist
	 *                    (404), null if the check itself failed (network
	 *                    error, 401/403/429/5xx) and existence is unknown.
	 */
	private function serviceExists( string $serviceName ): ?bool {
		$serviceUrl = sprintf( '%s/projects/%s/locations/%s/services/%s', self::API_BASE, $this->projectId, $this->region, $serviceName );
		$result     = $this->apiRequest( 'GET', $serviceUrl );

		if ( $result['success'] ) {
			return true;
		}

		if ( 404 === $result['status'] ) {
			return false;
		}

		return null;
	}

	/**
	 * Get a cached (or freshly minted) OAuth2 bearer token for the service
	 * account, using the RFC 7523 JWT Bearer flow: a self-signed RS256 JWT
	 * is exchanged for an access token at Google's token endpoint. No
	 * external Google API client library is used, matching this codebase's
	 * "plain HTTP + wpdb" convention.
	 *
	 * @return string Bearer access token.
	 * @throws \RuntimeException If the private key can't be parsed/used to
	 *                           sign, or the token exchange fails.
	 */
	private function getAccessToken(): string {
		if ( null !== $this->accessToken && time() < $this->tokenExpiresAt ) {
			return $this->accessToken;
		}

		$assertion = $this->buildSignedJwt();

		$response = wp_remote_request( self::TOKEN_ENDPOINT, [
			'method'  => 'POST',
			'timeout' => $this->timeout,
			'headers' => [ 'Content-Type' => 'application/x-www-form-urlencoded' ],
			'body'    => [
				'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
				'assertion'  => $assertion,
			],
		] );

		if ( is_wp_error( $response ) ) {
			throw new \RuntimeException( sprintf( 'Network error obtaining GCP access token: %s', $response->get_error_message() ) );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = wp_remote_retrieve_body( $response );
		$decoded = '' !== $body ? json_decode( $body, true ) : [];
		$decoded = is_array( $decoded ) ? $decoded : [];

		if ( 200 !== $status || empty( $decoded['access_token'] ) ) {
			throw new \RuntimeException( sprintf(
				'GCP OAuth2 token exchange failed (HTTP %d): %s',
				$status,
				$decoded['error_description'] ?? $decoded['error'] ?? 'unknown error'
			) );
		}

		$this->accessToken   = (string) $decoded['access_token'];
		// 60s safety buffer so the token isn't used right as it expires.
		$this->tokenExpiresAt = time() + max( 0, (int) ( $decoded['expires_in'] ?? 3600 ) - 60 );

		return $this->accessToken;
	}

	/**
	 * Build and sign a self-contained JWT assertion for the service account.
	 *
	 * @return string The signed JWT (header.claims.signature, base64url-encoded).
	 * @throws \RuntimeException If the private key can't be parsed or signing fails.
	 */
	private function buildSignedJwt(): string {
		$now = time();

		$header = [
			'alg' => 'RS256',
			'typ' => 'JWT',
		];

		$claims = [
			'iss'   => $this->serviceAccountEmail,
			'scope' => 'https://www.googleapis.com/auth/cloud-platform',
			'aud'   => self::TOKEN_ENDPOINT,
			'exp'   => $now + 3600,
			'iat'   => $now,
		];

		$segments = [
			$this->base64UrlEncode( (string) wp_json_encode( $header ) ),
			$this->base64UrlEncode( (string) wp_json_encode( $claims ) ),
		];

		$signingInput = implode( '.', $segments );

		$privateKey = openssl_pkey_get_private( $this->serviceAccountPrivateKey );

		if ( false === $privateKey ) {
			throw new \RuntimeException( 'GCP service account private key could not be parsed by OpenSSL.' );
		}

		$signature = '';
		$signed    = openssl_sign( $signingInput, $signature, $privateKey, OPENSSL_ALGO_SHA256 );

		if ( ! $signed ) {
			throw new \RuntimeException( 'Failed to sign GCP JWT assertion with the service account private key.' );
		}

		$segments[] = $this->base64UrlEncode( $signature );

		return implode( '.', $segments );
	}

	/**
	 * Base64url-encode (no padding) a string, per RFC 7515.
	 *
	 * @param string $data Raw data to encode.
	 * @return string
	 */
	private function base64UrlEncode( string $data ): string {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' );
	}

	/**
	 * Make an authenticated HTTP request to the Cloud Run Admin API.
	 *
	 * Mirrors CloudPanelProvisioner::apiRequest()'s retry/backoff loop:
	 * network/timeout failures, 401/403 (bad/expired credentials), 404
	 * (resource doesn't exist — used by serviceExists()), 429 (retried
	 * with backoff, honoring Retry-After), and 5xx (retried with backoff)
	 * are all distinguished explicitly rather than collapsed into a single
	 * boolean.
	 *
	 * @param string     $method HTTP method (GET, PATCH, DELETE, etc.).
	 * @param string     $url    Full request URL.
	 * @param array|null $data   Optional request body data.
	 * @return array{success: bool, status: int, data: ?array, error: ?string}
	 */
	private function apiRequest( string $method, string $url, ?array $data = null ): array {
		try {
			$token = $this->getAccessToken();
		} catch ( \RuntimeException $e ) {
			return [
				'success' => false,
				'status'  => 0,
				'data'    => null,
				'error'   => $e->getMessage(),
			];
		}

		$args = [
			'method'  => $method,
			'timeout' => $this->timeout,
			'headers' => [
				'Authorization' => 'Bearer ' . $token,
				'Content-Type'  => 'application/json',
				'Accept'        => 'application/json',
			],
		];

		if ( null !== $data && in_array( $method, [ 'POST', 'PUT', 'PATCH' ], true ) ) {
			$args['body'] = wp_json_encode( $data );
		}

		$result = $this->requestWithRetry( $url, function ( string $url ) use ( $args ): array|\WP_Error {
			return wp_remote_request( $url, $args );
		} );

		if ( ! $result['success'] ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG && 0 === $result['status'] ) {
				error_log( sprintf( 'GCP Cloud Run API network error: %s [%s %s]', $result['error'], $method, $url ) );
			}

			$status = $result['status'];

			if ( 401 === $status || 403 === $status ) {
				return [
					'success' => false,
					'status'  => $status,
					'data'    => $result['data'],
					'error'   => sprintf( 'GCP Cloud Run API authentication failed (HTTP %d) — check the service account credentials and IAM permissions.', $status ),
				];
			}

			if ( 404 === $status ) {
				return [ 'success' => false, 'status' => 404, 'data' => $result['data'], 'error' => 'Resource not found.' ];
			}

			if ( $status >= 400 ) {
				return [
					'success' => false,
					'status'  => $status,
					'data'    => $result['data'],
					'error'   => is_array( $result['data'] ) && isset( $result['data']['error']['message'] )
						? (string) $result['data']['error']['message']
						: $result['error'],
				];
			}
		}

		return [ 'success' => true, 'status' => $result['status'], 'data' => $result['data'] ?? [], 'error' => null ];
	}
}
