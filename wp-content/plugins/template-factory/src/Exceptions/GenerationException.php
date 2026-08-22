<?php
/**
 * Template generation failure exception.
 *
 * @package TemplateFactory\Exceptions
 * @since   1.0.0
 */

namespace WPAgency\TemplateFactory\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown when template generation fails (CPT registration, file write, etc.).
 *
 * Carries the component name for targeted error handling.
 *
 * @since 1.0.0
 */
class GenerationException extends TemplateException {

	/**
	 * Generator component name.
	 *
	 * @var string
	 */
	private string $component;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param string          $message   Error message.
	 * @param string          $component Generator component name.
	 * @param int             $code      Error code.
	 * @param \Throwable|null $previous  Previous exception.
	 */
	public function __construct(
		string $message = '',
		string $component = '',
		int $code = 0,
		?\Throwable $previous = null
	) {
		parent::__construct( $message, $code, $previous );
		$this->component = $component;
	}

	/**
	 * Get the generator component name.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_component(): string {
		return $this->component;
	}
}
