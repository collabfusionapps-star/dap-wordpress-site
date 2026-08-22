<?php
/**
 * GCP Deploy Command
 *
 * Deploys a single containerized service to Google Cloud Run via the
 * GcpProvisioner. Can be used standalone or wired into the broader site
 * generation pipeline for agencies deploying headless/decoupled or
 * containerized WordPress workloads.
 *
 * ## USAGE
 *
 *     wp ai gcp-deploy --service-name=<name> --image=<image> [--cloud-sql-instance=<connection-name>] [--env-vars=<KEY=VALUE,...>] [--dry-run]
 *
 * @package AgencyAutomation\Automation\Command
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Command;

use AgencyAutomation\Automation\Provisioner\GcpProvisioner;

// Prevent direct access.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

/**
 * Deploys a service to Google Cloud Run.
 */
class GcpDeployCommand {

	/**
	 * Deploy a Cloud Run service.
	 *
	 * ## OPTIONS
	 *
	 * [--service-name=<name>]
	 * : The Cloud Run service name. Required unless --dry-run is used.
	 *
	 * [--image=<image>]
	 * : Container image URL (e.g. gcr.io/my-project/my-image:tag). Required unless --dry-run is used.
	 *
	 * [--cloud-sql-instance=<connection-name>]
	 * : Optional Cloud SQL connection name (PROJECT:REGION:INSTANCE) to attach to the service.
	 *
	 * [--env-vars=<key-value-pairs>]
	 * : Optional comma-separated KEY=VALUE pairs to set as container environment variables.
	 *
	 * [--dry-run]
	 * : Only validate GCP credentials/configuration; do not deploy anything.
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
	 *     wp ai gcp-deploy --dry-run
	 *     wp ai gcp-deploy --service-name=my-app --image=gcr.io/my-project/my-app:latest
	 *     wp ai gcp-deploy --service-name=my-app --image=gcr.io/my-project/my-app:latest --cloud-sql-instance=my-project:us-central1:my-db --env-vars=WP_ENV=production,WP_DEBUG=false
	 */
	public function __invoke( array $args, array $assoc_args ): void {
		$serviceName      = $assoc_args['service-name'] ?? '';
		$image            = $assoc_args['image'] ?? '';
		$cloudSqlInstance = $assoc_args['cloud-sql-instance'] ?? $this->getConfigValue( 'gcp.cloud_sql_instance', '' );
		$envVarsRaw       = $assoc_args['env-vars'] ?? '';
		$dryRun           = isset( $assoc_args['dry-run'] );
		$format           = $assoc_args['format'] ?? 'table';

		$envVars = $this->parseEnvVars( $envVarsRaw );

		$projectId                = $this->getCredential( 'GCP_PROJECT_ID' );
		$region                   = $this->getCredential( 'GCP_REGION' ) ?: 'us-central1';
		$serviceAccountEmail      = $this->getCredential( 'GCP_SERVICE_ACCOUNT_EMAIL' );
		$serviceAccountPrivateKey = $this->getCredential( 'GCP_SERVICE_ACCOUNT_PRIVATE_KEY' );

		$provisioner = new GcpProvisioner( $projectId, $region, $serviceAccountEmail, $serviceAccountPrivateKey );

		$validation = $provisioner->validate();
		if ( ! $validation['success'] ) {
			foreach ( $validation['errors'] as $error ) {
				\WP_CLI::warning( $error );
			}
			\WP_CLI::error( 'GCP provisioner is not fully configured. Set GCP_PROJECT_ID, GCP_REGION, GCP_SERVICE_ACCOUNT_EMAIL, and GCP_SERVICE_ACCOUNT_PRIVATE_KEY.' );
			return;
		}

		\WP_CLI::success( sprintf( 'GCP credentials validated for project %s (%s).', $projectId, $region ) );

		if ( $dryRun ) {
			\WP_CLI::log( 'Dry run requested — skipping deployment.' );
			return;
		}

		if ( '' === $serviceName || '' === $image ) {
			\WP_CLI::error( 'Both --service-name and --image are required to deploy (or pass --dry-run to only validate credentials).' );
		}

		\WP_CLI::log( sprintf( 'Deploying Cloud Run service "%s" (%s) to %s/%s...', $serviceName, $image, $projectId, $region ) );

		$startTime = microtime( true );

		$result = $provisioner->provision( [
			'serviceName'      => $serviceName,
			'image'            => $image,
			'envVars'          => $envVars,
			'cloudSqlInstance' => $cloudSqlInstance,
		] );

		foreach ( $result['messages'] as $message ) {
			\WP_CLI::log( sprintf( '  %s', $message ) );
		}

		$elapsed = round( microtime( true ) - $startTime, 2 );

		if ( ! $result['success'] ) {
			foreach ( $result['errors'] as $error ) {
				\WP_CLI::warning( $error );
			}
			\WP_CLI::error( sprintf( 'Deployment failed for %s (%.1fs).', $serviceName, $elapsed ) );
			return;
		}

		$serviceUrl = $result['data']['serviceUrl'] ?? '';

		\WP_CLI::success( sprintf(
			'Cloud Run service "%s" deployed (%.1fs).%s',
			$serviceName,
			$elapsed,
			$serviceUrl ? ' URL: ' . $serviceUrl : ''
		) );

		if ( 'json' === $format ) {
			\WP_CLI::line( json_encode( [
				'service'  => $serviceName,
				'data'     => $result['data'] ?? [],
				'errors'   => $result['errors'],
				'duration' => $elapsed,
			], JSON_PRETTY_PRINT ) );
		}
	}

	/**
	 * Parse a comma-separated KEY=VALUE list into an associative array.
	 *
	 * @param string $raw Raw --env-vars value (e.g. "FOO=bar,BAZ=qux").
	 * @return array<string, string>
	 */
	private function parseEnvVars( string $raw ): array {
		$envVars = [];

		if ( '' === $raw ) {
			return $envVars;
		}

		foreach ( explode( ',', $raw ) as $pair ) {
			[ $key, $value ] = array_pad( explode( '=', $pair, 2 ), 2, '' );
			$key = trim( $key );

			if ( '' !== $key ) {
				$envVars[ $key ] = trim( $value );
			}
		}

		return $envVars;
	}

	/**
	 * Read a GCP credential from a wp-config constant or environment
	 * variable, matching the `defined() ? CONST : (getenv() ?: '')`
	 * pattern used throughout config/automation.php for other providers
	 * (e.g. CLOUDPANEL_API_URL, BACKUP_S3_ACCESS_KEY).
	 *
	 * @param string $key Constant/env var name (e.g. GCP_PROJECT_ID).
	 * @return string
	 */
	private function getCredential( string $key ): string {
		if ( defined( $key ) ) {
			return (string) constant( $key );
		}

		$value = getenv( $key );

		return false !== $value ? $value : '';
	}

	/**
	 * Get a value from the automation config.
	 *
	 * @param string $key     Config key (dot-separated for nesting, e.g. 'gcp.cloud_sql_instance').
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	private function getConfigValue( string $key, $default = null ) {
		$configFile = dirname( __DIR__, 3 ) . '/config/automation.php';
		if ( file_exists( $configFile ) ) {
			$config = require $configFile;
			$keys   = explode( '.', $key );
			foreach ( $keys as $k ) {
				if ( ! is_array( $config ) || ! array_key_exists( $k, $config ) ) {
					return $default;
				}
				$config = $config[ $k ];
			}
			return $config;
		}
		return $default;
	}
}
