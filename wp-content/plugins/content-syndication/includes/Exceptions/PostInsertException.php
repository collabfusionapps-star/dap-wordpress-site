<?php
/**
 * Post insert exception.
 *
 * @package ContentSyndication\Exceptions
 */

namespace ContentSyndication\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown when wp_insert_post or meta/taxonomy assignment fails.
 */
class PostInsertException extends ImportException {

	/**
	 * Validation errors from wp_insert_post.
	 *
	 * @var array
	 */
	private array $wp_errors;

	/**
	 * Constructor.
	 *
	 * @param string     $message   Error message.
	 * @param int        $code      Error code.
	 * @param \Throwable $previous  Previous exception.
	 * @param array      $wp_errors WP_Error data array.
	 */
	public function __construct(
		string $message = '',
		int $code = 0,
		?\Throwable $previous = null,
		array $wp_errors = array()
	) {
		parent::__construct( $message, $code, $previous );
		$this->wp_errors = $wp_errors;
	}

	/**
	 * Get WordPress errors.
	 *
	 * @return array
	 */
	public function get_wp_errors(): array {
		return $this->wp_errors;
	}
}
