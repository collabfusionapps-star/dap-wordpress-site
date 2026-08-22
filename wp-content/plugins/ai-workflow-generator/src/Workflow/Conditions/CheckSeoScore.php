<?php
/**
 * Condition: Check SEO score.
 *
 * @package AIWorkflowGenerator\Workflow\Conditions
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Conditions;

use WPAgency\WorkflowGenerator\Logger\WorkflowLogger;
use WPAgency\WorkflowGenerator\Workflow\State\WorkflowContext;

defined( 'ABSPATH' ) || exit;

/**
 * Checks a post's SEO score against a threshold.
 *
 * Supports Yoast SEO and Rank Math score meta fields.
 *
 * @since 1.0.0
 */
class CheckSeoScore implements ConditionInterface {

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
		return 'check_seo_score';
	}

	/**
	 * Evaluate SEO score against threshold.
	 *
	 * @since 1.0.0
	 * @param array          $params  Parameters: post_id, threshold (0-100), provider.
	 * @param WorkflowContext $context Workflow context.
	 * @return bool
	 */
	public function evaluate( array $params, WorkflowContext $context ): bool {
		$post_id   = (int) ( $params['post_id'] ?? $context->get( 'created_post_id', 0 ) );
		$threshold = (int) ( $params['threshold'] ?? 70 );
		$provider  = $params['provider'] ?? 'auto'; // yoast|rank_math|auto

		if ( $post_id <= 0 ) {
			return false;
		}

		$score = $this->get_seo_score( $post_id, $provider );

		$this->logger->log(
			'seo_score_check',
			sprintf(
				/* translators: 1: score, 2: threshold */
				__( 'SEO score: %1$d (threshold: %2$d)', 'workflow-generator' ),
				$score,
				$threshold
			),
			WorkflowLogger::DEBUG,
			array(
				'post_id'   => $post_id,
				'score'     => $score,
				'threshold' => $threshold,
			),
			$context->get_run_id(),
			$context->get_workflow_id()
		);

		return $score >= $threshold;
	}

	/**
	 * Get the SEO score for a post.
	 *
	 * @since 1.0.0
	 * @param int    $post_id  Post ID.
	 * @param string $provider Provider to use.
	 * @return int Score (0-100).
	 */
	private function get_seo_score( int $post_id, string $provider ): int {
		// Yoast SEO.
		if ( in_array( $provider, array( 'auto', 'yoast' ), true ) ) {
			$yoast_score = get_post_meta( $post_id, '_yoast_wpseo_score', true );
			if ( '' !== $yoast_score ) {
				// Yoast stores 0-100 as int.
				return min( 100, max( 0, (int) $yoast_score ) );
			}
		}

		// Rank Math.
		if ( in_array( $provider, array( 'auto', 'rank_math' ), true ) ) {
			$rm_score = get_post_meta( $post_id, 'rank_math_seo_score', true );
			if ( '' !== $rm_score ) {
				return min( 100, max( 0, (int) $rm_score ) );
			}
		}

		return 0;
	}
}
