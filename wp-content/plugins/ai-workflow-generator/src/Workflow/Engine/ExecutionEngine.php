<?php
/**
 * Central orchestrator for workflow execution.
 *
 * @package AIWorkflowGenerator\Workflow\Engine
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Workflow\Engine;

use WPAgency\WorkflowGenerator\Exceptions\ExecutionException;
use WPAgency\WorkflowGenerator\Logger\WorkflowLogger;
use WPAgency\WorkflowGenerator\Workflow\Registry\WorkflowRegistry;
use WPAgency\WorkflowGenerator\Workflow\State\StateManager;
use WPAgency\WorkflowGenerator\Workflow\State\WorkflowContext;
use WPAgency\WorkflowGenerator\Workflow\Steps\StepResult;
use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * The main orchestrator for workflow execution.
 *
 * Creates runs, manages step groups, handles parallel/sequential execution,
 * and controls run lifecycle (start, pause, resume, cancel).
 *
 * @since 1.0.0
 */
class ExecutionEngine {

	/**
	 * Workflow registry.
	 *
	 * @var WorkflowRegistry
	 */
	private WorkflowRegistry $registry;

	/**
	 * Step executor.
	 *
	 * @var StepExecutor
	 */
	private StepExecutor $step_executor;

	/**
	 * State manager.
	 *
	 * @var StateManager
	 */
	private StateManager $state_manager;

	/**
	 * Logger.
	 *
	 * @var WorkflowLogger
	 */
	private WorkflowLogger $logger;

	/**
	 * WordPress database abstraction.
	 *
	 * @var wpdb
	 */
	private wpdb $wpdb;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param WorkflowRegistry $registry      Workflow registry.
	 * @param StepExecutor     $step_executor Step executor.
	 * @param StateManager     $state_manager State manager.
	 * @param WorkflowLogger   $logger        Logger.
	 */
	public function __construct(
		WorkflowRegistry $registry,
		StepExecutor $step_executor,
		StateManager $state_manager,
		WorkflowLogger $logger
	) {
		global $wpdb;
		$this->registry      = $registry;
		$this->step_executor = $step_executor;
		$this->state_manager = $state_manager;
		$this->logger        = $logger;
		$this->wpdb          = $wpdb;
	}

	/**
	 * Create a new workflow run.
	 *
	 * @since 1.0.0
	 * @param int         $workflow_id    Workflow definition ID.
	 * @param string|null $trigger_type   How this run was triggered.
	 * @param mixed       $trigger_source Entity that triggered the run.
	 * @param array|null  $initial_context Initial context key-value pairs.
	 * @return int Run ID.
	 * @throws ExecutionException On failure.
	 */
	public function create_run( int $workflow_id, ?string $trigger_type = null, $trigger_source = null, ?array $initial_context = null ): int {
		$workflow = $this->registry->get( $workflow_id );
		if ( ! $workflow ) {
			throw new ExecutionException(
				esc_html__( 'Workflow not found.', 'workflow-generator' )
			);
		}

		$context_data = array(
			'trigger' => array(
				'type'   => $trigger_type,
				'source' => $trigger_source,
				'time'   => current_time( 'mysql' ),
			),
		);

		if ( ! empty( $initial_context ) ) {
			$context_data = array_merge( $context_data, $initial_context );
		}

		$context = new WorkflowContext( $context_data, $workflow_id, 0 );

		$steps      = $workflow['config']['steps'] ?? array();
		$step_count = count( $steps );

		$runs_table = $this->wpdb->base_prefix . 'wfg_workflow_runs';
		$this->wpdb->insert(
			$runs_table,
			array(
				'workflow_id'     => $workflow_id,
				'status'          => 'pending',
				'trigger_type'    => $trigger_type,
				'trigger_source'  => (string) $trigger_source,
				'config_snapshot' => wp_json_encode( $workflow['config'], JSON_UNESCAPED_SLASHES ),
				'context_data'    => wp_json_encode( $context->to_array(), JSON_UNESCAPED_SLASHES ),
				'total_steps'     => $step_count,
				'created_by'      => get_current_user_id(),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%d' )
		);

		$run_id = (int) $this->wpdb->insert_id;
		$context = new WorkflowContext( $context_data, $workflow_id, $run_id );

		// Create step records.
		$steps_table = $this->wpdb->base_prefix . 'wfg_workflow_run_steps';
		foreach ( $steps as $index => $step ) {
			$this->wpdb->insert(
				$steps_table,
				array(
					'run_id'         => $run_id,
					'step_index'     => $index,
					'step_id'        => $step['id'] ?? 'step_' . $index,
					'step_type'      => $step['type'] ?? '',
					'step_config'    => wp_json_encode( $step, JSON_UNESCAPED_SLASHES ),
					'status'         => 'pending',
					'parallel_group' => $step['parallel_group'] ?? null,
					'max_attempts'   => $step['retry']['max_attempts'] ?? 1,
				),
				array( '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%d' )
			);
		}

		$this->logger->log(
			'run_created',
			sprintf(
				/* translators: 1: run ID, 2: workflow ID, 3: trigger type */
				__( 'Run %1$d created for workflow %2$d (trigger: %3$s).', 'workflow-generator' ),
				$run_id,
				$workflow_id,
				$trigger_type ?? 'manual'
			),
			WorkflowLogger::SUCCESS,
			array(
				'workflow_id'  => $workflow_id,
				'trigger_type' => $trigger_type,
				'step_count'   => $step_count,
			),
			$run_id,
			$workflow_id
		);

		return $run_id;
	}

	/**
	 * Execute a workflow run.
	 *
	 * @since 1.0.0
	 * @param int  $run_id Run ID.
	 * @param bool $sync   Whether to execute synchronously (blocking).
	 * @return array Run result summary.
	 * @throws ExecutionException On fatal error.
	 */
	public function execute_run( int $run_id, bool $sync = true ): array {
		$runs_table = $this->wpdb->base_prefix . 'wfg_workflow_runs';
		$run_row    = $this->wpdb->get_row(
			$this->wpdb->prepare( "SELECT * FROM {$runs_table} WHERE id = %d", $run_id ),
			ARRAY_A
		);

		if ( ! $run_row ) {
			throw new ExecutionException(
				esc_html__( 'Run not found.', 'workflow-generator' )
			);
		}

		if ( 'pending' !== $run_row['status'] ) {
			throw new ExecutionException(
				esc_html__( 'Run is not in pending status.', 'workflow-generator' )
			);
		}

		$workflow_id = (int) $run_row['workflow_id'];
		$config      = json_decode( $run_row['config_snapshot'], true ) ?? array();
		$steps       = $config['steps'] ?? array();

		// Mark run as running.
		$this->wpdb->update(
			$runs_table,
			array(
				'status'     => 'running',
				'started_at' => current_time( 'mysql' ),
			),
			array( 'id' => $run_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		$this->logger->log(
			'run_started',
			sprintf(
				/* translators: %d: run ID */
				__( 'Workflow run %d started.', 'workflow-generator' ),
				$run_id
			),
			WorkflowLogger::SUCCESS,
			array( 'step_count' => count( $steps ) ),
			$run_id,
			$workflow_id
		);

		$start_time    = microtime( true );
		$context       = $this->state_manager->get_state( $run_id );

		// Group steps by parallel_group.
		$groups = $this->group_steps( $steps );

		$completed_count = 0;
		$failed_count    = 0;

		try {
			foreach ( $groups as $group_index => $group ) {
				$is_parallel = count( $group ) > 1;

				if ( $is_parallel ) {
					// Parallel execution.
					$parallel_executor = new ParallelExecutor( $this->step_executor, $this->logger );
					$group_results = $parallel_executor->execute_group( $group, $context, $run_id );
				} else {
					// Sequential execution.
					$step = $group[0];
					$result = $this->step_executor->execute_step( $step, $context );
					$group_results = array( array(
						'step_config' => $step,
						'result'      => $result,
					) );
				}

				// Process group results and update step records.
				foreach ( $group_results as $gr ) {
					$step     = $gr['step_config'];
					$result   = $gr['result'];
					$step_id  = $step['id'] ?? '';

					$this->update_step_run_record( $run_id, $step_id, $result );

					if ( StepResult::SUCCESS === $result->status ) {
						$completed_count++;
					} elseif ( StepResult::FAILURE === $result->status ) {
						$failed_count++;
					}
				}

				// Save context after each group.
				$this->state_manager->save_state( $run_id, $context );
			}

			$duration_ms = (int) ( ( microtime( true ) - $start_time ) * 1000 );

			// Determine final status.
			if ( $failed_count > 0 && $failed_count >= count( $steps ) ) {
				$final_status = 'failed';
			} elseif ( $failed_count > 0 ) {
				$final_status = 'partial';
			} else {
				$final_status = 'completed';
			}

			$this->wpdb->update(
				$runs_table,
				array(
					'status'          => $final_status,
					'completed_at'    => current_time( 'mysql' ),
					'duration_ms'     => $duration_ms,
					'completed_steps' => $completed_count,
					'failed_steps'    => $failed_count,
				),
				array( 'id' => $run_id ),
				array( '%s', '%s', '%d', '%d', '%d' ),
				array( '%d' )
			);

			// Update workflow run stats.
			$this->registry->update_run_stats( $workflow_id, $final_status );

			$this->logger->log(
				'run_completed',
				sprintf(
					/* translators: 1: run ID, 2: status, 3: duration in ms */
					__( 'Run %1$s: %2$s (%3$dms).', 'workflow-generator' ),
					$run_id,
					$final_status,
					$duration_ms
				),
				'completed' === $final_status ? WorkflowLogger::SUCCESS : WorkflowLogger::WARNING,
				array(
					'completed_steps' => $completed_count,
					'failed_steps'    => $failed_count,
					'duration_ms'     => $duration_ms,
				),
				$run_id,
				$workflow_id
			);

			return array(
				'run_id'          => $run_id,
				'status'          => $final_status,
				'completed_steps' => $completed_count,
				'failed_steps'    => $failed_count,
				'duration_ms'     => $duration_ms,
				'context'         => $context->to_array(),
			);

		} catch ( \Throwable $e ) {
			$duration_ms = (int) ( ( microtime( true ) - $start_time ) * 1000 );

			$this->wpdb->update(
				$runs_table,
				array(
					'status'        => 'failed',
					'completed_at'  => current_time( 'mysql' ),
					'duration_ms'   => $duration_ms,
					'error_message' => $e->getMessage(),
				),
				array( 'id' => $run_id ),
				array( '%s', '%s', '%d', '%s' ),
				array( '%d' )
			);

			$this->logger->log(
				'run_failed',
				$e->getMessage(),
				WorkflowLogger::ERROR,
				array(
					'exception'   => get_class( $e ),
					'duration_ms' => $duration_ms,
				),
				$run_id,
				$workflow_id
			);

			return array(
				'run_id'        => $run_id,
				'status'        => 'failed',
				'error_message' => $e->getMessage(),
				'duration_ms'   => $duration_ms,
			);
		}
	}

	/**
	 * Update a step run record after execution.
	 *
	 * @since 1.0.0
	 * @param int        $run_id Run ID.
	 * @param string     $step_id Step ID from workflow definition.
	 * @param StepResult $result  Execution result.
	 * @return void
	 */
	private function update_step_run_record( int $run_id, string $step_id, StepResult $result ): void {
		$steps_table = $this->wpdb->base_prefix . 'wfg_workflow_run_steps';

		$step_run = $this->wpdb->get_row(
			$this->wpdb->prepare(
				"SELECT id FROM {$steps_table} WHERE run_id = %d AND step_id = %s",
				$run_id,
				$step_id
			),
			ARRAY_A
		);

		if ( ! $step_run ) {
			return;
		}

		$update = array(
			'status'       => $result->status,
			'output_data'  => wp_json_encode( $result->output ?? array(), JSON_UNESCAPED_SLASHES ),
			'completed_at' => current_time( 'mysql' ),
		);

		if ( StepResult::FAILURE === $result->status && $result->error_message ) {
			$update['last_error'] = $result->error_message;
		}

		$this->wpdb->update(
			$steps_table,
			$update,
			array( 'id' => $step_run['id'] ),
			array( '%s', '%s', '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Group steps by parallel_group for execution ordering.
	 *
	 * @since 1.0.0
	 * @param array $steps Step configurations.
	 * @return array<int, array<int, array>> Groups of steps.
	 */
	private function group_steps( array $steps ): array {
		$groups       = array();
		$current_seq = array();

		foreach ( $steps as $step ) {
			$group = $step['parallel_group'] ?? null;

			if ( null === $group ) {
				// Sequential step.
				if ( ! empty( $current_seq ) ) {
					$groups[] = $current_seq;
					$current_seq = array();
				}
				$groups[] = array( $step );
			} else {
				$current_seq[] = $step;
			}
		}

		if ( ! empty( $current_seq ) ) {
			$groups[] = $current_seq;
		}

		return $groups;
	}

	/**
	 * Pause a running workflow.
	 *
	 * @since 1.0.0
	 * @param int $run_id Run ID.
	 * @return bool True on success.
	 */
	public function pause_run( int $run_id ): bool {
		$runs_table = $this->wpdb->base_prefix . 'wfg_workflow_runs';
		$run        = $this->wpdb->get_var(
			$this->wpdb->prepare( "SELECT status FROM {$runs_table} WHERE id = %d", $run_id )
		);

		if ( 'running' !== $run ) {
			return false;
		}

		$this->wpdb->update(
			$runs_table,
			array( 'status' => 'paused' ),
			array( 'id' => $run_id ),
			array( '%s' ),
			array( '%d' )
		);

		$this->logger->log(
			'run_paused',
			sprintf(
				/* translators: %d: run ID */
				__( 'Run %d paused.', 'workflow-generator' ),
				$run_id
			),
			WorkflowLogger::INFO,
			array(),
			$run_id
		);

		return true;
	}

	/**
	 * Resume a paused workflow.
	 *
	 * @since 1.0.0
	 * @param int $run_id Run ID.
	 * @return bool True on success.
	 */
	public function resume_run( int $run_id ): bool {
		$runs_table = $this->wpdb->base_prefix . 'wfg_workflow_runs';
		$run        = $this->wpdb->get_var(
			$this->wpdb->prepare( "SELECT status FROM {$runs_table} WHERE id = %d", $run_id )
		);

		if ( 'paused' !== $run ) {
			return false;
		}

		$this->wpdb->update(
			$runs_table,
			array( 'status' => 'running' ),
			array( 'id' => $run_id ),
			array( '%s' ),
			array( '%d' )
		);

		$this->logger->log(
			'run_resumed',
			sprintf(
				/* translators: %d: run ID */
				__( 'Run %d resumed.', 'workflow-generator' ),
				$run_id
			),
			WorkflowLogger::INFO,
			array(),
			$run_id
		);

		return true;
	}

	/**
	 * Cancel a workflow run.
	 *
	 * @since 1.0.0
	 * @param int $run_id Run ID.
	 * @return bool True on success.
	 */
	public function cancel_run( int $run_id ): bool {
		$runs_table = $this->wpdb->base_prefix . 'wfg_workflow_runs';
		$run        = $this->wpdb->get_var(
			$this->wpdb->prepare( "SELECT status FROM {$runs_table} WHERE id = %d", $run_id )
		);

		if ( ! in_array( $run, array( 'pending', 'running', 'paused' ), true ) ) {
			return false;
		}

		$this->wpdb->update(
			$runs_table,
			array( 'status' => 'cancelled' ),
			array( 'id' => $run_id ),
			array( '%s' ),
			array( '%d' )
		);

		$this->logger->log(
			'run_cancelled',
			sprintf(
				/* translators: %d: run ID */
				__( 'Run %d cancelled.', 'workflow-generator' ),
				$run_id
			),
			WorkflowLogger::INFO,
			array(),
			$run_id
		);

		return true;
	}

	/**
	 * Get the status of a run.
	 *
	 * @since 1.0.0
	 * @param int $run_id Run ID.
	 * @return array|null Run data or null.
	 */
	public function get_run_status( int $run_id ): ?array {
		$runs_table = $this->wpdb->base_prefix . 'wfg_workflow_runs';

		$run = $this->wpdb->get_row(
			$this->wpdb->prepare( "SELECT * FROM {$runs_table} WHERE id = %d", $run_id ),
			ARRAY_A
		);

		if ( ! $run ) {
			return null;
		}

		// Decode JSON fields.
		foreach ( array( 'config_snapshot', 'context_data' ) as $field ) {
			if ( ! empty( $run[ $field ] ) && is_string( $run[ $field ] ) ) {
				$run[ $field ] = json_decode( $run[ $field ], true );
			}
		}

		// Get step records.
		$steps_table = $this->wpdb->base_prefix . 'wfg_workflow_run_steps';
		$run['steps'] = $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT * FROM {$steps_table} WHERE run_id = %d ORDER BY step_index ASC",
				$run_id
			),
			ARRAY_A
		) ?: array();

		return $run;
	}

	/**
	 * List runs with optional filters.
	 *
	 * @since 1.0.0
	 * @param array{status?:string,workflow_id?:int,trigger_type?:string,limit?:int,offset?:int} $filters Query filters.
	 * @return array<int, array> Run records.
	 */
	public function list_runs( array $filters = array() ): array {
		$runs_table = $this->wpdb->base_prefix . 'wfg_workflow_runs';
		$where  = array( '1=1' );
		$values = array();

		if ( ! empty( $filters['status'] ) ) {
			$where[]  = 'status = %s';
			$values[] = $filters['status'];
		}

		if ( ! empty( $filters['workflow_id'] ) ) {
			$where[]  = 'workflow_id = %d';
			$values[] = (int) $filters['workflow_id'];
		}

		if ( ! empty( $filters['trigger_type'] ) ) {
			$where[]  = 'trigger_type = %s';
			$values[] = $filters['trigger_type'];
		}

		$limit  = min( (int) ( $filters['limit'] ?? 20 ), 100 );
		$offset = max( 0, (int) ( $filters['offset'] ?? 0 ) );

		$where_sql = implode( ' AND ', $where );
		$values[]  = $limit;
		$values[]  = $offset;

		return $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT * FROM {$runs_table} WHERE {$where_sql} ORDER BY created_at DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$values
			),
			ARRAY_A
		) ?: array();
	}
}
