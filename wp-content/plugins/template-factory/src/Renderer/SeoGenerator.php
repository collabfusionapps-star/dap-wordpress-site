<?php
/**
 * SEO meta tag generator.
 *
 * @package TemplateFactory\Renderer
 * @since   1.0.0
 */

namespace WPAgency\TemplateFactory\Renderer;

use WPAgency\TemplateFactory\Contracts\RendererInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Generates SEO meta tags from template metadata and post content.
 *
 * Outputs <title>, meta description, Open Graph tags, and Twitter Card
 * tags into wp_head. Falls back to template name/description for title
 * and description if post-specific meta is absent.
 *
 * @since 1.0.0
 */
class SeoGenerator implements RendererInterface {

	/**
	 * Generate and output SEO meta tags.
	 *
	 * If the template config has a 'seo' key, renders meta tags into
	 * the wp_head action. Otherwise passes content through unchanged.
	 *
	 * @since 1.0.0
	 * @param string $content  Content.
	 * @param array  $template Template data.
	 * @param array  $context  Render context.
	 * @return string Unmodified content.
	 */
	public function render( string $content, array $template, array $context = array() ): string {
		$config = $template['config'] ?? array();
		$seo    = $config['seo'] ?? array();

		if ( empty( $seo ) || empty( $config['seo_enabled'] ?? true ) ) {
			return $content;
		}

		$post_id = $context['post_id'] ?? 0;
		$post    = $context['post'] ?? ( $post_id ? get_post( $post_id ) : null );

		add_action(
			'wp_head',
			function () use ( $seo, $post, $template ) {
				$this->output_meta_tags( $seo, $post, $template );
			},
			1
		);

		return $content;
	}

	/**
	 * Output SEO meta tags in wp_head.
	 *
	 * @since 1.0.0
	 * @param array      $seo      SEO configuration from template.
	 * @param \WP_Post|null $post Current post object.
	 * @param array      $template Template data.
	 * @return void
	 */
	private function output_meta_tags( array $seo, $post = null, array $template = array() ): void {
		$title       = $this->resolve_seo_field( $seo['meta_title'] ?? '', $post, $template );
		$description = $this->resolve_seo_field( $seo['meta_description'] ?? '', $post, $template );
		$og_image    = $this->resolve_seo_field( $seo['og_image'] ?? '', $post, $template );
		$og_title    = $this->resolve_seo_field( $seo['og_title'] ?? $title, $post, $template );
		$og_desc     = $this->resolve_seo_field( $seo['og_description'] ?? $description, $post, $template );

		echo "\n<!-- Template Factory SEO -->\n";

		if ( $description ) {
			printf( '<meta name="description" content="%s">' . "\n", esc_attr( $description ) );
		}

		// Open Graph.
		if ( $og_title ) {
			printf( '<meta property="og:title" content="%s">' . "\n", esc_attr( $og_title ) );
		}
		if ( $og_desc ) {
			printf( '<meta property="og:description" content="%s">' . "\n", esc_attr( $og_desc ) );
		}
		if ( $og_image ) {
			printf( '<meta property="og:image" content="%s">' . "\n", esc_url( $og_image ) );
		}
		printf( '<meta property="og:type" content="website">' . "\n" );

		// Twitter Card.
		if ( $og_title ) {
			printf( '<meta name="twitter:title" content="%s">' . "\n", esc_attr( $og_title ) );
		}
		if ( $og_desc ) {
			printf( '<meta name="twitter:description" content="%s">' . "\n", esc_attr( $og_desc ) );
		}
		if ( $og_image ) {
			printf( '<meta name="twitter:image" content="%s">' . "\n", esc_url( $og_image ) );
		}
		printf( '<meta name="twitter:card" content="summary_large_image">' . "\n" );

		echo "<!-- / Template Factory SEO -->\n\n";
	}

	/**
	 * Resolve an SEO field value using simple placeholder replacement.
	 *
	 * @since 1.0.0
	 * @param string      $pattern  Field pattern (may contain {{ placeholders }}).
	 * @param \WP_Post|null $post  Current post.
	 * @param array      $template Template data.
	 * @return string Resolved value.
	 */
	private function resolve_seo_field( string $pattern, $post = null, array $template = array() ): string {
		if ( empty( $pattern ) ) {
			return '';
		}

		$replacements = array(
			'{{ post.title }}'  => $post ? get_the_title( $post ) : '',
			'{{ post.excerpt }}' => $post ? get_the_excerpt( $post ) : '',
			'{{ post.content }}' => $post ? wp_trim_words( $post->post_content, 55 ) : '',
			'{{ site.name }}'   => get_bloginfo( 'name' ),
			'{{ site.url }}'    => home_url(),
			'{{ post.thumbnail }}' => $post ? get_the_post_thumbnail_url( $post, 'full' ) ?? '' : '',
			'{{ template.name }}' => $template['name'] ?? '',
			'{{ template.description }}' => $template['description'] ?? '',
		);

		return str_replace( array_keys( $replacements ), array_values( $replacements ), $pattern );
	}

	/**
	 * Priority: 5 (runs first).
	 *
	 * @since 1.0.0
	 * @return int
	 */
	public function get_priority(): int {
		return 5;
	}
}
