<?php
/**
 * Pages Table Repository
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
 * Repository for the multisite_pages table.
 *
 * Supports hierarchical page queries, breadcrumb generation,
 * slug-based lookups, and status aggregation.
 */
class Pages extends DB {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct( 'multisite_pages' );
	}

	/**
	 * Retrieve a page by its site ID and slug.
	 *
	 * @param  int    $site_id Site ID.
	 * @param  string $slug    Page slug.
	 * @return array|null      Page row, or null if not found.
	 */
	public function get_by_slug( int $site_id, string $slug ): ?array {
		$sql = $this->wpdb->prepare(
			"SELECT * FROM {$this->table_name} WHERE site_id = %d AND slug = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$site_id,
			$slug
		);

		$result = $this->wpdb->get_row( $sql, ARRAY_A );

		return false !== $result ? $result : null;
	}

	/**
	 * Get all pages for a site, optionally filtered by status.
	 *
	 * @param  int    $site_id Site ID.
	 * @param  string $status  Optional. Status filter ('publish', 'draft', 'trash').
	 *                         Default 'publish'.
	 * @return array<int, array>
	 */
	public function get_site_pages( int $site_id, string $status = 'publish' ): array {
		return $this->get_all(
			[
				'where'    => [
					'site_id' => $site_id,
					'status'  => $status,
				],
				'order_by' => 'menu_order',
				'order'    => 'ASC',
			]
		);
	}

	/**
	 * Get a hierarchical (nested) page tree for a site.
	 *
	 * Builds a multi-dimensional array based on parent/child relationships
	 * inferred from menu_order spacing. Pages with menu_order = 0 are
	 * considered top-level; children are nested under their parent by
	 * slug prefixes (e.g. parent-slug/child-slug).
	 *
	 * @param  int    $site_id Site ID.
	 * @param  string $status  Optional. Status filter. Default 'publish'.
	 * @return array<int, array> Nested page tree.
	 */
	public function get_tree( int $site_id, string $status = 'publish' ): array {
		$pages = $this->get_site_pages( $site_id, $status );

		if ( empty( $pages ) ) {
			return [];
		}

		// Index by ID.
		$indexed = [];
		foreach ( $pages as $page ) {
			$page['children'] = [];
			$indexed[ (int) $page['id'] ] = $page;
		}

		// Determine parent by slug hierarchy (e.g. "about/team" -> parent "about").
		$tree = [];
		foreach ( $indexed as $id => &$page ) {
			$slug       = $page['slug'];
			$parts      = explode( '/', $slug );
			$parent_slug = '';

			if ( count( $parts ) > 1 ) {
				array_pop( $parts );
				$parent_slug = implode( '/', $parts );
			}

			if ( '' !== $parent_slug ) {
				// Find parent by full slug prefix.
				$parent_id = $this->find_page_by_slug_prefix( $indexed, $parent_slug );
				if ( null !== $parent_id ) {
					$indexed[ $parent_id ]['children'][] = &$page;
					continue;
				}
			}

			$tree[] = &$page;
		}
		unset( $page );

		return $tree;
	}

	/**
	 * Get breadcrumbs for a page as an array of ancestor titles and slugs.
	 *
	 * @param  int $page_id Page ID.
	 * @return array<int, array{id: int, title: string, slug: string}> Breadcrumb trail.
	 */
	public function get_breadcrumbs( int $page_id ): array {
		$page = $this->get( $page_id );

		if ( null === $page ) {
			return [];
		}

		$breadcrumbs = [
			[
				'id'    => (int) $page['id'],
				'title' => $page['title'],
				'slug'  => $page['slug'],
			],
		];

		// Walk up the slug hierarchy.
		$slug   = $page['slug'];
		$parts  = explode( '/', $slug );
		$trail  = [];

		while ( count( $parts ) > 1 ) {
			array_pop( $parts );
			$parent_slug = implode( '/', $parts );

			$parent = $this->get_by_slug( (int) $page['site_id'], $parent_slug );
			if ( null !== $parent ) {
				$trail[] = [
					'id'    => (int) $parent['id'],
					'title' => $parent['title'],
					'slug'  => $parent['slug'],
				];
			}
		}

		return array_reverse( $trail );
	}

	/**
	 * Get direct child pages of a given page.
	 *
	 * Children are identified by slug prefix matching the parent slug.
	 *
	 * @param  int $page_id Parent page ID.
	 * @return array<int, array>
	 */
	public function get_children( int $page_id ): array {
		$parent = $this->get( $page_id );

		if ( null === $parent ) {
			return [];
		}

		$parent_slug = $parent['slug'];

		$sql = $this->wpdb->prepare(
			"SELECT * FROM {$this->table_name}
			 WHERE site_id = %d
			   AND slug LIKE %s
			   AND slug != %s
			   AND id != %d
			 ORDER BY menu_order ASC",
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$parent['site_id'],
			$this->wpdb->esc_like( $parent_slug ) . '/%',
			$parent_slug,
			$page_id
		);

		$results = $this->wpdb->get_results( $sql, ARRAY_A );

		return is_array( $results ) ? $results : [];
	}

	/**
	 * Get all ancestor pages up to the root.
	 *
	 * @param  int $page_id Page ID.
	 * @return array<int, array>
	 */
	public function get_parents( int $page_id ): array {
		return $this->get_breadcrumbs( $page_id );
	}

	/**
	 * Update the menu order of a page.
	 *
	 * @param  int $page_id   Page ID.
	 * @param  int $new_order New menu_order value.
	 * @return bool|\WP_Error
	 */
	public function reorder( int $page_id, int $new_order ) {
		return $this->update( $page_id, [ 'menu_order' => $new_order ] );
	}

	/**
	 * Search pages within a site by title or content.
	 *
	 * @param  int    $site_id Site ID.
	 * @param  string $term    Search term.
	 * @return array<int, array>
	 */
	public function search( int $site_id, string $term ): array {
		$like = '%' . $this->wpdb->esc_like( $term ) . '%';

		$sql = $this->wpdb->prepare(
			"SELECT * FROM {$this->table_name}
			 WHERE site_id = %d
			   AND ( title LIKE %s OR content LIKE %s OR excerpt LIKE %s )
			 ORDER BY menu_order ASC",
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$site_id,
			$like,
			$like,
			$like
		);

		return $this->query( $sql );
	}

	/**
	 * Get page counts grouped by status for a given site.
	 *
	 * @param  int $site_id Site ID.
	 * @return array<string, int> Status => count map.
	 */
	public function get_page_count_by_status( int $site_id ): array {
		$sql = $this->wpdb->prepare(
			"SELECT status, COUNT(*) as count
			 FROM {$this->table_name}
			 WHERE site_id = %d
			 GROUP BY status",
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$site_id
		);

		$results = $this->wpdb->get_results( $sql, ARRAY_A );

		if ( ! is_array( $results ) ) {
			return [];
		}

		$counts = [
			'draft'   => 0,
			'publish' => 0,
			'trash'   => 0,
		];

		foreach ( $results as $row ) {
			$status = $row['status'];
			if ( isset( $counts[ $status ] ) ) {
				$counts[ $status ] = (int) $row['count'];
			}
		}

		return $counts;
	}

	/**
	 * Find a page ID by matching a full slug prefix in an indexed array.
	 *
	 * @param  array  $indexed    Pages indexed by ID.
	 * @param  string $slug_prefix The slug prefix to match.
	 * @return int|null            Matched page ID, or null.
	 */
	private function find_page_by_slug_prefix( array $indexed, string $slug_prefix ): ?int {
		foreach ( $indexed as $id => $page ) {
			if ( $page['slug'] === $slug_prefix ) {
				return (int) $id;
			}
		}

		return null;
	}
}
