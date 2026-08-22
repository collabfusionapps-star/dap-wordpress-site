<?php
/**
 * Fetch exception.
 *
 * @package ContentSyndication\Exceptions
 */

namespace ContentSyndication\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown when an HTTP fetch fails (timeout, non-2xx, malformed response).
 */
class FetchException extends ImportException {

	/**
	 * HTTP status code, if applicable.
	 *
	 * @var int|null
	 */
	private ?int $http_status;

	/**
	 * Constructor.
	 *
	 * @param string     $message     Error message.
	 * @param int        $code        Error code.
	 * @param \Throwable $previous    Previous exception.
	 * @param int|null   $http_status HTTP response status.
	 */
	public function __construct(
		string $message = '',
		int $code = 0,
		?\Throwable $previous = null,
		?int $http_status = null
	) {
		parent::__construct( $message, $code, $previous );
		$this->http_status = $http_status;
	}

	/**
	 * Get the HTTP status code.
	 *
	 * @return int|null
	 */
	public function get_http_status(): ?int {
		return $this->http_status;
	}
}
