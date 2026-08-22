<?php
/**
 * Site Destroy Command
 *
 * Tears down a site by removing its server infrastructure, database,
 * SSL certificates, and cleaning up WordPress data. Used for site
 * deletion, rollback after failed deployments, and environment cleanup.
 *
 * ## USAGE
 *
 *     wp ai destroy <domain> [--yes] [--keep-db] [--keep-files]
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
 * Tears down and deletes WordPress sites.
 */
class SiteDestroyCommand {

	/**
	 * Destroy a site by removing its infrastructure and data.
	 *
	 * ## OPTIONS
	 *
	 * <domain>
	 * : The domain to destroy (e.g., example.com).
	 *
	 * [--yes]
	 * : Skip the confirmation prompt.
	 *
	 * [--keep-db]
	 * : Keep the database (remove only vhost and files).
	 *
	 * [--keep-files]
	 * : Keep the site files (remove only vhost and DB).
	 *
	 * [--ssl-revoke]
	 * : Also revoke SSL certificate.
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
	 *     wp ai destroy example.com
	 *     wp ai destroy example.com --yes
	 *     wp ai destroy example.com --keep-db --ssl-revoke
	 */
	public function __invoke( array $args, array $assoc_args ): void {
		$domain    = $args[0] ?? '';
		$format    = $assoc_args['format'] ?? 'table';
		$keepDb    = isset( $assoc_args['keep-db'] );
		$keepFiles = isset( $assoc_args['keep-files'] );
		$sslRevoke = isset( $assoc_args['ssl-revoke'] );

		if ( '' === $domain ) {
			\WP_CLI::error( 'A domain is required. Usage: wp ai destroy <domain>' );
		}

		$domain = preg_replace( '#^https?://#', '', $domain );
		$domain = preg_replace( '#/.*$#', '', $domain );

		// Confirm.
		\WP_CLI::confirm(
			sprintf(
				'This will DESTROY the site at %s and all its data.%s%s Continue?',
				$domain,
				$keepDb ? ' (database will be kept)' : '',
				$keepFiles ? ' (files will be kept)' : ''
			),
			$assoc_args
		);

		$startTime = microtime( true );
		$results   = [];
		$errors    = [];

		\WP_CLI::log( sprintf( 'Destroying site: %s', $domain ) );

		// 1. Revoke SSL if requested.
		if ( $sslRevoke ) {
			\WP_CLI::log( 'Revoking SSL certificate...' );
			$sslProvisioner = new SSLProvisioner( 'letsencrypt', '', true );
			$result = $sslProvisioner->rollback( [ 'domain' => $domain ] );
			foreach ( $result['messages'] as $msg ) {
				\WP_CLI::log( sprintf( '  %s', $msg ) );
			}
			$results['ssl'] = 'revoked';
		}

		// 2. Delete from CloudPanel.
		if ( ! $keepFiles ) {
			\WP_CLI::log( 'Removing site from CloudPanel...' );
			$cpConfig    = $this->getConfigValue( 'cloudpanel', [] );
			$provisioner = new CloudPanelProvisioner(
				$cpConfig['api_url'] ?? '',
				$cpConfig['api_key'] ?? ''
			);

			$result = $provisioner->rollback( [ 'domain' => $domain ] );
			foreach ( $result['messages'] as $msg ) {
				\WP_CLI::log( sprintf( '  %s', $msg ) );
			}
			$results['vhost'] = 'removed';
		}

		// 3. Drop database.
		if ( ! $keepDb ) {
			\WP_CLI::log( 'Dropping database...' );
			$dbConfig  = $this->getConfigValue( 'db', [] );
			$dbName    = str_replace( [ '.', '-' ], '_', $domain ) . '_wp';
			$dbUser    = str_replace( [ '.', '-' ], '_', $domain ) . '_user';

			$dbProvisioner = new DatabaseProvisioner(
				$dbConfig['host'] ?? 'localhost',
				$dbConfig['admin_user'] ?? 'root',
				$dbConfig['admin_pass'] ?? ''
			);

			$result = $dbProvisioner->rollback( [
				'db_name' => $dbName,
				'db_user' => $dbUser,
			] );
			foreach ( $result['messages'] as $msg ) {
				\WP_CLI::log( sprintf( '  %s', $msg ) );
			}
			$results['database'] = 'dropped';
		}

		$elapsed = round( microtime( true ) - $startTime, 2 );

		// Output.
		\WP_CLI::log( '' );
		\WP_CLI::success( sprintf( 'Site %s destroyed (%.1fs)', $domain, $elapsed ) );

		if ( 'json' === $format ) {
			\WP_CLI::line( json_encode( [
				'domain'    => $domain,
				'results'   => $results,
				'duration'  => $elapsed,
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
