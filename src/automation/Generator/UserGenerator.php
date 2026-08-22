<?php
/**
 * User Generator
 *
 * Creates WordPress users and custom roles during site generation.
 * Handles user creation, role assignment, and password generation
 * with secure credential output.
 *
 * @package AgencyAutomation\Automation\Generator
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Generator;

/**
 * Generates WordPress users and roles.
 */
class UserGenerator implements ContentGeneratorInterface {

	/**
	 * Generated credentials keyed by username.
	 *
	 * @var array<string, array{email: string, password: string, role: string}>
	 */
	private array $credentials = [];

	/**
	 * Generate users and roles from configuration.
	 *
	 * ## Config parameters:
	 * - roles: array — Role definitions to create.
	 * - users: array — User definitions to create.
	 * - overwrite: bool — Whether to update existing users.
	 *
	 * @param array<string, mixed> $config User generation config.
	 * @return array{success: bool, created: int, errors: array<int, string>, data?: array}
	 */
	public function generate( array $config = [] ): array {
		$roles     = $config['roles'] ?? [];
		$users     = $config['users'] ?? [];
		$overwrite = $config['overwrite'] ?? false;

		$created = 0;
		$errors  = [];

		// Create roles first.
		if ( ! empty( $roles ) ) {
			$roleResult = $this->createRoles( $roles );
			$created   += $roleResult['created'];
			$errors     = array_merge( $errors, $roleResult['errors'] );
		}

		// Create users.
		if ( ! empty( $users ) ) {
			foreach ( $users as $userDef ) {
				try {
					$result = $this->createUser( $userDef, $overwrite );
					if ( $result['success'] ) {
						$created++;
					} else {
						$errors[] = $result['error'];
					}
				} catch ( \Throwable $e ) {
					$errors[] = sprintf( 'Error creating user "%s": %s', $userDef['username'] ?? 'unknown', $e->getMessage() );
				}
			}
		}

		return [
			'success' => empty( $errors ),
			'created' => $created,
			'errors'  => $errors,
			'data'    => [ 'credentials' => $this->credentials ],
		];
	}

	/**
	 * Get the description.
	 *
	 * @return string
	 */
	public function getDescription(): string {
		return 'Creates WordPress users, custom roles, and manages user capabilities.';
	}

	/**
	 * Get the generated credentials.
	 *
	 * @return array<string, array{email: string, password: string, role: string}>
	 */
	public function getCredentials(): array {
		return $this->credentials;
	}

	/**
	 * Create multiple custom roles.
	 *
	 * @param array $roles Role definitions.
	 * @return array{created: int, errors: array<int, string>}
	 */
	public function createRoles( array $roles ): array {
		$created = 0;
		$errors  = [];

		foreach ( $roles as $role ) {
			$slug        = $role['role'] ?? '';
			$name        = $role['name'] ?? $slug;
			$caps        = $role['capabilities'] ?? [];

			if ( '' === $slug ) {
				$errors[] = 'Role definition missing slug.';
				continue;
			}

			// Check if role already exists.
			$existingRole = get_role( $slug );

			if ( $existingRole ) {
				// Add capabilities to existing role.
				foreach ( $caps as $cap => $grant ) {
					$existingRole->add_cap( $cap, $grant );
				}
			} else {
				// Create new role.
				add_role( $slug, $name, $caps );
			}

			$created++;
		}

		return [ 'created' => $created, 'errors' => $errors ];
	}

	/**
	 * Create a single user.
	 *
	 * @param array $userDef  User definition.
	 * @param bool  $overwrite Whether to update existing user.
	 * @return array{success: bool, error?: string, user_id?: int}
	 */
	public function createUser( array $userDef, bool $overwrite = false ): array {
		$username = sanitize_user( $userDef['username'] ?? '', true );
		$email    = $userDef['email'] ?? '';
		$role     = $userDef['role'] ?? 'subscriber';
		$password = $userDef['password'] ?? $this->generatePassword();

		if ( '' === $username ) {
			return [ 'success' => false, 'error' => 'Username is required.' ];
		}

		if ( ! is_email( $email ) ) {
			return [ 'success' => false, 'error' => sprintf( 'Invalid email for user "%s": %s', $username, $email ) ];
		}

		// Check if user exists.
		$existingId = username_exists( $username );
		if ( $existingId ) {
			if ( ! $overwrite ) {
				// User exists, store password anyway for credential reporting.
				$this->credentials[ $username ] = [
					'email'    => $email,
					'password' => $password,
					'role'     => $role,
				];
				return [ 'success' => true, 'user_id' => $existingId ];
			}
			// Update existing user.
			wp_update_user( [
				'ID'         => $existingId,
				'user_email' => $email,
				'role'       => $role,
				'user_pass'  => $password,
			] );
		} else {
			// Create new user.
			$userId = wp_insert_user( [
				'user_login'   => $username,
				'user_email'   => $email,
				'user_pass'    => $password,
				'role'         => $role,
				'display_name' => $userDef['display_name'] ?? $username,
			] );

			if ( is_wp_error( $userId ) ) {
				return [ 'success' => false, 'error' => $userId->get_error_message() ];
			}

			$existingId = $userId;
		}

		// Store credentials for output.
		$this->credentials[ $username ] = [
			'email'    => $email,
			'password' => $password,
			'role'     => $role,
		];

		return [ 'success' => true, 'user_id' => $existingId ];
	}

	/**
	 * Generate a random password.
	 *
	 * @param int $length Length.
	 * @return string
	 */
	private function generatePassword( int $length = 20 ): string {
		$chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*()';
		$password = '';
		$max = strlen( $chars ) - 1;
		for ( $i = 0; $i < $length; $i++ ) {
			$password .= $chars[ random_int( 0, $max ) ];
		}
		return $password;
	}
}
