<?php
/**
 * AI-powered auto-fix for failed steps.
 *
 * @package AIWorkflowGenerator\AI
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\AI;

defined( 'ABSPATH' ) || exit;

/**
 * Analyzes failed step executions and suggests corrected configurations.
 *
 * @since 1.0.0
 */
class AutoFixAi {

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
	 * Analyze a failed step and suggest a fix.
	 *
	 * @since 1.0.0
	 * @param array  $step_config   Step configuration that failed.
	 * @param string $error_message Error message from execution.
	 * @param array  $context       Current workflow context.
	 * @return array|null Fixed step config or null if no fix suggested.
	 */
	public function analyze( array $step_config, string $error_message, array $context = array() ): ?array {
		$prompt = <<<'PROMPT'
A WordPress workflow step has failed. Analyze the error and suggest a corrected step configuration.

Step configuration:
PROMPT;

		$prompt .= "\n" . wp_json_encode( $step_config, JSON_PRETTY_PRINT );
		$prompt .= "\n\nError: " . $error_message;

		if ( ! empty( $context ) ) {
			$prompt .= "\n\nCurrent context:\n" . wp_json_encode( $context, JSON_PRETTY_PRINT );
		}

		$prompt .= "\n\nSuggest a corrected step configuration that would fix this error. ";
		$prompt .= "Return ONLY the corrected step JSON (same structure with fixed params), or null if the error is unrecoverable.";
		$prompt .= "\n\nCorrected step config:";

		$result = $this->provider->complete( $prompt, array(
			'temperature' => 0.2,
			'max_tokens'  => 2000,
		) );

		$content = is_array( $result ) ? ( $result['content'] ?? '' ) : '';
		$content = trim( $content );

		// Handle null response.
		if ( 'null' === $content || 'null' === strtolower( $content ) ) {
			return null;
		}

		$fixed = json_decode( $content, true );

		return is_array( $fixed ) ? $fixed : null;
	}
}
