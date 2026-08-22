<?php
/**
 * Resolves and executes individual workflow steps.
 *
 * @package AIWorkflowGenerator\Workflow\Engine
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Engine;

use WPAgency\WorkflowGenerator\Logger\WorkflowLogger;
use WPAgency\WorkflowGenerator\Workflow\Conditions\ConditionEvaluator;
use WPAgency\WorkflowGenerator\Workflow\Registry\WorkflowRegistry;
use WPAgency\WorkflowGenerator\Workflow\State\WorkflowContext;
use WPAgency\WorkflowGenerator\Workflow\Steps\StepInterface;
use WPAgency\WorkflowGenerator\Workflow\Steps\StepResult;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves step type names to classes, validates config, evaluates conditions,
 * and delegates to step implementations.
 *
 * @since 1.0.0
 */
class StepExecutor {

	/**
	 * Registered step types: type => class name.
	 *
	 * @var array<string, string>
	 */
	private array $step_registry = array();

	/**
	 * Workflow registry instance.
	 *
	 * @var WorkflowRegistry
	 */
	private WorkflowRegistry $registry;

	/**
	 * Condition evaluator instance.
	 *
	 * @var ConditionEvaluator
	 */
	private ConditionEvaluator $condition_evaluator;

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
	 * @param WorkflowRegistry  $registry            Workflow registry.
	 * @param ConditionEvaluator $condition_evaluator Condition evaluator.
	 * @param WorkflowLogger     $logger              Logger instance.
	 */
	public function __construct(
		WorkflowRegistry $registry,
		ConditionEvaluator $condition_evaluator,
		WorkflowLogger $logger
	) {
		$this->registry            = $registry;
		$this->condition_evaluator = $condition_evaluator;
		$this->logger              = $logger;
	}

	/**
	 * Register a step type.
	 *
	 * @since 1.0.0
	 * @param string $type       Step type identifier.
	 * @param string $class_name Fully qualified class name.
	 * @return void
	 */
	public function register_step_type( string $type, string $class_name ): void {
		$this->step_registry[ $type ] = $class_name;
	}

	/**
	 * Get all registered step types.
	 *
	 * @since 1.0.0
	 * @return array<string, string>
	 */
	public function get_step_registry(): array {
		return $this->step_registry;
	}

	/**
	 * Execute a single step with full lifecycle (conditions, execution, result handling).
	 *
	 * @since 1.0.0
	 * @param array           $step_config Step configuration from workflow definition.
	 * @param WorkflowContext  $context    Current workflow context.
	 * @return StepResult
	 */
	public function execute_step( array $step_config, WorkflowContext $context ): StepResult {
		$step_type = $step_config['type'] ?? '';

		if ( empty( $step_type ) || ! isset( $this->step_registry[ $step_type ] ) ) {
			return StepResult::failure(
				sprintf(
					/* translators: %s: step type */
					__( 'Unknown step type "%s".', 'workflow-generator' ),
					$step_type
				)
			);
		}

		// Evaluate conditions.
		if ( ! empty( $step_config['conditions'] ) ) {
			$conditions_pass = $this->condition_evaluator->evaluate_conditions(
				$step_config['conditions'],
				$context
			);

			if ( ! $conditions_pass ) {
				$this->logger->log(
					'step_conditions_failed',
					sprintf(
						/* translators: 1: step ID, 2: step type */
						__( 'Step %1$s (%2$s) skipped: conditions not met.', 'workflow-generator' ),
						$step_config['id'] ?? $step_type,
						$step_type
					),
					WorkflowLogger::INFO,
					array( 'step_config' => $step_config ),
					$context->get_run_id(),
					$context->get_workflow_id()
				);

				return StepResult::skipped( __( 'Conditions not met.', 'workflow-generator' ) );
			}
		}

		// Instantiate step class.
		$class_name = $this->step_registry[ $step_type ];

		if ( ! class_exists( $class_name ) ) {
			return StepResult::failure(
				sprintf(
					/* translators: %s: class name */
					__( 'Step class "%s" not found.', 'workflow-generator' ),
					$class_name
				)
			);
		}

		/** @var StepInterface $step */
		$step = new $class_name( $this->logger );

		// Validate config.
		$validation_errors = $step->validate_config( $step_config['params'] ?? array() );
		if ( ! empty( $validation_errors ) ) {
			return StepResult::failure(
				implode( ' ', $validation_errors )
			);
		}

		// Execute.
		$result = $step->execute( $step_config['params'] ?? array(), $context );

		// Merge context updates.
		if ( ! empty( $result->context_updates ) ) {
			$context->merge( $result->context_updates );
		}

		// Store output in context by step ID.
		if ( ! empty( $step_config['id'] ) && StepResult::SUCCESS === $result->status ) {
			$context->set_output( $step_config['id'], $result->output );
		}

		return $result;
	}
}
