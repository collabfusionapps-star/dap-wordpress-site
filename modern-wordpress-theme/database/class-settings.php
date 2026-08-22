<?php
/**
 * Settings Table Repository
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
 * Repository for the multisite_settings table.
 *
 * Provides a key-value store per site with autoload support.
 * Designed to mirror the WordPress options API pattern but scoped
 * to individual sites in the multi-site network.
 */
class Settings extends DB {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct( 'multisite_settings' );
	}

	/**
	 * Get a single setting value by key for a site.
	 *
	 * @param  int    $site_id Site ID.
	 * @param  string $key     Setting key.
	 * @param  mixed  $default Default value returned if the key does not exist.
	 * @return mixed           Setting value (string) or the $default.
	 */
	public function get_setting( int $site_id, string $key, $default = null ) {
		$sql = $this->wpdb->prepare(
			"SELECT setting_value FROM {$this->table_name}
			 WHERE site_id = %d AND setting_key = %s
			 LIMIT 1",
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$site_id,
			$key
		);

		$value = $this->wpdb->get_var( $sql );

		return null !== $value ? $value : $default;
	}

	/**
	 * Set a setting value for a site (insert or update).
	 *
	 * Uses an UPSERT pattern: attempts INSERT; on duplicate key, UPDATE.
	 *
	 * @param  int    $site_id Site ID.
	 * @param  string $key     Setting key.
	 * @param  string $value   Setting value.
	 * @return bool|\WP_Error  True on success, WP_Error on failure.
	 */
	public function set_setting( int $site_id, string $key, string $value ) {
		$result = $this->wpdb->query(
			$this->wpdb->prepare(
				"INSERT INTO {$this->table_name} (site_id, setting_key, setting_value, created_at, updated_at)
				 VALUES (%d, %s, %s, NOW(), NOW())
				 ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()",
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$site_id,
				$key,
				$value
			)
		);

		if ( false === $result ) {
			return new \WP_Error(
				'db_set_setting_error',
				esc_html__( 'Failed to set setting: ', 'modern-theme' ) . $this->wpdb->last_error
			);
		}

		return true;
	}

	/**
	 * Delete a single setting.
	 *
	 * @param  int    $site_id Site ID.
	 * @param  string $key     Setting key.
	 * @return bool|\WP_Error
	 */
	public function delete_setting( int $site_id, string $key ) {
		$result = $this->wpdb->delete(
			$this->table_name,
			[
				'site_id'     => $site_id,
				'setting_key' => $key,
			]
		);

		if ( false === $result ) {
			return new \WP_Error(
				'db_delete_setting_error',
				esc_html__( 'Failed to delete setting: ', 'modern-theme' ) . $this->wpdb->last_error
			);
		}

		return true;
	}

	/**
	 * Get all settings for a site as a key => value array.
	 *
	 * @param  int $site_id Site ID.
	 * @return array<string, string>
	 */
	public function get_all_site_settings( int $site_id ): array {
		$sql = $this->wpdb->prepare(
			"SELECT setting_key, setting_value FROM {$this->table_name}
			 WHERE site_id = %d
			 ORDER BY setting_key ASC",
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$site_id
		);

		$results = $this->wpdb->get_results( $sql, ARRAY_A );

		if ( ! is_array( $results ) ) {
			return [];
		}

		$settings = [];
		foreach ( $results as $row ) {
			$settings[ $row['setting_key'] ] = $row['setting_value'];
		}

		return $settings;
	}

	/**
	 * Get all settings for a site where autoload = 1.
	 *
	 * These are typically loaded on every page and should be cached.
	 *
	 * @param  int $site_id Site ID.
	 * @return array<string, string>
	 */
	public function get_autoload_settings( int $site_id ): array {
		$sql = $this->wpdb->prepare(
			"SELECT setting_key, setting_value FROM {$this->table_name}
			 WHERE site_id = %d AND autoload = 1
			 ORDER BY setting_key ASC",
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$site_id
		);

		$results = $this->wpdb->get_results( $sql, ARRAY_A );

		if ( ! is_array( $results ) ) {
			return [];
		}

		$settings = [];
		foreach ( $results as $row ) {
			$settings[ $row['setting_key'] ] = $row['setting_value'];
		}

		return $settings;
	}

	/**
	 * Set multiple settings at once (bulk upsert).
	 *
	 * @param  int    $site_id  Site ID.
	 * @param  array  $settings Key => value pairs.
	 * @return bool|\WP_Error   True if all succeeded.
	 */
	public function set_multiple( int $site_id, array $settings ) {
		foreach ( $settings as $key => $value ) {
			$result = $this->set_setting( $site_id, (string) $key, (string) $value );

			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		return true;
	}

	/**
	 * Delete all settings for a site (cascade).
	 *
	 * Useful when removing a site entirely.
	 *
	 * @param  int $site_id Site ID.
	 * @return bool|\WP_Error
	 */
	public function delete_site_settings( int $site_id ) {
		$result = $this->wpdb->delete(
			$this->table_name,
			[ 'site_id' => $site_id ]
		);

		if ( false === $result ) {
			return new \WP_Error(
				'db_delete_site_settings_error',
				esc_html__( 'Failed to delete site settings: ', 'modern-theme' ) . $this->wpdb->last_error
			);
		}

		return true;
	}
}
