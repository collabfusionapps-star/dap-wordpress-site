<?php
/**
 * Site Provision Command
 *
 * Provisions server infrastructure for a WordPress site via CloudPanel.
 * Can be used standalone or as part of the full site generation pipeline.
 *
 * ## USAGE
 *
 *     wp ai provision <domain> [--php=<version>] [--ssl] [--db-only]
 *
 * @package AgencyAutomation\Automation\Command
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Command;

use AgencyAutomation\Automation\Provisioner\CloudPanelProvisioner;
use AgencyAutomation\Automation\Provisioner\DatabaseProvisioner;
use AgencyAutomation\Automation\Provisioner\SSLProvisioner;

// Prevent direct access.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

/**
 * Provisions server infrastructure for WordPress sites.
 */
class SiteProvisionCommand {

	/**
	 * Provision server infrastructure for a new site.
	 *
	 * Creates the vhost, database, and optionally sets up SSL.
	 *
	 * ## OPTIONS
	 *
	 * <domain>
	 * : The domain to provision (e.g., example.com).
	 *
	 * [--php=<version>]
	 * : PHP version for the site. Default: 8.2.
	 *
	 * [--mysql=<version>]
	 * : MySQL version. Default: 8.0.
	 *
	 * [--ssl]
	 * : Also provision SSL certificate via Let's Encrypt.
	 *
	 * [--ssl-email=<email>]
	 * : Email for SSL registration.
	 *
	 * [--db-only]
	 * : Only create the database, skip vhost creation.
	 *
	 * [--skip-db]
	 * : Skip database creation.
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp ai provision example.com
	 *     wp ai provision example.com --ssl --ssl-email=admin@example.com
	 *     wp ai provision example.com --php=8.3 --mysql=8.0 --ssl
	 */
	public function __invoke( array $args, array $assoc_args ): void {
		$domain   = $args[0] ?? '';
		$format   = $assoc_args['format'] ?? 'table';
		$phpVer   = $assoc_args['php'] ?? '8.2';
		$mysqlVer = $assoc_args['mysql'] ?? '8.0';
		$dbOnly   = isset( $assoc_args['db-only'] );
		$skipDb   = isset( $assoc_args['skip-db'] );
		$ssl      = isset( $assoc_args['ssl'] );
		$sslEmail = $assoc_args['ssl-email'] ?? 'admin@' . $domain;

		if ( '' === $domain ) {
			\WP_CLI::error( 'A domain is required.' );
		}

		$domain = preg_replace( '#^https?://#', '', $domain );
		$domain = preg_replace( '#/.*$#', '', $domain );

		$startTime = microtime( true );
		$results   = [];
		$errors    = [];

		// CloudPanel provisioning.
		if ( ! $dbOnly ) {
			\WP_CLI::log( sprintf( 'Creating site for %s (PHP %s, MySQL %s)...', $domain, $phpVer, $mysqlVer ) );

			$cpConfig    = $this->getConfigValue( 'cloudpanel', [] );
			$provisioner = new CloudPanelProvisioner(
				$cpConfig['api_url'] ?? '',
				$cpConfig['api_key'] ?? '',
				$cpConfig['api_timeout'] ?? 60
			);

			$validation = $provisioner->validate();
			if ( ! $validation['success'] ) {
				foreach ( $validation['errors'] as $error ) {
					\WP_CLI::warning( sprintf( 'CloudPanel not fully configured: %s', $error ) );
				}
				\WP_CLI::confirm( 'CloudPanel is not fully configured. Continue anyway?' );
			}

			if ( $provisioner->domainExists( $domain ) ) {
				\WP_CLI::log( sprintf( '  Domain %s already exists. Skipping.', $domain ) );
				$results['vhost'] = 'already_exists';
			} else {
				$result = $provisioner->provision( [
					'domain'     => $domain,
					'php_version' => $phpVer,
					'mysql_version' => $mysqlVer,
				] );

				foreach ( $result['messages'] as $msg ) {
					\WP_CLI::log( sprintf( '  %s', $msg ) );
				}
				if ( ! $result['success'] ) {
					$errors = array_merge( $errors, $result['errors'] );
				}
				$results['vhost'] = $result['success'] ? 'created' : 'failed';
			}
		}

		// Database creation.
		if ( ! $skipDb ) {
			\WP_CLI::log( 'Setting up database...' );

			$dbConfig   = $this->getConfigValue( 'db', [] );
			$dbName     = str_replace( [ '.', '-' ], '_', $domain ) . '_wp';
			$dbUser     = str_replace( [ '.', '-' ], '_', $domain ) . '_user';

			$dbProvisioner = new DatabaseProvisioner(
				$dbConfig['host'] ?? 'localhost',
				$dbConfig['admin_user'] ?? 'root',
				$dbConfig['admin_pass'] ?? ''
			);

			$validation = $dbProvisioner->validate();
			if ( $validation['success'] ) {
				$result = $dbProvisioner->provision( [
					'db_name' => $dbName,
					'db_user' => $dbUser,
				] );

				foreach ( $result['messages'] as $msg ) {
					\WP_CLI::log( sprintf( '  %s', $msg ) );
				}
				if ( ! empty( $result['errors'] ) ) {
					$errors = array_merge( $errors, $result['errors'] );
				}

				$results['database'] = $result['data'] ?? [];
			} else {
				foreach ( $validation['errors'] as $error ) {
					\WP_CLI::warning( 'Database: ' . $error );
				}
			}
		}

		// SSL.
		if ( $ssl ) {
			\WP_CLI::log( 'Provisioning SSL certificate...' );

			$sslProvisioner = new SSLProvisioner( 'letsencrypt', $sslEmail, true );
			$validation     = $sslProvisioner->validate();

			if ( $validation['success'] ) {
				$result = $sslProvisioner->provision( [ 'domain' => $domain ] );
				foreach ( $result['messages'] as $msg ) {
					\WP_CLI::log( sprintf( '  %s', $msg ) );
				}
				$results['ssl'] = $result['success'] ? 'provisioned' : 'failed';
				if ( ! empty( $result['errors'] ) ) {
					$errors = array_merge( $errors, $result['errors'] );
				}
			} else {
				foreach ( $validation['errors'] as $error ) {
					\WP_CLI::warning( 'SSL: ' . $error );
				}
			}
		}

		$elapsed = round( microtime( true ) - $startTime, 2 );

		// Output.
		\WP_CLI::log( '' );
		if ( empty( $errors ) ) {
			\WP_CLI::success( sprintf( 'Provisioning complete for %s (%.1fs)', $domain, $elapsed ) );
		} else {
			\WP_CLI::warning( 'Provisioning completed with errors.' );
		}

		if ( 'json' === $format ) {
			\WP_CLI::line( json_encode( [
				'domain'   => $domain,
				'results'  => $results,
				'errors'   => $errors,
				'duration' => $elapsed,
			], JSON_PRETTY_PRINT ) );
		}
	}

	/**
	 * Get a value from the automation config.
	 *
	 * @param string $key     Config key.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	private function getConfigValue( string $key, $default = null ) {
		$configFile = dirname( __DIR__, 3 ) . '/config/automation.php';
		if ( file_exists( $configFile ) ) {
			$config = require $configFile;
			return $config[ $key ] ?? $default;
		}
		return $default;
	}
}
