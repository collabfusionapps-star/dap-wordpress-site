<?php
/**
 * Renderer contract — for render pipeline stages.
 *
 * @package TemplateFactory\Contracts
 * @since   1.0.0
 */

namespace WPAgency\TemplateFactory\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * Stage in the render pipeline.
 *
 * Each stage transforms content at render time. Stages are run in
 * priority order (lower priority = runs first).
 *
 * @since 1.0.0
 */
interface RendererInterface {

	/**
	 * Process and transform content at render time.
	 *
	 * @since 1.0.0
	 * @param string $content  The content string to transform.
	 * @param array  $template Template model data.
	 * @param array  $context  Render context (post_id, user, query vars, etc.).
	 * @return string Transformed content.
	 */
	public function render( string $content, array $template, array $context = array() ): string;

	/**
	 * Priority in the render pipeline (lower = runs first).
	 *
	 * @since 1.0.0
	 * @return int
	 */
	public function get_priority(): int;
}
