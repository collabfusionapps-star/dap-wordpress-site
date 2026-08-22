<?php
/**
 * AI-powered workflow optimizer.
 *
 * @package AIWorkflowGenerator\AI
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\AI;

defined( 'ABSPATH' ) || exit;

/**
 * Analyzes workflow step configurations and suggests optimizations.
 *
 * Identifies opportunities for parallel execution, reordering, batching, etc.
 *
 * @since 1.0.0
 */
class WorkflowOptimizerAi {

	/**
	 * AI provider.
	 *
	 * @var object
	 */
	private object $provider;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param object $provider AI provider.
	 */
	public function __construct( object $provider ) {
		$this->provider = $provider;
	}

	/**
	 * Analyze a workflow config and return an optimized version.
	 *
	 * @since 1.0.0
	 * @param array $workflow_config Workflow configuration.
	 * @return array Optimized workflow config.
	 */
	public function optimize( array $workflow_config ): array {
		if ( empty( $workflow_config['steps'] ) ) {
			return $workflow_config;
		}

		$prompt = <<<'PROMPT'
Analyze this WordPress workflow configuration and optimize it:

1. Identify steps that can run in parallel (no data dependencies)
2. Suggest reordering for efficiency
3. Identify missing error handling
4. Suggest batch operations where applicable

Return ONLY the optimized JSON with parallel_group assignments.
Keep the same step structure but add/modify:
- parallel_group: same number = parallel, null = sequential
- continuesOnError: true/false where appropriate
- retry configuration

Original workflow:
PROMPT;

		$prompt .= "\n" . wp_json_encode( $workflow_config, JSON_PRETTY_PRINT );
		$prompt .= "\n\nReturn ONLY the optimized JSON config, no explanation.";

		$result  = $this->provider->complete( $prompt, array(
			'temperature' => 0.3,
			'max_tokens'  => 4000,
		) );

		$content = is_array( $result ) ? ( $result['content'] ?? '' ) : '';
		$optimized = json_decode( $content, true );

		return is_array( $optimized ) ? $optimized : $workflow_config;
	}
}
