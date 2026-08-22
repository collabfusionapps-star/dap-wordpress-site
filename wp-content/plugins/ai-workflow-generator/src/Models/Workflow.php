<?php
/**
 * Workflow definition value object.
 *
 * @package AIWorkflowGenerator\Models
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Models;

defined( 'ABSPATH' ) || exit;

/**
 * Value object representing a single workflow definition.
 *
 * @since 1.0.0
 */
class Workflow {

	/**
	 * Workflow ID.
	 *
	 * @var int
	 */
	private int $id;

	/**
	 * Workflow name.
	 *
	 * @var string
	 */
	private string $name;

	/**
	 * Workflow slug.
	 *
	 * @var string
	 */
	private string $slug;

	/**
	 * Workflow description.
	 *
	 * @var string
	 */
	private string $description;

	/**
	 * Workflow status: draft|active|archived.
	 *
	 * @var string
	 */
	private string $status;

	/**
	 * Current version number.
	 *
	 * @var int
	 */
	private int $version;

	/**
	 * Full workflow configuration (steps, conditions, triggers).
	 *
	 * @var array
	 */
	private array $config;

	/**
	 * Source type: db|yaml_file|json_file|ai_generated.
	 *
	 * @var string
	 */
	private string $source_type;

	/**
	 * Source file path if applicable.
	 *
	 * @var string|null
	 */
	private ?string $source_path;

	/**
	 * Workflow category.
	 *
	 * @var string|null
	 */
	private ?string $category;

	/**
	 * Author user ID.
	 *
	 * @var int
	 */
	private int $author_id;

	/**
	 * Whether the workflow is locked.
	 *
	 * @var bool
	 */
	private bool $is_locked;

	/**
	 * Total run count.
	 *
	 * @var int
	 */
	private int $run_count;

	/**
	 * Last run datetime.
	 *
	 * @var string|null
	 */
	private ?string $last_run_at;

	/**
	 * Last run status: success|failed|partial.
	 *
	 * @var string|null
	 */
	private ?string $last_run_status;

	/**
	 * Created at datetime.
	 *
	 * @var string
	 */
	private string $created_at;

	/**
	 * Updated at datetime.
	 *
	 * @var string
	 */
	private string $updated_at;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param array $data Workflow data.
	 */
	public function __construct( array $data ) {
		$this->id             = (int) ( $data['id'] ?? 0 );
		$this->name           = $data['name'] ?? '';
		$this->slug           = $data['slug'] ?? '';
		$this->description    = $data['description'] ?? '';
		$this->status         = $data['status'] ?? 'draft';
		$this->version        = (int) ( $data['version'] ?? 1 );
		$this->config         = is_array( $data['config'] ?? null ) ? $data['config'] : array();
		$this->source_type    = $data['source_type'] ?? 'db';
		$this->source_path    = $data['source_path'] ?? null;
		$this->category       = $data['category'] ?? null;
		$this->author_id      = (int) ( $data['author_id'] ?? 0 );
		$this->is_locked      = (bool) ( $data['is_locked'] ?? false );
		$this->run_count      = (int) ( $data['run_count'] ?? 0 );
		$this->last_run_at    = $data['last_run_at'] ?? null;
		$this->last_run_status = $data['last_run_status'] ?? null;
		$this->created_at     = $data['created_at'] ?? '';
		$this->updated_at     = $data['updated_at'] ?? '';
	}

	/**
	 * Create from a database row object.
	 *
	 * @since 1.0.0
	 * @param object $row Database row.
	 * @return self
	 */
	public static function from_db_row( object $row ): self {
		$data = get_object_vars( $row );

		// Decode JSON fields.
		if ( is_string( $data['config'] ?? null ) ) {
			$data['config'] = json_decode( $data['config'], true ) ?? array();
		}

		return new self( $data );
	}

	/**
	 * Convert to array.
	 *
	 * @since 1.0.0
	 * @return array
	 */
	public function to_array(): array {
		return array(
			'id'             => $this->id,
			'name'           => $this->name,
			'slug'           => $this->slug,
			'description'    => $this->description,
			'status'         => $this->status,
			'version'        => $this->version,
			'config'         => $this->config,
			'source_type'    => $this->source_type,
			'source_path'    => $this->source_path,
			'category'       => $this->category,
			'author_id'      => $this->author_id,
			'is_locked'      => $this->is_locked,
			'run_count'      => $this->run_count,
			'last_run_at'    => $this->last_run_at,
			'last_run_status' => $this->last_run_status,
			'created_at'     => $this->created_at,
			'updated_at'     => $this->updated_at,
		);
	}

	// -----------------------------------------------------------------------
	// Getters
	// -----------------------------------------------------------------------

	/** @return int */ public function get_id(): int { return $this->id; }
	/** @return string */ public function get_name(): string { return $this->name; }
	/** @return string */ public function get_slug(): string { return $this->slug; }
	/** @return string */ public function get_description(): string { return $this->description; }
	/** @return string */ public function get_status(): string { return $this->status; }
	/** @return int */ public function get_version(): int { return $this->version; }
	/** @return array */ public function get_config(): array { return $this->config; }
	/** @return array */ public function get_steps(): array { return $this->config['steps'] ?? array(); }
	/** @return string */ public function get_source_type(): string { return $this->source_type; }
	/** @return string|null */ public function get_source_path(): ?string { return $this->source_path; }
	/** @return string|null */ public function get_category(): ?string { return $this->category; }
	/** @return int */ public function get_author_id(): int { return $this->author_id; }
	/** @return bool */ public function is_locked(): bool { return $this->is_locked; }
	/** @return int */ public function get_run_count(): int { return $this->run_count; }
	/** @return string|null */ public function get_last_run_at(): ?string { return $this->last_run_at; }
	/** @return string|null */ public function get_last_run_status(): ?string { return $this->last_run_status; }
	/** @return string */ public function get_created_at(): string { return $this->created_at; }
	/** @return string */ public function get_updated_at(): string { return $this->updated_at; }
}
