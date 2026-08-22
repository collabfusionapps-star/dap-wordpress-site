<?php
/**
 * Template Registry — CRUD, versioning, and taxonomy management.
 *
 * @package TemplateFactory\Registry
 * @since   1.0.0
 */

namespace WPAgency\TemplateFactory\Registry;

use WPAgency\TemplateFactory\Database\Schema;
use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * Manages template storage, retrieval, versioning, and metadata.
 *
 * Provides the primary data layer for the Template Factory. All
 * subsystems (Generator, Renderer, CLI, AI) interact with templates
 * through this registry.
 *
 * @since 1.0.0
 */
class TemplateRegistry {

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
	// Post Type & Taxonomy Registration
	// -----------------------------------------------------------------------

	/**
	 * Register the template factory custom post type.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function register_post_type(): void {
		$labels = array(
			'name'               => __( 'Factory Templates', 'template-factory' ),
			'singular_name'      => __( 'Factory Template', 'template-factory' ),
			'add_new'            => __( 'Add New', 'template-factory' ),
			'add_new_item'       => __( 'Add New Template', 'template-factory' ),
			'edit_item'          => __( 'Edit Template', 'template-factory' ),
			'new_item'           => __( 'New Template', 'template-factory' ),
			'view_item'          => __( 'View Template', 'template-factory' ),
			'search_items'       => __( 'Search Templates', 'template-factory' ),
			'not_found'          => __( 'No templates found', 'template-factory' ),
			'not_found_in_trash' => __( 'No templates found in Trash', 'template-factory' ),
			'all_items'          => __( 'All Templates', 'template-factory' ),
			'menu_name'          => __( 'Templates', 'template-factory' ),
		);

		$args = array(
			'labels'              => $labels,
			'public'              => false,
			'show_ui'             => true,
			'show_in_menu'        => false, // Added as submenu of Template Factory
			'show_in_nav_menus'   => false,
			'show_in_admin_bar'   => true,
			'show_in_rest'        => true,
			'rest_base'           => 'tfactory-templates',
			'supports'            => array( 'title', 'editor', 'author', 'revisions', 'custom-fields', 'thumbnail' ),
			'hierarchical'        => true,
			'publicly_queryable'  => false,
			'capability_type'     => 'post',
			'map_meta_cap'        => true,
		);

		register_post_type( 'tfactory_template', $args );
	}

	/**
	 * Register the template category and tag taxonomies.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function register_taxonomies(): void {
		$category_labels = array(
			'name'              => __( 'Template Categories', 'template-factory' ),
			'singular_name'     => __( 'Template Category', 'template-factory' ),
			'search_items'      => __( 'Search Categories', 'template-factory' ),
			'all_items'         => __( 'All Categories', 'template-factory' ),
			'parent_item'       => __( 'Parent Category', 'template-factory' ),
			'parent_item_colon' => __( 'Parent Category:', 'template-factory' ),
			'edit_item'         => __( 'Edit Category', 'template-factory' ),
			'update_item'       => __( 'Update Category', 'template-factory' ),
			'add_new_item'      => __( 'Add New Category', 'template-factory' ),
			'new_item_name'     => __( 'New Category Name', 'template-factory' ),
			'menu_name'         => __( 'Categories', 'template-factory' ),
		);

		register_taxonomy(
			'tfactory_category',
			'tfactory_template',
			array(
				'labels'       => $category_labels,
				'hierarchical' => true,
				'public'       => false,
				'show_ui'      => true,
				'show_in_rest' => true,
				'rewrite'      => false,
			)
		);

		$tag_labels = array(
			'name'          => __( 'Template Tags', 'template-factory' ),
			'singular_name' => __( 'Template Tag', 'template-factory' ),
			'search_items'  => __( 'Search Tags', 'template-factory' ),
			'all_items'     => __( 'All Tags', 'template-factory' ),
			'edit_item'     => __( 'Edit Tag', 'template-factory' ),
			'update_item'   => __( 'Update Tag', 'template-factory' ),
			'add_new_item'  => __( 'Add New Tag', 'template-factory' ),
			'new_item_name' => __( 'New Tag Name', 'template-factory' ),
			'menu_name'     => __( 'Tags', 'template-factory' ),
		);

		register_taxonomy(
			'tfactory_tag',
			'tfactory_template',
			array(
				'labels'       => $tag_labels,
				'hierarchical' => false,
				'public'       => false,
				'show_ui'      => true,
				'show_in_rest' => true,
				'rewrite'      => false,
			)
		);
	}

	// -----------------------------------------------------------------------
	// CRUD Operations
	// -----------------------------------------------------------------------

	/**
	 * Create a new template.
	 *
	 * @since 1.0.0
	 * @param array{name:string,slug?:string,description?:string,type?:string,config?:array,author_id?:int,status?:string,parent_id?:int} $data Template data.
	 * @return int Template ID.
	 * @throws \RuntimeException On database failure.
	 */
	public function create( array $data ): int {
		$defaults = array(
			'name'        => '',
			'slug'        => '',
			'description' => '',
			'type'        => 'page',
			'status'      => 'draft',
			'config'      => array(),
			'author_id'   => get_current_user_id(),
			'parent_id'   => null,
		);

		$data = wp_parse_args( $data, $defaults );

		if ( empty( $data['slug'] ) ) {
			$data['slug'] = sanitize_title( $data['name'] );
		}

		$result = $this->wpdb->insert(
			$this->schema->get_templates_table(),
			array(
				'name'        => sanitize_text_field( $data['name'] ),
				'slug'        => sanitize_title( $data['slug'] ),
				'description' => wp_kses_post( $data['description'] ),
				'type'        => sanitize_key( $data['type'] ),
				'status'      => sanitize_key( $data['status'] ),
				'version'     => 1,
				'config'      => wp_json_encode( $data['config'], JSON_UNESCAPED_SLASHES ),
				'author_id'   => (int) $data['author_id'],
				'parent_id'   => $data['parent_id'] ? (int) $data['parent_id'] : null,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%d' )
		);

		if ( false === $result ) {
			throw new \RuntimeException(
				esc_html__( 'Failed to create template.', 'template-factory' )
			);
		}

		$template_id = (int) $this->wpdb->insert_id;

		// Store initial version.
		$this->store_version( $template_id, $data['config'], __( 'Initial version.', 'template-factory' ) );

		/**
		 * Fires after a template is created.
		 *
		 * @since 1.0.0
		 * @param int   $template_id The new template ID.
		 * @param array $data        Template creation data.
		 */
		do_action( 'tfactory_template_created', $template_id, $data );

		return $template_id;
	}

	/**
	 * Get a template by its ID.
	 *
	 * @since 1.0.0
	 * @param int $template_id Template ID.
	 * @return array|null Template record or null if not found.
	 */
	public function get( int $template_id ): ?array {
		$table  = $this->schema->get_templates_table();
		$result = $this->wpdb->get_row(
			$this->wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $template_id ),
			ARRAY_A
		);

		if ( ! $result ) {
			return null;
		}

		$result['config'] = json_decode( $result['config'], true ) ?? array();

		return $result;
	}

	/**
	 * Get a template by its slug.
	 *
	 * @since 1.0.0
	 * @param string $slug Template slug.
	 * @return array|null Template record or null.
	 */
	public function get_by_slug( string $slug ): ?array {
		$table  = $this->schema->get_templates_table();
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
	 * Update a template.
	 *
	 * @since 1.0.0
	 * @param int   $template_id Template ID.
	 * @param array{name?:string,description?:string,type?:string,status?:string,config?:array,thumbnail?:string,is_locked?:bool,parent_id?:int|null} $data Fields to update.
	 * @return bool True on success.
	 * @throws \RuntimeException On update failure.
	 */
	public function update( int $template_id, array $data ): bool {
		$existing = $this->get( $template_id );
		if ( ! $existing ) {
			throw new \RuntimeException(
				esc_html__( 'Template not found.', 'template-factory' )
			);
		}

		$fields = array();
		$types  = array();

		$allowed = array( 'name', 'description', 'type', 'status', 'config', 'thumbnail', 'is_locked', 'parent_id' );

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
				case 'is_locked':
					$fields[ $key ] = (int) (bool) $data[ $key ];
					$types[]        = '%d';
					break;
				case 'parent_id':
					$fields[ $key ] = $data[ $key ] ? (int) $data[ $key ] : null;
					$types[]        = '%d';
					break;
				case 'thumbnail':
					$fields[ $key ] = esc_url_raw( $data[ $key ] );
					$types[]        = '%s';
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
			$this->schema->get_templates_table(),
			$fields,
			array( 'id' => $template_id ),
			$types,
			array( '%d' )
		);

		if ( false === $result ) {
			throw new \RuntimeException(
				esc_html__( 'Failed to update template.', 'template-factory' )
			);
		}

		// Store version snapshot if config changed.
		if ( isset( $data['config'] ) ) {
			$this->store_version( $template_id, $data['config'], __( 'Configuration updated.', 'template-factory' ) );
		}

		/**
		 * Fires after a template is updated.
		 *
		 * @since 1.0.0
		 * @param int   $template_id Updated template ID.
		 * @param array $data        Fields that were updated.
		 */
		do_action( 'tfactory_template_updated', $template_id, $data );

		return true;
	}

	/**
	 * Delete a template and its associated data.
	 *
	 * @since 1.0.0
	 * @param int $template_id Template ID.
	 * @return bool True on success.
	 * @throws \RuntimeException On failure.
	 */
	public function delete( int $template_id ): bool {
		$table = $this->schema->get_templates_table();

		// Delete versions.
		$this->wpdb->delete(
			$this->schema->get_versions_table(),
			array( 'template_id' => $template_id ),
			array( '%d' )
		);

		// Delete meta.
		$this->wpdb->delete(
			$this->schema->get_meta_table(),
			array( 'template_id' => $template_id ),
			array( '%d' )
		);

		// Delete assets.
		$this->wpdb->delete(
			$this->schema->get_assets_table(),
			array( 'template_id' => $template_id ),
			array( '%d' )
		);

		$result = $this->wpdb->delete(
			$table,
			array( 'id' => $template_id ),
			array( '%d' )
		);

		if ( false === $result ) {
			throw new \RuntimeException(
				esc_html__( 'Failed to delete template.', 'template-factory' )
			);
		}

		/**
		 * Fires after a template is deleted.
		 *
		 * @since 1.0.0
		 * @param int $template_id Deleted template ID.
		 */
		do_action( 'tfactory_template_deleted', $template_id );

		return true;
	}

	/**
	 * List templates with optional filters.
	 *
	 * @since 1.0.0
	 * @param array{type?:string,status?:string,category?:string,tag?:string,search?:string,limit?:int,offset?:int,orderby?:string,order?:string} $args Query arguments.
	 * @return array{array<int,array>,int} Array of [results, total_count].
	 */
	public function list( array $args = array() ): array {
		$defaults = array(
			'type'    => '',
			'status'  => '',
			'search'  => '',
			'limit'   => 20,
			'offset'  => 0,
			'orderby' => 'created_at',
			'order'   => 'DESC',
		);

		$args   = wp_parse_args( $args, $defaults );
		$table  = $this->schema->get_templates_table();
		$where  = array( '1=1' );
		$values = array();

		if ( ! empty( $args['type'] ) ) {
			$where[] = 'type = %s';
			$values[] = $args['type'];
		}

		if ( ! empty( $args['status'] ) ) {
			$where[] = 'status = %s';
			$values[] = $args['status'];
		}

		if ( ! empty( $args['search'] ) ) {
			$where[]  = '(name LIKE %s OR description LIKE %s)';
			$values[] = '%' . $this->wpdb->esc_like( $args['search'] ) . '%';
			$values[] = '%' . $this->wpdb->esc_like( $args['search'] ) . '%';
		}

		$where_sql = implode( ' AND ', $where );

		// Count total.
		$count  = $this->wpdb->get_var(
			$this->wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}", $values ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);

		// Fetch results.
		$orderby = in_array( $args['orderby'], array( 'name', 'type', 'status', 'version', 'created_at', 'updated_at' ), true )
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

	// -----------------------------------------------------------------------
	// Version Management
	// -----------------------------------------------------------------------

	/**
	 * Store a new version snapshot.
	 *
	 * @since 1.0.0
	 * @param int    $template_id Template ID.
	 * @param array  $config      Template configuration array.
	 * @param string $changelog   Description of changes.
	 * @return int Version record ID.
	 */
	public function store_version( int $template_id, array $config, string $changelog = '' ): int {
		$version_number = $this->get_next_version_number( $template_id );

		// Enforce max versions — delete oldest if over limit.
		$settings = get_option( TF_OPTION_NAME, array() );
		$max_ver  = $settings['max_versions_per_template'] ?? 25;

		$this->prune_versions( $template_id, $max_ver );

		$this->wpdb->insert(
			$this->schema->get_versions_table(),
			array(
				'template_id'     => $template_id,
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
	 * Get version history for a template.
	 *
	 * @since 1.0.0
	 * @param int $template_id Template ID.
	 * @return array<int, array> Version records.
	 */
	public function get_versions( int $template_id ): array {
		$table = $this->schema->get_versions_table();

		return $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT * FROM {$table} WHERE template_id = %d ORDER BY version_number DESC",
				$template_id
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
	 * Rollback a template to a previous version.
	 *
	 * @since 1.0.0
	 * @param int    $template_id Template ID.
	 * @param int    $version_id  Version record ID to restore.
	 * @param string $changelog   Reason for rollback.
	 * @return bool True on success.
	 * @throws \RuntimeException On failure.
	 */
	public function rollback( int $template_id, int $version_id, string $changelog = '' ): bool {
		$version = $this->get_version( $version_id );
		if ( ! $version ) {
			throw new \RuntimeException(
				esc_html__( 'Version not found.', 'template-factory' )
			);
		}

		return $this->update( $template_id, array(
			'config' => $version['config_snapshot'],
		) );
	}

	/**
	 * Compute the next version number for a template.
	 *
	 * @since 1.0.0
	 * @param int $template_id Template ID.
	 * @return int Next version number.
	 */
	private function get_next_version_number( int $template_id ): int {
		$table = $this->schema->get_versions_table();
		$max   = $this->wpdb->get_var(
			$this->wpdb->prepare(
				"SELECT COALESCE(MAX(version_number), 0) FROM {$table} WHERE template_id = %d",
				$template_id
			)
		);

		return (int) $max + 1;
	}

	/**
	 * Prune old versions to stay under the limit.
	 *
	 * @since 1.0.0
	 * @param int $template_id Template ID.
	 * @param int $max_versions Maximum versions to keep.
	 * @return void
	 */
	private function prune_versions( int $template_id, int $max_versions ): void {
		$table = $this->schema->get_versions_table();

		$this->wpdb->query(
			$this->wpdb->prepare(
				"DELETE FROM {$table}
				WHERE template_id = %d
				AND id NOT IN (
					SELECT id FROM (
						SELECT id FROM {$table}
						WHERE template_id = %d
						ORDER BY version_number DESC
						LIMIT %d
					) AS keep_ids
				)",
				$template_id,
				$template_id,
				$max_versions
			)
		);
	}

	// -----------------------------------------------------------------------
	// Meta Operations
	// -----------------------------------------------------------------------

	/**
	 * Set template meta value.
	 *
	 * @since 1.0.0
	 * @param int    $template_id Template ID.
	 * @param string $meta_key    Meta key.
	 * @param mixed  $meta_value  Meta value (will be JSON-encoded if array).
	 * @return void
	 */
	public function set_meta( int $template_id, string $meta_key, $meta_value ): void {
		$table = $this->schema->get_meta_table();

		$value = is_array( $meta_value ) ? wp_json_encode( $meta_value, JSON_UNESCAPED_SLASHES ) : (string) $meta_value;

		$existing = $this->wpdb->get_var(
			$this->wpdb->prepare(
				"SELECT id FROM {$table} WHERE template_id = %d AND meta_key = %s",
				$template_id,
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
					'template_id' => $template_id,
					'meta_key'    => $meta_key,
					'meta_value'  => $value,
				),
				array( '%d', '%s', '%s' )
			);
		}
	}

	/**
	 * Get template meta value.
	 *
	 * @since 1.0.0
	 * @param int    $template_id Template ID.
	 * @param string $meta_key    Meta key.
	 * @param mixed  $default     Default value if not found.
	 * @return mixed Meta value or default.
	 */
	public function get_meta( int $template_id, string $meta_key, $default = null ) {
		$table = $this->schema->get_meta_table();
		$value = $this->wpdb->get_var(
			$this->wpdb->prepare(
				"SELECT meta_value FROM {$table} WHERE template_id = %d AND meta_key = %s",
				$template_id,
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
	 * Get all meta entries for a template.
	 *
	 * @since 1.0.0
	 * @param int $template_id Template ID.
	 * @return array<int, array> Meta rows.
	 */
	public function get_all_meta( int $template_id ): array {
		$table = $this->schema->get_meta_table();

		return $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT * FROM {$table} WHERE template_id = %d",
				$template_id
			),
			ARRAY_A
		) ?: array();
	}

	/**
	 * Delete template meta.
	 *
	 * @since 1.0.0
	 * @param int    $template_id Template ID.
	 * @param string $meta_key    Meta key to delete.
	 * @return void
	 */
	public function delete_meta( int $template_id, string $meta_key ): void {
		$this->wpdb->delete(
			$this->schema->get_meta_table(),
			array(
				'template_id' => $template_id,
				'meta_key'    => $meta_key,
			),
			array( '%d', '%s' )
		);
	}

	// -----------------------------------------------------------------------
	// Asset Management
	// -----------------------------------------------------------------------

	/**
	 * Register an asset for a template.
	 *
	 * @since 1.0.0
	 * @param int    $template_id Template ID.
	 * @param string $asset_type  Asset type: css|js|font|image|other.
	 * @param string $asset_key   Unique key within the template.
	 * @param array{url?:string,path?:string,content?:string,dependencies?:array,enqueue_on?:string,priority?:int} $asset_data Asset data.
	 * @return int Asset record ID.
	 */
	public function add_asset( int $template_id, string $asset_type, string $asset_key, array $asset_data = array() ): int {
		$table = $this->schema->get_assets_table();

		$this->wpdb->insert(
			$table,
			array(
				'template_id'  => $template_id,
				'asset_type'   => sanitize_key( $asset_type ),
				'asset_key'    => sanitize_key( $asset_key ),
				'asset_url'    => esc_url_raw( $asset_data['url'] ?? '' ),
				'asset_path'   => sanitize_text_field( $asset_data['path'] ?? '' ),
				'asset_content' => $asset_data['content'] ?? '',
				'dependencies' => isset( $asset_data['dependencies'] ) ? wp_json_encode( $asset_data['dependencies'] ) : null,
				'enqueue_on'   => sanitize_key( $asset_data['enqueue_on'] ?? 'both' ),
				'priority'     => (int) ( $asset_data['priority'] ?? 10 ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d' )
		);

		return (int) $this->wpdb->insert_id;
	}

	/**
	 * Get all assets for a template.
	 *
	 * @since 1.0.0
	 * @param int    $template_id Template ID.
	 * @param string $asset_type  Optional filter by asset type.
	 * @return array<int, array> Asset records.
	 */
	public function get_assets( int $template_id, string $asset_type = '' ): array {
		$table = $this->schema->get_assets_table();

		if ( $asset_type ) {
			$results = $this->wpdb->get_results(
				$this->wpdb->prepare(
					"SELECT * FROM {$table} WHERE template_id = %d AND asset_type = %s ORDER BY priority ASC",
					$template_id,
					$asset_type
				),
				ARRAY_A
			);
		} else {
			$results = $this->wpdb->get_results(
				$this->wpdb->prepare(
					"SELECT * FROM {$table} WHERE template_id = %d ORDER BY asset_type, priority ASC",
					$template_id
				),
				ARRAY_A
			);
		}

		// Decode dependencies JSON.
		foreach ( $results as &$row ) {
			$row['dependencies'] = $row['dependencies'] ? json_decode( $row['dependencies'], true ) : array();
		}

		return $results ?: array();
	}

	/**
	 * Remove an asset.
	 *
	 * @since 1.0.0
	 * @param int $asset_id Asset record ID.
	 * @return void
	 */
	public function remove_asset( int $asset_id ): void {
		$this->wpdb->delete(
			$this->schema->get_assets_table(),
			array( 'id' => $asset_id ),
			array( '%d' )
		);
	}

	// -----------------------------------------------------------------------
	// Utility Methods
	// -----------------------------------------------------------------------

	/**
	 * Duplicate a template (with or without version history).
	 *
	 * @since 1.0.0
	 * @param int  $template_id    Template ID to duplicate.
	 * @param bool $copy_versions  Whether to copy version history.
	 * @return int New template ID.
	 * @throws \RuntimeException On failure.
	 */
	public function duplicate( int $template_id, bool $copy_versions = false ): int {
		$template = $this->get( $template_id );
		if ( ! $template ) {
			throw new \RuntimeException(
				esc_html__( 'Source template not found.', 'template-factory' )
			);
		}

		$new_id = $this->create( array(
			'name'        => $template['name'] . ' (Copy)',
			'description' => $template['description'],
			'type'        => $template['type'],
			'status'      => 'draft',
			'config'      => $template['config'],
			'author_id'   => get_current_user_id(),
			'parent_id'   => $template['parent_id'],
		) );

		if ( $copy_versions ) {
			$versions = $this->get_versions( $template_id );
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
				"SELECT meta_key, meta_value FROM {$this->schema->get_meta_table()} WHERE template_id = %d",
				$template_id
			),
			ARRAY_A
		);
		foreach ( $meta_rows as $meta ) {
			$this->set_meta( $new_id, $meta['meta_key'], $meta['meta_value'] );
		}

		return $new_id;
	}

	/**
	 * Count templates by status.
	 *
	 * @since 1.0.0
	 * @return array<string, int> Status => count mapping.
	 */
	public function count_by_status(): array {
		$table = $this->schema->get_templates_table();
		$rows  = $this->wpdb->get_results(
			"SELECT status, COUNT(*) as cnt FROM {$table} GROUP BY status",
			ARRAY_A
		);

		$counts = array( 'draft' => 0, 'published' => 0, 'archived' => 0 );
		foreach ( $rows as $row ) {
			$counts[ $row['status'] ] = (int) $row['cnt'];
		}

		return $counts;
	}
}
