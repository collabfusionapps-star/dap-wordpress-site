<?php
/**
 * Step: Iterate over items with sub-steps.
 *
 * @package AIWorkflowGenerator\Workflow\Steps
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Steps;

use WPAgency\WorkflowGenerator\Workflow\State\WorkflowContext;

defined( 'ABSPATH' ) || exit;

/**
 * Iterates over a list of items from context, executing child steps for each item.
 *
 * @since 1.0.0
 */
class LoopStep extends AbstractStep {

	/**
	 * Get the step type identifier.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_type(): string {
		return 'loop';
	}

	/**
	 * Execute step: iterate over items.
	 *
	 * This is a container step that the engine interprets for iteration.
	 * The actual sub-step execution is handled by the ExecutionEngine.
	 *
	 * @since 1.0.0
	 * @param array          $config  Step configuration.
	 * @param WorkflowContext $context Workflow context.
	 * @return StepResult
	 */
	protected function do_execute( array $config, WorkflowContext $context ): StepResult {
		$source_key = $config['source_key'] ?? '';
		$items      = array();

		if ( empty( $source_key ) ) {
			// Use inline items.
			$items = $config['items'] ?? array();
		} else {
			// Get items from context.
			$items = $context->get( $source_key, array() );
		}

		if ( empty( $items ) || ! is_array( $items ) ) {
			return StepResult::skipped( __( 'No items to iterate over.', 'workflow-generator' ) );
		}

		return StepResult::success( array(
			'item_count' => count( $items ),
			'items'      => $items,
			'loop_var'   => $config['loop_var'] ?? 'item',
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

		if ( empty( $config['source_key'] ) && empty( $config['items'] ) ) {
			$errors[] = __( 'Loop step requires "source_key" or "items".', 'workflow-generator' );
		}

		return $errors;
	}
}
