<?php
/**
 * Render-time failure exception.
 *
 * @package TemplateFactory\Exceptions
 * @since   1.0.0
 */

namespace WPAgency\TemplateFactory\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown during template rendering or content injection.
 *
 * Carries the template slug for context in error reports.
 *
 * @since 1.0.0
 */
class RenderException extends TemplateException {

	/**
	 * Template slug that caused the failure.
	 *
	 * @var string
	 */
	private string $template_slug;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param string          $message       Error message.
	 * @param string          $template_slug Template slug.
	 * @param int             $code          Error code.
	 * @param \Throwable|null $previous      Previous exception.
	 */
	public function __construct(
		string $message = '',
		string $template_slug = '',
		int $code = 0,
		?\Throwable $previous = null
	) {
		parent::__construct( $message, $code, $previous );
		$this->template_slug = $template_slug;
	}

	/**
	 * Get the template slug.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public function get_template_slug(): string {
		return $this->template_slug;
	}
}
