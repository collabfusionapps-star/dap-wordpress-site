<?php
/**
 * CloudPanel Provisioner
 *
 * Manages WordPress site creation on CloudPanel-managed servers via
 * CloudPanel's REST API. Handles vhost creation, PHP-FPM pool setup,
 * database creation, user management, and SSL certificate issuance.
 *
 * @package AgencyAutomation\Automation\Provisioner
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Provisioner;

use AgencyAutomation\Automation\Http\RetryableRequestTrait;

/**
 * Provisioner for CloudPanel server management.
 */
class CloudPanelProvisioner implements ProvisionerInterface {
	use RetryableRequestTrait;

	/**
	 * CloudPanel API base URL.
	 *
	 * @var string
	 */
	private string $apiUrl;

	/**
	 * CloudPanel API key.
	 *
	 * @var string
	 */
	private string $apiKey;

	/**
	 * HTTP request timeout in seconds.
	 *
	 * @var int
	 */
	private int $timeout;

	/**
	 * Retries for 429/5xx responses before giving up.
	 *
	 * @var int
	 */
	private int $maxRetries;

	/**
	 * Constructor.
	 *
	 * @param string $apiUrl     CloudPanel API base URL.
	 * @param string $apiKey     CloudPanel API key.
	 * @param int    $timeout    Request timeout in seconds.
	 * @param int    $maxRetries Retries for 429/5xx responses (exponential backoff).
	 */
	public function __construct( string $apiUrl = '', string $apiKey = '', int $timeout = 60, int $maxRetries = 3 ) {
		$this->apiUrl     = rtrim( $apiUrl, '/' );
		$this->apiKey     = $apiKey;
		$this->timeout    = $timeout;
		$this->maxRetries = $maxRetries;
	}

	/**
	 * Validate the provisioner configuration.
	 *
	 * @return array{success: bool, errors: array<int, string>}
	 */
	public function validate(): array {
		$errors = [];

		if ( '' === $this->apiUrl ) {
			$errors[] = 'CloudPanel API URL is not configured. Set CLOUDPANEL_API_URL constant or config value.';
		} elseif ( ! filter_var( $this->apiUrl, FILTER_VALIDATE_URL ) ) {
			$errors[] = 'CloudPanel API URL is invalid: ' . $this->apiUrl;
		}

		if ( '' === $this->apiKey ) {
			$errors[] = 'CloudPanel API key is not configured. Set CLOUDPANEL_API_KEY constant or config value.';
		}

		return [
			'success' => empty( $errors ),
			'errors'  => $errors,
		];
	}

	/**
	 * Create a new WordPress site on CloudPanel.
	 *
	 * ## Config parameters:
	 * - domain: string (required) — The domain for the new site.
	 * - php_version: string (default: '8.2') — PHP version.
	 * - mysql_version: string (default: '8.0') — MySQL version.
	 * - admin_email: string — Site admin email.
	 * - site_name: string — WordPress site title.
	 * - user_id: int — CloudPanel user ID (default: 1).
	 *
	 * @param array<string, mixed> $config Site creation configuration.
	 * @return array{success: bool, messages: array<int, string>, errors: array<int, string>, data?: array}
	 */
	public function provision( array $config = [] ): array {
		$domain      = $config['domain'] ?? '';
		$phpVersion  = $config['php_version'] ?? '8.2';
		$mysqlVersion = $config['mysql_version'] ?? '8.0';
		$adminEmail  = $config['admin_email'] ?? 'admin@example.com';
		$siteName    = $config['site_name'] ?? 'New WordPress Site';
		$userId      = $config['user_id'] ?? 1;

		if ( '' === $domain ) {
			return [
				'success'  => false,
				'messages' => [],
				'errors'   => [ 'Domain is required for site creation.' ],
			];
		}

		$messages = [];
		$errors   = [];

		// Idempotency check: don't attempt to create a site that already
		// exists. domainExists() returns null when the check itself
		// couldn't be answered (network/5xx) — treated as "unknown", not
		// "doesn't exist", so we abort rather than risk a duplicate.
		$exists = $this->domainExists( $domain );

		if ( null === $exists ) {
			$errors[] = sprintf( 'Could not verify whether %s already exists before provisioning; aborting rather than risk a duplicate site.', $domain );
			return [ 'success' => false, 'messages' => $messages, 'errors' => $errors ];
		}

		if ( true === $exists ) {
			$messages[] = sprintf( 'Site for %s already exists — skipping creation (idempotent no-op).', $domain );
			return [
				'success'  => true,
				'messages' => $messages,
				'errors'   => $errors,
				'data'     => [ 'domain' => $domain, 'already_existed' => true ],
			];
		}

		// 1. Create the vhost / site on CloudPanel.
		$messages[] = sprintf( 'Creating site for domain %s...', $domain );

		$result = $this->apiRequest( 'POST', '/api/v1/sites', [
			'domain'        => $domain,
			'phpVersion'    => $phpVersion,
			'mysqlVersion'  => $mysqlVersion,
			'adminEmail'    => $adminEmail,
			'siteName'      => $siteName,
			'user_id'       => $userId,
			'type'          => 'wordpress',
		] );

		if ( ! $result['success'] ) {
			$errors[] = sprintf( 'Failed to create site for %s (HTTP %d): %s', $domain, $result['status'], $result['error'] );
			return [ 'success' => false, 'messages' => $messages, 'errors' => $errors ];
		}

		$siteId    = $result['data']['site_id'] ?? '';
		$messages[] = sprintf( 'Site created successfully (ID: %s).', $siteId );

		// 2. Create the MySQL database if CloudPanel didn't auto-create it.
		if ( ! empty( $config['create_database'] ) ) {
			$dbName  = $config['db_name'] ?? str_replace( [ '.', '-' ], '_', $domain ) . '_wp';
			$dbUser  = $config['db_user'] ?? str_replace( [ '.', '-' ], '_', $domain ) . '_user';
			$dbPass  = $config['db_pass'] ?? $this->generatePassword();

			$messages[] = 'Creating database...';
			$dbResult   = $this->apiRequest( 'POST', '/api/v1/databases', [
				'site_id'   => $siteId,
				'db_name'   => $dbName,
				'db_user'   => $dbUser,
				'db_pass'   => $dbPass,
			] );

			if ( ! $dbResult['success'] ) {
				$errors[] = sprintf( 'Database creation failed (HTTP %d): %s', $dbResult['status'], $dbResult['error'] );
			} else {
				$messages[] = sprintf( 'Database %s created with user %s.', $dbName, $dbUser );
			}
		}

		return [
			'success'  => empty( $errors ),
			'messages' => $messages,
			'errors'   => $errors,
			'data'     => [
				'site_id'  => $siteId,
				'domain'   => $domain,
			],
		];
	}

	/**
	 * Rollback: delete the site from CloudPanel.
	 *
	 * @param array<string, mixed> $config Config matching provision().
	 * @return array{success: bool, messages: array<int, string>}
	 */
	public function rollback( array $config = [] ): array {
		$domain   = $config['domain'] ?? '';
		$messages = [];

		if ( '' === $domain ) {
			return [ 'success' => false, 'messages' => [ 'No domain provided for rollback.' ] ];
		}

		$result = $this->apiRequest( 'DELETE', sprintf( '/api/v1/sites/%s', $domain ) );

		// A 404 here means the site is already gone — rollback is
		// idempotent, so that's success, not failure.
		if ( ! $result['success'] && 404 !== $result['status'] ) {
			return [ 'success' => false, 'messages' => [ sprintf( 'Failed to delete site %s (HTTP %d): %s', $domain, $result['status'], $result['error'] ) ] ];
		}

		$messages[] = sprintf( 'Site %s removed from CloudPanel.', $domain );
		return [ 'success' => true, 'messages' => $messages ];
	}

	/**
	 * Get the name.
	 *
	 * @return string
	 */
	public function getName(): string {
		return 'CloudPanel Provisioner';
	}

	/**
	 * Get the description.
	 *
	 * @return string
	 */
	public function getDescription(): string {
		return 'Creates and manages WordPress sites on CloudPanel-managed servers via the CloudPanel REST API.';
	}

	/**
	 * Check if a domain already exists on the server.
	 *
	 * @param string $domain The domain to check.
	 * @return bool|null True if it exists, false if confirmed not to exist
	 *                    (404), null if the check itself failed (network
	 *                    error, 401/403/429/5xx) and existence is unknown.
	 */
	public function domainExists( string $domain ): ?bool {
		$result = $this->apiRequest( 'GET', sprintf( '/api/v1/sites/%s', $domain ) );

		if ( $result['success'] ) {
			return true;
		}

		if ( 404 === $result['status'] ) {
			return false;
		}

		return null;
	}

	/**
	 * Make an HTTP request to the CloudPanel API.
	 *
	 * Explicitly distinguishes the failure modes that matter for a
	 * provisioning API: network/timeout failures, 401/403 (bad API key),
	 * 404 (resource doesn't exist — used by domainExists()), 429 (retried
	 * with backoff, honoring Retry-After), and 5xx (retried with backoff).
	 * A caller that only checks "was $result null" can't tell a rate limit
	 * from a bad domain from a dead server; this returns enough to tell
	 * them apart.
	 *
	 * @param string     $method   HTTP method (GET, POST, DELETE, etc.).
	 * @param string     $endpoint API endpoint path.
	 * @param array|null $data     Optional request body data.
	 * @return array{success: bool, status: int, data: ?array, error: ?string}
	 */
	private function apiRequest( string $method, string $endpoint, ?array $data = null ): array {
		if ( '' === $this->apiUrl || '' === $this->apiKey ) {
			return [
				'success' => false,
				'status'  => 0,
				'data'    => null,
				'error'   => 'CloudPanel API URL or key is not configured.',
			];
		}

		$url  = $this->apiUrl . $endpoint;
		$args = [
			'method'  => $method,
			'timeout' => $this->timeout,
			'headers' => [
				'Authorization' => 'Bearer ' . $this->apiKey,
				'Content-Type'  => 'application/json',
				'Accept'        => 'application/json',
			],
		];

		if ( null !== $data && in_array( $method, [ 'POST', 'PUT', 'PATCH' ], true ) ) {
			$args['body'] = wp_json_encode( $data );
		}

		$result = $this->requestWithRetry( $url, function ( string $url ) use ( $args, $method, $endpoint ): array|\WP_Error {
			$response = wp_remote_request( $url, $args );
			if ( is_wp_error( $response ) && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( sprintf(
					'CloudPanel API request failed: %s [%s %s]',
					$response->get_error_message(),
					$method,
					$endpoint
				) );
			}
			return $response;
		} );

		if ( ! $result['success'] ) {
			$status = $result['status'];

			if ( 401 === $status || 403 === $status ) {
				return [
					'success' => false, 'status' => $status, 'data' => $result['data'],
					'error'   => sprintf( 'CloudPanel API authentication failed (HTTP %d) — check the API key.', $status ),
				];
			}
			if ( 404 === $status ) {
				return [ 'success' => false, 'status' => 404, 'data' => $result['data'], 'error' => 'Resource not found.' ];
			}
			if ( $status >= 400 ) {
				return [
					'success' => false, 'status' => $status, 'data' => $result['data'],
					'error'   => is_array( $result['data'] ) && isset( $result['data']['error'] )
						? (string) $result['data']['error']
						: $result['error'],
				];
			}
			return $result;
		}

		return [ 'success' => true, 'status' => $result['status'], 'data' => $result['data'] ?? [], 'error' => null ];
	}

	/**
	 * Generate a random password.
	 *
	 * @param int $length Password length.
	 * @return string
	 */
	private function generatePassword( int $length = 24 ): string {
		$chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*()-_=+';
		$password = '';
		$max = strlen( $chars ) - 1;
		for ( $i = 0; $i < $length; $i++ ) {
			$password .= $chars[ random_int( 0, $max ) ];
		}
		return $password;
	}
}
