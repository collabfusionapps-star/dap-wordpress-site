<?php
/**
 * Source model.
 *
 * @package ContentSyndication\Models
 */

namespace ContentSyndication\Models;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable value object representing an import source.
 *
 * @since 1.0.0
 */
class Source {

	/**
	 * Source ID.
	 *
	 * @var int
	 */
	private int $id;

	/**
	 * Source name.
	 *
	 * @var string
	 */
	private string $name;

	/**
	 * Feed URL.
	 *
	 * @var string
	 */
	private string $feed_url;

	/**
	 * Source type (json, xml, rss).
	 *
	 * @var string
	 */
	private string $source_type;

	/**
	 * Target post type.
	 *
	 * @var string
	 */
	private string $post_type;

	/**
	 * Target post status.
	 *
	 * @var string
	 */
	private string $post_status;

	/**
	 * Post author ID.
	 *
	 * @var int
	 */
	private int $post_author;

	/**
	 * Field mapping config.
	 *
	 * @var array|null
	 */
	private ?array $field_mapping;

	/**
	 * Schedule interval.
	 *
	 * @var string|null
	 */
	private ?string $schedule;

	/**
	 * Custom HTTP headers.
	 *
	 * @var array
	 */
	private array $http_headers;

	/**
	 * POST body template.
	 *
	 * @var array
	 */
	private array $http_body;

	/**
	 * Retry limit.
	 *
	 * @var int
	 */
	private int $retry_limit;

	/**
	 * Request timeout.
	 *
	 * @var int
	 */
	private int $timeout;

	/**
	 * Dedup strategy.
	 *
	 * @var string
	 */
	private string $dedup_strategy;

	/**
	 * Dedup scope.
	 *
	 * @var string
	 */
	private string $dedup_scope;

	/**
	 * Whether the source is active.
	 *
	 * @var bool
	 */
	private bool $is_active;

	/**
	 * Last import time.
	 *
	 * @var string|null
	 */
	private ?string $last_import_at;

	/**
	 * Creation timestamp.
	 *
	 * @var string
	 */
	private string $created_at;

	/**
	 * Update timestamp.
	 *
	 * @var string
	 */
	private string $updated_at;

	/**
	 * Constructor.
	 *
	 * @param array $data Source row data.
	 */
	public function __construct( array $data ) {
		$defaults = array(
			'id'             => 0,
			'name'           => '',
			'feed_url'       => '',
			'source_type'    => 'json',
			'post_type'      => 'post',
			'post_status'    => 'draft',
			'post_author'    => 0,
			'field_mapping'  => null,
			'schedule'       => null,
			'http_headers'   => null,
			'http_body'      => null,
			'retry_limit'    => 3,
			'timeout'        => 30,
			'dedup_strategy' => 'content_hash',
			'dedup_scope'    => 'source',
			'is_active'      => true,
			'last_import_at' => null,
			'created_at'     => current_time( 'mysql' ),
			'updated_at'     => current_time( 'mysql' ),
		);

		$data = array_merge( $defaults, $data );

		$this->id             = (int) $data['id'];
		$this->name           = sanitize_text_field( $data['name'] );
		$this->feed_url       = esc_url_raw( $data['feed_url'] );
		$this->source_type    = sanitize_key( $data['source_type'] );
		$this->post_type      = sanitize_key( $data['post_type'] );
		$this->post_status    = sanitize_key( $data['post_status'] );
		$this->post_author    = (int) $data['post_author'];
		$this->field_mapping  = is_string( $data['field_mapping'] ) ? json_decode( $data['field_mapping'], true ) : ( is_array( $data['field_mapping'] ) ? $data['field_mapping'] : null );
		$this->schedule       = $data['schedule'] ? sanitize_key( $data['schedule'] ) : null;
		$this->http_headers   = is_string( $data['http_headers'] ) ? json_decode( $data['http_headers'], true ) : ( is_array( $data['http_headers'] ) ? $data['http_headers'] : array() );
		$this->http_body      = is_string( $data['http_body'] ) ? json_decode( $data['http_body'], true ) : ( is_array( $data['http_body'] ) ? $data['http_body'] : array() );
		$this->retry_limit    = (int) $data['retry_limit'];
		$this->timeout        = (int) $data['timeout'];
		$this->dedup_strategy = sanitize_key( $data['dedup_strategy'] );
		$this->dedup_scope    = sanitize_key( $data['dedup_scope'] );
		$this->is_active      = (bool) $data['is_active'];
		$this->last_import_at = $data['last_import_at'];
		$this->created_at     = $data['created_at'];
		$this->updated_at     = $data['updated_at'];
	}

	/**
	 * Convert back to array for DB persistence.
	 *
	 * @return array
	 */
	public function to_array(): array {
		return array(
			'id'             => $this->id,
			'name'           => $this->name,
			'feed_url'       => $this->feed_url,
			'source_type'    => $this->source_type,
			'post_type'      => $this->post_type,
			'post_status'    => $this->post_status,
			'post_author'    => $this->post_author,
			'field_mapping'  => $this->field_mapping ? wp_json_encode( $this->field_mapping ) : null,
			'schedule'       => $this->schedule,
			'http_headers'   => ! empty( $this->http_headers ) ? wp_json_encode( $this->http_headers ) : null,
			'http_body'      => ! empty( $this->http_body ) ? wp_json_encode( $this->http_body ) : null,
			'retry_limit'    => $this->retry_limit,
			'timeout'        => $this->timeout,
			'dedup_strategy' => $this->dedup_strategy,
			'dedup_scope'    => $this->dedup_scope,
			'is_active'      => $this->is_active,
			'last_import_at' => $this->last_import_at,
			'created_at'     => $this->created_at,
			'updated_at'     => $this->updated_at,
		);
	}

	/**
	 * Factory from DB row.
	 *
	 * @param object $row Database row.
	 *
	 * @return self
	 */
	public static function from_db_row( object $row ): self {
		return new self( (array) $row );
	}

	/** @return int */
	public function get_id(): int { return $this->id; }

	/** @return string */
	public function get_name(): string { return $this->name; }

	/** @return string */
	public function get_feed_url(): string { return $this->feed_url; }

	/** @return string */
	public function get_source_type(): string { return $this->source_type; }

	/** @return string */
	public function get_post_type(): string { return $this->post_type; }

	/** @return string */
	public function get_post_status(): string { return $this->post_status; }

	/** @return int */
	public function get_post_author(): int { return $this->post_author; }

	/** @return array|null */
	public function get_field_mapping(): ?array { return $this->field_mapping; }

	/** @return string|null */
	public function get_schedule(): ?string { return $this->schedule; }

	/** @return array */
	public function get_http_headers(): array { return $this->http_headers; }

	/** @return array */
	public function get_http_body(): array { return $this->http_body; }

	/** @return int */
	public function get_retry_limit(): int { return $this->retry_limit; }

	/** @return int */
	public function get_timeout(): int { return $this->timeout; }

	/** @return string */
	public function get_dedup_strategy(): string { return $this->dedup_strategy; }

	/** @return string */
	public function get_dedup_scope(): string { return $this->dedup_scope; }

	/** @return bool */
	public function is_active(): bool { return $this->is_active; }

	/** @return string|null */
	public function get_last_import_at(): ?string { return $this->last_import_at; }

	/** @return string */
	public function get_created_at(): string { return $this->created_at; }

	/** @return string */
	public function get_updated_at(): string { return $this->updated_at; }
}
