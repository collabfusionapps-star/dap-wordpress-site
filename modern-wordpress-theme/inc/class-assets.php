<?php
/**
 * Assets Class
 *
 * Enqueues scripts and styles, manages build manifest, and handles
 * cache-busting via webpack's manifest.json.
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
 * Manages frontend and admin assets.
 */
class Assets {

	/**
	 * Instance (singleton).
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Build manifest — maps entry names to hashed output paths.
	 *
	 * @var array<string, string>|null
	 */
	private ?array $manifest = null;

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
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_frontend' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin' ] );
		add_action( 'enqueue_block_editor_assets', [ $this, 'enqueue_editor' ] );

		// Defer all theme scripts.
		add_filter( 'script_loader_tag', [ $this, 'add_defer_attribute' ], 10, 2 );
	}

	/**
	 * Read the build manifest.
	 *
	 * @return array<string, string> Entry name → hashed filename.
	 */
	private function get_manifest(): array {
		if ( null !== $this->manifest ) {
			return $this->manifest;
		}

		$manifest_path = MODERN_THEME_DIR . '/dist/manifest.json';
		if ( ! file_exists( $manifest_path ) ) {
			$this->manifest = [];
			return $this->manifest;
		}

		$contents = file_get_contents( $manifest_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false === $contents ) {
			$this->manifest = [];
			return $this->manifest;
		}

		$decoded = json_decode( $contents, true );
		$this->manifest = is_array( $decoded ) ? $decoded : [];

		return $this->manifest;
	}

	/**
	 * Get the hashed output filename for a given entry.
	 *
	 * @param string $entry Entry name (e.g. "app", "admin").
	 * @return string Hashed filename or the original name as fallback.
	 */
	private function get_asset_path( string $entry ): string {
		$manifest = $this->get_manifest();

		if ( isset( $manifest[ $entry ] ) ) {
			return $manifest[ $entry ];
		}

		// Fallback: look for the unhashed file.
		$fallbacks = [
			"{$entry}.js"  => MODERN_THEME_DIR . "/dist/{$entry}.js",
			"{$entry}.css" => MODERN_THEME_DIR . "/dist/{$entry}.css",
		];

		foreach ( $fallbacks as $file => $path ) {
			if ( file_exists( $path ) ) {
				return $file;
			}
		}

		return "{$entry}.js";
	}

	/**
	 * Enqueue frontend assets.
	 */
	public function enqueue_frontend(): void {
		// Theme stylesheet (required by WP standards).
		wp_enqueue_style( 'modern-theme-style', MODERN_THEME_URL . '/style.css', [], '1.0.0' );

		// Compiled CSS (Tailwind).
		$css_path = $this->get_asset_path( 'app.css' );
		wp_enqueue_style(
			'modern-theme-app',
			MODERN_THEME_URL . '/dist/' . $css_path,
			[],
			filemtime( MODERN_THEME_DIR . '/dist/' . $css_path )
		);

		// Compiled JS (Alpine.js + custom code).
		$js_path = $this->get_asset_path( 'app.js' );
		wp_enqueue_script(
			'modern-theme-app',
			MODERN_THEME_URL . '/dist/' . $js_path,
			[],
			filemtime( MODERN_THEME_DIR . '/dist/' . $js_path ),
			true
		);

		// Localize script with AJAX URL and REST nonce.
		wp_localize_script(
			'modern-theme-app',
			'modernTheme',
			[
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'restUrl'   => rest_url(),
				'restNonce' => wp_create_nonce( 'wp_rest' ),
				'themeUrl'  => MODERN_THEME_URL,
			]
		);

		// Comment reply script (singular with comments open).
		if ( is_singular() && comments_open() && get_option( 'thread_comments' ) ) {
			wp_enqueue_script( 'comment-reply' );
		}
	}

	/**
	 * Enqueue admin assets.
	 *
	 * @param string $hook The current admin page hook.
	 */
	public function enqueue_admin( string $hook ): void {
		$admin_css_path = $this->get_asset_path( 'admin.css' );
		wp_enqueue_style(
			'modern-theme-admin',
			MODERN_THEME_URL . '/dist/' . $admin_css_path,
			[],
			filemtime( MODERN_THEME_DIR . '/dist/' . $admin_css_path )
		);
	}

	/**
	 * Enqueue block editor assets.
	 */
	public function enqueue_editor(): void {
		$editor_css_path = $this->get_asset_path( 'editor.css' );
		wp_enqueue_style(
			'modern-theme-editor',
			MODERN_THEME_URL . '/dist/' . $editor_css_path,
			[],
			filemtime( MODERN_THEME_DIR . '/dist/' . $editor_css_path )
		);
	}

	/**
	 * Add defer attribute to theme scripts.
	 *
	 * @param string $tag    The script tag.
	 * @param string $handle The script handle.
	 * @return string Modified script tag.
	 */
	public function add_defer_attribute( string $tag, string $handle ): string {
		$defer_handles = [
			'modern-theme-app',
		];

		if ( in_array( $handle, $defer_handles, true ) ) {
			return str_replace( ' src', ' defer src', $tag );
		}

		return $tag;
	}
}
