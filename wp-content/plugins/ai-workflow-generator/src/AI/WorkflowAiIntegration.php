<?php
/**
 * AI integration facade for workflow features.
 *
 * @package AIWorkflowGenerator\AI
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\AI;

use WPAgency\WorkflowGenerator\Workflow\Registry\WorkflowRegistry;
use WPAgency\WorkflowGenerator\AI\OpenAiProvider;
use WPAgency\WorkflowGenerator\AI\ClaudeProvider;

defined( 'ABSPATH' ) || exit;

/**
 * Facade for all AI-powered workflow features.
 *
 * Follows the same pattern as template-factory's AiIntegration.
 * Optionally reuses the template-factory's AI provider if available.
 *
 * @since 1.0.0
 */
class WorkflowAiIntegration {

	/**
	 * Workflow registry instance.
	 *
	 * @var WorkflowRegistry
	 */
	private WorkflowRegistry $registry;

	/**
	 * AI provider instance (null if not configured).
	 *
	 * @var object|null
	 */
	private $provider = null;

	/**
	 * Whether the AI provider is available.
	 *
	 * @var bool
	 */
	private bool $available = false;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param WorkflowRegistry $registry Workflow registry.
	 */
	public function __construct( WorkflowRegistry $registry ) {
		$this->registry = $registry;
		$this->init_provider();
	}

	/**
	 * Initialize the AI provider.
	 *
	 * Checks for template-factory's provider first, then falls back
	 * to own configuration.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function init_provider(): void {
		// Check if template-factory is active and has a configured AI provider.
		if ( function_exists( 'tfactory_run' ) ) {
			try {
				$tf_ai = tfactory_run()->get_ai();
				if ( $tf_ai && $tf_ai->is_available() ) {
					$this->provider  = $tf_ai->get_provider();
					$this->available = true;
					return;
				}
			} catch ( \Throwable $e ) {
				// Template factory AI not available — fall through.
			}
		}

		// Fall back to own provider configuration.
		$settings = get_option( WFG_OPTION_NAME, array() );
		$api_key  = $settings['ai_api_key'] ?? '';
		$provider = $settings['ai_provider'] ?? 'openai';
		$model    = $settings['ai_model'] ?? '';

		if ( empty( $api_key ) ) {
			return;
		}

		$default_models = array(
			'openai'    => 'gpt-4',
			'anthropic' => 'claude-sonnet-4-5',
		);

		$default_model = $default_models[ $provider ] ?? '';

		$resolved_model = $model ?: $default_model;

		if ( '' !== $model && '' !== $default_model ) {
			if ( 'anthropic' === $provider && ! str_starts_with( $model, 'claude-' ) ) {
				$resolved_model = $default_model;
			} elseif ( 'openai' === $provider && ! ( str_starts_with( $model, 'gpt-' ) || str_starts_with( $model, 'o1' ) || str_starts_with( $model, 'o3' ) ) ) {
				$resolved_model = $default_model;
			}
		}

		if ( 'openai' === $provider ) {
			$this->provider  = $this->create_openai_provider( $api_key, $resolved_model );
			$this->available = true;
		} elseif ( 'anthropic' === $provider ) {
			$this->provider  = new ClaudeProvider( $api_key, $resolved_model );
			$this->available = true;
		}

		// Future: Gemini, etc.
	}

	/**
	 * Create an OpenAI provider instance.
	 *
	 * @since 1.0.0
	 * @param string $api_key API key.
	 * @param string $model   Model name.
	 * @return object
	 */
	private function create_openai_provider( string $api_key, string $model ): object {
		return new OpenAiProvider( $api_key, $model );
	}

	/**
	 * Check if AI provider is configured and available.
	 *
	 * @since 1.0.0
	 * @return bool
	 */
	public function is_available(): bool {
		return $this->available;
	}

	/**
	 * Generate a workflow config from a natural language description.
	 *
	 * @since 1.0.0
	 * @param string $description Natural language description.
	 * @param array  $hints       Optional hints.
	 * @return array Workflow config array.
	 */
	public function generate_workflow( string $description, array $hints = array() ): array {
		if ( ! $this->available || ! $this->provider ) {
			return array();
		}

		$generator = new WorkflowGeneratorAi( $this->provider );
		return $generator->generate( $description, $hints );
	}

	/**
	 * Optimize a workflow's step ordering and parallelization.
	 *
	 * @since 1.0.0
	 * @param array $workflow_config Workflow config array.
	 * @return array Optimized workflow config.
	 */
	public function optimize_workflow( array $workflow_config ): array {
		if ( ! $this->available || ! $this->provider ) {
			return $workflow_config;
		}

		$optimizer = new WorkflowOptimizerAi( $this->provider );
		return $optimizer->optimize( $workflow_config );
	}

	/**
	 * Predict outcomes of a workflow run.
	 *
	 * @since 1.0.0
	 * @param array $workflow_config Workflow config.
	 * @param array $context         Current context.
	 * @return array Predicted outcomes.
	 */
	public function predict_outcomes( array $workflow_config, array $context = array() ): array {
		if ( ! $this->available || ! $this->provider ) {
			return array();
		}

		$predictor = new OutcomePredictorAi( $this->provider );
		return $predictor->predict( $workflow_config, $context );
	}

	/**
	 * Analyze a failed step and suggest a fix.
	 *
	 * @since 1.0.0
	 * @param array  $step_config  Step configuration.
	 * @param string $error_message Error message.
	 * @param array  $context       Current context.
	 * @return array|null Fixed step config or null.
	 */
	public function auto_fix_step( array $step_config, string $error_message, array $context = array() ): ?array {
		if ( ! $this->available || ! $this->provider ) {
			return null;
		}

		$fixer = new AutoFixAi( $this->provider );
		return $fixer->analyze( $step_config, $error_message, $context );
	}

	/**
	 * Register REST API routes for AI features.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function register_rest_routes(): void {
		$controller = new \WPAgency\WorkflowGenerator\Api\WorkflowAiController( $this );
		$controller->register_routes();
	}
}
