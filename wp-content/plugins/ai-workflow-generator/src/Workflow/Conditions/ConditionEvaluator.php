<?php
/**
 * Evaluates condition trees (AND/OR logic).
 *
 * @package AIWorkflowGenerator\Workflow\Conditions
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Conditions;

use WPAgency\WorkflowGenerator\Logger\WorkflowLogger;
use WPAgency\WorkflowGenerator\Workflow\State\WorkflowContext;

defined( 'ABSPATH' ) || exit;

/**
 * Evaluates nested condition trees with AND/OR operators.
 *
 * @since 1.0.0
 */
class ConditionEvaluator {

	/**
	 * Registered condition handlers.
	 *
	 * @var array<string, ConditionInterface>
	 */
	private array $conditions = array();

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
		$this->register_builtin_conditions();
	}

	/**
	 * Register built-in condition types.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function register_builtin_conditions(): void {
		$this->register( new IfContentExists( $this->logger ) );
		$this->register( new CheckSeoScore( $this->logger ) );
		$this->register( new IfMetaEquals( $this->logger ) );
		$this->register( new IfUserCan( $this->logger ) );
		$this->register( new IfOptionSet( $this->logger ) );
		$this->register( new AlwaysTrue() );
		$this->register( new AlwaysFalse() );
	}

	/**
	 * Register a condition handler.
	 *
	 * @since 1.0.0
	 * @param ConditionInterface $condition Condition handler.
	 * @return void
	 */
	public function register( ConditionInterface $condition ): void {
		$this->conditions[ $condition->get_type() ] = $condition;
	}

	/**
	 * Evaluate a condition tree.
	 *
	 * @since 1.0.0
	 * @param array           $conditions Conditions configuration: { operator: "and"|"or", conditions: [...] }.
	 * @param WorkflowContext  $context   Workflow context.
	 * @return bool True if conditions pass.
	 */
	public function evaluate_conditions( array $conditions, WorkflowContext $context ): bool {
		if ( empty( $conditions['conditions'] ) ) {
			return true; // No conditions means pass.
		}

		$operator  = strtoupper( $conditions['operator'] ?? 'AND' );
		$results   = array();

		foreach ( $conditions['conditions'] as $condition ) {
			$result = $this->evaluate_single( $condition, $context );
			$results[] = $result;

			$this->logger->log(
				'condition_evaluated',
				sprintf(
					/* translators: 1: condition type, 2: result */
					__( 'Condition "%1$s" evaluated: %2$s', 'workflow-generator' ),
					$condition['type'] ?? 'unknown',
					$result ? 'PASS' : 'FAIL'
				),
				WorkflowLogger::DEBUG,
				array(
					'condition' => $condition,
					'result'    => $result,
				),
				$context->get_run_id(),
				$context->get_workflow_id()
			);

			// Short-circuit.
			if ( 'AND' === $operator && ! $result ) {
				return false;
			}
			if ( 'OR' === $operator && $result ) {
				return true;
			}
		}

		// AND: all must pass. OR: at least one passed (caught above).
		return 'AND' === $operator;
	}

	/**
	 * Evaluate a single condition.
	 *
	 * @since 1.0.0
	 * @param array           $condition Single condition config: { type, params, negate? }.
	 * @param WorkflowContext  $context  Workflow context.
	 * @return bool Evaluation result.
	 */
	private function evaluate_single( array $condition, WorkflowContext $context ): bool {
		$type   = $condition['type'] ?? '';
		$params = $condition['params'] ?? array();
		$negate = ! empty( $condition['negate'] );

		if ( empty( $type ) || ! isset( $this->conditions[ $type ] ) ) {
			$this->logger->log(
				'condition_unknown',
				sprintf(
					/* translators: %s: condition type */
					__( 'Unknown condition type "%s" — defaulting to true.', 'workflow-generator' ),
					$type
				),
				WorkflowLogger::WARNING,
				array( 'condition_type' => $type ),
				$context->get_run_id(),
				$context->get_workflow_id()
			);
			return true;
		}

		$result = $this->conditions[ $type ]->evaluate( $params, $context );

		return $negate ? ! $result : $result;
	}

	/**
	 * Get registered condition types.
	 *
	 * @since 1.0.0
	 * @return array<string, string> Type => class name mapping.
	 */
	public function get_registered_conditions(): array {
		$types = array();
		foreach ( $this->conditions as $condition ) {
			$types[ $condition->get_type() ] = get_class( $condition );
		}
		return $types;
	}
}
