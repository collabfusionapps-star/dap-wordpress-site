<?php
/**
 * Sites Table Repository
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
 * Repository for the multisite_sites table.
 *
 * @method array|null get( int $id )
 * @method int|\WP_Error insert( array $data )
 * @method bool|\WP_Error update( int $id, array $data )
 * @method bool|\WP_Error delete( int $id )
 */
class Sites extends DB {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct( 'multisite_sites' );
	}

	/**
	 * Retrieve a site by its domain.
	 *
	 * @param  string $domain Domain name (e.g. "example.com").
	 * @return array|null     Site row, or null if not found.
	 */
	public function get_by_domain( string $domain ): ?array {
		return $this->get_by( 'domain', $domain );
	}

	/**
	 * Activate a site.
	 *
	 * @param  int $id Site ID.
	 * @return bool|\WP_Error
	 */
	public function activate( int $id ) {
		return $this->update( $id, [ 'status' => 'active' ] );
	}

	/**
	 * Suspend a site.
	 *
	 * @param  int $id Site ID.
	 * @return bool|\WP_Error
	 */
	public function suspend( int $id ) {
		return $this->update( $id, [ 'status' => 'suspended' ] );
	}

	/**
	 * Archive a site.
	 *
	 * @param  int $id Site ID.
	 * @return bool|\WP_Error
	 */
	public function archive( int $id ) {
		return $this->update( $id, [ 'status' => 'archived' ] );
	}

	/**
	 * Retrieve all active sites.
	 *
	 * @return array<int, array>
	 */
	public function get_active_sites(): array {
		return $this->get_all(
			[
				'where'    => [ 'status' => 'active' ],
				'order_by' => 'name',
				'order'    => 'ASC',
			]
		);
	}

	/**
	 * Get aggregate statistics for a site.
	 *
	 * Returns counts of pages, media, and users belonging to the site.
	 *
	 * @param  int      $id Site ID.
	 * @return array{
	 *     site_id: int,
	 *     total_pages: int,
	 *     total_media: int,
	 *     total_users: int,
	 *     published_pages: int,
	 *     draft_pages: int
	 * }|null Null if site does not exist.
	 */
	public function get_stats( int $id ): ?array {
		if ( ! $this->exists( $id ) ) {
			return null;
		}

		$pages_db = new Pages();
		$media_db = new Media();
		$users_db = new Users();

		return [
			'site_id'         => $id,
			'total_pages'     => $pages_db->count( [ 'site_id' => $id ] ),
			'total_media'     => $media_db->count( [ 'site_id' => $id ] ),
			'total_users'     => $users_db->count( [ 'site_id' => $id ] ),
			'published_pages' => $pages_db->count(
				[
					'site_id' => $id,
					'status'  => 'publish',
				]
			),
			'draft_pages'     => $pages_db->count(
				[
					'site_id' => $id,
					'status'  => 'draft',
				]
			),
		];
	}

	/**
	 * Search sites by domain name (partial match).
	 *
	 * Uses a LIKE query on the domain column.
	 *
	 * @param  string $search_term Search term.
	 * @return array<int, array>
	 */
	public function search_by_domain( string $search_term ): array {
		$sql = $this->wpdb->prepare(
			"SELECT * FROM {$this->table_name} WHERE domain LIKE %s ORDER BY domain ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			'%' . $this->wpdb->esc_like( $search_term ) . '%'
		);

		return $this->query( $sql );
	}
}
