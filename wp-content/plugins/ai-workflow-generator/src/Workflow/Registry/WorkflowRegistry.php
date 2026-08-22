<?php
/**
 * Workflow Registry — CRUD, versioning, trigger, and meta management.
 *
 * @package AIWorkflowGenerator\Workflow\Registry
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Registry;

use WPAgency\WorkflowGenerator\Database\Schema;
use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * Manages workflow storage, retrieval, versioning, triggers, and metadata.
 *
 * Provides the primary data layer for the AI Workflow Generator. All
 * subsystems (Engine, Steps, Conditions, Triggers, CLI, AI) interact
 * with workflow definitions through this registry.
 *
 * @since 1.0.0
 */
class WorkflowRegistry {

	/**
	 * WordPress database abstraction.
	 *
	 * @var wpdb
	 */
	private wpdb $wpdb;

	/**
	 * Database schema instance.
	 *
	 * @var Schema
	 */
	private Schema $schema;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param Schema $schema Database schema instance.
	 */
	public function __construct( Schema $schema ) {
		global $wpdb;
		$this->wpdb   = $wpdb;
		$this->schema = $schema;
	}

	// -----------------------------------------------------------------------
	// CRUD Operations
	// -----------------------------------------------------------------------

	/**
	 * Create a new workflow.
	 *
	 * @since 1.0.0
	 * @param array{name:string,slug?:string,description?:string,config?:array,category?:string,source_type?:string,source_path?:string,author_id?:int,status?:string} $data Workflow data.
	 * @return int Workflow ID.
	 * @throws \RuntimeException On database failure.
	 */
	public function create( array $data ): int {
		$defaults = array(
			'name'        => '',
			'slug'        => '',
			'description' => '',
			'status'      => 'draft',
			'config'      => array(),
			'source_type' => 'db',
			'source_path' => null,
			'category'    => null,
			'author_id'   => get_current_user_id(),
		);

		$data = wp_parse_args( $data, $defaults );

		if ( empty( $data['slug'] ) ) {
			$data['slug'] = sanitize_title( $data['name'] );
		}

		$result = $this->wpdb->insert(
			$this->schema->get_workflows_table(),
			array(
				'name'        => sanitize_text_field( $data['name'] ),
				'slug'        => sanitize_title( $data['slug'] ),
				'description' => wp_kses_post( $data['description'] ),
				'status'      => sanitize_key( $data['status'] ),
				'version'     => 1,
				'config'      => wp_json_encode( $data['config'], JSON_UNESCAPED_SLASHES ),
				'source_type' => sanitize_key( $data['source_type'] ),
				'source_path' => $data['source_path'] ? sanitize_text_field( $data['source_path'] ) : null,
				'category'    => $data['category'] ? sanitize_text_field( $data['category'] ) : null,
				'author_id'   => (int) $data['author_id'],
			),
			array( '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%d' )
		);

		if ( false === $result ) {
			throw new \RuntimeException(
				esc_html__( 'Failed to create workflow.', 'workflow-generator' )
			);
		}

		$workflow_id = (int) $this->wpdb->insert_id;

		// Store initial version.
		$this->store_version( $workflow_id, $data['config'], __( 'Initial version.', 'workflow-generator' ) );

		/**
		 * Fires after a workflow is created.
		 *
		 * @since 1.0.0
		 * @param int   $workflow_id The new workflow ID.
		 * @param array $data        Workflow creation data.
		 */
		do_action( 'wfg_workflow_created', $workflow_id, $data );

		return $workflow_id;
	}

	/**
	 * Get a workflow by its ID.
	 *
	 * @since 1.0.0
	 * @param int $workflow_id Workflow ID.
	 * @return array|null Workflow record or null if not found.
	 */
	public function get( int $workflow_id ): ?array {
		$table  = $this->schema->get_workflows_table();
		$result = $this->wpdb->get_row(
			$this->wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $workflow_id ),
			ARRAY_A
		);

		if ( ! $result ) {
			return null;
		}

		$result['config'] = json_decode( $result['config'], true ) ?? array();

		return $result;
	}

	/**
	 * Get a workflow by its slug.
	 *
	 * @since 1.0.0
	 * @param string $slug Workflow slug.
	 * @return array|null Workflow record or null.
	 */
	public function get_by_slug( string $slug ): ?array {
		$table  = $this->schema->get_workflows_table();
		$result = $this->wpdb->get_row(
			$this->wpdb->prepare( "SELECT * FROM {$table} WHERE slug = %s", sanitize_title( $slug ) ),
			ARRAY_A
		);

		if ( ! $result ) {
			return null;
		}

		$result['config'] = json_decode( $result['config'], true ) ?? array();

		return $result;
	}

	/**
	 * Update a workflow.
	 *
	 * @since 1.0.0
	 * @param int   $workflow_id Workflow ID.
	 * @param array{name?:string,description?:string,status?:string,config?:array,category?:string,is_locked?:bool} $data Fields to update.
	 * @return bool True on success.
	 * @throws \RuntimeException On update failure.
	 */
	public function update( int $workflow_id, array $data ): bool {
		$existing = $this->get( $workflow_id );
		if ( ! $existing ) {
			throw new \RuntimeException(
				esc_html__( 'Workflow not found.', 'workflow-generator' )
			);
		}

		$fields = array();
		$types  = array();

		$allowed = array( 'name', 'description', 'status', 'config', 'category', 'is_locked' );

		foreach ( $allowed as $key ) {
			if ( ! array_key_exists( $key, $data ) ) {
				continue;
			}

			switch ( $key ) {
				case 'name':
					$fields[ $key ] = sanitize_text_field( $data[ $key ] );
					$types[]        = '%s';
					break;
				case 'description':
					$fields[ $key ] = wp_kses_post( $data[ $key ] );
					$types[]        = '%s';
					break;
				case 'config':
					$fields[ $key ] = wp_json_encode( $data[ $key ], JSON_UNESCAPED_SLASHES );
					$types[]        = '%s';
					break;
				case 'status':
					$fields[ $key ] = sanitize_key( $data[ $key ] );
					$types[]        = '%s';
					break;
				case 'category':
					$fields[ $key ] = $data[ $key ] ? sanitize_text_field( $data[ $key ] ) : null;
					$types[]        = '%s';
					break;
				case 'is_locked':
					$fields[ $key ] = (int) (bool) $data[ $key ];
					$types[]        = '%d';
					break;
				default:
					$fields[ $key ] = $data[ $key ];
					$types[]        = '%s';
					break;
			}
		}

		if ( empty( $fields ) ) {
			return true;
		}

		// Increment version number.
		$fields['version'] = $existing['version'] + 1;
		$types[]           = '%d';

		$result = $this->wpdb->update(
			$this->schema->get_workflows_table(),
			$fields,
			array( 'id' => $workflow_id ),
			$types,
			array( '%d' )
		);

		if ( false === $result ) {
			throw new \RuntimeException(
				esc_html__( 'Failed to update workflow.', 'workflow-generator' )
			);
		}

		// Store version snapshot if config changed.
		if ( isset( $data['config'] ) ) {
			$this->store_version( $workflow_id, $data['config'], __( 'Configuration updated.', 'workflow-generator' ) );
		}

		/**
		 * Fires after a workflow is updated.
		 *
		 * @since 1.0.0
		 * @param int   $workflow_id Updated workflow ID.
		 * @param array $data        Fields that were updated.
		 */
		do_action( 'wfg_workflow_updated', $workflow_id, $data );

		return true;
	}

	/**
	 * Delete a workflow and its associated data.
	 *
	 * @since 1.0.0
	 * @param int $workflow_id Workflow ID.
	 * @return bool True on success.
	 * @throws \RuntimeException On failure.
	 */
	public function delete( int $workflow_id ): bool {
		// Delete versions.
		$this->wpdb->delete(
			$this->schema->get_versions_table(),
			array( 'workflow_id' => $workflow_id ),
			array( '%d' )
		);

		// Delete triggers.
		$this->wpdb->delete(
			$this->schema->get_triggers_table(),
			array( 'workflow_id' => $workflow_id ),
			array( '%d' )
		);

		// Delete meta.
		$this->wpdb->delete(
			$this->schema->get_meta_table(),
			array( 'workflow_id' => $workflow_id ),
			array( '%d' )
		);

		// Delete runs (and step records are cascade-deleted via run_id).
		$runs_table = $this->schema->get_runs_table();
		$runs       = $this->wpdb->get_results(
			$this->wpdb->prepare( "SELECT id FROM {$runs_table} WHERE workflow_id = %d", $workflow_id ),
			ARRAY_A
		);
		foreach ( $runs as $run ) {
			$this->wpdb->delete(
				$this->schema->get_run_steps_table(),
				array( 'run_id' => $run['id'] ),
				array( '%d' )
			);
		}
		$this->wpdb->delete(
			$runs_table,
			array( 'workflow_id' => $workflow_id ),
			array( '%d' )
		);

		$result = $this->wpdb->delete(
			$this->schema->get_workflows_table(),
			array( 'id' => $workflow_id ),
			array( '%d' )
		);

		if ( false === $result ) {
			throw new \RuntimeException(
				esc_html__( 'Failed to delete workflow.', 'workflow-generator' )
			);
		}

		/**
		 * Fires after a workflow is deleted.
		 *
		 * @since 1.0.0
		 * @param int $workflow_id Deleted workflow ID.
		 */
		do_action( 'wfg_workflow_deleted', $workflow_id );

		return true;
	}

	/**
	 * List workflows with optional filters.
	 *
	 * @since 1.0.0
	 * @param array{status?:string,category?:string,source_type?:string,search?:string,limit?:int,offset?:int,orderby?:string,order?:string} $args Query arguments.
	 * @return array{array<int,array>,int} Array of [results, total_count].
	 */
	public function list( array $args = array() ): array {
		$defaults = array(
			'status'      => '',
			'category'    => '',
			'source_type' => '',
			'search'      => '',
			'limit'       => 20,
			'offset'      => 0,
			'orderby'     => 'created_at',
			'order'       => 'DESC',
		);

		$args   = wp_parse_args( $args, $defaults );
		$table  = $this->schema->get_workflows_table();
		$where  = array( '1=1' );
		$values = array();

		if ( ! empty( $args['status'] ) ) {
			$where[]  = 'status = %s';
			$values[] = $args['status'];
		}

		if ( ! empty( $args['category'] ) ) {
			$where[]  = 'category = %s';
			$values[] = $args['category'];
		}

		if ( ! empty( $args['source_type'] ) ) {
			$where[]  = 'source_type = %s';
			$values[] = $args['source_type'];
		}

		if ( ! empty( $args['search'] ) ) {
			$where[]  = '(name LIKE %s OR description LIKE %s)';
			$values[] = '%' . $this->wpdb->esc_like( $args['search'] ) . '%';
			$values[] = '%' . $this->wpdb->esc_like( $args['search'] ) . '%';
		}

		$where_sql = implode( ' AND ', $where );

		// Count total.
		$count = $this->wpdb->get_var(
			$this->wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}", $values ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);

		// Fetch results.
		$orderby = in_array( $args['orderby'], array( 'name', 'status', 'category', 'version', 'run_count', 'created_at', 'updated_at' ), true )
			? $args['orderby']
			: 'created_at';

		$order = 'ASC' === strtoupper( $args['order'] ) ? 'ASC' : 'DESC';

		$results = $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT * FROM {$table} WHERE {$where_sql} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				array_merge( $values, array( $args['limit'], $args['offset'] ) )
			),
			ARRAY_A
		);

		// Decode config JSON.
		foreach ( $results as &$row ) {
			$row['config'] = json_decode( $row['config'], true ) ?? array();
		}

		return array( $results ?: array(), (int) $count );
	}

	/**
	 * Duplicate a workflow (with or without version history).
	 *
	 * @since 1.0.0
	 * @param int  $workflow_id  Workflow ID to duplicate.
	 * @param bool $copy_versions Whether to copy version history.
	 * @return int New workflow ID.
	 * @throws \RuntimeException On failure.
	 */
	public function duplicate( int $workflow_id, bool $copy_versions = false ): int {
		$workflow = $this->get( $workflow_id );
		if ( ! $workflow ) {
			throw new \RuntimeException(
				esc_html__( 'Source workflow not found.', 'workflow-generator' )
			);
		}

		$new_id = $this->create( array(
			'name'        => $workflow['name'] . ' (Copy)',
			'description' => $workflow['description'],
			'status'      => 'draft',
			'config'      => $workflow['config'],
			'source_type' => $workflow['source_type'],
			'category'    => $workflow['category'],
			'author_id'   => get_current_user_id(),
		) );

		if ( $copy_versions ) {
			$versions = $this->get_versions( $workflow_id );
			foreach ( $versions as $version ) {
				if ( 1 === $version['version_number'] ) {
					continue; // Already stored via create().
				}
				$this->store_version( $new_id, $version['config_snapshot'], $version['changelog'] );
			}
		}

		// Copy meta.
		$meta_rows = $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT meta_key, meta_value FROM {$this->schema->get_meta_table()} WHERE workflow_id = %d",
				$workflow_id
			),
			ARRAY_A
		);
		foreach ( $meta_rows as $meta ) {
			$this->set_meta( $new_id, $meta['meta_key'], $meta['meta_value'] );
		}

		return $new_id;
	}

	/**
	 * Count workflows by status.
	 *
	 * @since 1.0.0
	 * @return array<string, int> Status => count mapping.
	 */
	public function count_by_status(): array {
		$table = $this->schema->get_workflows_table();
		$rows  = $this->wpdb->get_results(
			"SELECT status, COUNT(*) as cnt FROM {$table} GROUP BY status",
			ARRAY_A
		);

		$counts = array( 'draft' => 0, 'active' => 0, 'archived' => 0 );
		foreach ( $rows as $row ) {
			$counts[ $row['status'] ] = (int) $row['cnt'];
		}

		return $counts;
	}

	// -----------------------------------------------------------------------
	// Version Management
	// -----------------------------------------------------------------------

	/**
	 * Store a new version snapshot.
	 *
	 * @since 1.0.0
	 * @param int    $workflow_id Workflow ID.
	 * @param array  $config      Workflow configuration array.
	 * @param string $changelog   Description of changes.
	 * @return int Version record ID.
	 */
	public function store_version( int $workflow_id, array $config, string $changelog = '' ): int {
		$version_number = $this->get_next_version_number( $workflow_id );

		// Enforce max versions.
		$settings = get_option( WFG_OPTION_NAME, array() );
		$max_ver  = $settings['max_versions_per_workflow'] ?? 25;

		$this->prune_versions( $workflow_id, $max_ver );

		$this->wpdb->insert(
			$this->schema->get_versions_table(),
			array(
				'workflow_id'     => $workflow_id,
				'version_number'  => $version_number,
				'config_snapshot' => wp_json_encode( $config, JSON_UNESCAPED_SLASHES ),
				'changelog'       => sanitize_textarea_field( $changelog ),
				'created_by'      => get_current_user_id(),
			),
			array( '%d', '%d', '%s', '%s', '%d' )
		);

		return (int) $this->wpdb->insert_id;
	}

	/**
	 * Get version history for a workflow.
	 *
	 * @since 1.0.0
	 * @param int $workflow_id Workflow ID.
	 * @return array<int, array> Version records.
	 */
	public function get_versions( int $workflow_id ): array {
		$table = $this->schema->get_versions_table();

		return $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT * FROM {$table} WHERE workflow_id = %d ORDER BY version_number DESC",
				$workflow_id
			),
			ARRAY_A
		) ?: array();
	}

	/**
	 * Get a specific version snapshot.
	 *
	 * @since 1.0.0
	 * @param int $version_id Version record ID.
	 * @return array|null Version data with decoded config, or null.
	 */
	public function get_version( int $version_id ): ?array {
		$table = $this->schema->get_versions_table();
		$row   = $this->wpdb->get_row(
			$this->wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $version_id ),
			ARRAY_A
		);

		if ( ! $row ) {
			return null;
		}

		$row['config_snapshot'] = json_decode( $row['config_snapshot'], true ) ?? array();

		return $row;
	}

	/**
	 * Rollback a workflow to a previous version.
	 *
	 * @since 1.0.0
	 * @param int    $workflow_id Workflow ID.
	 * @param int    $version_id  Version record ID to restore.
	 * @param string $changelog   Reason for rollback.
	 * @return bool True on success.
	 * @throws \RuntimeException On failure.
	 */
	public function rollback( int $workflow_id, int $version_id, string $changelog = '' ): bool {
		$version = $this->get_version( $version_id );
		if ( ! $version ) {
			throw new \RuntimeException(
				esc_html__( 'Version not found.', 'workflow-generator' )
			);
		}

		return $this->update( $workflow_id, array(
			'config' => $version['config_snapshot'],
		) );
	}

	/**
	 * Compute the next version number for a workflow.
	 *
	 * @since 1.0.0
	 * @param int $workflow_id Workflow ID.
	 * @return int Next version number.
	 */
	private function get_next_version_number( int $workflow_id ): int {
		$table = $this->schema->get_versions_table();
		$max   = $this->wpdb->get_var(
			$this->wpdb->prepare(
				"SELECT COALESCE(MAX(version_number), 0) FROM {$table} WHERE workflow_id = %d",
				$workflow_id
			)
		);

		return (int) $max + 1;
	}

	/**
	 * Prune old versions to stay under the limit.
	 *
	 * @since 1.0.0
	 * @param int $workflow_id Workflow ID.
	 * @param int $max_versions Maximum versions to keep.
	 * @return void
	 */
	private function prune_versions( int $workflow_id, int $max_versions ): void {
		$table = $this->schema->get_versions_table();

		$this->wpdb->query(
			$this->wpdb->prepare(
				"DELETE FROM {$table}
				WHERE workflow_id = %d
				AND id NOT IN (
					SELECT id FROM (
						SELECT id FROM {$table}
						WHERE workflow_id = %d
						ORDER BY version_number DESC
						LIMIT %d
					) AS keep_ids
				)",
				$workflow_id,
				$workflow_id,
				$max_versions
			)
		);
	}

	// -----------------------------------------------------------------------
	// Meta Operations
	// -----------------------------------------------------------------------

	/**
	 * Set workflow meta value.
	 *
	 * @since 1.0.0
	 * @param int    $workflow_id Workflow ID.
	 * @param string $meta_key    Meta key.
	 * @param mixed  $meta_value  Meta value (will be JSON-encoded if array).
	 * @return void
	 */
	public function set_meta( int $workflow_id, string $meta_key, $meta_value ): void {
		$table = $this->schema->get_meta_table();

		$value = is_array( $meta_value ) ? wp_json_encode( $meta_value, JSON_UNESCAPED_SLASHES ) : (string) $meta_value;

		$existing = $this->wpdb->get_var(
			$this->wpdb->prepare(
				"SELECT id FROM {$table} WHERE workflow_id = %d AND meta_key = %s",
				$workflow_id,
				$meta_key
			)
		);

		if ( $existing ) {
			$this->wpdb->update(
				$table,
				array( 'meta_value' => $value ),
				array( 'id' => $existing ),
				array( '%s' ),
				array( '%d' )
			);
		} else {
			$this->wpdb->insert(
				$table,
				array(
					'workflow_id' => $workflow_id,
					'meta_key'    => $meta_key,
					'meta_value'  => $value,
				),
				array( '%d', '%s', '%s' )
			);
		}
	}

	/**
	 * Get workflow meta value.
	 *
	 * @since 1.0.0
	 * @param int    $workflow_id Workflow ID.
	 * @param string $meta_key    Meta key.
	 * @param mixed  $default     Default value if not found.
	 * @return mixed Meta value or default.
	 */
	public function get_meta( int $workflow_id, string $meta_key, $default = null ) {
		$table = $this->schema->get_meta_table();
		$value = $this->wpdb->get_var(
			$this->wpdb->prepare(
				"SELECT meta_value FROM {$table} WHERE workflow_id = %d AND meta_key = %s",
				$workflow_id,
				$meta_key
			)
		);

		if ( null === $value ) {
			return $default;
		}

		$decoded = json_decode( $value, true );
		return ( JSON_ERROR_NONE === json_last_error() && is_array( $decoded ) ) ? $decoded : $value;
	}

	/**
	 * Get all meta entries for a workflow.
	 *
	 * @since 1.0.0
	 * @param int $workflow_id Workflow ID.
	 * @return array<int, array> Meta rows.
	 */
	public function get_all_meta( int $workflow_id ): array {
		$table = $this->schema->get_meta_table();

		return $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT * FROM {$table} WHERE workflow_id = %d",
				$workflow_id
			),
			ARRAY_A
		) ?: array();
	}

	/**
	 * Delete workflow meta.
	 *
	 * @since 1.0.0
	 * @param int    $workflow_id Workflow ID.
	 * @param string $meta_key    Meta key to delete.
	 * @return void
	 */
	public function delete_meta( int $workflow_id, string $meta_key ): void {
		$this->wpdb->delete(
			$this->schema->get_meta_table(),
			array(
				'workflow_id' => $workflow_id,
				'meta_key'    => $meta_key,
			),
			array( '%d', '%s' )
		);
	}

	// -----------------------------------------------------------------------
	// Trigger Operations
	// -----------------------------------------------------------------------

	/**
	 * Add a trigger to a workflow.
	 *
	 * @since 1.0.0
	 * @param int   $workflow_id Workflow ID.
	 * @param array{trigger_type:string,hook_event?:string,hook_priority?:int,schedule_expr?:string,trigger_config?:array} $trigger_data Trigger data.
	 * @return int Trigger record ID.
	 */
	public function add_trigger( int $workflow_id, array $trigger_data ): int {
		$this->wpdb->insert(
			$this->schema->get_triggers_table(),
			array(
				'workflow_id'   => $workflow_id,
				'trigger_type'  => sanitize_key( $trigger_data['trigger_type'] ),
				'hook_event'    => sanitize_key( $trigger_data['hook_event'] ?? '' ),
				'hook_priority' => (int) ( $trigger_data['hook_priority'] ?? 10 ),
				'schedule_expr' => $trigger_data['schedule_expr'] ?? null,
				'trigger_config' => isset( $trigger_data['trigger_config'] )
					? wp_json_encode( $trigger_data['trigger_config'], JSON_UNESCAPED_SLASHES )
					: null,
				'is_active'     => 1,
			),
			array( '%d', '%s', '%s', '%d', '%s', '%s', '%d' )
		);

		return (int) $this->wpdb->insert_id;
	}

	/**
	 * Get triggers for a workflow.
	 *
	 * @since 1.0.0
	 * @param int $workflow_id Workflow ID.
	 * @return array<int, array> Trigger records.
	 */
	public function get_triggers( int $workflow_id ): array {
		$table = $this->schema->get_triggers_table();

		$results = $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT * FROM {$table} WHERE workflow_id = %d AND is_active = 1",
				$workflow_id
			),
			ARRAY_A
		) ?: array();

		foreach ( $results as &$row ) {
			$row['trigger_config'] = $row['trigger_config']
				? json_decode( $row['trigger_config'], true )
				: array();
		}

		return $results;
	}

	/**
	 * Get all active triggers across all workflows.
	 *
	 * @since 1.0.0
	 * @return array<int, array> Trigger records with workflow slug and config.
	 */
	public function get_all_active_triggers(): array {
		$triggers_table = $this->schema->get_triggers_table();
		$workflows_table = $this->schema->get_workflows_table();

		$results = $this->wpdb->get_results(
			"SELECT t.*, w.slug as workflow_slug, w.name as workflow_name, w.config as workflow_config
			FROM {$triggers_table} t
			INNER JOIN {$workflows_table} w ON t.workflow_id = w.id
			WHERE t.is_active = 1 AND w.status = 'active'
			ORDER BY t.hook_event ASC",
			ARRAY_A
		) ?: array();

		foreach ( $results as &$row ) {
			$row['trigger_config'] = $row['trigger_config']
				? json_decode( $row['trigger_config'], true )
				: array();
			$row['workflow_config'] = $row['workflow_config']
				? json_decode( $row['workflow_config'], true )
				: array();
		}

		return $results;
	}

	/**
	 * Update a trigger.
	 *
	 * @since 1.0.0
	 * @param int   $trigger_id   Trigger ID.
	 * @param array $trigger_data Fields to update.
	 * @return void
	 */
	public function update_trigger( int $trigger_id, array $trigger_data ): void {
		$fields = array();
		$types  = array();

		$allowed = array( 'trigger_type', 'hook_event', 'hook_priority', 'schedule_expr', 'trigger_config', 'is_active' );

		foreach ( $allowed as $key ) {
			if ( ! array_key_exists( $key, $trigger_data ) ) {
				continue;
			}

			switch ( $key ) {
				case 'trigger_type':
					$fields[ $key ] = sanitize_key( $trigger_data[ $key ] );
					$types[]        = '%s';
					break;
				case 'hook_event':
					$fields[ $key ] = sanitize_key( $trigger_data[ $key ] );
					$types[]        = '%s';
					break;
				case 'hook_priority':
					$fields[ $key ] = (int) $trigger_data[ $key ];
					$types[]        = '%d';
					break;
				case 'schedule_expr':
					$fields[ $key ] = $trigger_data[ $key ];
					$types[]        = '%s';
					break;
				case 'trigger_config':
					$fields[ $key ] = wp_json_encode( $trigger_data[ $key ], JSON_UNESCAPED_SLASHES );
					$types[]        = '%s';
					break;
				case 'is_active':
					$fields[ $key ] = (int) (bool) $trigger_data[ $key ];
					$types[]        = '%d';
					break;
			}
		}

		if ( ! empty( $fields ) ) {
			$this->wpdb->update(
				$this->schema->get_triggers_table(),
				$fields,
				array( 'id' => $trigger_id ),
				$types,
				array( '%d' )
			);
		}
	}

	/**
	 * Remove a trigger.
	 *
	 * @since 1.0.0
	 * @param int $trigger_id Trigger ID.
	 * @return void
	 */
	public function remove_trigger( int $trigger_id ): void {
		$this->wpdb->delete(
			$this->schema->get_triggers_table(),
			array( 'id' => $trigger_id ),
			array( '%d' )
		);
	}

	/**
	 * Update workflow run tracking stats.
	 *
	 * @since 1.0.0
	 * @param int    $workflow_id Workflow ID.
	 * @param string $status      Run status.
	 * @return void
	 */
	public function update_run_stats( int $workflow_id, string $status ): void {
		$this->wpdb->update(
			$this->schema->get_workflows_table(),
			array(
				'run_count'       => $this->wpdb->get_var(
					$this->wpdb->prepare(
						"SELECT COALESCE(COUNT(*), 0) FROM {$this->schema->get_runs_table()} WHERE workflow_id = %d",
						$workflow_id
					)
				),
				'last_run_at'     => current_time( 'mysql' ),
				'last_run_status' => sanitize_key( $status ),
			),
			array( 'id' => $workflow_id ),
			array( '%d', '%s', '%s' ),
			array( '%d' )
		);
	}
}
