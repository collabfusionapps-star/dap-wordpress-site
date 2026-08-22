<?php
/**
 * Condition: Check a WordPress option value.
 *
 * @package AIWorkflowGenerator\Workflow\Conditions
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Conditions;

use WPAgency\WorkflowGenerator\Logger\WorkflowLogger;
use WPAgency\WorkflowGenerator\Workflow\State\WorkflowContext;

defined( 'ABSPATH' ) || exit;

/**
 * Checks whether a WordPress option matches an expected value.
 *
 * @since 1.0.0
 */
class IfOptionSet implements ConditionInterface {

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
	 * @param WorkflowLogger $logger Logger instance.
	 */
	public function __construct( WorkflowLogger $logger ) {
		$this->logger = $logger;
	}

	/**
	 * Get the condition type identifier.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_type(): string {
		return 'if_option_set';
	}

	/**
	 * Evaluate if a WordPress option matches expected value.
	 *
	 * @since 1.0.0
	 * @param array          $params  Parameters: option_name, option_value (optional — checks "set" if omitted).
	 * @param WorkflowContext $context Workflow context.
	 * @return bool
	 */
	public function evaluate( array $params, WorkflowContext $context ): bool {
		$option_name  = $params['option_name'] ?? '';
		$option_value = $params['option_value'] ?? null;

		if ( empty( $option_name ) ) {
			return false;
		}

		$actual = get_option( $option_name, '__NOT_SET__' );

		if ( '__NOT_SET__' === $actual ) {
			return false;
		}

		// If no expected value specified, just check the option is set (not empty and not false).
		if ( null === $option_value ) {
			return ! empty( $actual ) || is_numeric( $actual );
		}

		return (string) $actual === (string) $option_value;
	}
}
