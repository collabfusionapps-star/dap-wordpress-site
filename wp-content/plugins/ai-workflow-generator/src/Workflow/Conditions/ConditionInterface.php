<?php
/**
 * Contract for workflow condition evaluation.
 *
 * @package AIWorkflowGenerator\Workflow\Conditions
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Conditions;

use WPAgency\WorkflowGenerator\Workflow\State\WorkflowContext;

defined( 'ABSPATH' ) || exit;

/**
 * Contract for evaluating workflow step conditions.
 *
 * @since 1.0.0
 */
interface ConditionInterface {

	/**
	 * Get the condition type identifier.
	 *
	 * @since 1.0.0
	 * @return string Condition type (e.g., 'if_content_exists', 'check_seo_score').
	 */
	public function get_type(): string;

	/**
	 * Evaluate the condition.
	 *
	 * @since 1.0.0
	 * @param array          $params  Condition parameters.
	 * @param WorkflowContext $context Current workflow execution context.
	 * @return bool True if condition passes, false otherwise.
	 */
	public function evaluate( array $params, WorkflowContext $context ): bool;
}
