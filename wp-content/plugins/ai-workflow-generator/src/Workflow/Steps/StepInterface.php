<?php
/**
 * Contract for workflow step execution.
 *
 * @package AIWorkflowGenerator\Workflow\Steps
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Steps;

use WPAgency\WorkflowGenerator\Workflow\State\WorkflowContext;

defined( 'ABSPATH' ) || exit;

/**
 * Result of a single step execution.
 *
 * @since 1.0.0
 */
class StepResult {

	const SUCCESS = 'success';
	const FAILURE = 'failure';
	const SKIPPED = 'skipped';

	public string $status;
	public $output;
	public ?string $error_message;
	public bool $retryable;
	public ?array $context_updates;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param string     $status         StepResult::SUCCESS|FAILURE|SKIPPED.
	 * @param mixed      $output         Output data from step execution.
	 * @param string|null $error_message Error description if failed.
	 * @param bool       $retryable      Whether the step can be retried.
	 * @param array|null $context_updates Key-value pairs to merge into WorkflowContext.
	 */
	public function __construct(
		string $status = self::SUCCESS,
		$output = null,
		?string $error_message = null,
		bool $retryable = false,
		?array $context_updates = null
	) {
		$this->status          = $status;
		$this->output          = $output;
		$this->error_message   = $error_message;
		$this->retryable       = $retryable;
		$this->context_updates = $context_updates;
	}

	/**
	 * Create a successful result.
	 *
	 * @since 1.0.0
	 * @param mixed      $output         Output data.
	 * @param array|null $context_updates Context updates.
	 * @return self
	 */
	public static function success( $output = null, ?array $context_updates = null ): self {
		return new self( self::SUCCESS, $output, null, false, $context_updates );
	}

	/**
	 * Create a failure result.
	 *
	 * @since 1.0.0
	 * @param string $message   Error message.
	 * @param bool   $retryable Whether retryable.
	 * @return self
	 */
	public static function failure( string $message, bool $retryable = false ): self {
		return new self( self::FAILURE, null, $message, $retryable, null );
	}

	/**
	 * Create a skipped result.
	 *
	 * @since 1.0.0
	 * @param string $reason Reason for skipping.
	 * @return self
	 */
	public static function skipped( string $reason = '' ): self {
		return new self( self::SKIPPED, null, $reason, false, null );
	}
}

/**
 * Contract for workflow step implementations.
 *
 * @since 1.0.0
 */
interface StepInterface {

	/**
	 * Get the step type identifier.
	 *
	 * @since 1.0.0
	 * @return string Step type (e.g., 'create_page', 'publish').
	 */
	public function get_type(): string;

	/**
	 * Execute the step with given configuration and context.
	 *
	 * @since 1.0.0
	 * @param array            $config  Step configuration parameters.
	 * @param WorkflowContext   $context Current workflow execution context.
	 * @return StepResult Execution result.
	 */
	public function execute( array $config, WorkflowContext $context ): StepResult;

	/**
	 * Validate step configuration.
	 *
	 * @since 1.0.0
	 * @param array $config Step configuration.
	 * @return array<int, string> Validation errors (empty if valid).
	 */
	public function validate_config( array $config ): array;

	/**
	 * Get capabilities required to run this step.
	 *
	 * @since 1.0.0
	 * @return array<int, string> WordPress capability strings.
	 */
	public function get_required_capabilities(): array;
}
