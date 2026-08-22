<?php
/**
 * Generator contract — for any template-part generator.
 *
 * @package TemplateFactory\Contracts
 * @since   1.0.0
 */

namespace WPAgency\TemplateFactory\Contracts;

use WPAgency\TemplateFactory\Exceptions\GenerationException;

defined( 'ABSPATH' ) || exit;

/**
 * Any component that can generate something from a template definition.
 *
 * @since 1.0.0
 */
interface GeneratorInterface {

	/**
	 * Generate output from a template definition array.
	 *
	 * @since 1.0.0
	 * @param array $template_config Full template definition (decoded config column).
	 * @param array $context         Optional context (user_id, post_id, locale, etc.).
	 * @return array{status:string,message:string,artifacts:array} Result with status, message, and generated artifacts.
	 * @throws GenerationException On failure.
	 */
	public function generate( array $template_config, array $context = array() ): array;

	/**
	 * Rollback any side-effects of the last generate() call.
	 *
	 * @since 1.0.0
	 * @param array $context The same context passed to generate().
	 * @return bool True if rollback succeeded.
	 */
	public function rollback( array $context = array() ): bool;
}
