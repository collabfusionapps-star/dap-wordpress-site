<?php
/**
 * Condition: Always false.
 *
 * @package AIWorkflowGenerator\Workflow\Conditions
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Conditions;

use WPAgency\WorkflowGenerator\Workflow\State\WorkflowContext;

defined( 'ABSPATH' ) || exit;

/**
 * Condition that always evaluates to false.
 *
 * Useful for disabling steps, testing failure paths, or as a kill switch.
 *
 * @since 1.0.0
 */
class AlwaysFalse implements ConditionInterface {

	/**
	 * Get the condition type identifier.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_type(): string {
		return 'always_false';
	}

	/**
	 * Always returns false.
	 *
	 * @since 1.0.0
	 * @param array          $params  Condition parameters (ignored).
	 * @param WorkflowContext $context Workflow context (ignored).
	 * @return bool Always false.
	 */
	public function evaluate( array $params, WorkflowContext $context ): bool {
		return false;
	}
}
