<?php
/**
 * AI-powered workflow outcome predictor.
 *
 * @package AIWorkflowGenerator\AI
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\AI;

defined( 'ABSPATH' ) || exit;

/**
 * Predicts likely outcomes of a workflow execution based on config and site state.
 *
 * @since 1.0.0
 */
class OutcomePredictorAi {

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
	 * Predict outcomes for a workflow configuration.
	 *
	 * @since 1.0.0
	 * @param array $workflow_config Workflow configuration.
	 * @param array $context         Current context data.
	 * @return array Predicted outcomes per step.
	 */
	public function predict( array $workflow_config, array $context = array() ): array {
		if ( empty( $workflow_config['steps'] ) ) {
			return array();
		}

		$prompt = <<<'PROMPT'
Given this WordPress workflow configuration, predict the likely outcome for each step.
Consider:
- Whether parameters are valid and complete
- Common failure modes
- Potential permission issues
- Content conflicts (duplicate slugs, etc.)

For each step, provide:
- predicted_success_probability: 0.0 to 1.0
- warnings: array of potential issues
- suggested_params: any parameter changes to improve success

Workflow:
PROMPT;

		$prompt .= "\n" . wp_json_encode( $workflow_config, JSON_PRETTY_PRINT );
		if ( ! empty( $context ) ) {
			$prompt .= "\nContext:\n" . wp_json_encode( $context, JSON_PRETTY_PRINT );
		}
		$prompt .= "\n\nReturn ONLY a JSON array of predictions, no explanation.";

		$result = $this->provider->complete( $prompt, array(
			'temperature' => 0.3,
			'max_tokens'  => 3000,
		) );

		$content    = is_array( $result ) ? ( $result['content'] ?? '' ) : '';
		$predictions = json_decode( $content, true );

		return is_array( $predictions ) ? $predictions : array();
	}
}
