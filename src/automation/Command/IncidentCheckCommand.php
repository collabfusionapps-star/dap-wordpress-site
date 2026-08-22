<?php
/**
 * Incident Check Command
 *
 * Runs a small set of point-in-time signal checks against a provisioned
 * site — liveness, failed-login spike, and backup staleness — and prints
 * an overall severity verdict. This is the detection half of this repo's
 * incident-response process; see INCIDENT_RESPONSE.md at the repo root
 * for the full runbook (triage, escalation, response steps, postmortem).
 *
 * ## USAGE
 *
 *     wp ai incident-check [--login-threshold=<n>] [--stale-hours=<n>] [--format=<format>]
 *
 * ## Signal sources
 *
 * - Liveness: a single `wp_remote_get( home_url() )` call.
 * - Failed-login spike: `get_option( 'limit_login_attempts', [] )`.
 *   SecurityOptimizer::protectLogin() only *configures* the Limit Login
 *   Attempts Reloaded plugin (it writes threshold/lockout settings via
 *   update_option()) — it does not expose any queryable per-IP attempt
 *   data of its own. Per this task's fallback instruction, this command
 *   instead reads WordPress's own `limit_login_attempts` option directly:
 *   the classic "Limit Login Attempts" plugin family stores an array
 *   keyed by IP address with attempt counts under that option name. If
 *   that option is absent (e.g. only Reloaded is installed, which uses
 *   different option names such as `limit-login-attempts-retries`), this
 *   check simply finds no data and reports OK rather than erroring — it
 *   degrades to "no signal", not a false failure.
 * - Backup staleness: `BackupRunner::listBackups()`, instantiated from
 *   `BACKUP_S3_*` env vars using the exact same pattern as
 *   BackupCommand.php.
 *
 * ## Deviations from a strict "read everything from getenv() in
 * __invoke()" design
 *
 * 1. `get_option()` is called unqualified from this file's namespace
 *    (`AgencyAutomation\Automation\Command`). tests/bootstrap.php defines
 *    a *global* `get_option()` stub that does NOT consult
 *    `$GLOBALS['_wp_function_overrides']` (unlike its `wp_remote_*`
 *    stubs, which do) — and per this task's constraints, tests/bootstrap.php
 *    must not be modified. So this file defines its own namespaced
 *    `get_option()` shim (below, guarded by `function_exists()`) that
 *    checks the override registry first and otherwise delegates to the
 *    real global `\get_option()`. Because PHP resolves an unqualified
 *    function call by first checking the current namespace and only
 *    then falling back to the global namespace, every unqualified
 *    `get_option()` call inside this file's class transparently picks up
 *    this shim — this is the standard shim pattern used across the
 *    WordPress testing ecosystem (Brain Monkey, WP_Mock) for exactly
 *    this situation, and it does not touch any other file.
 * 2. The constructor accepts an optional `?BackupRunner $backupRunner`
 *    parameter (defaulting to one built from `getenv( 'BACKUP_S3_*' )`,
 *    matching BackupCommand.php's instantiation exactly). This lets
 *    tests inject a BackupRunner test-double with a stubbed
 *    `listBackups()` instead of mocking BackupRunner's SigV4-signed HTTP
 *    calls at the `wp_remote_request` layer, which would require
 *    reimplementing AWS SigV4 signing in the test just to produce a
 *    request the stub could recognize.
 * 3. The signal-computation logic lives in a separate public
 *    `checkSignals()` method returning a plain array, rather than being
 *    inlined into the void `__invoke()`. `__invoke()` calls it and
 *    handles all WP-CLI I/O. This keeps `__invoke()`'s signature exactly
 *    as specified while making the signals themselves directly
 *    assertable in tests without needing to capture WP_CLI's static
 *    output methods (whose test stubs are no-ops).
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

if ( ! function_exists( __NAMESPACE__ . '\\get_option' ) ) {
	/**
	 * Namespaced shim for get_option().
	 *
	 * See the "Deviations" section of this file's docblock for why this
	 * exists: it lets tests inject failed-login data via
	 * $GLOBALS['_wp_function_overrides']['get_option'] even though the
	 * global get_option() stub in tests/bootstrap.php doesn't support
	 * that mechanism, without modifying tests/bootstrap.php.
	 *
	 * @param string $option  Option name.
	 * @param mixed  $default Default value if the option doesn't exist.
	 * @return mixed
	 */
	function get_option( string $option, mixed $default = false ): mixed {
		if ( isset( $GLOBALS['_wp_function_overrides']['get_option'] ) && is_callable( $GLOBALS['_wp_function_overrides']['get_option'] ) ) {
			return call_user_func( $GLOBALS['_wp_function_overrides']['get_option'], $option, $default );
		}
		return \get_option( $option, $default );
	}
}

/**
 * Detects site-down, brute-force, and stale-backup incidents.
 */
class IncidentCheckCommand {

	/**
	 * Backup runner used for the backup-staleness signal.
	 *
	 * @var BackupRunner
	 */
	private BackupRunner $backupRunner;

	/**
	 * Whether S3 backup credentials appear to be configured.
	 *
	 * False only when no BackupRunner was injected AND
	 * `BACKUP_S3_BUCKET` is empty — in that case we skip calling
	 * listBackups() entirely and report an "unknown" WARNING rather than
	 * a misleading "zero backups" CRITICAL.
	 *
	 * @var bool
	 */
	private bool $backupConfigured;

	/**
	 * Constructor.
	 *
	 * @param BackupRunner|null $backupRunner Optional BackupRunner instance (for tests).
	 *                                        Defaults to one built from BACKUP_S3_* env
	 *                                        vars, matching BackupCommand.php.
	 */
	public function __construct( ?BackupRunner $backupRunner = null ) {
		$bucket = getenv( 'BACKUP_S3_BUCKET' ) ?: '';

		$this->backupConfigured = ( null !== $backupRunner ) || ( '' !== $bucket );

		$this->backupRunner = $backupRunner ?? new BackupRunner(
			$bucket,
			getenv( 'BACKUP_S3_REGION' ) ?: 'us-east-1',
			getenv( 'BACKUP_S3_ACCESS_KEY' ) ?: '',
			getenv( 'BACKUP_S3_SECRET_KEY' ) ?: ''
		);
	}

	/**
	 * Run liveness, failed-login-spike, and backup-staleness checks and
	 * print a signals table plus an overall severity verdict.
	 *
	 * ## OPTIONS
	 *
	 * [--login-threshold=<n>]
	 * : Number of failed attempts from a single IP before flagging a
	 * brute-force WARNING. Default: 5.
	 *
	 * [--stale-hours=<n>]
	 * : Age in hours after which the most recent backup is considered
	 * stale (WARNING). Default: 24.
	 *
	 * [--format=<format>]
	 * : Output format for the signals table.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp ai incident-check
	 *     wp ai incident-check --login-threshold=10 --stale-hours=48
	 *     wp ai incident-check --format=json
	 *
	 * @param array<int, string>    $args       Positional arguments (unused).
	 * @param array<string, string> $assoc_args Associative arguments.
	 */
	public function __invoke( array $args, array $assoc_args ): void {
		$loginThreshold = isset( $assoc_args['login-threshold'] ) ? (int) $assoc_args['login-threshold'] : 5;
		$staleHours     = isset( $assoc_args['stale-hours'] ) ? (int) $assoc_args['stale-hours'] : 24;
		$format         = $assoc_args['format'] ?? 'table';

		$signals = $this->checkSignals( $loginThreshold, $staleHours );

		if ( 'json' === $format ) {
			\WP_CLI::line( (string) json_encode( $signals, JSON_PRETTY_PRINT ) );
		} else {
			$rows = [];
			foreach ( $signals as $signal ) {
				$rows[] = [
					'Signal' => $signal['signal'],
					'Status' => $signal['status'],
					'Detail' => $signal['detail'],
				];
			}
			\WP_CLI\Utils\format_items( $format, $rows, [ 'Signal', 'Status', 'Detail' ] );
		}

		$criticalCount = count( array_filter( $signals, static fn( array $s ): bool => 'CRITICAL' === $s['status'] ) );
		$warningCount  = count( array_filter( $signals, static fn( array $s ): bool => 'WARNING' === $s['status'] ) );

		\WP_CLI::log( '' );

		if ( $criticalCount > 0 ) {
			\WP_CLI::error( sprintf(
				'Incident check found %d CRITICAL and %d WARNING signal(s). See INCIDENT_RESPONSE.md for response steps.',
				$criticalCount,
				$warningCount
			) );
			return;
		}

		if ( $warningCount > 0 ) {
			\WP_CLI::warning( sprintf( 'Incident check found %d WARNING signal(s). No CRITICAL issues.', $warningCount ) );
			return;
		}

		\WP_CLI::success( 'Incident check passed: no CRITICAL or WARNING signals.' );
	}

	/**
	 * Run all three checks and return their results.
	 *
	 * Public (not private) so tests can assert on signal data directly
	 * without capturing WP-CLI's static output methods.
	 *
	 * @param int $loginThreshold Failed-login attempts threshold per IP.
	 * @param int $staleHours     Backup staleness threshold in hours.
	 * @return array<int, array{signal: string, status: string, detail: string}>
	 */
	public function checkSignals( int $loginThreshold = 5, int $staleHours = 24 ): array {
		return [
			$this->checkLiveness(),
			$this->checkFailedLoginSpike( $loginThreshold ),
			$this->checkBackupStaleness( $staleHours ),
		];
	}

	/**
	 * Liveness check: a single wp_remote_get( home_url() ) call.
	 *
	 * CRITICAL if the request errors out or returns HTTP >= 500.
	 *
	 * @return array{signal: string, status: string, detail: string}
	 */
	private function checkLiveness(): array {
		$url = function_exists( 'home_url' ) ? home_url() : '';

		$response = wp_remote_get( $url, [ 'timeout' => 10 ] );

		if ( is_wp_error( $response ) ) {
			return [
				'signal' => 'Liveness',
				'status' => 'CRITICAL',
				'detail' => sprintf( 'Site did not respond: %s', $response->get_error_message() ),
			];
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		if ( $code >= 500 ) {
			return [
				'signal' => 'Liveness',
				'status' => 'CRITICAL',
				'detail' => sprintf( 'Site responded with HTTP %d.', $code ),
			];
		}

		return [
			'signal' => 'Liveness',
			'status' => 'OK',
			'detail' => sprintf( 'Site responded with HTTP %d.', $code ),
		];
	}

	/**
	 * Failed-login-spike check: get_option( 'limit_login_attempts', [] ),
	 * an array keyed by IP with attempt counts.
	 *
	 * WARNING if any IP exceeds $threshold attempts.
	 *
	 * @param int $threshold Attempts threshold per IP.
	 * @return array{signal: string, status: string, detail: string}
	 */
	private function checkFailedLoginSpike( int $threshold ): array {
		$attempts = get_option( 'limit_login_attempts', [] );

		if ( ! is_array( $attempts ) || empty( $attempts ) ) {
			return [
				'signal' => 'Failed-login spike',
				'status' => 'OK',
				'detail' => 'No failed-login data recorded (limit_login_attempts option is empty).',
			];
		}

		$offenders = [];
		foreach ( $attempts as $ip => $count ) {
			// Some plugin versions store [count, timestamp] per IP rather
			// than a bare int; normalize either shape to an int count.
			$countValue = is_array( $count ) ? (int) ( $count[0] ?? 0 ) : (int) $count;
			if ( $countValue > $threshold ) {
				$offenders[ (string) $ip ] = $countValue;
			}
		}

		if ( empty( $offenders ) ) {
			return [
				'signal' => 'Failed-login spike',
				'status' => 'OK',
				'detail' => sprintf( 'No IP exceeds the %d-attempt threshold.', $threshold ),
			];
		}

		arsort( $offenders );
		$worstIp    = (string) array_key_first( $offenders );
		$worstCount = $offenders[ $worstIp ];

		return [
			'signal' => 'Failed-login spike',
			'status' => 'WARNING',
			'detail' => sprintf(
				'%d IP(s) exceed %d failed login attempts (worst: %s with %d attempts).',
				count( $offenders ),
				$threshold,
				$worstIp,
				$worstCount
			),
		];
	}

	/**
	 * Backup-staleness check: BackupRunner::listBackups().
	 *
	 * WARNING if unconfigured/unreachable, CRITICAL if zero backups
	 * exist, WARNING if the most recent backup is older than
	 * $staleHours, otherwise OK.
	 *
	 * @param int $staleHours Staleness threshold in hours.
	 * @return array{signal: string, status: string, detail: string}
	 */
	private function checkBackupStaleness( int $staleHours ): array {
		if ( ! $this->backupConfigured ) {
			return [
				'signal' => 'Backup staleness',
				'status' => 'WARNING',
				'detail' => 'Backup status unknown — S3 not configured (BACKUP_S3_BUCKET is empty).',
			];
		}

		try {
			$backups = $this->backupRunner->listBackups();
		} catch ( \Throwable $e ) {
			return [
				'signal' => 'Backup staleness',
				'status' => 'WARNING',
				'detail' => sprintf( 'Backup status unknown — could not query S3: %s', $e->getMessage() ),
			];
		}

		if ( empty( $backups ) ) {
			return [
				'signal' => 'Backup staleness',
				'status' => 'CRITICAL',
				'detail' => 'No backups found in S3 at all.',
			];
		}

		$latestTimestamp = null;
		foreach ( $backups as $backup ) {
			$timestamp = strtotime( (string) ( $backup['lastModified'] ?? '' ) );
			if ( false !== $timestamp && ( null === $latestTimestamp || $timestamp > $latestTimestamp ) ) {
				$latestTimestamp = $timestamp;
			}
		}

		if ( null === $latestTimestamp ) {
			return [
				'signal' => 'Backup staleness',
				'status' => 'WARNING',
				'detail' => 'Backups found but their lastModified timestamps could not be parsed.',
			];
		}

		$ageHours = ( time() - $latestTimestamp ) / 3600;

		if ( $ageHours > $staleHours ) {
			return [
				'signal' => 'Backup staleness',
				'status' => 'WARNING',
				'detail' => sprintf( 'Most recent backup is %.1f hours old (threshold: %d hours).', $ageHours, $staleHours ),
			];
		}

		return [
			'signal' => 'Backup staleness',
			'status' => 'OK',
			'detail' => sprintf( 'Most recent backup is %.1f hours old.', $ageHours ),
		];
	}
}
