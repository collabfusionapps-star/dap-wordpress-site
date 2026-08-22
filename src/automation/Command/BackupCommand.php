<?php
/**
 * Backup Command
 *
 * Runs, lists, and verifies S3-backed WordPress backups produced by
 * BackupRunner. S3 credentials are read from the environment
 * (BACKUP_S3_BUCKET, BACKUP_S3_REGION, BACKUP_S3_ACCESS_KEY,
 * BACKUP_S3_SECRET_KEY), matching this project's existing env-var
 * convention (see .env.example).
 *
 * ## USAGE
 *
 *     wp ai backup run [--format=<format>]
 *     wp ai backup list [--format=<format>]
 *     wp ai backup verify <key>
 *
 * @package AgencyAutomation\Automation\Command
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Command;

use AgencyAutomation\Automation\Backup\BackupRunner;

// Prevent direct access.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

/**
 * Runs, lists, and verifies S3 backups.
 */
class BackupCommand {

	/**
	 * Dispatch to run/list/verify based on the first positional argument.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : One of 'run', 'list', or 'verify'.
	 *
	 * [<key>]
	 * : S3 object key to verify. Required for 'verify'.
	 *
	 * [--format=<format>]
	 * : Output format for 'run' and 'list'.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp ai backup run
	 *     wp ai backup run --format=json
	 *     wp ai backup list
	 *     wp ai backup verify backups/backup-20260101-000000.tar.gz
	 */
	public function __invoke( array $args, array $assoc_args ): void {
		$action = $args[0] ?? '';
		$format = $assoc_args['format'] ?? 'table';

		$runner = new BackupRunner(
			getenv( 'BACKUP_S3_BUCKET' ) ?: '',
			getenv( 'BACKUP_S3_REGION' ) ?: 'us-east-1',
			getenv( 'BACKUP_S3_ACCESS_KEY' ) ?: '',
			getenv( 'BACKUP_S3_SECRET_KEY' ) ?: ''
		);

		switch ( $action ) {
			case 'run':
				$this->runBackup( $runner, $format );
				break;

			case 'list':
				$this->listBackups( $runner, $format );
				break;

			case 'verify':
				$this->verifyBackup( $runner, $args[1] ?? '' );
				break;

			default:
				\WP_CLI::error( 'Usage: wp ai backup <run|list|verify> [<key>]' );
		}
	}

	/**
	 * Run a full backup and print the result.
	 *
	 * @param BackupRunner $runner Backup runner instance.
	 * @param string       $format Output format ('table' or 'json').
	 */
	private function runBackup( BackupRunner $runner, string $format ): void {
		\WP_CLI::log( 'Starting backup...' );

		$result = $runner->run();

		foreach ( $result['messages'] as $message ) {
			\WP_CLI::log( '  ' . $message );
		}

		if ( ! $result['success'] ) {
			foreach ( $result['errors'] as $error ) {
				\WP_CLI::warning( $error );
			}
			\WP_CLI::error( 'Backup failed.' );
			return;
		}

		if ( 'json' === $format ) {
			\WP_CLI::line( (string) json_encode( $result['data'], JSON_PRETTY_PRINT ) );
			return;
		}

		\WP_CLI::success( sprintf(
			'Backup complete: %s (%d bytes).',
			$result['data']['key'] ?? '',
			$result['data']['size'] ?? 0
		) );
	}

	/**
	 * List backups stored in S3 and print them.
	 *
	 * @param BackupRunner $runner Backup runner instance.
	 * @param string       $format Output format ('table' or 'json').
	 */
	private function listBackups( BackupRunner $runner, string $format ): void {
		$backups = $runner->listBackups();

		if ( empty( $backups ) ) {
			\WP_CLI::log( 'No backups found.' );
			return;
		}

		if ( 'json' === $format ) {
			\WP_CLI::line( (string) json_encode( $backups, JSON_PRETTY_PRINT ) );
			return;
		}

		$rows = [];
		foreach ( $backups as $backup ) {
			$rows[] = [
				'Key'          => $backup['key'],
				'Size'         => (string) $backup['size'],
				'LastModified' => $backup['lastModified'],
			];
		}

		\WP_CLI\Utils\format_items( $format, $rows, [ 'Key', 'Size', 'LastModified' ] );
	}

	/**
	 * Verify a backup's integrity and print the result.
	 *
	 * @param BackupRunner $runner Backup runner instance.
	 * @param string       $key    S3 object key to verify.
	 */
	private function verifyBackup( BackupRunner $runner, string $key ): void {
		if ( '' === $key ) {
			\WP_CLI::error( 'Usage: wp ai backup verify <key>' );
			return;
		}

		$result = $runner->verifyRestore( $key );

		foreach ( $result['messages'] as $message ) {
			\WP_CLI::log( $message );
		}

		if ( $result['success'] ) {
			\WP_CLI::success( sprintf( 'Backup "%s" verified.', $key ) );
		} else {
			\WP_CLI::error( sprintf( 'Backup "%s" failed verification.', $key ) );
		}
	}
}
