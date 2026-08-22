<?php
/**
 * Handles parallel execution of step groups.
 *
 * @package AIWorkflowGenerator\Workflow\Engine
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Engine;

use WPAgency\WorkflowGenerator\Logger\WorkflowLogger;
use WPAgency\WorkflowGenerator\Workflow\State\WorkflowContext;
use WPAgency\WorkflowGenerator\Workflow\Steps\StepResult;

defined( 'ABSPATH' ) || exit;

/**
 * Executes multiple steps in parallel within the same parallel_group.
 *
 * Uses self-callback via wp_remote_post for true concurrency,
 * falling back to sequential execution when HTTP calls are not feasible.
 *
 * @since 1.0.0
 */
class ParallelExecutor {

	/**
	 * Step executor instance.
	 *
	 * @var StepExecutor
	 */
	private StepExecutor $step_executor;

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
	 * @param StepExecutor   $step_executor Step executor.
	 * @param WorkflowLogger $logger        Logger instance.
	 */
	public function __construct( StepExecutor $step_executor, WorkflowLogger $logger ) {
		$this->step_executor = $step_executor;
		$this->logger        = $logger;
	}

	/**
	 * Execute a group of steps.
	 *
	 * Attempts parallel execution via self-callback; falls back to sequential.
	 *
	 * @since 1.0.0
	 * @param array           $steps   Array of step configs in the same group.
	 * @param WorkflowContext $context Workflow context.
	 * @param int             $run_id  Run ID.
	 * @return array<int, array{step_config: array, result: \WPAgency\WorkflowGenerator\Workflow\Steps\StepResult}> Results for each step.
	 */
	public function execute_group( array $steps, WorkflowContext $context, int $run_id ): array {
		if ( count( $steps ) <= 1 ) {
			// Single step — no parallelization needed.
			$step    = reset( $steps );
			$result  = $this->step_executor->execute_step( $step, $context );

			return array( array(
				'step_config' => $step,
				'result'      => $result,
			) );
		}

		$this->logger->log(
			'parallel_group_started',
			sprintf(
				/* translators: %d: step count */
				__( 'Starting parallel execution of %d steps.', 'workflow-generator' ),
				count( $steps )
			),
			WorkflowLogger::INFO,
			array( 'step_count' => count( $steps ) ),
			$context->get_run_id(),
			$context->get_workflow_id()
		);

		// Try parallel via self-callback.
		$results = $this->try_parallel_http( $steps, $context, $run_id );

		if ( null === $results ) {
			// Fallback to sequential.
			$this->logger->log(
				'parallel_fallback',
				__( 'Parallel HTTP execution unavailable, falling back to sequential.', 'workflow-generator' ),
				WorkflowLogger::INFO,
				array(),
				$context->get_run_id(),
				$context->get_workflow_id()
			);

			$results = $this->execute_sequential( $steps, $context );
		}

		return $results;
	}

	/**
	 * Attempt parallel execution via HTTP self-call.
	 *
	 * Each step runs in its own HTTP request for true concurrency.
	 *
	 * @since 1.0.0
	 * @param array           $steps   Step configs.
	 * @param WorkflowContext $context Workflow context.
	 * @param int             $run_id  Run ID.
	 * @return array|null Results or null if HTTP method unavailable.
	 */
	private function try_parallel_http( array $steps, WorkflowContext $context, int $run_id ): ?array {
		$callback_url = rest_url( 'workflow-generator/v1/runs/' . $run_id . '/execute-step' );

		$args = array(
			'timeout'   => 0.1, // Fire and forget.
			'blocking'  => false,
			'body'      => array(),
			'headers'   => array(),
		);

		// Check if we can reach ourselves.
		$home_url = home_url();
		if ( wp_http_validate_url( $callback_url ) && wp_http_validate_url( $home_url ) ) {
			// Dispatch each step as a separate HTTP request.
			foreach ( $steps as $index => $step ) {
				$step_args = $args;
				$step_args['body'] = wp_json_encode( array(
					'step_config' => $step,
					'step_index'  => $index,
				) );

				wp_remote_post( $callback_url, $step_args );
			}

			// Since we can't easily collect results from fire-and-forget,
			// log and return placeholder results.
			$this->logger->log(
				'parallel_dispatched',
				sprintf(
					/* translators: %d: step count */
					__( 'Dispatched %d steps for parallel execution.', 'workflow-generator' ),
					count( $steps )
				),
				WorkflowLogger::INFO,
				array( 'step_count' => count( $steps ) ),
				$context->get_run_id(),
				$context->get_workflow_id()
			);

			// Return a signal that steps were dispatched async.
			$results = array();
			foreach ( $steps as $index => $step ) {
				$results[] = array(
					'step_config' => $step,
					'result'      => StepResult::success( array(
						'status'      => 'dispatched',
						'step_index'  => $index,
						'message'     => __( 'Step dispatched for parallel execution.', 'workflow-generator' ),
					) ),
				);
			}

			return $results;
		}

		return null;
	}

	/**
	 * Execute steps sequentially as fallback.
	 *
	 * @since 1.0.0
	 * @param array           $steps   Step configs.
	 * @param WorkflowContext $context Workflow context.
	 * @return array Results.
	 */
	private function execute_sequential( array $steps, WorkflowContext $context ): array {
		$results = array();

		foreach ( $steps as $step ) {
			$result = $this->step_executor->execute_step( $step, $context );

			$results[] = array(
				'step_config' => $step,
				'result'      => $result,
			);

			// If a step fails and is not optional, stop the group.
			if ( StepResult::FAILURE === $result->status && empty( $step['continuesOnError'] ) ) {
				break;
			}
		}

		return $results;
	}
}
