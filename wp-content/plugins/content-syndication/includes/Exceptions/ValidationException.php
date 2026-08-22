<?php
/**
 * Validation exception.
 *
 * @package ContentSyndication\Exceptions
 */

namespace ContentSyndication\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown when source configuration fails validation.
 */
class ValidationException extends ImportException {

	/**
	 * Validation errors.
	 *
	 * @var array<string, string>
	 */
	private array $errors;

	/**
	 * Constructor.
	 *
	 * @param string              $message  Error message.
	 * @param int                 $code     Error code.
	 * @param \Throwable|null     $previous Previous exception.
	 * @param array<string,string> $errors   Field-level validation errors.
	 */
	public function __construct(
		string $message = '',
		int $code = 0,
		?\Throwable $previous = null,
		array $errors = array()
	) {
		parent::__construct( $message, $code, $previous );
		$this->errors = $errors;
	}

	/**
	 * Get validation errors.
	 *
	 * @return array<string, string>
	 */
	public function get_errors(): array {
		return $this->errors;
	}
}
