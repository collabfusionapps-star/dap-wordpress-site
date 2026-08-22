<?php
/**
 * Database Provisioner
 *
 * Handles WordPress database creation, user management, and initial
 * configuration. Can create databases directly via MySQL CLI or delegate
 * to CloudPanel/cloud provider database services.
 *
 * @package AgencyAutomation\Automation\Provisioner
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Provisioner;

/**
 * Database provisioner for WordPress sites.
 */
class DatabaseProvisioner implements ProvisionerInterface {

	/**
	 * Database host.
	 *
	 * @var string
	 */
	private string $host;

	/**
	 * Database root/admin user.
	 *
	 * @var string
	 */
	private string $adminUser;

	/**
	 * Database root/admin password.
	 *
	 * @var string
	 */
	private string $adminPass;

	/**
	 * Constructor.
	 *
	 * @param string $host      Database host.
	 * @param string $adminUser Database admin user.
	 * @param string $adminPass Database admin password.
	 */
	public function __construct( string $host = 'localhost', string $adminUser = 'root', string $adminPass = '' ) {
		$this->host      = $host;
		$this->adminUser = $adminUser;
		$this->adminPass = $adminPass;
	}

	/**
	 * Validate the database configuration.
	 *
	 * @return array{success: bool, errors: array<int, string>}
	 */
	public function validate(): array {
		$errors = [];

		if ( '' === $this->host ) {
			$errors[] = 'Database host is empty.';
		}

		if ( '' === $this->adminUser ) {
			$errors[] = 'Database admin user is empty.';
		}

		return [
			'success' => empty( $errors ),
			'errors'  => $errors,
		];
	}

	/**
	 * Create a database and user for a WordPress installation.
	 *
	 * ## Config parameters:
	 * - db_name: string (required) — Database name.
	 * - db_user: string (required) — Database user.
	 * - db_pass: string — Database password (auto-generated if empty).
	 * - db_prefix: string — Table prefix (default: 'wp_').
	 * - charset: string — Database charset (default: 'utf8mb4').
	 * - collate: string — Database collation (default: 'utf8mb4_unicode_ci').
	 *
	 * @param array<string, mixed> $config Database configuration.
	 * @return array{success: bool, messages: array<int, string>, errors: array<int, string>, data?: array}
	 */
	public function provision( array $config = [] ): array {
		$dbName  = $config['db_name'] ?? '';
		$dbUser  = $config['db_user'] ?? '';
		$dbPass  = $config['db_pass'] ?? $this->generatePassword();
		$charset = $config['charset'] ?? 'utf8mb4';
		$collate = $config['collate'] ?? 'utf8mb4_unicode_ci';

		if ( '' === $dbName ) {
			return [
				'success'  => false,
				'messages' => [],
				'errors'   => [ 'Database name is required.' ],
			];
		}

		if ( '' === $dbUser ) {
			$dbUser = $dbName . '_user';
		}

		$messages = [];
		$errors   = [];

		// Check if we can connect via MySQL CLI.
		if ( ! $this->canConnectViaCli() ) {
			// Try wpdb connection via WordPress.
			if ( $this->canConnectViaWpdb() ) {
				$result = $this->createViaWpdb( $dbName, $dbUser, $dbPass, $charset, $collate );
				if ( $result['success'] ) {
					return array_merge( $result, [ 'data' => [
						'db_name' => $dbName,
						'db_user' => $dbUser,
						'db_pass' => $dbPass,
						'db_host' => $this->host,
					] ] );
				}
				return $result;
			}

			return [
				'success'  => false,
				'messages' => [],
				'errors'   => [
					'Cannot connect to MySQL. Configure DB_HOST, DB_USER, and DB_PASSWORD constants, '
					. 'or ensure MySQL CLI is available for direct provisioning.',
				],
			];
		}

		// Create database via MySQL CLI.
		$baseCmd = sprintf(
			'mysql -h %s -u %s %s',
			escapeshellarg( $this->host ),
			escapeshellarg( $this->adminUser ),
			'' !== $this->adminPass ? '-p' . escapeshellarg( $this->adminPass ) : ''
		);

		// Create database.
		$createDbCmd = sprintf(
			'%s -e %s 2>&1',
			$baseCmd,
			escapeshellarg( sprintf(
				'CREATE DATABASE IF NOT EXISTS `%s` CHARACTER SET %s COLLATE %s',
				$dbName,
				$charset,
				$collate
			) )
		);

		$output   = [];
		$exitCode = 0;
		exec( $createDbCmd, $output, $exitCode );

		if ( 0 !== $exitCode ) {
			$errors[] = sprintf( 'Failed to create database: %s', implode( ' ', $output ) );
		} else {
			$messages[] = sprintf( 'Database `%s` created.', $dbName );
		}

		if ( empty( $errors ) ) {
			// Create user and grant privileges.
			$createUserCmd = sprintf(
				'%s -e %s 2>&1',
				$baseCmd,
				escapeshellarg( sprintf(
					"CREATE USER IF NOT EXISTS '%s'@'localhost' IDENTIFIED BY '%s'",
					$dbUser,
					$dbPass
				) )
			);

			exec( $createUserCmd, $output, $exitCode );
			if ( 0 !== $exitCode ) {
				$errors[] = sprintf( 'Failed to create database user: %s', implode( ' ', $output ) );
			} else {
				$messages[] = sprintf( 'Database user `%s` created.', $dbUser );
			}
		}

		if ( empty( $errors ) ) {
			// Grant privileges.
			$grantCmd = sprintf(
				'%s -e %s 2>&1',
				$baseCmd,
				escapeshellarg( sprintf(
					"GRANT ALL PRIVILEGES ON `%s`.* TO '%s'@'localhost'",
					$dbName,
					$dbUser
				) )
			);

			exec( $grantCmd, $output, $exitCode );
			if ( 0 !== $exitCode ) {
				$errors[] = sprintf( 'Failed to grant privileges: %s', implode( ' ', $output ) );
			} else {
				$messages[] = sprintf( 'Privileges granted for `%s` on `%s`.', $dbUser, $dbName );
			}
		}

		if ( empty( $errors ) ) {
			// Flush privileges.
			exec( $baseCmd . ' -e "FLUSH PRIVILEGES;" 2>&1', $output, $exitCode );
		}

		return [
			'success'  => empty( $errors ),
			'messages' => $messages,
			'errors'   => $errors,
			'data'     => [
				'db_name' => $dbName,
				'db_user' => $dbUser,
				'db_pass' => $dbPass,
				'db_host' => $this->host,
			],
		];
	}

	/**
	 * Drop database and user for rollback.
	 *
	 * @param array<string, mixed> $config Config matching provision().
	 * @return array{success: bool, messages: array<int, string>}
	 */
	public function rollback( array $config = [] ): array {
		$dbName   = $config['db_name'] ?? '';
		$dbUser   = $config['db_user'] ?? '';
		$messages = [];

		if ( '' === $dbName ) {
			return [ 'success' => false, 'messages' => [ 'No database name provided for rollback.' ] ];
		}

		$baseCmd = sprintf(
			'mysql -h %s -u %s %s',
			escapeshellarg( $this->host ),
			escapeshellarg( $this->adminUser ),
			'' !== $this->adminPass ? '-p' . escapeshellarg( $this->adminPass ) : ''
		);

		// Drop database.
		exec( $baseCmd . ' -e ' . escapeshellarg( "DROP DATABASE IF EXISTS `{$dbName}`" ) . ' 2>&1' );
		$messages[] = sprintf( 'Database `%s` dropped.', $dbName );

		// Drop user.
		if ( '' !== $dbUser ) {
			exec( $baseCmd . ' -e ' . escapeshellarg( "DROP USER IF EXISTS '{$dbUser}'@'localhost'" ) . ' 2>&1' );
			$messages[] = sprintf( 'User `%s` dropped.', $dbUser );
		}

		exec( $baseCmd . ' -e "FLUSH PRIVILEGES;"' );

		return [ 'success' => true, 'messages' => $messages ];
	}

	/**
	 * Get the name.
	 *
	 * @return string
	 */
	public function getName(): string {
		return 'Database Provisioner';
	}

	/**
	 * Get the description.
	 *
	 * @return string
	 */
	public function getDescription(): string {
		return 'Creates MySQL/MariaDB databases and users for WordPress installations.';
	}

	/**
	 * Check MySQL CLI connectivity.
	 *
	 * @return bool
	 */
	private function canConnectViaCli(): bool {
		$check = shell_exec( sprintf(
			'mysql -h %s -u %s %s -e "SELECT 1" 2>/dev/null',
			escapeshellarg( $this->host ),
			escapeshellarg( $this->adminUser ),
			'' !== $this->adminPass ? '-p' . escapeshellarg( $this->adminPass ) : ''
		) );

		return null !== $check && '' !== $check;
	}

	/**
	 * Check if we can use WordPress's wpdb for database operations.
	 *
	 * @return bool
	 */
	private function canConnectViaWpdb(): bool {
		global $wpdb;
		return isset( $wpdb ) && is_object( $wpdb ) && false !== $wpdb->check_connection( false );
	}

	/**
	 * Create database using WordPress's wpdb.
	 *
	 * @param string $dbName  Database name.
	 * @param string $dbUser  Database user.
	 * @param string $dbPass  Database password.
	 * @param string $charset Character set.
	 * @param string $collate Collation.
	 * @return array{success: bool, messages: array<int, string>, errors: array<int, string>}
	 */
	private function createViaWpdb( string $dbName, string $dbUser, string $dbPass, string $charset, string $collate ): array {
		global $wpdb;

		// We need a privileged connection for this.
		if ( defined( 'DB_USER' ) && DB_USER !== $this->adminUser ) {
			return [
				'success'  => false,
				'messages' => [],
				'errors'   => [ 'wpdb user is not the admin user. Cannot create databases via wpdb.' ],
			];
		}

		$suppress = $wpdb->suppress_errors( true );

		// Try to create the database.
		$created = $wpdb->query(
			$wpdb->prepare(
				"CREATE DATABASE IF NOT EXISTS `%s` CHARACTER SET %s COLLATE %s",
				$dbName,
				$charset,
				$collate
			)
		);

		$wpdb->suppress_errors( $suppress );

		if ( false === $created ) {
			return [
				'success'  => false,
				'messages' => [],
				'errors'   => [ sprintf( 'Could not create database via wpdb: %s', $wpdb->last_error ) ],
			];
		}

		return [
			'success'  => true,
			'messages' => [ sprintf( 'Database `%s` created via WordPress connection.', $dbName ) ],
			'errors'   => [],
		];
	}

	/**
	 * Generate a random password.
	 *
	 * @param int $length Password length.
	 * @return string
	 */
	private function generatePassword( int $length = 24 ): string {
		$chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*()';
		$password = '';
		$max = strlen( $chars ) - 1;
		for ( $i = 0; $i < $length; $i++ ) {
			$password .= $chars[ random_int( 0, $max ) ];
		}
		return $password;
	}
}
