<?php
/**
 * Template registry row value object.
 *
 * @package TemplateFactory\Models
 * @since   1.0.0
 */

namespace WPAgency\TemplateFactory\Models;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable value object for a template registry row.
 *
 * @since 1.0.0
 */
class Template {

	private int $id;
	private string $name;
	private string $slug;
	private ?string $description;
	private int $version;
	private string $status;
	private string $type;
	private int $author_id;
	private ?int $thumbnail_id;
	private ?array $config;
	private ?int $parent_id;
	private bool $is_locked;
	private string $created_at;
	private string $updated_at;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param array $data Template data from the database row.
	 */
	public function __construct( array $data ) {
		$this->id          = (int) ( $data['id'] ?? 0 );
		$this->name        = (string) ( $data['name'] ?? '' );
		$this->slug        = (string) ( $data['slug'] ?? '' );
		$this->description = $data['description'] ?? null;
		$this->version     = (int) ( $data['version'] ?? 1 );
		$this->status      = (string) ( $data['status'] ?? 'draft' );
		$this->type        = (string) ( $data['type'] ?? 'page' );
		$this->author_id   = (int) ( $data['author_id'] ?? 0 );
		$this->thumbnail_id = isset( $data['thumbnail_id'] ) ? (int) $data['thumbnail_id'] : null;
		$this->config      = isset( $data['config'] ) ? ( is_array( $data['config'] ) ? $data['config'] : json_decode( $data['config'], true ) ) : null;
		$this->parent_id   = isset( $data['parent_id'] ) ? (int) $data['parent_id'] : null;
		$this->is_locked   = (bool) ( $data['is_locked'] ?? false );
		$this->created_at  = (string) ( $data['created_at'] ?? '' );
		$this->updated_at  = (string) ( $data['updated_at'] ?? '' );
	}

	/**
	 * Create from a database row object.
	 *
	 * @since 1.0.0
	 * @param object $row Database row.
	 * @return self
	 */
	public static function from_db_row( object $row ): self {
		return new self( get_object_vars( $row ) );
	}

	/**
	 * Convert to array.
	 *
	 * @since 1.0.0
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return get_object_vars( $this );
	}

	/** @return int */
	public function get_id(): int { return $this->id; }

	/** @return string */
	public function get_name(): string { return $this->name; }

	/** @return string */
	public function get_slug(): string { return $this->slug; }

	/** @return string|null */
	public function get_description(): ?string { return $this->description; }

	/** @return int */
	public function get_version(): int { return $this->version; }

	/** @return string */
	public function get_status(): string { return $this->status; }

	/** @return string */
	public function get_type(): string { return $this->type; }

	/** @return int */
	public function get_author_id(): int { return $this->author_id; }

	/** @return int|null */
	public function get_thumbnail_id(): ?int { return $this->thumbnail_id; }

	/** @return array|null */
	public function get_config(): ?array { return $this->config; }

	/** @return int|null */
	public function get_parent_id(): ?int { return $this->parent_id; }

	/** @return bool */
	public function is_locked(): bool { return $this->is_locked; }

	/** @return string */
	public function get_created_at(): string { return $this->created_at; }

	/** @return string */
	public function get_updated_at(): string { return $this->updated_at; }

	/** @return bool */
	public function is_published(): bool { return 'published' === $this->status; }

	/** @return bool */
	public function is_archived(): bool { return 'archived' === $this->status; }

	/** @return bool */
	public function is_draft(): bool { return 'draft' === $this->status; }

	/** @return bool */
	public function has_parent(): bool { return null !== $this->parent_id && $this->parent_id > 0; }
}
