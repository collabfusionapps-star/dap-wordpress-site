<?php
/**
 * Template meta key-value pair value object.
 *
 * @package TemplateFactory\Models
 * @since   1.0.0
 */

namespace WPAgency\TemplateFactory\Models;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable value object for a template meta entry.
 *
 * @since 1.0.0
 */
class TemplateMeta {

	private int $id;
	private int $template_id;
	private string $meta_key;
	private string $meta_value;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param array $data Meta data.
	 */
	public function __construct( array $data ) {
		$this->id          = (int) ( $data['id'] ?? 0 );
		$this->template_id = (int) ( $data['template_id'] ?? 0 );
		$this->meta_key    = (string) ( $data['meta_key'] ?? '' );
		$this->meta_value  = (string) ( $data['meta_value'] ?? '' );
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

	/** @return string */
	public function get_meta_key(): string { return $this->meta_key; }

	/** @return string */
	public function get_meta_value(): string { return $this->meta_value; }
}
