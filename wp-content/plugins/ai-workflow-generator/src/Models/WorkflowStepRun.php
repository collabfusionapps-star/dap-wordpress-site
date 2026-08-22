<?php
/**
 * Step execution state value object.
 *
 * @package AIWorkflowGenerator\Models
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Models;

defined( 'ABSPATH' ) || exit;

/**
 * Value object representing the execution state of a single workflow step.
 *
 * @since 1.0.0
 */
class WorkflowStepRun {

	private int $id;
	private int $run_id;
	private int $step_index;
	private ?string $step_id;
	private string $step_type;
	private array $step_config;
	private string $status; // pending|running|completed|skipped|failed|retrying
	private ?int $parallel_group;
	private array $input_data;
	private array $output_data;
	private ?string $started_at;
	private ?string $completed_at;
	private ?int $duration_ms;
	private int $attempt_count;
	private int $max_attempts;
	private ?string $last_error;
	private ?int $retry_delay_ms;
	private ?string $condition_result; // passed|failed|not_evaluated

	public function __construct( array $data ) {
		$this->id             = (int) ( $data['id'] ?? 0 );
		$this->run_id         = (int) ( $data['run_id'] ?? 0 );
		$this->step_index     = (int) ( $data['step_index'] ?? 0 );
		$this->step_id        = $data['step_id'] ?? null;
		$this->step_type      = $data['step_type'] ?? '';
		$this->step_config    = is_array( $data['step_config'] ?? null ) ? $data['step_config'] : array();
		$this->status         = $data['status'] ?? 'pending';
		$this->parallel_group = $data['parallel_group'] ?? null;
		$this->input_data     = is_array( $data['input_data'] ?? null ) ? $data['input_data'] : array();
		$this->output_data    = is_array( $data['output_data'] ?? null ) ? $data['output_data'] : array();
		$this->started_at     = $data['started_at'] ?? null;
		$this->completed_at   = $data['completed_at'] ?? null;
		$this->duration_ms    = $data['duration_ms'] ?? null;
		$this->attempt_count  = (int) ( $data['attempt_count'] ?? 1 );
		$this->max_attempts   = (int) ( $data['max_attempts'] ?? 1 );
		$this->last_error     = $data['last_error'] ?? null;
		$this->retry_delay_ms = $data['retry_delay_ms'] ?? null;
		$this->condition_result = $data['condition_result'] ?? null;
	}

	public static function from_db_row( object $row ): self {
		$data = get_object_vars( $row );

		foreach ( array( 'step_config', 'input_data', 'output_data' ) as $json_field ) {
			if ( is_string( $data[ $json_field ] ?? null ) ) {
				$data[ $json_field ] = json_decode( $data[ $json_field ], true ) ?? array();
			}
		}

		return new self( $data );
	}

	public function to_array(): array {
		return array(
			'id'              => $this->id,
			'run_id'          => $this->run_id,
			'step_index'      => $this->step_index,
			'step_id'         => $this->step_id,
			'step_type'       => $this->step_type,
			'step_config'     => $this->step_config,
			'status'          => $this->status,
			'parallel_group'  => $this->parallel_group,
			'input_data'      => $this->input_data,
			'output_data'     => $this->output_data,
			'started_at'      => $this->started_at,
			'completed_at'    => $this->completed_at,
			'duration_ms'     => $this->duration_ms,
			'attempt_count'   => $this->attempt_count,
			'max_attempts'    => $this->max_attempts,
			'last_error'      => $this->last_error,
			'retry_delay_ms'  => $this->retry_delay_ms,
			'condition_result' => $this->condition_result,
		);
	}

	/** @return int */ public function get_id(): int { return $this->id; }
	/** @return int */ public function get_run_id(): int { return $this->run_id; }
	/** @return int */ public function get_step_index(): int { return $this->step_index; }
	/** @return string|null */ public function get_step_id(): ?string { return $this->step_id; }
	/** @return string */ public function get_step_type(): string { return $this->step_type; }
	/** @return array */ public function get_step_config(): array { return $this->step_config; }
	/** @return string */ public function get_status(): string { return $this->status; }
	/** @return int|null */ public function get_parallel_group(): ?int { return $this->parallel_group; }
	/** @return array */ public function get_input_data(): array { return $this->input_data; }
	/** @return array */ public function get_output_data(): array { return $this->output_data; }
	/** @return string|null */ public function get_started_at(): ?string { return $this->started_at; }
	/** @return string|null */ public function get_completed_at(): ?string { return $this->completed_at; }
	/** @return int|null */ public function get_duration_ms(): ?int { return $this->duration_ms; }
	/** @return int */ public function get_attempt_count(): int { return $this->attempt_count; }
	/** @return int */ public function get_max_attempts(): int { return $this->max_attempts; }
	/** @return string|null */ public function get_last_error(): ?string { return $this->last_error; }
	/** @return string|null */ public function get_condition_result(): ?string { return $this->condition_result; }
}
