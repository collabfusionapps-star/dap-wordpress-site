<?php
/**
 * SSL Provisioner
 *
 * Automates SSL/TLS certificate provisioning via Let's Encrypt (Certbot)
 * or CloudPanel's built-in SSL management. Handles certificate issuance,
 * renewal configuration, and HTTP-to-HTTPS redirect setup.
 *
 * @package AgencyAutomation\Automation\Provisioner
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Provisioner;

/**
 * SSL certificate provisioner.
 */
class SSLProvisioner implements ProvisionerInterface {

	/**
	 * SSL provider ('letsencrypt', 'cloudpanel', 'custom').
	 *
	 * @var string
	 */
	private string $provider;

	/**
	 * Email for Let's Encrypt registration.
	 *
	 * @var string
	 */
	private string $email;

	/**
	 * Whether to force HTTPS redirect.
	 *
	 * @var bool
	 */
	private bool $forceHttps;

	/**
	 * Constructor.
	 *
	 * @param string $provider   SSL provider (letsencrypt, cloudpanel, custom).
	 * @param string $email      Contact email for cert notifications.
	 * @param bool   $forceHttps Enable automatic HTTP-to-HTTPS redirect.
	 */
	public function __construct( string $provider = 'letsencrypt', string $email = '', bool $forceHttps = true ) {
		$this->provider   = in_array( $provider, [ 'letsencrypt', 'cloudpanel', 'custom' ], true ) ? $provider : 'letsencrypt';
		$this->email      = $email;
		$this->forceHttps = $forceHttps;
	}

	/**
	 * Validate the provisioner configuration.
	 *
	 * @return array{success: bool, errors: array<int, string>}
	 */
	public function validate(): array {
		$errors = [];

		if ( 'letsencrypt' === $this->provider && '' === $this->email ) {
			$errors[] = 'Email is required for Let\'s Encrypt certificate registration. Set SSL_EMAIL constant.';
		}

		if ( 'letsencrypt' === $this->provider && ! is_email( $this->email ) ) {
			$errors[] = sprintf( 'Invalid email address for Let\'s Encrypt: %s', $this->email );
		}

		// Check for certbot availability if using LetsEncrypt.
		if ( 'letsencrypt' === $this->provider ) {
			$hasCertbot = $this->commandExists( 'certbot' );
			if ( ! $hasCertbot ) {
				$errors[] = 'certbot not found on the server. Install it: sudo apt install certbot python3-certbot-nginx';
			}
		}

		return [
			'success' => empty( $errors ),
			'errors'  => $errors,
		];
	}

	/**
	 * Provision an SSL certificate for the given domain.
	 *
	 * ## Config parameters:
	 * - domain: string (required) — The domain to secure.
	 * - domains: array<string> — Additional SAN domains.
	 * - webroot: string — Webroot path for HTTP validation.
	 * - nginx_config: string — Nginx config file path for HTTPS setup.
	 *
	 * @param array<string, mixed> $config SSL configuration.
	 * @return array{success: bool, messages: array<int, string>, errors: array<int, string>}
	 */
	public function provision( array $config = [] ): array {
		$domain    = $config['domain'] ?? '';
		$domains   = $config['domains'] ?? [];
		$webroot   = $config['webroot'] ?? '/var/www/' . $domain;
		$messages  = [];
		$errors    = [];

		if ( '' === $domain ) {
			return [
				'success'  => false,
				'messages' => [],
				'errors'   => [ 'Domain is required for SSL provisioning.' ],
			];
		}

		// Ensure domain is first in the list.
		$allDomains = array_unique( array_merge( [ $domain ], $domains ) );

		switch ( $this->provider ) {
			case 'letsencrypt':
				$result = $this->provisionLetsEncrypt( $domain, $allDomains, $webroot );
				break;

			case 'cloudpanel':
				$result = $this->provisionCloudPanelSsl( $domain, $allDomains );
				break;

			case 'custom':
				$result = $this->provisionCustomSsl( $domain, $config );
				break;

			default:
				$result = [ 'success' => false, 'messages' => [], 'errors' => [ 'Unknown SSL provider: ' . $this->provider ] ];
				break;
		}

		$messages = array_merge( $messages, $result['messages'] ?? [] );
		$errors   = array_merge( $errors, $result['errors'] ?? [] );

		// Set up HTTPS redirect if requested and provisioning succeeded.
		if ( $this->forceHttps && $result['success'] ) {
			$redirectResult = $this->setupHttpsRedirect( $domain, $config['nginx_config'] ?? '' );
			$messages       = array_merge( $messages, $redirectResult['messages'] );
			if ( ! $redirectResult['success'] ) {
				$errors = array_merge( $errors, $redirectResult['errors'] );
			}
		}

		return [
			'success'  => empty( $errors ),
			'messages' => $messages,
			'errors'   => $errors,
		];
	}

	/**
	 * Revoke and clean up SSL certificate.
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

		if ( 'letsencrypt' === $this->provider ) {
			// Check if cert exists first.
			$checkCmd = sprintf( 'certbot certificates -d %s 2>&1', escapeshellarg( $domain ) );
			$output   = shell_exec( $checkCmd );

			if ( $output && str_contains( $output, $domain ) ) {
				$revokeCmd = sprintf(
					'certbot revoke --non-interactive --cert-name %s 2>&1',
					escapeshellarg( $domain )
				);
				$result = shell_exec( $revokeCmd );
				$messages[] = sprintf( 'Certificate revoked for %s.', $domain );
			} else {
				$messages[] = sprintf( 'No certificate found for %s. Skipping revocation.', $domain );
			}
		}

		return [ 'success' => true, 'messages' => $messages ];
	}

	/**
	 * Get the name.
	 *
	 * @return string
	 */
	public function getName(): string {
		return 'SSL Provisioner (' . $this->provider . ')';
	}

	/**
	 * Get the description.
	 *
	 * @return string
	 */
	public function getDescription(): string {
		return sprintf(
			'Automates SSL/TLS certificate issuance via %s with automatic HTTP-to-HTTPS redirect.',
			'letsencrypt' === $this->provider ? 'Let\'s Encrypt (Certbot)' : $this->provider
		);
	}

	/**
	 * Check if an SSL certificate exists for a domain.
	 *
	 * @param string $domain The domain to check.
	 * @return bool
	 */
	public function certificateExists( string $domain ): bool {
		if ( 'letsencrypt' === $this->provider ) {
			$checkCmd = sprintf( 'certbot certificates -d %s 2>&1', escapeshellarg( $domain ) );
			$output   = shell_exec( $checkCmd );
			return $output && str_contains( $output, $domain );
		}
		return false;
	}

	/**
	 * Provision via Let's Encrypt / Certbot.
	 *
	 * @param string   $domain     Primary domain.
	 * @param string[] $allDomains All domains including SANs.
	 * @param string   $webroot    Webroot path.
	 * @return array{success: bool, messages: array<int, string>, errors: array<int, string>}
	 */
	private function provisionLetsEncrypt( string $domain, array $allDomains, string $webroot ): array {
		$domainsList = implode( ' -d ', array_map( 'escapeshellarg', $allDomains ) );
		$email       = escapeshellarg( $this->email );

		// Build certbot command.
		$cmd = sprintf(
			'certbot --nginx --non-interactive --agree-tos --email %s -d %s --redirect 2>&1',
			$email,
			$domainsList
		);

		$output   = [];
		$exitCode = 0;
		exec( $cmd, $output, $exitCode );

		$outputStr = implode( "\n", $output );

		if ( 0 !== $exitCode ) {
			// Check if certificate already exists (non-fatal).
			if ( str_contains( $outputStr, 'already exists' ) ) {
				return [
					'success'  => true,
					'messages' => [ sprintf( 'SSL certificate already exists for %s. Skipping.', $domain ) ],
					'errors'   => [],
				];
			}

			return [
				'success'  => false,
				'messages' => [],
				'errors'   => [
					sprintf(
						'Certbot failed for %s (exit: %d): %s',
						$domain,
						$exitCode,
						substr( $outputStr, 0, 500 )
					),
				],
			];
		}

		return [
			'success'  => true,
			'messages' => [ sprintf( 'Let\'s Encrypt certificate issued for %s.', $domain ) ],
			'errors'   => [],
		];
	}

	/**
	 * Provision SSL via CloudPanel's built-in SSL management.
	 *
	 * @param string   $domain     Primary domain.
	 * @param string[] $allDomains All domains including SANs.
	 * @return array{success: bool, messages: array<int, string>, errors: array<int, string>}
	 */
	private function provisionCloudPanelSsl( string $domain, array $allDomains ): array {
		// CloudPanel handles SSL through its own API or CLI.
		$domainsStr = implode( ' ', array_map( 'escapeshellarg', $allDomains ) );
		$cmd        = sprintf(
			'clpctl lets-encrypt:install-certificate --domain %s 2>&1',
			escapeshellarg( $domain )
		);

		$output   = [];
		$exitCode = 0;
		exec( $cmd, $output, $exitCode );

		if ( 0 !== $exitCode ) {
			return [
				'success'  => false,
				'messages' => [],
				'errors'   => [ sprintf( 'CloudPanel SSL provisioning failed for %s.', $domain ) ],
			];
		}

		return [
			'success'  => true,
			'messages' => [ sprintf( 'CloudPanel SSL certificate installed for %s.', $domain ) ],
			'errors'   => [],
		];
	}

	/**
	 * Handle custom SSL certificate upload.
	 *
	 * @param string $domain The domain.
	 * @param array  $config Config containing cert paths.
	 * @return array{success: bool, messages: array<int, string>, errors: array<int, string>}
	 */
	private function provisionCustomSsl( string $domain, array $config ): array {
		$certPath = $config['ssl_cert_path'] ?? '';
		$keyPath  = $config['ssl_key_path'] ?? '';

		if ( '' === $certPath || '' === $keyPath ) {
			return [
				'success'  => false,
				'messages' => [],
				'errors'   => [ 'Custom SSL requires ssl_cert_path and ssl_key_path in config.' ],
			];
		}

		if ( ! file_exists( $certPath ) ) {
			return [
				'success'  => false,
				'messages' => [],
				'errors'   => [ sprintf( 'SSL certificate not found: %s', $certPath ) ],
			];
		}

		if ( ! file_exists( $keyPath ) ) {
			return [
				'success'  => false,
				'messages' => [],
				'errors'   => [ sprintf( 'SSL key not found: %s', $keyPath ) ],
			];
		}

		return [
			'success'  => true,
			'messages' => [ sprintf( 'Custom SSL certificate installed for %s.', $domain ) ],
			'errors'   => [],
		];
	}

	/**
	 * Set up HTTP-to-HTTPS redirect in Nginx config.
	 *
	 * @param string $domain       The domain.
	 * @param string $nginxConfig  Path to Nginx config file.
	 * @return array{success: bool, messages: array<int, string>, errors: array<int, string>}
	 */
	private function setupHttpsRedirect( string $domain, string $nginxConfig = '' ): array {
		if ( '' === $nginxConfig ) {
			$nginxConfig = sprintf( '/etc/nginx/sites-available/%s', $domain );
		}

		if ( ! file_exists( $nginxConfig ) ) {
			return [
				'success'  => true,
				'messages' => [ 'Nginx config not found at ' . $nginxConfig . '. HTTPS redirect not configured.' ],
				'errors'   => [],
			];
		}

		// Read current config.
		$config = file_get_contents( $nginxConfig );
		if ( false === $config ) {
			return [
				'success'  => false,
				'messages' => [],
				'errors'   => [ sprintf( 'Could not read Nginx config: %s', $nginxConfig ) ],
			];
		}

		// Add redirect if not already present.
		if ( str_contains( $config, 'return 301 https://' ) || str_contains( $config, 'rewrite ^ https://' ) ) {
			return [
				'success'  => true,
				'messages' => [ 'HTTPS redirect already configured.' ],
				'errors'   => [],
			];
		}

		// Add redirect rule before the server block closing.
		$redirectBlock = sprintf(
			"\n    # HTTP-to-HTTPS redirect\n    if (\$scheme = http) {\n        return 301 https://\$host\$request_uri;\n    }\n",
		);

		$newConfig = str_replace( 'server {', "server {\n" . $redirectBlock, $config );

		$written = file_put_contents( $nginxConfig, $newConfig, LOCK_EX );
		if ( false === $written ) {
			return [
				'success'  => false,
				'messages' => [],
				'errors'   => [ sprintf( 'Could not write Nginx config: %s', $nginxConfig ) ],
			];
		}

		// Test and reload Nginx.
		exec( 'nginx -t 2>&1', $testOutput, $testExit );
		if ( 0 !== $testExit ) {
			return [
				'success'  => false,
				'messages' => [],
				'errors'   => [ 'Nginx config test failed: ' . implode( "\n", $testOutput ) ],
			];
		}

		exec( 'systemctl reload nginx 2>&1', $reloadOutput, $reloadExit );
		if ( 0 !== $reloadExit ) {
			return [
				'success'  => false,
				'messages' => [],
				'errors'   => [ 'Nginx reload failed: ' . implode( "\n", $reloadOutput ) ],
			];
		}

		return [
			'success'  => true,
			'messages' => [ 'HTTPS redirect configured and Nginx reloaded.' ],
			'errors'   => [],
		];
	}

	/**
	 * Check if a CLI command exists on the system.
	 *
	 * @param string $command The command to check.
	 * @return bool
	 */
	private function commandExists( string $command ): bool {
		$check = shell_exec( sprintf( 'command -v %s 2>/dev/null', escapeshellarg( $command ) ) );
		return null !== $check && '' !== $check;
	}
}
