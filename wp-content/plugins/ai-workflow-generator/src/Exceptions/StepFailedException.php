<?php
/**
 * Individual step failure exception.
 *
 * @package AIWorkflowGenerator\Exceptions
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown when an individual workflow step fails execution.
 *
 * Carries retry information for the RetryHandler.
 *
 * @since 1.0.0
 */
class StepFailedException extends WorkflowException {

	/**
	 * Whether the step can be retried.
	 *
	 * @var bool
	 */
	private bool $retryable;

	/**
	 * Current attempt number.
	 *
	 * @var int
	 */
	private int $attempt;

	/**
	 * Max retry attempts.
	 *
	 * @var int
	 */
	private int $max_attempts;

	/**
	 * Step run ID for state tracking.
	 *
	 * @var int|null
	 */
	private ?int $step_run_id;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param string     $message     Error message.
	 * @param bool       $retryable   Whether the step can be retried.
	 * @param int        $attempt     Current attempt number.
	 * @param int        $max_attempts Max retry attempts.
	 * @param int|null   $step_run_id Step run ID for state updates.
	 * @param int        $code        Exception code.
	 * @param \Throwable|null $previous Previous exception.
	 */
	public function __construct(
		string $message = 'Step execution failed.',
		bool $retryable = false,
		int $attempt = 1,
		int $max_attempts = 1,
		?int $step_run_id = null,
		int $code = 0,
		?\Throwable $previous = null
	) {
		parent::__construct( $message, $code, $previous );
		$this->retryable    = $retryable;
		$this->attempt      = $attempt;
		$this->max_attempts = $max_attempts;
		$this->step_run_id  = $step_run_id;
	}

	/**
	 * Check if the step can be retried.
	 *
	 * @since 1.0.0
	 * @return bool
	 */
	public function is_retryable(): bool {
		return $this->retryable;
	}

	/**
	 * Get the current attempt number.
	 *
	 * @since 1.0.0
	 * @return int
	 */
	public function get_attempt(): int {
		return $this->attempt;
	}

	/**
	 * Get the max retry attempts.
	 *
	 * @since 1.0.0
	 * @return int
	 */
	public function get_max_attempts(): int {
		return $this->max_attempts;
	}

	/**
	 * Get the step run ID.
	 *
	 * @since 1.0.0
	 * @return int|null
	 */
	public function get_step_run_id(): ?int {
		return $this->step_run_id;
	}

	/**
	 * Check if more retries are available.
	 *
	 * @since 1.0.0
	 * @return bool
	 */
	public function can_retry(): bool {
		return $this->retryable && $this->attempt < $this->max_attempts;
	}
}
