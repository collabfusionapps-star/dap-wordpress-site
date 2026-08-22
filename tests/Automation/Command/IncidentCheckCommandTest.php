<?php
declare(strict_types=1);

namespace Tests\Automation\Command;

use AgencyAutomation\Automation\Backup\BackupRunner;
use AgencyAutomation\Automation\Command\IncidentCheckCommand;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgencyAutomation\Automation\Command\IncidentCheckCommand
 */
class IncidentCheckCommandTest extends TestCase {

	protected function tearDown(): void {
		unset( $GLOBALS['_wp_function_overrides']['get_option'] );
		unset( $GLOBALS['_wp_function_overrides']['wp_remote_get'] );
		parent::tearDown();
	}

	/**
	 * Build a BackupRunner test-double whose listBackups() returns a
	 * fixed array without making any network call. See
	 * IncidentCheckCommand's class docblock ("Deviations" #2) for why
	 * this constructor-injection seam exists.
	 *
	 * @param array<int, array{key: string, size: int, lastModified: string}> $backups
	 */
	private function backupRunnerReturning( array $backups ): BackupRunner {
		return new class( $backups ) extends BackupRunner {
			/** @var array<int, array{key: string, size: int, lastModified: string}> */
			private array $stubBackups;

			/**
			 * @param array<int, array{key: string, size: int, lastModified: string}> $stubBackups
			 */
			public function __construct( array $stubBackups ) {
				parent::__construct( 'test-bucket', 'us-east-1', 'test-key', 'test-secret' );
				$this->stubBackups = $stubBackups;
			}

			public function listBackups(): array {
				return $this->stubBackups;
			}
		};
	}

	/**
	 * @param array<int, array{signal: string, status: string, detail: string}> $signals
	 */
	private function findSignal( array $signals, string $name ): array {
		foreach ( $signals as $signal ) {
			if ( $name === $signal['signal'] ) {
				return $signal;
			}
		}
		self::fail( sprintf( 'No signal named "%s" found.', $name ) );
	}

	private function okLivenessResponse(): void {
		$GLOBALS['_wp_function_overrides']['wp_remote_get'] = static function (): array {
			return [ 'response' => [ 'code' => 200 ], 'body' => 'OK', 'headers' => [] ];
		};
	}

	public function testFailedLoginSpikeAboveThresholdIsFlaggedAsWarning(): void {
		$this->okLivenessResponse();
		$GLOBALS['_wp_function_overrides']['get_option'] = static function ( string $option, mixed $default = false ) {
			if ( 'limit_login_attempts' === $option ) {
				return [ '10.0.0.1' => 9, '10.0.0.2' => 1 ];
			}
			return $default;
		};

		$freshBackup = [
			[ 'key' => 'backups/fresh.tar.gz', 'size' => 100, 'lastModified' => gmdate( 'c' ) ],
		];
		$command = new IncidentCheckCommand( $this->backupRunnerReturning( $freshBackup ) );

		$signals = $command->checkSignals( 5, 24 );

		$loginSignal = $this->findSignal( $signals, 'Failed-login spike' );
		self::assertSame( 'WARNING', $loginSignal['status'] );
		self::assertStringContainsString( '10.0.0.1', $loginSignal['detail'] );
	}

	public function testFailedLoginBelowThresholdIsOk(): void {
		$this->okLivenessResponse();
		$GLOBALS['_wp_function_overrides']['get_option'] = static function ( string $option, mixed $default = false ) {
			if ( 'limit_login_attempts' === $option ) {
				return [ '10.0.0.1' => 2 ];
			}
			return $default;
		};

		$freshBackup = [
			[ 'key' => 'backups/fresh.tar.gz', 'size' => 100, 'lastModified' => gmdate( 'c' ) ],
		];
		$command = new IncidentCheckCommand( $this->backupRunnerReturning( $freshBackup ) );

		$signals     = $command->checkSignals( 5, 24 );
		$loginSignal = $this->findSignal( $signals, 'Failed-login spike' );

		self::assertSame( 'OK', $loginSignal['status'] );
	}

	public function testStaleBackupIsFlaggedAsWarning(): void {
		$this->okLivenessResponse();
		$GLOBALS['_wp_function_overrides']['get_option'] = static fn( string $option, mixed $default = false ) => $default;

		$staleBackup = [
			[ 'key' => 'backups/old.tar.gz', 'size' => 100, 'lastModified' => gmdate( 'c', time() - ( 48 * 3600 ) ) ],
		];
		$command = new IncidentCheckCommand( $this->backupRunnerReturning( $staleBackup ) );

		$signals      = $command->checkSignals( 5, 24 );
		$backupSignal = $this->findSignal( $signals, 'Backup staleness' );

		self::assertSame( 'WARNING', $backupSignal['status'] );
		self::assertStringContainsString( 'hours old', $backupSignal['detail'] );
	}

	public function testFreshBackupIsOk(): void {
		$this->okLivenessResponse();
		$GLOBALS['_wp_function_overrides']['get_option'] = static fn( string $option, mixed $default = false ) => $default;

		$freshBackup = [
			[ 'key' => 'backups/fresh.tar.gz', 'size' => 100, 'lastModified' => gmdate( 'c', time() - 3600 ) ],
		];
		$command = new IncidentCheckCommand( $this->backupRunnerReturning( $freshBackup ) );

		$signals      = $command->checkSignals( 5, 24 );
		$backupSignal = $this->findSignal( $signals, 'Backup staleness' );

		self::assertSame( 'OK', $backupSignal['status'] );
	}

	public function testZeroBackupsIsCritical(): void {
		$this->okLivenessResponse();
		$GLOBALS['_wp_function_overrides']['get_option'] = static fn( string $option, mixed $default = false ) => $default;

		$command = new IncidentCheckCommand( $this->backupRunnerReturning( [] ) );

		$signals      = $command->checkSignals( 5, 24 );
		$backupSignal = $this->findSignal( $signals, 'Backup staleness' );

		self::assertSame( 'CRITICAL', $backupSignal['status'] );
	}

	public function testUnconfiguredS3DegradesToWarningRatherThanFataling(): void {
		$this->okLivenessResponse();
		$GLOBALS['_wp_function_overrides']['get_option'] = static fn( string $option, mixed $default = false ) => $default;

		// No BackupRunner injected and BACKUP_S3_BUCKET is not set in
		// this test process, so the command must not attempt any network
		// call and must degrade gracefully rather than throwing/fataling.
		self::assertFalse( (bool) getenv( 'BACKUP_S3_BUCKET' ), 'Precondition: BACKUP_S3_BUCKET must be unset for this test.' );

		$command = new IncidentCheckCommand();

		$signals      = $command->checkSignals( 5, 24 );
		$backupSignal = $this->findSignal( $signals, 'Backup staleness' );

		self::assertSame( 'WARNING', $backupSignal['status'] );
		self::assertStringContainsString( 'not configured', $backupSignal['detail'] );
	}

	public function testLivenessIsCriticalOnWpError(): void {
		$GLOBALS['_wp_function_overrides']['wp_remote_get'] = static function () {
			return new \WP_Error( 'http_request_failed', 'Connection timed out' );
		};
		$GLOBALS['_wp_function_overrides']['get_option']    = static fn( string $option, mixed $default = false ) => $default;

		$command = new IncidentCheckCommand( $this->backupRunnerReturning( [
			[ 'key' => 'backups/fresh.tar.gz', 'size' => 100, 'lastModified' => gmdate( 'c' ) ],
		] ) );

		$signals        = $command->checkSignals( 5, 24 );
		$livenessSignal = $this->findSignal( $signals, 'Liveness' );

		self::assertSame( 'CRITICAL', $livenessSignal['status'] );
		self::assertStringContainsString( 'Connection timed out', $livenessSignal['detail'] );
	}

	public function testLivenessIsCriticalOn5xx(): void {
		$GLOBALS['_wp_function_overrides']['wp_remote_get'] = static function (): array {
			return [ 'response' => [ 'code' => 503 ], 'body' => '', 'headers' => [] ];
		};
		$GLOBALS['_wp_function_overrides']['get_option']    = static fn( string $option, mixed $default = false ) => $default;

		$command = new IncidentCheckCommand( $this->backupRunnerReturning( [
			[ 'key' => 'backups/fresh.tar.gz', 'size' => 100, 'lastModified' => gmdate( 'c' ) ],
		] ) );

		$signals        = $command->checkSignals( 5, 24 );
		$livenessSignal = $this->findSignal( $signals, 'Liveness' );

		self::assertSame( 'CRITICAL', $livenessSignal['status'] );
		self::assertStringContainsString( '503', $livenessSignal['detail'] );
	}

	public function testInvokeRunsToCompletionWithMixedSignalsWithoutThrowing(): void {
		$this->okLivenessResponse();
		$GLOBALS['_wp_function_overrides']['get_option'] = static function ( string $option, mixed $default = false ) {
			if ( 'limit_login_attempts' === $option ) {
				return [ '10.0.0.1' => 42 ];
			}
			return $default;
		};

		$command = new IncidentCheckCommand( $this->backupRunnerReturning( [
			[ 'key' => 'backups/fresh.tar.gz', 'size' => 100, 'lastModified' => gmdate( 'c' ) ],
		] ) );

		// Should not throw, and should not exit the test process — the
		// WP_CLI stub's error()/warning()/success() are no-ops.
		$command( [], [ 'format' => 'json' ] );

		self::assertTrue( true );
	}
}
