<?php
/**
 * Users Table Repository
 *
 * @package ModernTheme\Database
 * @since   1.0.0
 */

declare(strict_types=1);

namespace ModernTheme\Database;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Repository for the multisite_users table.
 *
 * Provides authentication (via wp_hash_password), role management,
 * site-scoped lookups, and search across email/display_name.
 */
class Users extends DB {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct( 'multisite_users' );
	}

	/**
	 * Retrieve a user by email address.
	 *
	 * @param  string $email Email address.
	 * @return array|null    User row, or null if not found.
	 */
	public function get_by_email( string $email ): ?array {
		return $this->get_by( 'email', $email );
	}

	/**
	 * Authenticate a user by email and password.
	 *
	 * Uses wp_check_password() against the stored password_hash.
	 *
	 * @param  string $email    User email.
	 * @param  string $password Plain-text password.
	 * @return array|null       User row on success, null on failure.
	 */
	public function authenticate( string $email, string $password ): ?array {
		$user = $this->get_by_email( $email );

		if ( null === $user ) {
			return null;
		}

		if ( ! wp_check_password( $password, $user['password_hash'] ) ) {
			return null;
		}

		// Update last login timestamp.
		$this->update_last_login( (int) $user['id'] );

		return $user;
	}

	/**
	 * Get all users belonging to a specific site.
	 *
	 * @param  int  $site_id Site ID.
	 * @return array<int, array>
	 */
	public function get_site_users( int $site_id ): array {
		return $this->get_all(
			[
				'where'    => [ 'site_id' => $site_id ],
				'order_by' => 'display_name',
				'order'    => 'ASC',
			]
		);
	}

	/**
	 * Get all users with a specific role (across all sites).
	 *
	 * @param  string $role Role name (e.g. 'editor', 'subscriber').
	 * @return array<int, array>
	 */
	public function get_users_by_role( string $role ): array {
		return $this->get_all(
			[
				'where'    => [ 'role' => $role ],
				'order_by' => 'display_name',
				'order'    => 'ASC',
			]
		);
	}

	/**
	 * Update the last_login timestamp for a user.
	 *
	 * @param  int $id User ID.
	 * @return bool|\WP_Error
	 */
	public function update_last_login( int $id ) {
		return $this->update(
			$id,
			[
				'last_login' => current_time( 'mysql', true ),
			]
		);
	}

	/**
	 * Get user counts grouped by role for a specific site.
	 *
	 * @param  int $site_id Site ID.
	 * @return array<string, int> Role => count map.
	 */
	public function get_user_counts_by_role( int $site_id ): array {
		$sql = $this->wpdb->prepare(
			"SELECT role, COUNT(*) as count
			 FROM {$this->table_name}
			 WHERE site_id = %d
			 GROUP BY role",
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$site_id
		);

		$results = $this->wpdb->get_results( $sql, ARRAY_A );

		if ( ! is_array( $results ) ) {
			return [];
		}

		$counts = [
			'super_admin' => 0,
			'admin'       => 0,
			'editor'      => 0,
			'author'      => 0,
			'subscriber'  => 0,
		];

		foreach ( $results as $row ) {
			$role = $row['role'];
			if ( isset( $counts[ $role ] ) ) {
				$counts[ $role ] = (int) $row['count'];
			}
		}

		return $counts;
	}

	/**
	 * Search users by email or display name.
	 *
	 * @param  string $term Search term.
	 * @return array<int, array>
	 */
	public function search( string $term ): array {
		$like = '%' . $this->wpdb->esc_like( $term ) . '%';

		$sql = $this->wpdb->prepare(
			"SELECT * FROM {$this->table_name}
			 WHERE email LIKE %s OR display_name LIKE %s
			 ORDER BY display_name ASC",
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$like,
			$like
		);

		return $this->query( $sql );
	}

	/**
	 * Change a user's role.
	 *
	 * @param  int    $id       User ID.
	 * @param  string $new_role New role. Must be one of the allowed ENUM values.
	 * @return bool|\WP_Error
	 */
	public function change_role( int $id, string $new_role ) {
		$allowed_roles = [ 'super_admin', 'admin', 'editor', 'author', 'subscriber' ];

		if ( ! in_array( $new_role, $allowed_roles, true ) ) {
			return new \WP_Error(
				'invalid_role',
				esc_html__( 'Invalid user role: ', 'modern-theme' ) . $new_role
			);
		}

		return $this->update( $id, [ 'role' => $new_role ] );
	}

	/**
	 * Set (hash and store) a new password for a user.
	 *
	 * @param  int    $id          User ID.
	 * @param  string $new_password Plain-text new password.
	 * @return bool|\WP_Error
	 */
	public function set_password( int $id, string $new_password ) {
		$password_hash = wp_hash_password( $new_password );

		return $this->update(
			$id,
			[
				'password_hash' => $password_hash,
			]
		);
	}
}
