<?php
/**
 * Plugin Manager
 *
 * Handles plugin installation, activation, and configuration during
 * site generation. Supports WordPress.org plugins, GitHub-hosted
 * plugins, and custom/local plugin paths.
 *
 * @package AgencyAutomation\Automation\Optimizer
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Optimizer;

/**
 * Plugin installation and management service.
 */
class PluginManager {

	/**
	 * Installed plugins list.
	 *
	 * @var array<int, array{slug: string, name: string, status: string}>
	 */
	private array $installed = [];

	/**
	 * Get the name.
	 *
	 * @return string
	 */
	public function getName(): string {
		return 'Plugin Manager';
	}

	/**
	 * Install and configure plugins from a list.
	 *
	 * ## Plugin definition format:
	 * [
	 *   'slug'     => 'plugin-slug',
	 *   'source'   => 'wordpress.org'|'github'|'url'|'local',
	 *   'url'      => 'https://...', // for github/url sources
	 *   'activate' => true,
	 * ]
	 *
	 * @param array $plugins List of plugin definitions.
	 * @return array{success: bool, installed: array<int, string>, errors: array<int, string>}
	 */
	public function installPlugins( array $plugins ): array {
		$installed = [];
		$errors    = [];

		if ( ! function_exists( 'plugins_api' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		}
		if ( ! class_exists( 'WP_Upgrader' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		}
		if ( ! class_exists( 'Plugin_Upgrader' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-plugin-upgrader.php';
		}

		foreach ( $plugins as $plugin ) {
			$slug    = $plugin['slug'] ?? '';
			$source  = $plugin['source'] ?? 'wordpress.org';
			$activate = $plugin['activate'] ?? false;

			if ( '' === $slug ) {
				$errors[] = 'Plugin definition missing slug.';
				continue;
			}

			// Check if already installed.
			if ( $this->isPluginInstalled( $slug ) ) {
				$installed[] = sprintf( '%s already installed.', $slug );
				if ( $activate ) {
					$this->activatePlugin( $slug );
				}
				continue;
			}

			try {
				switch ( $source ) {
					case 'wordpress.org':
						$result = $this->installFromWpOrg( $slug );
						break;
					case 'github':
						$result = $this->installFromGitHub( $slug, $plugin['url'] ?? '' );
						break;
					case 'url':
						$result = $this->installFromUrl( $plugin['url'] ?? '' );
						break;
					case 'local':
						$result = $this->installLocal( $slug, $plugin['url'] ?? '' );
						break;
					default:
						$result = [ 'success' => false, 'message' => sprintf( 'Unknown source: %s', $source ) ];
				}

				if ( $result['success'] ) {
					$installed[] = $result['message'];

					if ( $activate ) {
						$activationResult = $this->activatePlugin( $slug );
						if ( $activationResult['success'] ) {
							$installed[] = $activationResult['message'];
						} else {
							$errors[] = $activationResult['message'];
						}
					}

					$this->installed[] = [
						'slug'   => $slug,
						'name'   => $result['plugin_name'] ?? $slug,
						'status' => $activate ? 'active' : 'inactive',
					];
				} else {
					$errors[] = $result['message'];
				}
			} catch ( \Throwable $e ) {
				$errors[] = sprintf( 'Error installing %s: %s', $slug, $e->getMessage() );
			}
		}

		return [
			'success'   => empty( $errors ),
			'installed' => $installed,
			'errors'    => $errors,
		];
	}

	/**
	 * Activate a plugin by slug.
	 *
	 * @param string $slug Plugin slug.
	 * @return array{success: bool, message: string}
	 */
	public function activatePlugin( string $slug ): array {
		$pluginFile = $this->getPluginFile( $slug );
		if ( null === $pluginFile ) {
			return [ 'success' => false, 'message' => sprintf( 'Plugin file not found for %s.', $slug ) ];
		}

		$result = activate_plugin( $pluginFile, '', false, true );

		if ( is_wp_error( $result ) ) {
			return [ 'success' => false, 'message' => sprintf( 'Failed to activate %s: %s', $slug, $result->get_error_message() ) ];
		}

		return [ 'success' => true, 'message' => sprintf( 'Activated %s.', $slug ) ];
	}

	/**
	 * Deactivate a plugin by slug.
	 *
	 * @param string $slug Plugin slug.
	 * @return array{success: bool, message: string}
	 */
	public function deactivatePlugin( string $slug ): array {
		$pluginFile = $this->getPluginFile( $slug );
		if ( null === $pluginFile ) {
			return [ 'success' => false, 'message' => sprintf( 'Plugin %s not found.', $slug ) ];
		}

		deactivate_plugins( $pluginFile, true );
		return [ 'success' => true, 'message' => sprintf( 'Deactivated %s.', $slug ) ];
	}

	/**
	 * Check if a plugin is installed.
	 *
	 * @param string $slug Plugin slug.
	 * @return bool
	 */
	public function isPluginInstalled( string $slug ): bool {
		return null !== $this->getPluginFile( $slug );
	}

	/**
	 * Get the list of installed plugins from this session.
	 *
	 * @return array<int, array{slug: string, name: string, status: string}>
	 */
	public function getInstalled(): array {
		return $this->installed;
	}

	/**
	 * Install a plugin from WordPress.org.
	 *
	 * @param string $slug Plugin slug.
	 * @return array{success: bool, message: string, plugin_name?: string}
	 */
	private function installFromWpOrg( string $slug ): array {
		$api = plugins_api( 'plugin_information', [
			'slug'   => $slug,
			'fields' => [ 'short_description' => false, 'sections' => false, 'requires' => false, 'downloaded' => false ],
		] );

		if ( is_wp_error( $api ) ) {
			return [ 'success' => false, 'message' => sprintf( 'Plugin info not found for %s: %s', $slug, $api->get_error_message() ) ];
		}

		$upgrader = new \Plugin_Upgrader( new \Automatic_Upgrader_Skin() );
		$result   = $upgrader->install( $api->download_link );

		if ( is_wp_error( $result ) ) {
			return [ 'success' => false, 'message' => sprintf( 'Install failed for %s: %s', $slug, $result->get_error_message() ) ];
		}

		if ( ! $result ) {
			return [ 'success' => false, 'message' => sprintf( 'Install failed for %s (unknown error).', $slug ) ];
		}

		return [ 'success' => true, 'message' => sprintf( 'Installed %s from WordPress.org.', $slug ), 'plugin_name' => $slug ];
	}

	/**
	 * Install a plugin from a GitHub release URL.
	 *
	 * @param string $slug Plugin slug.
	 * @param string $url  GitHub download URL.
	 * @return array{success: bool, message: string}
	 */
	private function installFromGitHub( string $slug, string $url ): array {
		if ( '' === $url ) {
			return [ 'success' => false, 'message' => sprintf( 'GitHub URL required for %s.', $slug ) ];
		}

		$upgrader = new \Plugin_Upgrader( new \Automatic_Upgrader_Skin() );
		$result   = $upgrader->install( $url );

		if ( is_wp_error( $result ) ) {
			return [ 'success' => false, 'message' => sprintf( 'GitHub install failed for %s: %s', $slug, $result->get_error_message() ) ];
		}

		if ( ! $result ) {
			return [ 'success' => false, 'message' => sprintf( 'GitHub install failed for %s (unknown error).', $slug ) ];
		}

		return [ 'success' => true, 'message' => sprintf( 'Installed %s from GitHub.', $slug ) ];
	}

	/**
	 * Install a plugin from a direct URL.
	 *
	 * @param string $url Direct download URL.
	 * @return array{success: bool, message: string}
	 */
	private function installFromUrl( string $url ): array {
		if ( '' === $url ) {
			return [ 'success' => false, 'message' => 'Download URL required.' ];
		}

		$upgrader = new \Plugin_Upgrader( new \Automatic_Upgrader_Skin() );
		$result   = $upgrader->install( $url );

		if ( is_wp_error( $result ) ) {
			return [ 'success' => false, 'message' => 'Install from URL failed: ' . $result->get_error_message() ];
		}

		if ( ! $result ) {
			return [ 'success' => false, 'message' => 'Install from URL failed (unknown error).' ];
		}

		return [ 'success' => true, 'message' => 'Installed plugin from URL.' ];
	}

	/**
	 * Install a local plugin from a path.
	 *
	 * @param string $slug Plugin slug.
	 * @param string $path Local file path.
	 * @return array{success: bool, message: string}
	 */
	private function installLocal( string $slug, string $path ): array {
		if ( '' === $path ) {
			// Try to find it in wp-content/plugins/{slug}.
			$localPath = WP_PLUGIN_DIR . '/' . $slug;
			if ( is_dir( $localPath ) ) {
				return [ 'success' => true, 'message' => sprintf( 'Local plugin %s already at %s.', $slug, $localPath ) ];
			}
			return [ 'success' => false, 'message' => sprintf( 'Local path not specified and not found for %s.', $slug ) ];
		}

		if ( ! file_exists( $path ) ) {
			return [ 'success' => false, 'message' => sprintf( 'Local plugin file not found: %s', $path ) ];
		}

		// Copy to plugins directory.
		$dest = WP_PLUGIN_DIR . '/' . basename( $path );
		if ( is_dir( $path ) ) {
			$this->copyDirectory( $path, $dest );
		} else {
			copy( $path, $dest );
		}

		return [ 'success' => true, 'message' => sprintf( 'Installed local plugin %s.', $slug ) ];
	}

	/**
	 * Get the main plugin file path for a slug.
	 *
	 * @param string $slug Plugin slug.
	 * @return string|null
	 */
	private function getPluginFile( string $slug ): ?string {
		$plugins = get_plugins();
		foreach ( $plugins as $file => $data ) {
			if ( str_starts_with( $file, $slug . '/' ) || str_starts_with( $file, $slug . '.' ) ) {
				return $file;
			}
		}
		return null;
	}

	/**
	 * Recursively copy a directory.
	 *
	 * @param string $source Source directory.
	 * @param string $dest   Destination directory.
	 */
	private function copyDirectory( string $source, string $dest ): void {
		if ( ! is_dir( $dest ) ) {
			mkdir( $dest, 0755, true );
		}

		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $source, \RecursiveDirectoryIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::SELF_FIRST
		);

		foreach ( $iterator as $item ) {
			$target = $dest . '/' . $iterator->getSubPathname();
			if ( $item->isDir() ) {
				if ( ! is_dir( $target ) ) {
					mkdir( $target, 0755, true );
				}
			} else {
				copy( $item, $target );
			}
		}
	}
}
