<?php
/**
 * Source manager — CRUD for import sources.
 *
 * @package ContentSyndication\Manager
 */

namespace ContentSyndication\Manager;

use ContentSyndication\Database\Schema;
use ContentSyndication\Exceptions\ValidationException;
use ContentSyndication\Logger\DatabaseLogger;
use ContentSyndication\Models\Source;
use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * Manages CRUD operations for import sources.
 *
 * @since 1.0.0
 */
class SourceManager {

	/**
	 * WordPress database.
	 *
	 * @var wpdb
	 */
	private wpdb $wpdb;

	/**
	 * Sources table name.
	 *
	 * @var string
	 */
	private string $table;

	/**
	 * Logger instance.
	 *
	 * @var DatabaseLogger
	 */
	private DatabaseLogger $logger;

	/**
	 * Constructor.
	 *
	 * @param Schema         $schema Database schema handler.
	 * @param DatabaseLogger $logger Logger instance.
	 */
	public function __construct( Schema $schema, DatabaseLogger $logger ) {
		global $wpdb;
		$this->wpdb  = $wpdb;
		$this->table = $schema->get_sources_table();
		$this->logger = $logger;
	}

	/**
	 * Create a new source.
	 *
	 * @param array $data Source data.
	 *
	 * @return int Source ID.
	 *
	 * @throws ValidationException On invalid data.
	 */
	public function create( array $data ): int {
		$data = $this->validate( $data );

		$this->wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$this->table,
			$data,
			$this->get_insert_format( $data )
		);

		$id = (int) $this->wpdb->insert_id;

		$this->logger->log( $id, 'source_created', sprintf(
			/* translators: %s: Source name */
			__( 'Source "%s" created.', 'content-syndication' ),
			$data['name']
		) );

		return $id;
	}

	/**
	 * Update an existing source.
	 *
	 * @param int   $id   Source ID.
	 * @param array $data Source data to update.
	 *
	 * @return bool
	 *
	 * @throws ValidationException On invalid data.
	 */
	public function update( int $id, array $data ): bool {
		$data = $this->validate( $data, true );

		if ( empty( $data ) ) {
			return false;
		}

		$updated = $this->wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$this->table,
			$data,
			array( 'id' => $id ),
			$this->get_insert_format( $data ),
			array( '%d' )
		);

		if ( $updated ) {
			$this->logger->log( $id, 'source_updated', __( 'Source updated.', 'content-syndication' ) );
		}

		return (bool) $updated;
	}

	/**
	 * Delete a source.
	 *
	 * @param int $id Source ID.
	 *
	 * @return bool
	 */
	public function delete( int $id ): bool {
		$deleted = $this->wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$this->table,
			array( 'id' => $id ),
			array( '%d' )
		);

		if ( $deleted ) {
			$this->logger->log( $id, 'source_deleted', __( 'Source deleted.', 'content-syndication' ) );
		}

		return (bool) $deleted;
	}

	/**
	 * Get a single source by ID.
	 *
	 * @param int $id Source ID.
	 *
	 * @return Source|null
	 */
	public function get( int $id ): ?Source {
		$row = $this->wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$this->wpdb->prepare(
				"SELECT * FROM {$this->table} WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$id
			)
		);

		return $row ? Source::from_db_row( $row ) : null;
	}

	/**
	 * Get all sources, optionally filtered.
	 *
	 * @param array $args Query args (number, offset, is_active, orderby, order).
	 *
	 * @return Source[]
	 */
	public function get_all( array $args = array() ): array {
		$defaults = array(
			'number'    => 20,
			'offset'    => 0,
			'is_active' => null,
			'orderby'   => 'created_at',
			'order'     => 'DESC',
		);

		$args = array_merge( $defaults, $args );

		$where = '1=1';
		$prepared = array();

		if ( null !== $args['is_active'] ) {
			$where .= ' AND is_active = %d';
			$prepared[] = (int) $args['is_active'];
		}

		$allowed_orderby = array( 'id', 'name', 'source_type', 'created_at', 'last_import_at' );
		$orderby = in_array( $args['orderby'], $allowed_orderby, true ) ? $args['orderby'] : 'created_at';
		$order   = 'DESC' === strtoupper( $args['order'] ) ? 'DESC' : 'ASC';

		$limit  = '';
		if ( $args['number'] > 0 ) {
			$limit = $this->wpdb->prepare( 'LIMIT %d OFFSET %d', (int) $args['number'], (int) $args['offset'] );
		}

		$sql = "SELECT * FROM {$this->table} WHERE {$where} ORDER BY {$orderby} {$order} {$limit}"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! empty( $prepared ) ) {
			$sql = $this->wpdb->prepare( $sql, ...$prepared ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}

		$rows = $this->wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery

		return array_map( array( Source::class, 'from_db_row' ), $rows );
	}

	/**
	 * Get total source count.
	 *
	 * @param bool|null $is_active Filter by active status.
	 *
	 * @return int
	 */
	public function count( ?bool $is_active = null ): int {
		$where = '1=1';
		$prepared = array();

		if ( null !== $is_active ) {
			$where .= ' AND is_active = %d';
			$prepared[] = (int) $is_active;
		}

		$sql = "SELECT COUNT(*) FROM {$this->table} WHERE {$where}"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! empty( $prepared ) ) {
			$sql = $this->wpdb->prepare( $sql, ...$prepared ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}

		return (int) $this->wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery
	}

	/**
	 * Validate and sanitize source data.
	 *
	 * @param array $data    Raw data.
	 * @param bool  $is_partial Allow partial data for updates.
	 *
	 * @return array Sanitized data.
	 *
	 * @throws ValidationException On validation failure.
	 */
	private function validate( array $data, bool $is_partial = false ): array {
		$errors = array();
		$clean  = array();

		if ( ! $is_partial || isset( $data['name'] ) ) {
			$name = sanitize_text_field( $data['name'] ?? '' );
			if ( empty( $name ) ) {
				$errors['name'] = __( 'Source name is required.', 'content-syndication' );
			} else {
				$clean['name'] = $name;
			}
		}

		if ( ! $is_partial || isset( $data['feed_url'] ) ) {
			$url = esc_url_raw( $data['feed_url'] ?? '' );
			if ( empty( $url ) ) {
				$errors['feed_url'] = __( 'A valid feed URL is required.', 'content-syndication' );
			} else {
				$clean['feed_url'] = $url;
			}
		}

		if ( isset( $data['source_type'] ) ) {
			$clean['source_type'] = sanitize_key( $data['source_type'] );
		}
		if ( isset( $data['post_type'] ) ) {
			$clean['post_type'] = sanitize_key( $data['post_type'] );
		}
		if ( isset( $data['post_status'] ) ) {
			$clean['post_status'] = sanitize_key( $data['post_status'] );
		}
		if ( isset( $data['post_author'] ) ) {
			$clean['post_author'] = (int) $data['post_author'];
		}
		if ( isset( $data['schedule'] ) ) {
			$clean['schedule'] = sanitize_key( $data['schedule'] );
		}
		if ( isset( $data['retry_limit'] ) ) {
			$clean['retry_limit'] = min( 10, max( 0, (int) $data['retry_limit'] ) );
		}
		if ( isset( $data['timeout'] ) ) {
			$clean['timeout'] = min( 300, max( 5, (int) $data['timeout'] ) );
		}
		if ( isset( $data['dedup_strategy'] ) ) {
			$clean['dedup_strategy'] = sanitize_key( $data['dedup_strategy'] );
		}
		if ( isset( $data['dedup_scope'] ) ) {
			$clean['dedup_scope'] = sanitize_key( $data['dedup_scope'] );
		}
		if ( isset( $data['is_active'] ) ) {
			$clean['is_active'] = (int) (bool) $data['is_active'];
		}
		if ( isset( $data['field_mapping'] ) ) {
			$clean['field_mapping'] = is_string( $data['field_mapping'] ) ? $data['field_mapping'] : wp_json_encode( $data['field_mapping'] );
		}
		if ( isset( $data['http_headers'] ) ) {
			$clean['http_headers'] = is_string( $data['http_headers'] ) ? $data['http_headers'] : wp_json_encode( $data['http_headers'] );
		}
		if ( isset( $data['http_body'] ) ) {
			$clean['http_body'] = is_string( $data['http_body'] ) ? $data['http_body'] : wp_json_encode( $data['http_body'] );
		}

		if ( ! empty( $errors ) ) {
			throw new ValidationException(
				__( 'Source validation failed.', 'content-syndication' ),
				0,
				null,
				$errors
			);
		}

		return $clean;
	}

	/**
	 * Get insert format for wpdb based on data keys.
	 *
	 * @param array $data Data array.
	 *
	 * @return array Format strings.
	 */
	private function get_insert_format( array $data ): array {
		$format = array();

		foreach ( $data as $key => $value ) {
			switch ( true ) {
				case in_array( $key, array( 'id', 'post_author', 'retry_limit', 'timeout', 'is_active' ), true ):
					$format[] = '%d';
					break;
				default:
					$format[] = '%s';
					break;
			}
		}

		return $format;
	}
}
