<?php
/**
 * Database Abstraction Layer
 *
 * Provides a thin, secure wrapper around $wpdb for multi-site tables.
 * Every query uses $wpdb->prepare() with proper placeholders.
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
 * Base database access class.
 *
 * All multi-site table classes extend this to inherit consistent
 * CRUD operations and query building with automatic SQL injection
 * protection via $wpdb->prepare().
 *
 * @phpstan-type WhereCondition array<string, mixed>
 */
class DB {

	/**
	 * WordPress database abstraction instance.
	 *
	 * @var \wpdb
	 */
	protected \wpdb $wpdb;

	/**
	 * Full prefixed table name (e.g. "wp_multisite_sites").
	 *
	 * @var string
	 */
	protected string $table_name;

	/**
	 * Primary key column name.
	 *
	 * @var string
	 */
	protected string $primary_key = 'id';

	/**
	 * Constructor.
	 *
	 * @param string $table_name   Unprefixed table name (e.g. "multisite_sites").
	 *                             The $wpdb->prefix is prepended automatically.
	 * @param string $primary_key  Primary key column name. Default 'id'.
	 */
	public function __construct( string $table_name, string $primary_key = 'id' ) {
		global $wpdb;
		$this->wpdb        = $wpdb;
		$this->table_name  = $wpdb->prefix . $table_name;
		$this->primary_key = $primary_key;
	}

	/**
	 * Retrieve a single record by primary key.
	 *
	 * @param  int $id Record ID.
	 * @return array|null Associative array of the row, or null if not found.
	 */
	public function get( int $id ): ?array {
		$sql = $this->wpdb->prepare(
			"SELECT * FROM {$this->table_name} WHERE {$this->primary_key} = %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$id
		);

		$result = $this->wpdb->get_row( $sql, ARRAY_A );

		return false !== $result ? $result : null;
	}

	/**
	 * Retrieve multiple records with optional filtering, ordering, and pagination.
	 *
	 * Accepted $args keys:
	 *   - where    (array)  Key/value condition pairs, joined with AND, all using '='.
	 *   - order_by (string) Column name to sort by.
	 *   - order    (string) 'ASC' or 'DESC'. Default 'DESC'.
	 *   - limit    (int)    Maximum rows to return.
	 *   - offset   (int)    Row offset for pagination.
	 *
	 * @param  array $args Query arguments (see docblock).
	 * @return array<int, array> Array of row associative arrays.
	 */
	public function get_all( array $args = [] ): array {
		$sql = "SELECT * FROM {$this->table_name}"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$values = [];

		// WHERE clause.
		if ( ! empty( $args['where'] ) && is_array( $args['where'] ) ) {
			$conditions = $this->build_where_conditions( $args['where'], $values );
			if ( ! empty( $conditions ) ) {
				$sql .= ' WHERE ' . implode( ' AND ', $conditions );
			}
		}

		// ORDER BY clause.
		if ( ! empty( $args['order_by'] ) ) {
			$order_by = preg_replace( '/[^a-zA-Z0-9_\.]/', '', $args['order_by'] );
			$order    = ! empty( $args['order'] ) && strtoupper( $args['order'] ) === 'ASC' ? 'ASC' : 'DESC';
			$sql     .= " ORDER BY {$order_by} {$order}"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		// LIMIT clause.
		if ( isset( $args['limit'] ) ) {
			$limit  = max( 0, (int) $args['limit'] );
			$offset = isset( $args['offset'] ) ? max( 0, (int) $args['offset'] ) : 0;

			if ( $offset > 0 ) {
				$sql .= $this->wpdb->prepare( ' LIMIT %d, %d', $offset, $limit ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			} else {
				$sql .= $this->wpdb->prepare( ' LIMIT %d', $limit ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}
		}

		if ( ! empty( $values ) ) {
			$sql = $this->wpdb->prepare( $sql, $values ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}

		$results = $this->wpdb->get_results( $sql, ARRAY_A );

		return is_array( $results ) ? $results : [];
	}

	/**
	 * Insert a new record.
	 *
	 * @param  array $data Column key/value pairs to insert.
	 * @return int|\WP_Error Inserted row ID on success, WP_Error on failure.
	 */
	public function insert( array $data ) {
		$result = $this->wpdb->insert( $this->table_name, $data );

		if ( false === $result ) {
			return new \WP_Error(
				'db_insert_error',
				esc_html__( 'Database insert failed: ', 'modern-theme' ) . $this->wpdb->last_error
			);
		}

		return (int) $this->wpdb->insert_id;
	}

	/**
	 * Update an existing record.
	 *
	 * @param  int   $id   Record ID.
	 * @param  array $data Column key/value pairs to update.
	 * @return bool|\WP_Error True on success, WP_Error on failure.
	 */
	public function update( int $id, array $data ) {
		$result = $this->wpdb->update(
			$this->table_name,
			$data,
			[ $this->primary_key => $id ]
		);

		if ( false === $result ) {
			return new \WP_Error(
				'db_update_error',
				esc_html__( 'Database update failed: ', 'modern-theme' ) . $this->wpdb->last_error
			);
		}

		return true;
	}

	/**
	 * Delete a record by primary key.
	 *
	 * @param  int $id Record ID.
	 * @return bool|\WP_Error True on success, WP_Error on failure.
	 */
	public function delete( int $id ) {
		$result = $this->wpdb->delete(
			$this->table_name,
			[ $this->primary_key => $id ]
		);

		if ( false === $result ) {
			return new \WP_Error(
				'db_delete_error',
				esc_html__( 'Database delete failed: ', 'modern-theme' ) . $this->wpdb->last_error
			);
		}

		return true;
	}

	/**
	 * Count records with optional WHERE conditions.
	 *
	 * @param  array $where Key/value condition pairs (optional).
	 * @return int          Record count.
	 */
	public function count( array $where = [] ): int {
		$sql    = "SELECT COUNT(*) FROM {$this->table_name}"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$values = [];

		if ( ! empty( $where ) ) {
			$conditions = $this->build_where_conditions( $where, $values );
			if ( ! empty( $conditions ) ) {
				$sql .= ' WHERE ' . implode( ' AND ', $conditions );
			}
		}

		if ( ! empty( $values ) ) {
			$sql = $this->wpdb->prepare( $sql, $values ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}

		return (int) $this->wpdb->get_var( $sql );
	}

	/**
	 * Check if a record exists by primary key.
	 *
	 * @param  int $id Record ID.
	 * @return bool    True if the record exists.
	 */
	public function exists( int $id ): bool {
		$sql = $this->wpdb->prepare(
			"SELECT 1 FROM {$this->table_name} WHERE {$this->primary_key} = %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$id
		);

		return (bool) $this->wpdb->get_var( $sql );
	}

	/**
	 * Retrieve a single row by an arbitrary field/value pair.
	 *
	 * @param  string $field Column name.
	 * @param  mixed  $value Value to match.
	 * @return array|null    Associative array of the row, or null if not found.
	 */
	public function get_by( string $field, $value ): ?array {
		$field = preg_replace( '/[^a-zA-Z0-9_\.]/', '', $field );

		$sql = $this->wpdb->prepare(
			"SELECT * FROM {$this->table_name} WHERE {$field} = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$value
		);

		$result = $this->wpdb->get_row( $sql, ARRAY_A );

		return false !== $result ? $result : null;
	}

	/**
	 * Execute an arbitrary prepared query.
	 *
	 * The $sql string should use %d, %s, %f placeholders; corresponding
	 * values go in $params.
	 *
	 * @param  string     $sql    SQL statement with placeholders.
	 * @param  array      $params Parameter values for placeholders.
	 * @return array<int, array>  Array of row associative arrays.
	 */
	public function query( string $sql, array $params = [] ): array {
		if ( ! empty( $params ) ) {
			$sql = $this->wpdb->prepare( $sql, $params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}

		$results = $this->wpdb->get_results( $sql, ARRAY_A );

		return is_array( $results ) ? $results : [];
	}

	/**
	 * Get the fully prefixed table name.
	 *
	 * @return string
	 */
	public function get_table_name(): string {
		return $this->table_name;
	}

	/**
	 * Build WHERE conditions from a key/value array.
	 *
	 * Each key is sanitized as a column identifier; each value is added
	 * to the $values array for use with $wpdb->prepare().
	 *
	 * @param  array $where  Key/value condition pairs.
	 * @param  array &$values Reference to values array (populated by this method).
	 * @return array<int, string> Array of "column = %s" fragments.
	 */
	protected function build_where_conditions( array $where, array &$values ): array {
		$conditions = [];

		foreach ( $where as $field => $value ) {
			$field = preg_replace( '/[^a-zA-Z0-9_\.]/', '', (string) $field );

			if ( '' === $field ) {
				continue;
			}

			if ( is_array( $value ) ) {
				// IN clause: multiple values.
				$placeholders = array_fill( 0, count( $value ), '%s' );
				$conditions[] = "{$field} IN (" . implode( ',', $placeholders ) . ')';
				foreach ( $value as $v ) {
					$values[] = $v;
				}
			} elseif ( null === $value ) {
				// IS NULL check.
				$conditions[] = "{$field} IS NULL";
			} else {
				$conditions[] = "{$field} = %s";
				$values[]     = $value;
			}
		}

		return $conditions;
	}
}
