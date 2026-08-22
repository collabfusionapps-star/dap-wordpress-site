<?php
/**
 * Condition: Check if a post with given criteria exists.
 *
 * @package AIWorkflowGenerator\Workflow\Conditions
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Conditions;

use WPAgency\WorkflowGenerator\Logger\WorkflowLogger;
use WPAgency\WorkflowGenerator\Workflow\State\WorkflowContext;

defined( 'ABSPATH' ) || exit;

/**
 * Checks if a post exists matching the given parameters (title, slug, type).
 *
 * @since 1.0.0
 */
class IfContentExists implements ConditionInterface {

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
		return 'if_content_exists';
	}

	/**
	 * Evaluate if a post exists.
	 *
	 * @since 1.0.0
	 * @param array          $params  Parameters: post_title, post_slug, post_type, post_id.
	 * @param WorkflowContext $context Workflow context.
	 * @return bool
	 */
	public function evaluate( array $params, WorkflowContext $context ): bool {
		$post_id = (int) ( $params['post_id'] ?? 0 );
		$title   = $params['post_title'] ?? '';
		$slug    = $params['post_slug'] ?? '';
		$type    = $params['post_type'] ?? 'any';

		if ( $post_id > 0 ) {
			$post = get_post( $post_id );
			return null !== $post;
		}

		if ( ! empty( $title ) ) {
			$post = get_page_by_title( $title, OBJECT, 'any' === $type ? array() : $type );
			return null !== $post;
		}

		if ( ! empty( $slug ) ) {
			$args = array(
				'name'           => $slug,
				'post_type'      => 'any' === $type ? 'any' : $type,
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
			);
			$posts = get_posts( $args );
			return ! empty( $posts );
		}

		return false;
	}
}
