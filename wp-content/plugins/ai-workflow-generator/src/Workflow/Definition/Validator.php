<?php
/**
 * Workflow structure validator.
 *
 * @package AIWorkflowGenerator\Workflow\Definition
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Definition;

use WPAgency\WorkflowGenerator\Exceptions\ValidationException;

defined( 'ABSPATH' ) || exit;

/**
 * Validates workflow configuration structure and step parameters.
 *
 * @since 1.0.0
 */
class Validator {

	/**
	 * Known step types and their required params.
	 *
	 * @var array<string, array<string, array<int, string>>>
	 */
	private array $step_schemas = array();

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param array<string, array<string, array<int, string>>> $step_schemas Optional step schemas for validation.
	 */
	public function __construct( array $step_schemas = array() ) {
		$this->step_schemas = $step_schemas;
	}

	/**
	 * Register a step schema for validation.
	 *
	 * @since 1.0.0
	 * @param string $type    Step type.
	 * @param array  $schema  Schema definition with 'required_params' and 'optional_params'.
	 * @return void
	 */
	public function register_step_schema( string $type, array $schema ): void {
		$this->step_schemas[ $type ] = $schema;
	}

	/**
	 * Validate a full workflow configuration.
	 *
	 * @since 1.0.0
	 * @param array $config Workflow configuration array.
	 * @return array{is_valid:bool, errors:array<int, string>} Validation result.
	 */
	public function validate( array $config ): array {
		$errors = array();

		// Must have steps array.
		if ( empty( $config['steps'] ) || ! is_array( $config['steps'] ) ) {
			$errors[] = __( 'Workflow must contain a non-empty "steps" array.', 'workflow-generator' );
			return array( 'is_valid' => false, 'errors' => $errors );
		}

		$step_ids = array();

		foreach ( $config['steps'] as $index => $step ) {
			$step_errors = $this->validate_step( $step, $index );

			if ( ! empty( $step_errors ) ) {
				$errors = array_merge( $errors, $step_errors );
			}

			// Check for duplicate step IDs.
			if ( ! empty( $step['id'] ) ) {
				if ( in_array( $step['id'], $step_ids, true ) ) {
					$errors[] = sprintf(
						/* translators: %s: duplicate step ID */
						__( 'Step at index %1$d: Duplicate step ID "%2$s".', 'workflow-generator' ),
						$index,
						$step['id']
					);
				}
				$step_ids[] = $step['id'];
			}
		}

		// Validate trigger configuration if present.
		if ( isset( $config['triggers'] ) && is_array( $config['triggers'] ) ) {
			foreach ( $config['triggers'] as $t_index => $trigger ) {
				$trigger_errors = $this->validate_trigger( $trigger, $t_index );
				$errors         = array_merge( $errors, $trigger_errors );
			}
		}

		return array(
			'is_valid' => empty( $errors ),
			'errors'   => $errors,
		);
	}

	/**
	 * Validate a single step configuration.
	 *
	 * @since 1.0.0
	 * @param array $step  Step configuration.
	 * @param int   $index Step index in the workflow.
	 * @return array<int, string> Validation errors.
	 */
	private function validate_step( array $step, int $index ): array {
		$errors = array();

		// Step must have a type.
		if ( empty( $step['type'] ) ) {
			$errors[] = sprintf(
				/* translators: %d: step index */
				__( 'Step at index %d: Missing "type" field.', 'workflow-generator' ),
				$index
			);
			return $errors;
		}

		// Validate against known schema if available.
		$type = $step['type'];
		if ( isset( $this->step_schemas[ $type ] ) ) {
			$schema = $this->step_schemas[ $type ];

			// Check required params.
			if ( ! empty( $schema['required_params'] ) ) {
				$params = $step['params'] ?? array();
				foreach ( $schema['required_params'] as $required_param ) {
					if ( ! isset( $params[ $required_param ] ) || '' === $params[ $required_param ] ) {
						$errors[] = sprintf(
							/* translators: 1: step index, 2: step type, 3: parameter name */
							__( 'Step %1$d (%2$s): Missing required parameter "%3$s".', 'workflow-generator' ),
							$index,
							$type,
							$required_param
						);
					}
				}
			}
		}

		// Validate retry config if present.
		if ( isset( $step['retry'] ) && is_array( $step['retry'] ) ) {
			if ( isset( $step['retry']['max_attempts'] ) && $step['retry']['max_attempts'] < 1 ) {
				$errors[] = sprintf(
					/* translators: %d: step index */
					__( 'Step %d: "retry.max_attempts" must be at least 1.', 'workflow-generator' ),
					$index
				);
			}
		}

		// Validate conditions if present.
		if ( isset( $step['conditions'] ) && is_array( $step['conditions'] ) ) {
			$condition_errors = $this->validate_conditions( $step['conditions'] );
			$errors           = array_merge( $errors, $condition_errors );
		}

		return $errors;
	}

	/**
	 * Validate conditions structure.
	 *
	 * @since 1.0.0
	 * @param array $conditions Conditions configuration.
	 * @return array<int, string> Validation errors.
	 */
	private function validate_conditions( array $conditions ): array {
		$errors = array();

		if ( empty( $conditions['operator'] ) ) {
			$errors[] = __( 'Conditions: Missing "operator" (must be "and" or "or").', 'workflow-generator' );
		}

		if ( ! in_array( $conditions['operator'] ?? '', array( 'and', 'or' ), true ) ) {
			$errors[] = __( 'Conditions: "operator" must be "and" or "or".', 'workflow-generator' );
		}

		if ( empty( $conditions['conditions'] ) || ! is_array( $conditions['conditions'] ) ) {
			$errors[] = __( 'Conditions: Must contain a non-empty "conditions" array.', 'workflow-generator' );
		} else {
			foreach ( $conditions['conditions'] as $c_index => $condition ) {
				if ( empty( $condition['type'] ) ) {
					$errors[] = sprintf(
						/* translators: %d: condition index */
						__( 'Condition %d: Missing "type" field.', 'workflow-generator' ),
						$c_index
					);
				}
			}
		}

		return $errors;
	}

	/**
	 * Validate trigger configuration.
	 *
	 * @since 1.0.0
	 * @param array $trigger Trigger configuration.
	 * @param int   $index   Trigger index.
	 * @return array<int, string> Validation errors.
	 */
	private function validate_trigger( array $trigger, int $index ): array {
		$errors = array();

		if ( empty( $trigger['type'] ) ) {
			$errors[] = sprintf(
				/* translators: %d: trigger index */
				__( 'Trigger %d: Missing "type" field.', 'workflow-generator' ),
				$index
			);
		}

		$valid_types = array( 'on_publish', 'on_save_post', 'on_schedule', 'on_user_register', 'on_api_call' );
		if ( ! empty( $trigger['type'] ) && ! in_array( $trigger['type'], $valid_types, true ) ) {
			$errors[] = sprintf(
				/* translators: 1: trigger index, 2: invalid type, 3: valid types */
				__( 'Trigger %1$d: Invalid type "%2$s". Valid types: %3$s.', 'workflow-generator' ),
				$index,
				$trigger['type'],
				implode( ', ', $valid_types )
			);
		}

		return $errors;
	}

	/**
	 * Validate and throw on invalid config.
	 *
	 * @since 1.0.0
	 * @param array $config Workflow configuration.
	 * @return void
	 * @throws ValidationException If validation fails.
	 */
	public function validate_or_throw( array $config ): void {
		$result = $this->validate( $config );

		if ( ! $result['is_valid'] ) {
			throw new ValidationException(
				__( 'Workflow validation failed.', 'workflow-generator' ),
				$result['errors']
			);
		}
	}
}
