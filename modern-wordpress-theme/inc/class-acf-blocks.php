<?php
/**
 * ACF Blocks Class
 *
 * Registers Advanced Custom Fields (ACF) dynamic blocks.
 * Each block is defined in /blocks/{block-name}/block.json with
 * a render callback in render.php.
 *
 * @package ModernTheme
 * @since   1.0.0
 */

declare(strict_types=1);

namespace ModernTheme;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * ACF blocks manager.
 */
class ACF_Blocks {

	/**
	 * Instance (singleton).
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Registered block directories.
	 *
	 * @var string[]
	 */
	private array $block_dirs = [];

	/**
	 * Get singleton instance.
	 */
	public static function get_instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->hooks();
	}

	/**
	 * Register hooks.
	 */
	private function hooks(): void {
		add_action( 'init', [ $this, 'register_blocks' ], 10 );
		add_filter( 'block_categories_all', [ $this, 'register_block_category' ], 10, 2 );
	}

	/**
	 * Register all ACF blocks from the /blocks directory.
	 */
	public function register_blocks(): void {
		// Bail if ACF Pro is not active.
		if ( ! function_exists( 'acf_register_block_type' ) && ! class_exists( 'ACF' ) ) {
			add_action(
				'admin_notices',
				function () {
					$class = 'notice notice-warning is-dismissible';
					printf(
						'<div class="%1$s"><p>%2$s</p></div>',
						esc_attr( $class ),
						esc_html__( 'Modern Theme requires Advanced Custom Fields (ACF) Pro to render dynamic blocks.', 'modern-theme' )
					);
				}
			);
			return;
		}

		$this->block_dirs = glob( MODERN_THEME_DIR . '/blocks/*', GLOB_ONLYDIR );

		if ( empty( $this->block_dirs ) ) {
			return;
		}

		foreach ( $this->block_dirs as $block_dir ) {
			$block_json = $block_dir . '/block.json';

			if ( ! file_exists( $block_json ) ) {
				continue;
			}

			// Register the block with ACF.
			register_block_type( $block_json );
		}
	}

	/**
	 * Register a custom block category for this theme's blocks.
	 *
	 * @param array  $categories Existing block categories.
	 * @param object $context   Block editor context.
	 * @return array Modified categories.
	 */
	public function register_block_category( array $categories, object $context ): array {
		return array_merge(
			[
				[
					'slug'  => 'modern-theme',
					'title' => __( 'Modern Theme', 'modern-theme' ),
				],
			],
			$categories
		);
	}
}
