<?php
/**
 * Step: Pause execution for a duration.
 *
 * @package AIWorkflowGenerator\Workflow\Steps
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Steps;

use WPAgency\WorkflowGenerator\Workflow\State\WorkflowContext;

defined( 'ABSPATH' ) || exit;

/**
 * Pauses workflow execution for a specified duration or until a datetime.
 *
 * @since 1.0.0
 */
class WaitStep extends AbstractStep {

	/**
	 * Get the step type identifier.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_type(): string {
		return 'wait';
	}

	/**
	 * Execute step: pause execution.
	 *
	 * @since 1.0.0
	 * @param array          $config  Step configuration.
	 * @param WorkflowContext $context Workflow context.
	 * @return StepResult
	 */
	protected function do_execute( array $config, WorkflowContext $context ): StepResult {
		$duration_seconds = (int) ( $config['duration_seconds'] ?? 0 );
		$until            = $config['until'] ?? '';

		if ( $duration_seconds <= 0 && empty( $until ) ) {
			return StepResult::failure( __( 'Wait step requires "duration_seconds" or "until".', 'workflow-generator' ) );
		}

		if ( ! empty( $until ) ) {
			$target_time = strtotime( $until );
			if ( false === $target_time ) {
				return StepResult::failure(
					sprintf(
						/* translators: %s: datetime string */
						__( 'Invalid datetime: %s', 'workflow-generator' ),
						$until
					)
				);
			}

			$duration_seconds = max( 0, $target_time - time() );
		}

		// Cap wait at 5 minutes for synchronous execution.
		// Longer waits should use async scheduling.
		$max_wait = 300;
		if ( $duration_seconds > $max_wait ) {
			return StepResult::success( array(
				'status'          => 'scheduled',
				'duration_seconds' => $duration_seconds,
				'message'         => sprintf(
					/* translators: %d: duration in seconds */
					__( 'Wait of %d seconds exceeds sync limit. Scheduled for async continuation.', 'workflow-generator' ),
					$duration_seconds
				),
			) );
		}

		if ( $duration_seconds > 0 ) {
			sleep( $duration_seconds );
		}

		return StepResult::success( array(
			'status'          => 'completed',
			'duration_seconds' => $duration_seconds,
		) );
	}

	/**
	 * Validate config.
	 *
	 * @since 1.0.0
	 * @param array $config Step configuration.
	 * @return array<int, string>
	 */
	public function validate_config( array $config ): array {
		$errors = array();

		if ( empty( $config['duration_seconds'] ) && empty( $config['until'] ) ) {
			$errors[] = __( 'Wait step requires "duration_seconds" or "until".', 'workflow-generator' );
		}

		return $errors;
	}
}
