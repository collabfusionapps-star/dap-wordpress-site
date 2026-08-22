<?php
/**
 * Manages workflow run state persistence.
 *
 * @package AIWorkflowGenerator\Workflow\State
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\State;

use WPAgency\WorkflowGenerator\Logger\WorkflowLogger;
use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * Handles persistence of workflow run state and step state to the database.
 *
 * @since 1.0.0
 */
class StateManager {

	/**
	 * WordPress database abstraction.
	 *
	 * @var wpdb
	 */
	private wpdb $wpdb;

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
		global $wpdb;
		$this->wpdb   = $wpdb;
		$this->logger = $logger;
	}

	/**
	 * Get the full context for a run.
	 *
	 * @since 1.0.0
	 * @param int $run_id Run ID.
	 * @return WorkflowContext
	 */
	public function get_state( int $run_id ): WorkflowContext {
		$table = $this->wpdb->base_prefix . 'wfg_workflow_runs';
		$row   = $this->wpdb->get_row(
			$this->wpdb->prepare(
				"SELECT workflow_id, context_data FROM {$table} WHERE id = %d",
				$run_id
			),
			ARRAY_A
		);

		if ( ! $row ) {
			return new WorkflowContext( array(), 0, $run_id );
		}

		$context_data = $row['context_data']
			? json_decode( $row['context_data'], true )
			: array();

		return WorkflowContext::from_array( array_merge( $context_data, array(
			'workflow_id' => (int) $row['workflow_id'],
			'run_id'      => $run_id,
		) ) );
	}

	/**
	 * Persist context state for a run.
	 *
	 * @since 1.0.0
	 * @param int             $run_id  Run ID.
	 * @param WorkflowContext $context Workflow context.
	 * @return void
	 */
	public function save_state( int $run_id, WorkflowContext $context ): void {
		$table = $this->wpdb->base_prefix . 'wfg_workflow_runs';

		$this->wpdb->update(
			$table,
			array(
				'context_data' => wp_json_encode( $context->to_array(), JSON_UNESCAPED_SLASHES ),
			),
			array( 'id' => $run_id ),
			array( '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Get the state of a specific step run.
	 *
	 * @since 1.0.0
	 * @param int $step_run_id Step run ID.
	 * @return array|null Step state or null.
	 */
	public function get_step_state( int $step_run_id ): ?array {
		$table = $this->wpdb->base_prefix . 'wfg_workflow_run_steps';

		$row = $this->wpdb->get_row(
			$this->wpdb->prepare(
				"SELECT * FROM {$table} WHERE id = %d",
				$step_run_id
			),
			ARRAY_A
		);

		if ( ! $row ) {
			return null;
		}

		// Decode JSON fields.
		foreach ( array( 'step_config', 'input_data', 'output_data' ) as $field ) {
			if ( ! empty( $row[ $field ] ) && is_string( $row[ $field ] ) ) {
				$row[ $field ] = json_decode( $row[ $field ], true );
			}
		}

		return $row;
	}

	/**
	 * Update step state.
	 *
	 * @since 1.0.0
	 * @param int   $step_run_id Step run ID.
	 * @param array $data        Fields to update.
	 * @return void
	 */
	public function update_step_state( int $step_run_id, array $data ): void {
		$table = $this->wpdb->base_prefix . 'wfg_workflow_run_steps';

		$fields = array();
		$types  = array();

		$allowed = array(
			'status', 'output_data', 'input_data', 'started_at', 'completed_at',
			'duration_ms', 'attempt_count', 'last_error', 'retry_delay_ms', 'condition_result',
		);

		foreach ( $allowed as $key ) {
			if ( ! array_key_exists( $key, $data ) ) {
				continue;
			}

			switch ( $key ) {
				case 'output_data':
				case 'input_data':
					$fields[ $key ] = wp_json_encode( $data[ $key ], JSON_UNESCAPED_SLASHES );
					$types[]        = '%s';
					break;
				default:
					$fields[ $key ] = $data[ $key ];
					$types[]        = '%s';
					break;
			}
		}

		if ( ! empty( $fields ) ) {
			$this->wpdb->update(
				$table,
				$fields,
				array( 'id' => $step_run_id ),
				$types,
				array( '%d' )
			);
		}
	}
}
