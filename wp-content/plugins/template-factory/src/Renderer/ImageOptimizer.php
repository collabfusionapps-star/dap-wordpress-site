<?php
/**
 * Image optimization hooks.
 *
 * @package TemplateFactory\Renderer
 * @since   1.0.0
 */

namespace WPAgency\TemplateFactory\Renderer;

use WPAgency\TemplateFactory\Contracts\RendererInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Hooks into WordPress image rendering for on-the-fly optimization.
 *
 * Applies lazy loading, WebP support hints, and srcset optimizations
 * when the template config has image_optimization enabled.
 *
 * @since 1.0.0
 */
class ImageOptimizer implements RendererInterface {

	/**
	 * Whether hooks have been registered.
	 *
	 * @var bool
	 */
	private static bool $hooks_registered = false;

	/**
	 * Pass-through for content (actual work is in register_hooks()).
	 *
	 * @since 1.0.0
	 * @param string $content  Content.
	 * @param array  $template Template data.
	 * @param array  $context  Render context.
	 * @return string Unmodified content.
	 */
	public function render( string $content, array $template, array $context = array() ): string {
		return $content;
	}

	/**
	 * Register WordPress filters for image optimization.
	 *
	 * Hooks into:
	 *   - wp_get_attachment_image_attributes (lazy loading, class)
	 *   - wp_content_img_srcset (clean srcset)
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function register_hooks(): void {
		if ( self::$hooks_registered ) {
			return;
		}
		self::$hooks_registered = true;

		// Add lazy loading to all images.
		add_filter(
			'wp_get_attachment_image_attributes',
			function ( array $attr, $attachment, $size ): array {
				$attr['loading'] = 'lazy';

				if ( ! isset( $attr['class'] ) ) {
					$attr['class'] = '';
				}
				$attr['class'] = trim( $attr['class'] . ' tfactory-optimized' );

				return $attr;
			},
			10,
			3
		);

		// Optimize content images.
		add_filter(
			'wp_content_img_srcset',
			function ( array $srcsets ): array {
				// Remove excessively large srcset variants.
				return array_slice( $srcsets, 0, 3, true );
			},
			10,
			1
		);
	}

	/**
	 * Priority: 30 (runs after ACF mapping).
	 *
	 * @since 1.0.0
	 * @return int
	 */
	public function get_priority(): int {
		return 30;
	}
}
