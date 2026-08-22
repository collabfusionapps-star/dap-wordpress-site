<?php
/**
 * Shortcode processor — runs do_shortcode() on rendered content.
 *
 * @package TemplateFactory\Renderer
 * @since   1.0.0
 */

namespace WPAgency\TemplateFactory\Renderer;

use WPAgency\TemplateFactory\Contracts\RendererInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Processes shortcodes in template content as the final render stage.
 *
 * Also registers custom template shortcodes defined in the template config:
 *   {{ current_year }} -> [year]
 *   {{ phone }}        -> [phone number='...']
 *
 * @since 1.0.0
 */
class ShortcodeProcessor implements RendererInterface {

	/**
	 * Registered custom shortcodes from template config.
	 *
	 * @var array<string, string>
	 */
	private static array $custom_shortcodes = array();

	/**
	 * Whether custom shortcodes have been registered.
	 *
	 * @var bool
	 */
	private static bool $shortcodes_registered = false;

	/**
	 * Run do_shortcode() on content after all other transformations.
	 *
	 * Also registers template-defined custom shortcodes on first run.
	 *
	 * @since 1.0.0
	 * @param string $content  Content to process.
	 * @param array  $template Template data.
	 * @param array  $context  Render context.
	 * @return string Content after shortcode processing.
	 */
	public function render( string $content, array $template, array $context = array() ): string {
		// Register custom shortcodes from template config.
		$config = $template['config'] ?? array();
		if ( ! empty( $config['shortcodes'] ) && ! self::$shortcodes_registered ) {
			$this->register_custom_shortcodes( $config['shortcodes'] );
		}

		return do_shortcode( $content );
	}

	/**
	 * Register custom shortcodes defined in the template config.
	 *
	 * Maps shortcode tags to their rendering callbacks.
	 *
	 * @since 1.0.0
	 * @param array<string, mixed> $shortcodes Shortcode definitions.
	 * @return void
	 */
	private function register_custom_shortcodes( array $shortcodes ): void {
		self::$shortcodes_registered = true;

		// [year] — current year.
		add_shortcode( 'year', function (): string {
			return gmdate( 'Y' );
		} );

		// [phone number='...'] — display phone number.
		add_shortcode( 'phone', function ( array $atts ): string {
			$atts = shortcode_atts( array( 'number' => '' ), $atts );
			return esc_html( $atts['number'] );
		} );

		// [tfactory field='...'] — output a template factory field.
		add_shortcode( 'tfactory', function ( array $atts ) use ( $shortcodes ): string {
			$atts = shortcode_atts( array( 'field' => '' ), $atts );
			$field = sanitize_key( $atts['field'] );

			if ( isset( $shortcodes[ $field ] ) ) {
				return $shortcodes[ $field ];
			}

			return '';
		} );

		// Register custom user-defined shortcodes.
		foreach ( $shortcodes as $tag => $config ) {
			if ( in_array( $tag, array( 'year', 'phone', 'tfactory' ), true ) ) {
				continue;
			}

			if ( is_string( $config ) ) {
				// Simple replacement shortcode.
				add_shortcode( $tag, function () use ( $config ): string {
					return $config;
				} );
			} elseif ( is_array( $config ) && ! empty( $config['callback'] ) ) {
				// Advanced shortcode with defined callback.
				self::$custom_shortcodes[ $tag ] = $config['callback'];
			}
		}
	}

	/**
	 * Priority: 100 (runs last).
	 *
	 * @since 1.0.0
	 * @return int
	 */
	public function get_priority(): int {
		return 100;
	}
}
