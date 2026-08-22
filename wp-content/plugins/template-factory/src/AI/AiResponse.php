<?php
/**
 * Standardized AI response value object.
 *
 * @package TemplateFactory\Ai
 * @since   1.0.0
 */

namespace WPAgency\TemplateFactory\Ai;

defined( 'ABSPATH' ) || exit;

/**
 * Value object wrapping an AI provider response.
 *
 * @since 1.0.0
 */
class AiResponse {

	/**
	 * Generated content.
	 *
	 * @var string
	 */
	private string $content;

	/**
	 * Model used.
	 *
	 * @var string
	 */
	private string $model;

	/**
	 * Input token count.
	 *
	 * @var int
	 */
	private int $input_tokens;

	/**
	 * Output token count.
	 *
	 * @var int
	 */
	private int $output_tokens;

	/**
	 * Whether the underlying provider call succeeded.
	 *
	 * @var bool
	 */
	private bool $success;

	/**
	 * Error message when $success is false, null otherwise.
	 *
	 * @var string|null
	 */
	private ?string $error;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param string      $content       Generated text.
	 * @param string      $model         Model identifier.
	 * @param int         $input_tokens  Input token count.
	 * @param int         $output_tokens Output token count.
	 * @param bool        $success       Whether the provider call succeeded. Defaults to true for
	 *                                   backward compatibility with callers that predate failure tracking.
	 * @param string|null $error         Error message when $success is false.
	 */
	public function __construct( string $content, string $model, int $input_tokens = 0, int $output_tokens = 0, bool $success = true, ?string $error = null ) {
		$this->content       = $content;
		$this->model         = $model;
		$this->input_tokens  = $input_tokens;
		$this->output_tokens = $output_tokens;
		$this->success       = $success;
		$this->error         = $error;
	}

	/** @return string */
	public function get_content(): string { return $this->content; }

	/** @return string */
	public function get_model(): string { return $this->model; }

	/** @return int */
	public function get_input_tokens(): int { return $this->input_tokens; }

	/** @return int */
	public function get_output_tokens(): int { return $this->output_tokens; }

	/** @return bool */
	public function is_success(): bool { return $this->success; }

	/** @return string|null */
	public function get_error(): ?string { return $this->error; }
}
