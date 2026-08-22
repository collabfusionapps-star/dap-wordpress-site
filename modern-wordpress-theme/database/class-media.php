<?php
/**
 * Media Table Repository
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
 * Repository for the multisite_media table.
 *
 * Handles file metadata, type filtering, upload statistics,
 * orphan detection, and metadata updates.
 */
class Media extends DB {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct( 'multisite_media' );
	}

	/**
	 * Get all media for a site, optionally filtered by MIME type.
	 *
	 * @param  int    $site_id Site ID.
	 * @param  string $type    Optional. MIME type filter (e.g. 'image/jpeg').
	 *                         Empty string means no filter.
	 * @return array<int, array>
	 */
	public function get_site_media( int $site_id, string $type = '' ): array {
		$where = [ 'site_id' => $site_id ];

		if ( '' !== $type ) {
			$where['type'] = $type;
		}

		return $this->get_all(
			[
				'where'    => $where,
				'order_by' => 'created_at',
				'order'    => 'DESC',
			]
		);
	}

	/**
	 * Get all media of a specific MIME type across all sites.
	 *
	 * @param  string $type MIME type (e.g. 'image/jpeg').
	 * @return array<int, array>
	 */
	public function get_by_type( string $type ): array {
		return $this->get_all(
			[
				'where'    => [ 'type' => $type ],
				'order_by' => 'created_at',
				'order'    => 'DESC',
			]
		);
	}

	/**
	 * Get media storage statistics for a site.
	 *
	 * @param  int $site_id Site ID.
	 * @return array{
	 *     total_files: int,
	 *     total_size: int,
	 *     images: int,
	 *     documents: int,
	 *     video: int,
	 *     audio: int,
	 *     other: int,
	 *     average_file_size: float
	 * }
	 */
	public function get_media_stats( int $site_id ): array {
		$stats = [
			'total_files'      => 0,
			'total_size'       => 0,
			'images'           => 0,
			'documents'        => 0,
			'video'            => 0,
			'audio'            => 0,
			'other'            => 0,
			'average_file_size' => 0.0,
		];

		$sql = $this->wpdb->prepare(
			"SELECT
				COUNT(*) as total_files,
				COALESCE(SUM(file_size), 0) as total_size,
				COALESCE(AVG(file_size), 0) as avg_size,
				SUM(CASE WHEN type LIKE 'image%%' THEN 1 ELSE 0 END) as images,
				SUM(CASE WHEN type IN ('application/pdf','application/msword','application/vnd.openxmlformats-officedocument.wordprocessingml.document','application/vnd.ms-excel','text/plain','text/csv') THEN 1 ELSE 0 END) as documents,
				SUM(CASE WHEN type LIKE 'video%%' THEN 1 ELSE 0 END) as video,
				SUM(CASE WHEN type LIKE 'audio%%' THEN 1 ELSE 0 END) as audio,
				SUM(CASE WHEN type NOT LIKE 'image%%' AND type NOT LIKE 'video%%' AND type NOT LIKE 'audio%%' AND type NOT IN ('application/pdf','application/msword','application/vnd.openxmlformats-officedocument.wordprocessingml.document','application/vnd.ms-excel','text/plain','text/csv') THEN 1 ELSE 0 END) as other
			 FROM {$this->table_name}
			 WHERE site_id = %d",
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$site_id
		);

		$result = $this->wpdb->get_row( $sql, ARRAY_A );

		if ( null !== $result ) {
			$stats['total_files']      = (int) $result['total_files'];
			$stats['total_size']       = (int) $result['total_size'];
			$stats['average_file_size'] = (float) $result['avg_size'];
			$stats['images']           = (int) $result['images'];
			$stats['documents']        = (int) $result['documents'];
			$stats['video']            = (int) $result['video'];
			$stats['audio']            = (int) $result['audio'];
			$stats['other']            = (int) $result['other'];
		}

		return $stats;
	}

	/**
	 * Get recent uploads for a site.
	 *
	 * @param  int $site_id Site ID.
	 * @param  int $limit   Number of results. Default 10.
	 * @return array<int, array>
	 */
	public function get_recent_uploads( int $site_id, int $limit = 10 ): array {
		return $this->get_all(
			[
				'where'    => [ 'site_id' => $site_id ],
				'order_by' => 'created_at',
				'order'    => 'DESC',
				'limit'    => max( 1, $limit ),
			]
		);
	}

	/**
	 * Delete a media record by URL and site ID.
	 *
	 * Useful for cleaning up when a file is removed from storage.
	 *
	 * @param  string $url     File URL.
	 * @param  int    $site_id Site ID.
	 * @return bool|\WP_Error  True on success, WP_Error on failure.
	 */
	public function delete_by_url( string $url, int $site_id ) {
		$result = $this->wpdb->delete(
			$this->table_name,
			[
				'url'     => $url,
				'site_id' => $site_id,
			]
		);

		if ( false === $result ) {
			return new \WP_Error(
				'db_delete_error',
				esc_html__( 'Failed to delete media by URL: ', 'modern-theme' ) . $this->wpdb->last_error
			);
		}

		return true;
	}

	/**
	 * Find media records whose site_id does not match any active site.
	 *
	 * @return array<int, array> Orphaned media records.
	 */
	public function get_orphaned_media(): array {
		$sites_table = $this->wpdb->prefix . 'multisite_sites';

		$sql = "SELECT m.*
				FROM {$this->table_name} m
				LEFT JOIN {$sites_table} s ON m.site_id = s.id
				WHERE s.id IS NULL
				ORDER BY m.created_at DESC";

		return $this->query( $sql );
	}

	/**
	 * Update the metadata JSON column for a media record.
	 *
	 * @param  int   $id       Media ID.
	 * @param  array $metadata Associative array of metadata to store.
	 * @return bool|\WP_Error
	 */
	public function update_metadata( int $id, array $metadata ) {
		$encoded = wp_json_encode( $metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );

		if ( false === $encoded ) {
			return new \WP_Error(
				'metadata_encode_error',
				esc_html__( 'Failed to encode metadata as JSON.', 'modern-theme' )
			);
		}

		return $this->update( $id, [ 'metadata' => $encoded ] );
	}
}
