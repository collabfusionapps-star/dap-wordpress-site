<?php
/**
 * Condition: Check user capability.
 *
 * @package AIWorkflowGenerator\Workflow\Conditions
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Conditions;

use WPAgency\WorkflowGenerator\Logger\WorkflowLogger;
use WPAgency\WorkflowGenerator\Workflow\State\WorkflowContext;

defined( 'ABSPATH' ) || exit;

/**
 * Checks if the current user (or specified user) has a WordPress capability.
 *
 * @since 1.0.0
 */
class IfUserCan implements ConditionInterface {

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
		return 'if_user_can';
	}

	/**
	 * Evaluate if user has capability.
	 *
	 * @since 1.0.0
	 * @param array          $params  Parameters: capability, user_id (optional).
	 * @param WorkflowContext $context Workflow context.
	 * @return bool
	 */
	public function evaluate( array $params, WorkflowContext $context ): bool {
		$capability = $params['capability'] ?? 'manage_options';
		$user_id    = (int) ( $params['user_id'] ?? 0 );

		if ( $user_id > 0 ) {
			$user = get_user_by( 'id', $user_id );
			if ( ! $user ) {
				return false;
			}
			return user_can( $user, $capability );
		}

		return current_user_can( $capability );
	}
}
