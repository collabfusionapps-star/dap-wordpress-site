<?php
/**
 * Condition: Compare a post's meta value.
 *
 * @package AIWorkflowGenerator\Workflow\Conditions
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Conditions;

use WPAgency\WorkflowGenerator\Logger\WorkflowLogger;
use WPAgency\WorkflowGenerator\Workflow\State\WorkflowContext;

defined( 'ABSPATH' ) || exit;

/**
 * Compares a WordPress post meta value against an expected value.
 *
 * @since 1.0.0
 */
class IfMetaEquals implements ConditionInterface {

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
		return 'if_meta_equals';
	}

	/**
	 * Evaluate if a post's meta matches expected value.
	 *
	 * @since 1.0.0
	 * @param array          $params  Parameters: post_id, meta_key, meta_value, compare (loose|strict).
	 * @param WorkflowContext $context Workflow context.
	 * @return bool
	 */
	public function evaluate( array $params, WorkflowContext $context ): bool {
		$post_id    = (int) ( $params['post_id'] ?? $context->get( 'created_post_id', 0 ) );
		$meta_key   = $params['meta_key'] ?? '';
		$meta_value = $params['meta_value'] ?? '';
		$compare    = $params['compare'] ?? 'loose'; // loose|strict

		if ( $post_id <= 0 || empty( $meta_key ) ) {
			return false;
		}

		$actual = get_post_meta( $post_id, $meta_key, true );

		if ( 'strict' === $compare ) {
			return $actual === $meta_value;
		}

		// Loose comparison.
		return (string) $actual === (string) $meta_value;
	}
}
