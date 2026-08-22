<?php
/**
 * Parse exception.
 *
 * @package ContentSyndication\Exceptions
 */

namespace ContentSyndication\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown when fetched data cannot be parsed into a valid post array.
 */
class ParseException extends ImportException {

	/**
	 * Raw data snippet for debugging.
	 *
	 * @var string|null
	 */
	private ?string $raw_snippet;

	/**
	 * Constructor.
	 *
	 * @param string     $message     Error message.
	 * @param int        $code        Error code.
	 * @param \Throwable $previous    Previous exception.
	 * @param string|null $raw_snippet Partial raw data.
	 */
	public function __construct(
		string $message = '',
		int $code = 0,
		?\Throwable $previous = null,
		?string $raw_snippet = null
	) {
		parent::__construct( $message, $code, $previous );
		$this->raw_snippet = $raw_snippet;
	}

	/**
	 * Get snippet of the raw data that failed to parse.
	 *
	 * @return string|null
	 */
	public function get_raw_snippet(): ?string {
		return $this->raw_snippet;
	}
}
