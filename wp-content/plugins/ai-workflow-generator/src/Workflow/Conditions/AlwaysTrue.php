<?php
/**
 * Condition: Always true.
 *
 * @package AIWorkflowGenerator\Workflow\Conditions
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Conditions;

use WPAgency\WorkflowGenerator\Workflow\State\WorkflowContext;

defined( 'ABSPATH' ) || exit;

/**
 * Condition that always evaluates to true.
 *
 * Useful for testing, default conditions, or placeholder gates.
 *
 * @since 1.0.0
 */
class AlwaysTrue implements ConditionInterface {

	/**
	 * Get the condition type identifier.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_type(): string {
		return 'always_true';
	}

	/**
	 * Always returns true.
	 *
	 * @since 1.0.0
	 * @param array          $params  Condition parameters (ignored).
	 * @param WorkflowContext $context Workflow context (ignored).
	 * @return bool Always true.
	 */
	public function evaluate( array $params, WorkflowContext $context ): bool {
		return true;
	}
}
