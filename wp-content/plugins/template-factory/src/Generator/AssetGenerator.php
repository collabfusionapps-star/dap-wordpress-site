<?php
/**
 * Template asset bundler — CSS/JS asset registration and enqueuing.
 *
 * @package TemplateFactory\Generator
 * @since   1.0.0
 */

namespace WPAgency\TemplateFactory\Generator;

use WPAgency\TemplateFactory\Contracts\GeneratorInterface;
use WPAgency\TemplateFactory\Registry\TemplateRegistry;
use WPAgency\TemplateFactory\Exceptions\GenerationException;

defined( 'ABSPATH' ) || exit;

/**
 * Manages CSS/JS asset registration and enqueuing for templates.
 *
 * Handles both external (URL) and inline (content) assets, with
 * dependency tracking and location (header/footer) control.
 *
 * @since 1.0.0
 */
class AssetGenerator implements GeneratorInterface {

	/**
	 * Template registry instance.
	 *
	 * @var TemplateRegistry
	 */
	private TemplateRegistry $registry;

	/**
	 * Enqueued asset handles for tracking.
	 *
	 * @var array<int, string>
	 */
	private array $enqueued_handles = array();

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 * @param TemplateRegistry $registry Template registry.
	 */
	public function __construct( TemplateRegistry $registry ) {
		$this->registry = $registry;
	}

	/**
	 * Register assets defined in the template configuration.
	 *
	 * Stores asset definitions in the database and sets up enqueue hooks.
	 *
	 * @since 1.0.0
	 * @param array $template_config Must contain 'assets' array.
	 * @param array $context         Optional context.
	 * @return array{status:string,message:string,artifacts:array}
	 */
	public function generate( array $template_config, array $context = array() ): array {
		$assets = $template_config['assets'] ?? array();

		if ( empty( $assets ) ) {
			return array(
				'status'    => 'skipped',
				'message'   => __( 'No assets defined.', 'template-factory' ),
				'artifacts' => array(),
			);
		}

		$template_id = $context['template_id'] ?? 0;
		$results     = array();

		foreach ( $assets as $asset ) {
			if ( empty( $asset['handle'] ) || empty( $asset['type'] ) ) {
				continue;
			}

			$asset_type = sanitize_key( $asset['type'] );
			$handle     = sanitize_key( $asset['handle'] );

			// Store in database if we have a template ID.
			if ( $template_id ) {
				$this->registry->add_asset( $template_id, $asset_type, $handle, $asset );
			}

			// Register enqueue hooks.
			$this->register_enqueue_hook( $handle, $asset_type, $asset );

			$results[] = array(
				'handle' => $handle,
				'type'   => $asset_type,
			);
		}

		return array(
			'status'    => 'success',
			'message'   => sprintf(
				/* translators: %d: number of assets registered */
				__( 'Registered %d asset(s).', 'template-factory' ),
				count( $results )
			),
			'artifacts' => $results,
		);
	}

	/**
	 * Register WordPress enqueue hooks for an asset.
	 *
	 * @since 1.0.0
	 * @param string $handle Asset handle.
	 * @param string $type   Asset type: css|js.
	 * @param array  $asset  Asset configuration.
	 * @return void
	 */
	private function register_enqueue_hook( string $handle, string $type, array $asset ): void {
		$location = $asset['location'] ?? ( 'js' === $type ? 'footer' : 'header' );

		$hook = ( 'footer' === $location || 'js' === $type ) ? 'wp_footer' : 'wp_head';

		add_action(
			$hook,
			function () use ( $handle, $type, $asset ) {
				$this->do_enqueue( $handle, $type, $asset );
			},
			$asset['priority'] ?? 10
		);
	}

	/**
	 * Perform the actual enqueueing.
	 *
	 * @since 1.0.0
	 * @param string $handle Asset handle.
	 * @param string $type   Asset type.
	 * @param array  $asset  Asset configuration.
	 * @return void
	 */
	private function do_enqueue( string $handle, string $type, array $asset ): void {
		$src    = $asset['src'] ?? '';
		$deps   = $asset['dependencies'] ?? array();
		$ver    = $asset['version'] ?? TF_VERSION;
		$inline = $asset['inline_content'] ?? $asset['content'] ?? '';

		if ( 'css' === $type ) {
			if ( $src ) {
				wp_enqueue_style( $handle, $src, $deps, $ver );
			}
			if ( $inline ) {
				wp_add_inline_style( $handle, $inline );
			}
		} elseif ( 'js' === $type ) {
			if ( $src ) {
				wp_enqueue_script( $handle, $src, $deps, $ver, true );
			}
			if ( $inline ) {
				wp_add_inline_script( $handle, $inline );
			}
		}

		$this->enqueued_handles[] = $handle;
	}

	/**
	 * Dequeue all registered assets.
	 *
	 * @since 1.0.0
	 * @param array $context Context data.
	 * @return bool
	 */
	public function rollback( array $context = array() ): bool {
		foreach ( $this->enqueued_handles as $handle ) {
			wp_dequeue_style( $handle );
			wp_dequeue_script( $handle );
		}

		$this->enqueued_handles = array();
		return true;
	}
}
