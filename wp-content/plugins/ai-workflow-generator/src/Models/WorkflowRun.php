<?php
/**
 * Workflow run state value object.
 *
 * @package AIWorkflowGenerator\Models
 * @since   1.0.0
 */

namespace WPAgency\WorkflowGenerator\Models;

defined( 'ABSPATH' ) || exit;

/**
 * Value object representing a single workflow execution run.
 *
 * @since 1.0.0
 */
class WorkflowRun {

	private int $id;
	private int $workflow_id;
	private string $status; // pending|running|paused|completed|failed|cancelled
	private ?string $trigger_type;
	private ?string $trigger_source;
	private array $config_snapshot;
	private array $context_data;
	private ?string $started_at;
	private ?string $completed_at;
	private ?int $duration_ms;
	private int $total_steps;
	private int $completed_steps;
	private int $failed_steps;
	private ?string $error_message;
	private int $created_by;
	private string $created_at;

	public function __construct( array $data ) {
		$this->id             = (int) ( $data['id'] ?? 0 );
		$this->workflow_id    = (int) ( $data['workflow_id'] ?? 0 );
		$this->status         = $data['status'] ?? 'pending';
		$this->trigger_type   = $data['trigger_type'] ?? null;
		$this->trigger_source = $data['trigger_source'] ?? null;
		$this->config_snapshot = is_array( $data['config_snapshot'] ?? null ) ? $data['config_snapshot'] : array();
		$this->context_data   = is_array( $data['context_data'] ?? null ) ? $data['context_data'] : array();
		$this->started_at     = $data['started_at'] ?? null;
		$this->completed_at   = $data['completed_at'] ?? null;
		$this->duration_ms    = $data['duration_ms'] ?? null;
		$this->total_steps    = (int) ( $data['total_steps'] ?? 0 );
		$this->completed_steps = (int) ( $data['completed_steps'] ?? 0 );
		$this->failed_steps   = (int) ( $data['failed_steps'] ?? 0 );
		$this->error_message  = $data['error_message'] ?? null;
		$this->created_by     = (int) ( $data['created_by'] ?? 0 );
		$this->created_at     = $data['created_at'] ?? '';
	}

	public static function from_db_row( object $row ): self {
		$data = get_object_vars( $row );

		if ( is_string( $data['config_snapshot'] ?? null ) ) {
			$data['config_snapshot'] = json_decode( $data['config_snapshot'], true ) ?? array();
		}
		if ( is_string( $data['context_data'] ?? null ) ) {
			$data['context_data'] = json_decode( $data['context_data'], true ) ?? array();
		}

		return new self( $data );
	}

	public function to_array(): array {
		return array(
			'id'              => $this->id,
			'workflow_id'     => $this->workflow_id,
			'status'          => $this->status,
			'trigger_type'    => $this->trigger_type,
			'trigger_source'  => $this->trigger_source,
			'config_snapshot' => $this->config_snapshot,
			'context_data'    => $this->context_data,
			'started_at'      => $this->started_at,
			'completed_at'    => $this->completed_at,
			'duration_ms'     => $this->duration_ms,
			'total_steps'     => $this->total_steps,
			'completed_steps' => $this->completed_steps,
			'failed_steps'    => $this->failed_steps,
			'error_message'   => $this->error_message,
			'created_by'      => $this->created_by,
			'created_at'      => $this->created_at,
		);
	}

	/** @return int */ public function get_id(): int { return $this->id; }
	/** @return int */ public function get_workflow_id(): int { return $this->workflow_id; }
	/** @return string */ public function get_status(): string { return $this->status; }
	/** @return string|null */ public function get_trigger_type(): ?string { return $this->trigger_type; }
	/** @return string|null */ public function get_trigger_source(): ?string { return $this->trigger_source; }
	/** @return array */ public function get_config_snapshot(): array { return $this->config_snapshot; }
	/** @return array */ public function get_context_data(): array { return $this->context_data; }
	/** @return string|null */ public function get_started_at(): ?string { return $this->started_at; }
	/** @return string|null */ public function get_completed_at(): ?string { return $this->completed_at; }
	/** @return int|null */ public function get_duration_ms(): ?int { return $this->duration_ms; }
	/** @return int */ public function get_total_steps(): int { return $this->total_steps; }
	/** @return int */ public function get_completed_steps(): int { return $this->completed_steps; }
	/** @return int */ public function get_failed_steps(): int { return $this->failed_steps; }
	/** @return string|null */ public function get_error_message(): ?string { return $this->error_message; }
	/** @return int */ public function get_created_by(): int { return $this->created_by; }
	/** @return string */ public function get_created_at(): string { return $this->created_at; }
}
