<?php
/**
 * Dynamic content injector.
 *
 * @package TemplateFactory\Renderer
 * @since   1.0.0
 */

namespace WPAgency\TemplateFactory\Renderer;

use WPAgency\TemplateFactory\Contracts\RendererInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Injects dynamic content into {{ placeholder }} patterns.
 *
 * Supported placeholders:
 *   {{ post.title }}, {{ post.date }}, {{ post.author_name }},
 *   {{ site.name }}, {{ site.url }}, {{ current.user.display_name }},
 *   {{ meta.field_name }}, {{ acf.field_name }}, {{ year }}
 *
 * @since 1.0.0
 */
class ContentInjector implements RendererInterface {

	/**
	 * Replace {{ placeholder }} patterns with dynamic values.
	 *
	 * @since 1.0.0
	 * @param string $content  Content with {{ placeholders }}.
	 * @param array  $template Template data.
	 * @param array  $context  Render context.
	 * @return string Content with values injected.
	 */
	public function render( string $content, array $template, array $context = array() ): string {
		if ( ! str_contains( $content, '{{' ) ) {
			return $content;
		}

		$replacements = $this->get_replacements( $context );

		return str_replace( array_keys( $replacements ), array_values( $replacements ), $content );
	}

	/**
	 * Build the replacement map.
	 *
	 * @since 1.0.0
	 * @param array $context Render context.
	 * @return array<string, string> Placeholder => value map.
	 */
	private function get_replacements( array $context ): array {
		$post   = $context['post'] ?? null;
		$user   = wp_get_current_user();
		$site   = array(
			'name' => get_bloginfo( 'name' ),
			'url'  => home_url(),
		);
		$year   = gmdate( 'Y' );
		$result = array();

		// Site values.
		$result['{{ site.name }}'] = $site['name'];
		$result['{{ site.url }}']  = $site['url'];

		// Current year.
		$result['{{ year }}'] = $year;

		// Post values.
		if ( $post ) {
			$post_obj = is_object( $post ) ? $post : get_post( (int) $post );

			if ( $post_obj ) {
				$result['{{ post.title }}']       = get_the_title( $post_obj );
				$result['{{ post.date }}']         = get_the_date( '', $post_obj );
				$result['{{ post.excerpt }}']      = get_the_excerpt( $post_obj );
				$result['{{ post.author_name }}']  = get_the_author_meta( 'display_name', $post_obj->post_author );
				$result['{{ post.slug }}']         = $post_obj->post_name;
				$result['{{ post.id }}']           = (string) $post_obj->ID;
				$result['{{ post.url }}']          = get_permalink( $post_obj );
				$result['{{ post.thumbnail }}']    = get_the_post_thumbnail_url( $post_obj, 'full' ) ?? '';

				// Post meta.
				if ( isset( $context['post_id'] ) ) {
					$meta = get_post_meta( $context['post_id'] );
					foreach ( $meta as $key => $values ) {
						if ( ! str_starts_with( $key, '_' ) ) {
							$result[ '{{ meta.' . $key . ' }}' ] = is_array( $values ) ? implode( ', ', $values ) : (string) $values;
						}
					}
				}
			}
		}

		// Current user.
		if ( $user->exists() ) {
			$result['{{ current.user.display_name }}'] = $user->display_name;
			$result['{{ current.user.email }}']        = $user->user_email;
		}

		// ACF fields — mapped via acf_mapper stage, but provide basic support here.
		if ( isset( $context['post_id'] ) && function_exists( 'get_field' ) ) {
			preg_match_all( '/\{\{ acf\.([a-zA-Z_]\w*) \}\}/', implode( ' ', array_keys( $result ) ), $matches );
			if ( ! empty( $matches[1] ) ) {
				foreach ( $matches[1] as $field_name ) {
					$field_value = get_field( $field_name, $context['post_id'] );
					if ( null !== $field_value ) {
						$result[ '{{ acf.' . $field_name . ' }}' ] = is_string( $field_value ) ? $field_value : wp_json_encode( $field_value );
					}
				}
			}
		}

		return $result;
	}

	/**
	 * Priority: runs early (10).
	 *
	 * @since 1.0.0
	 * @return int
	 */
	public function get_priority(): int {
		return 10;
	}
}
