<?php
/**
 * Retry logic with exponential backoff.
 *
 * @package AIWorkflowGenerator\Workflow\Engine
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Engine;

use WPAgency\WorkflowGenerator\Logger\WorkflowLogger;
use WPAgency\WorkflowGenerator\Workflow\Steps\StepResult;
use WPAgency\WorkflowGenerator\Workflow\State\StateManager;

defined( 'ABSPATH' ) || exit;

/**
 * Handles step retry logic with configurable exponential backoff.
 *
 * @since 1.0.0
 */
class RetryHandler {

	/**
	 * State manager instance.
	 *
	 * @var StateManager
	 */
	private StateManager $state_manager;

	/**
	 * Logger instance.
	 *
	 * @var WorkflowLogger
	 */
	private WorkflowLogger $logger;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param StateManager   $state_manager State manager.
	 * @param WorkflowLogger $logger        Logger instance.
	 */
	public function __construct( StateManager $state_manager, WorkflowLogger $logger ) {
		$this->state_manager = $state_manager;
		$this->logger        = $logger;
	}

	/**
	 * Determine if a step should be retried.
	 *
	 * @since 1.0.0
	 * @param StepResult $result        Step execution result.
	 * @param int        $attempt       Current attempt number (1-indexed).
	 * @param int        $max_attempts  Maximum retry attempts.
	 * @return bool Whether to retry.
	 */
	public function should_retry( StepResult $result, int $attempt, int $max_attempts ): bool {
		return $result->retryable && $attempt < $max_attempts;
	}

	/**
	 * Calculate the delay before the next retry.
	 *
	 * Uses exponential backoff: base * (2 ^ attempt) with jitter.
	 *
	 * @since 1.0.0
	 * @param int $attempt        Current attempt number.
	 * @param int $base_delay_ms  Base delay in milliseconds.
	 * @param int $backoff_multiplier Backoff multiplier.
	 * @return int Delay in milliseconds.
	 */
	public function get_delay( int $attempt, int $base_delay_ms = 1000, int $backoff_multiplier = 2 ): int {
		$delay = (int) ( $base_delay_ms * pow( $backoff_multiplier, $attempt - 1 ) );

		// Add jitter: +/- 25%.
		$jitter = wp_rand( -25, 25 );
		$delay  = (int) ( $delay * ( 1 + $jitter / 100 ) );

		// Cap at 60 seconds.
		return min( $delay, 60000 );
	}

	/**
	 * Handle a retry attempt.
	 *
	 * Updates the step run state and schedules the next retry.
	 *
	 * @since 1.0.0
	 * @param int        $step_run_id Step run ID.
	 * @param StepResult $result      Step execution result.
	 * @param array      $retry_config Retry configuration from step.
	 * @param int        $attempt     Current attempt number.
	 * @return void
	 */
	public function handle_retry( int $step_run_id, StepResult $result, array $retry_config, int $attempt ): void {
		$max_attempts       = $retry_config['max_attempts'] ?? 3;
		$base_delay_ms      = $retry_config['delay_ms'] ?? 1000;
		$backoff_multiplier = $retry_config['backoff_multiplier'] ?? 2;

		$delay_ms = $this->get_delay( $attempt, $base_delay_ms, $backoff_multiplier );

		$this->state_manager->update_step_state( $step_run_id, array(
			'status'         => 'retrying',
			'attempt_count'  => $attempt + 1,
			'last_error'     => $result->error_message,
			'retry_delay_ms' => $delay_ms,
		) );

		$this->logger->log(
			'step_retry_scheduled',
			sprintf(
				/* translators: 1: attempt, 2: max attempts, 3: delay in ms */
				__( 'Retrying step (attempt %1$d/%2$d) after %3$dms.', 'workflow-generator' ),
				$attempt + 1,
				$max_attempts,
				$delay_ms
			),
			WorkflowLogger::WARNING,
			array(
				'step_run_id' => $step_run_id,
				'attempt'     => $attempt + 1,
				'max_attempts' => $max_attempts,
				'delay_ms'    => $delay_ms,
			)
		);
	}
}
