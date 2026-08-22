<?php
/**
 * ACF field mapper — maps template field definitions to actual field values.
 *
 * @package TemplateFactory\Renderer
 * @since   1.0.0
 */

namespace WPAgency\TemplateFactory\Renderer;

use WPAgency\TemplateFactory\Contracts\RendererInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Maps ACF field definitions from the template config to actual field values.
 *
 * Looks up ACF field values for the current post and injects them into content.
 * Supports field inheritance: if a field is not set on the post, falls back
 * to the default value from the template definition.
 *
 * @since 1.0.0
 */
class AcfMapper implements RendererInterface {

	/**
	 * Look up ACF field values for the current post and inject into content.
	 *
	 * @since 1.0.0
	 * @param string $content  Content to transform.
	 * @param array  $template Template data containing config with ACF field definitions.
	 * @param array  $context  Must contain 'post_id' for get_field().
	 * @return string Transformed content.
	 */
	public function render( string $content, array $template, array $context = array() ): string {
		if ( ! function_exists( 'get_field' ) ) {
			return $content;
		}

		$post_id    = $context['post_id'] ?? 0;
		$config     = $template['config'] ?? array();
		$field_defs = $this->get_field_definitions( $config );

		if ( empty( $field_defs ) ) {
			return $content;
		}

		foreach ( $field_defs as $field_name => $default ) {
			$value = get_field( $field_name, $post_id );

			// Fallback to default from template.
			if ( null === $value || '' === $value ) {
				$value = $default;
			}

			if ( null !== $value && '' !== $value ) {
				$display_value = is_string( $value ) ? $value : $this->format_field_value( $value, $field_name );
				$content = str_replace(
					array(
						'{{ acf.' . $field_name . ' }}',
						'%%acf:' . $field_name . '%%',
					),
					$display_value,
					$content
				);
			}
		}

		return $content;
	}

	/**
	 * Extract flat field name => default value map from template config.
	 *
	 * @since 1.0.0
	 * @param array $config Template configuration.
	 * @return array<string, mixed> Field name => default value.
	 */
	private function get_field_definitions( array $config ): array {
		$defs = array();

		$field_groups = $config['acf_fields'] ?? array();
		foreach ( $field_groups as $group ) {
			if ( empty( $group['fields'] ) ) {
				continue;
			}
			foreach ( $group['fields'] as $field ) {
				if ( ! empty( $field['name'] ) ) {
					$defs[ $field['name'] ] = $field['default_value'] ?? '';
				}
			}
		}

		return $defs;
	}

	/**
	 * Format a non-string ACF field value for display.
	 *
	 * @since 1.0.0
	 * @param mixed  $value      Field value.
	 * @param string $field_name Field name for context.
	 * @return string
	 */
	private function format_field_value( $value, string $field_name ): string {
		if ( is_array( $value ) ) {
			// Handle image fields.
			if ( isset( $value['url'] ) ) {
				return $value['url'];
			}
			if ( isset( $value['ID'] ) ) {
				return wp_get_attachment_url( $value['ID'] ) ?: '';
			}
			// Handle repeater/group fields — return JSON.
			return wp_json_encode( $value, JSON_UNESCAPED_SLASHES );
		}

		return (string) $value;
	}

	/**
	 * Priority: runs after content injection (20).
	 *
	 * @since 1.0.0
	 * @return int
	 */
	public function get_priority(): int {
		return 20;
	}
}
