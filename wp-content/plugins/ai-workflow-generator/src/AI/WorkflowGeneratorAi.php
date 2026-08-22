<?php
/**
 * AI-powered workflow generator from natural language.
 *
 * @package AIWorkflowGenerator\AI
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\AI;

defined( 'ABSPATH' ) || exit;

/**
 * Generates structured workflow configurations from natural language descriptions.
 *
 * @since 1.0.0
 */
class WorkflowGeneratorAi {

	/**
	 * AI provider (duck-typed: must have complete() method).
	 *
	 * @var object
	 */
	private object $provider;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param object $provider AI provider with complete() method.
	 */
	public function __construct( object $provider ) {
		$this->provider = $provider;
	}

	/**
	 * Generate a workflow config from a natural language description.
	 *
	 * @since 1.0.0
	 * @param string $description Natural language description.
	 * @param array  $hints       Optional hints (category, target, etc.).
	 * @return array Workflow config array.
	 */
	public function generate( string $description, array $hints = array() ): array {
		$system_prompt = <<<'PROMPT'
You are a WordPress workflow architect. Given a natural language description,
generate a complete workflow configuration as JSON.

Output ONLY valid JSON matching this schema:
{
  "steps": [
    {
      "id": "step_1",
      "type": "create_page|add_content|set_meta|publish|send_email|run_command|webhook|wait|optimize_performance|security_setup|deploy|create_site|run_workflow",
      "label": "Human-readable label",
      "params": { ... step-specific parameters ... },
      "parallel_group": null,
      "optional": false,
      "retry": { "max_attempts": 3, "delay_ms": 1000, "backoff_multiplier": 2 },
      "conditions": null
    }
  ],
  "triggers": []
}

Make the workflow detailed, practical, and production-ready.
Include appropriate step types, parameters, and error handling.
PROMPT;

		$hint_text = ! empty( $hints ) ? "\nHints: " . wp_json_encode( $hints ) : '';
		$prompt    = $system_prompt . "\n\nDescription: " . $description . $hint_text . "\n\nReturn ONLY the JSON config, no explanation.";

		$result  = $this->provider->complete( $prompt, array(
			'temperature' => 0.4,
			'max_tokens'  => 4000,
		) );

		$content = is_array( $result ) ? ( $result['content'] ?? '' ) : '';
		$config  = json_decode( $content, true );

		return is_array( $config ) ? $config : array();
	}
}
