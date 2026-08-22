<?php
/**
 * Step: Run another workflow as a sub-step.
 *
 * @package AIWorkflowGenerator\Workflow\Steps
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Steps;

use WPAgency\WorkflowGenerator\Workflow\State\WorkflowContext;

defined( 'ABSPATH' ) || exit;

/**
 * Nest or chain another workflow by slug or ID.
 *
 * @since 1.0.0
 */
class RunWorkflowStep extends AbstractStep {

	/**
	 * Get the step type identifier.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_type(): string {
		return 'run_workflow';
	}

	/**
	 * Execute step: run a sub-workflow.
	 *
	 * Note: This is a stub — actual sub-workflow execution requires
	 * the ExecutionEngine reference which is injected via the StepExecutor.
	 *
	 * @since 1.0.0
	 * @param array          $config  Step configuration.
	 * @param WorkflowContext $context Workflow context.
	 * @return StepResult
	 */
	protected function do_execute( array $config, WorkflowContext $context ): StepResult {
		$workflow_id   = $config['workflow_id'] ?? 0;
		$workflow_slug = $config['workflow_slug'] ?? '';

		if ( empty( $workflow_id ) && empty( $workflow_slug ) ) {
			return StepResult::failure( __( 'RunWorkflow step requires "workflow_id" or "workflow_slug".', 'workflow-generator' ) );
		}

		// Sub-workflow execution is handled by the ExecutionEngine.
		// This step prepares the context for the child workflow.
		return StepResult::success( array(
			'workflow_id'   => $workflow_id,
			'workflow_slug' => $workflow_slug,
			'message'       => __( 'Sub-workflow dispatched to engine.', 'workflow-generator' ),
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

		if ( empty( $config['workflow_id'] ) && empty( $config['workflow_slug'] ) ) {
			$errors[] = __( 'RunWorkflow step requires "workflow_id" or "workflow_slug".', 'workflow-generator' );
		}

		return $errors;
	}
}
