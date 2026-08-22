<?php
/**
 * Validation failure exception.
 *
 * @package TemplateFactory\Exceptions
 * @since   1.0.0
 */

namespace WPAgency\TemplateFactory\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown when input or data integrity validation fails.
 *
 * Carries per-field error messages for structured error reporting.
 *
 * @since 1.0.0
 */
class ValidationException extends TemplateException {

	/**
	 * Per-field validation errors.
	 *
	 * @var array<string, string>
	 */
	private array $errors;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param string          $message  General error message.
	 * @param int             $code     Error code.
	 * @param \Throwable|null $previous Previous exception.
	 * @param array           $errors   Per-field error messages.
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
	 * Get per-field validation errors.
	 *
	 * @since 1.0.0
	 * @return array<string, string>
	 */
	public function get_errors(): array {
		return $this->errors;
	}
}
