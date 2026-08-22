<?php
/**
 * Template asset definition value object.
 *
 * @package TemplateFactory\Models
 * @since   1.0.0
 */

namespace WPAgency\TemplateFactory\Models;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable value object for a template asset.
 *
 * @since 1.0.0
 */
class TemplateAsset {

	private int $id;
	private int $template_id;
	private string $asset_type;
	private string $asset_key;
	private ?string $asset_url;
	private ?string $asset_path;
	private ?string $asset_content;
	private ?array $dependencies;
	private string $enqueue_on;
	private int $priority;
	private string $created_at;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param array $data Asset data.
	 */
	public function __construct( array $data ) {
		$this->id           = (int) ( $data['id'] ?? 0 );
		$this->template_id  = (int) ( $data['template_id'] ?? 0 );
		$this->asset_type   = (string) ( $data['asset_type'] ?? 'css' );
		$this->asset_key    = (string) ( $data['asset_key'] ?? '' );
		$this->asset_url    = $data['asset_url'] ?? null;
		$this->asset_path   = $data['asset_path'] ?? null;
		$this->asset_content = $data['asset_content'] ?? null;
		$this->dependencies = isset( $data['dependencies'] ) ? ( is_array( $data['dependencies'] ) ? $data['dependencies'] : json_decode( $data['dependencies'], true ) ) : null;
		$this->enqueue_on   = (string) ( $data['enqueue_on'] ?? 'both' );
		$this->priority     = (int) ( $data['priority'] ?? 10 );
		$this->created_at   = (string) ( $data['created_at'] ?? '' );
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

	/**
	 * Determine if this asset should be enqueued in the current context.
	 *
	 * @since 1.0.0
	 * @param string $location 'header' or 'footer'.
	 * @return bool
	 */
	public function should_enqueue_for_location( string $location ): bool {
		if ( 'both' === $this->enqueue_on ) {
			return true;
		}
		return $this->enqueue_on === $location;
	}

	/** @return int */
	public function get_id(): int { return $this->id; }

	/** @return int */
	public function get_template_id(): int { return $this->template_id; }

	/** @return string */
	public function get_asset_type(): string { return $this->asset_type; }

	/** @return string */
	public function get_asset_key(): string { return $this->asset_key; }

	/** @return string|null */
	public function get_asset_url(): ?string { return $this->asset_url; }

	/** @return string|null */
	public function get_asset_path(): ?string { return $this->asset_path; }

	/** @return string|null */
	public function get_asset_content(): ?string { return $this->asset_content; }

	/** @return array|null */
	public function get_dependencies(): ?array { return $this->dependencies; }

	/** @return string */
	public function get_enqueue_on(): string { return $this->enqueue_on; }

	/** @return int */
	public function get_priority(): int { return $this->priority; }

	/** @return string */
	public function get_created_at(): string { return $this->created_at; }
}
