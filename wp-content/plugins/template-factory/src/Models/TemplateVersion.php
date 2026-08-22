<?php
/**
 * Template version snapshot value object.
 *
 * @package TemplateFactory\Models
 * @since   1.0.0
 */

namespace WPAgency\TemplateFactory\Models;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable value object for a version snapshot.
 *
 * @since 1.0.0
 */
class TemplateVersion {

	private int $id;
	private int $template_id;
	private int $version_number;
	private array $config;
	private ?string $changelog;
	private int $created_by;
	private string $created_at;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param array $data Version data.
	 */
	public function __construct( array $data ) {
		$this->id             = (int) ( $data['id'] ?? 0 );
		$this->template_id    = (int) ( $data['template_id'] ?? 0 );
		$this->version_number = (int) ( $data['version_number'] ?? 1 );
		$this->config         = isset( $data['config_snapshot'] ) ? ( is_array( $data['config_snapshot'] ) ? $data['config_snapshot'] : json_decode( $data['config_snapshot'], true ) ) : array();
		$this->changelog      = $data['changelog'] ?? null;
		$this->created_by     = (int) ( $data['created_by'] ?? 0 );
		$this->created_at     = (string) ( $data['created_at'] ?? '' );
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

	/** @return int */
	public function get_template_id(): int { return $this->template_id; }

	/** @return int */
	public function get_version_number(): int { return $this->version_number; }

	/** @return array */
	public function get_config(): array { return $this->config; }

	/** @return string|null */
	public function get_changelog(): ?string { return $this->changelog; }

	/** @return int */
	public function get_created_by(): int { return $this->created_by; }

	/** @return string */
	public function get_created_at(): string { return $this->created_at; }
}
