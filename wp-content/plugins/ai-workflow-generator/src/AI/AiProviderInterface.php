<?php
/**
 * Contract for AI providers usable by the workflow generator.
 *
 * @package AIWorkflowGenerator\AI
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\AI;

defined( 'ABSPATH' ) || exit;

/**
 * AI provider interface.
 *
 * Any provider (OpenAI, Anthropic Claude, Gemini, etc.) wired into
 * WorkflowAiIntegration must implement this contract so the rest of the
 * plugin (WorkflowGeneratorAi, WorkflowOptimizerAi, OutcomePredictorAi,
 * AutoFixAi) can remain provider-agnostic.
 *
 * @since 1.0.0
 */
interface AiProviderInterface {

	/**
	 * Whether the provider is configured and ready to make requests.
	 *
	 * @since 1.0.0
	 * @return bool
	 */
	public function is_available(): bool;

	/**
	 * Send a prompt to the provider and return its completion.
	 *
	 * @since 1.0.0
	 * @param string $prompt     Prompt text.
	 * @param array  $parameters Optional overrides (model, temperature, max_tokens).
	 * @return array {
	 *     @type string      $content        Completion text.
	 *     @type string      $model          Model actually used.
	 *     @type int         $input_tokens   Prompt token count.
	 *     @type int         $output_tokens  Completion token count.
	 *     @type bool        $success        Whether the call succeeded.
	 *     @type string|null $error          Error message, if any.
	 * }
	 */
	public function complete( string $prompt, array $parameters = array() ): array;
}
