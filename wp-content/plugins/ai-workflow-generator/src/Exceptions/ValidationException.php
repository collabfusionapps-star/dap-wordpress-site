<?php
/**
 * Workflow definition validation exception.
 *
 * @package AIWorkflowGenerator\Exceptions
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown when a workflow definition fails structural validation.
 *
 * @since 1.0.0
 */
class ValidationException extends WorkflowException {

	/**
	 * Validation errors.
	 *
	 * @var array<int, string>
	 */
	private array $errors;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param string          $message  Exception message.
	 * @param array<int, string> $errors   Validation error details.
	 * @param int             $code     Exception code.
	 * @param \Throwable|null $previous Previous exception.
	 */
	public function __construct(
		string $message = 'Workflow validation failed.',
		array $errors = array(),
		int $code = 0,
		?\Throwable $previous = null
	) {
		parent::__construct( $message, $code, $previous );
		$this->errors = $errors;
	}

	/**
	 * Get validation errors.
	 *
	 * @since 1.0.0
	 * @return array<int, string>
	 */
	public function get_errors(): array {
		return $this->errors;
	}
}
