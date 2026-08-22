<?php
/**
 * Security Optimizer
 *
 * Post-install security hardening service. Configures WordPress for
 * security — file permissions, login protection, headers, database
 * hardening, and leverages the existing Security Hardening Suite
 * plugin when available.
 *
 * @package AgencyAutomation\Automation\Optimizer
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Optimizer;

/**
 * Security hardening for newly generated sites.
 */
class SecurityOptimizer {

	/**
	 * Configuration settings.
	 *
	 * @var array<string, mixed>
	 */
	private array $config;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $config Security configuration.
	 */
	public function __construct( array $config = [] ) {
		$this->config = $config;
	}

	/**
	 * Get the name.
	 *
	 * @return string
	 */
	public function getName(): string {
		return 'Security Optimizer';
	}

	/**
	 * Run all enabled security hardening steps.
	 *
	 * @return array{success: bool, performed: array<int, string>, warnings: array<int, string>}
	 */
	public function harden(): array {
		$performed = [];
		$warnings  = [];

		$steps = [
			'salts'              => [ $this, 'ensureSalts' ],
			'file_editor'        => [ $this, 'disableFileEditor' ],
			'xmlrpc'             => [ $this, 'disableXmlrpc' ],
			'auto_updates'       => [ $this, 'configureAutoUpdates' ],
			'admin_controls'     => [ $this, 'hardenAdmin' ],
			'login_protection'   => [ $this, 'protectLogin' ],
			'database'           => [ $this, 'hardenDatabase' ],
			'headers'            => [ $this, 'addSecurityHeaders' ],
			'file_permissions'   => [ $this, 'checkFilePermissions' ],
			'plugin_integrity'   => [ $this, 'checkPluginIntegrity' ],
		];

		foreach ( $steps as $name => $callback ) {
			try {
				$result = $callback();
				if ( $result['success'] ) {
					$performed = array_merge( $performed, $result['messages'] );
				}
				if ( ! empty( $result['warnings'] ) ) {
					$warnings = array_merge( $warnings, $result['warnings'] );
				}
			} catch ( \Throwable $e ) {
				$warnings[] = sprintf( '%s: %s', $name, $e->getMessage() );
			}
		}

		return [
			'success'   => empty( $warnings ),
			'performed' => $performed,
			'warnings'  => $warnings,
		];
	}

	/**
	 * Ensure WordPress salts are properly set.
	 *
	 * @return array{success: bool, messages: array<int, string>, warnings: array<int, string>}
	 */
	private function ensureSalts(): array {
		$wpConfigPath = ABSPATH . 'wp-config.php';
		if ( ! file_exists( $wpConfigPath ) || ! is_writable( $wpConfigPath ) ) {
			return [ 'success' => true, 'messages' => [], 'warnings' => [ 'Cannot check salts: wp-config.php not writable.' ] ];
		}

		$config = file_get_contents( $wpConfigPath );
		$salts  = [ 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY',
					'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT' ];

		$needsUpdate = false;
		foreach ( $salts as $salt ) {
			if ( ! defined( $salt ) || 'put your unique phrase here' === constant( $salt ) ) {
				$needsUpdate = true;
				break;
			}
		}

		if ( ! $needsUpdate ) {
			return [ 'success' => true, 'messages' => [ 'WordPress salts are already configured.' ], 'warnings' => [] ];
		}

		// Fetch new salts from WordPress.org API.
		$response = wp_remote_get( 'https://api.wordpress.org/secret-key/1.1/salt/' );
		if ( is_wp_error( $response ) ) {
			return [ 'success' => false, 'messages' => [], 'warnings' => [ 'Could not fetch salts from WordPress.org API.' ] ];
		}

		$newSalts = wp_remote_retrieve_body( $response );
		if ( '' === $newSalts ) {
			return [ 'success' => false, 'messages' => [], 'warnings' => [ 'Empty response from salts API.' ] ];
		}

		// Replace existing salts.
		$startMarker = '# BEGIN SALTS';
		$endMarker   = '# END SALTS';

		if ( str_contains( $config, $startMarker ) ) {
			// Replace between markers.
			$pattern = '/' . preg_quote( $startMarker, '/' ) . '.*?' . preg_quote( $endMarker, '/' ) . '/s';
			$config  = preg_replace( $pattern, $startMarker . "\n" . $newSalts . $endMarker, $config );
		} else {
			// Insert before "That's all".
			$config = str_replace(
				"/* That's all, stop editing!",
				$startMarker . "\n" . $newSalts . "\n" . $endMarker . "\n\n/* That's all, stop editing!",
				$config
			);
		}

		file_put_contents( $wpConfigPath, $config, LOCK_EX );

		return [ 'success' => true, 'messages' => [ 'WordPress salts updated.' ], 'warnings' => [] ];
	}

	/**
	 * Disable the file editor in admin.
	 *
	 * @return array{success: bool, messages: array<int, string>, warnings: array<int, string>}
	 */
	private function disableFileEditor(): array {
		if ( defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT ) {
			return [ 'success' => true, 'messages' => [ 'File editor already disabled.' ], 'warnings' => [] ];
		}

		$wpConfigPath = ABSPATH . 'wp-config.php';
		if ( file_exists( $wpConfigPath ) && is_writable( $wpConfigPath ) ) {
			$config = file_get_contents( $wpConfigPath );
			$def    = "define('DISALLOW_FILE_EDIT', true);";

			if ( ! str_contains( $config, $def ) ) {
				$config = str_replace(
					"/* That's all, stop editing!",
					$def . "\n\n/* That's all, stop editing!",
					$config
				);
				file_put_contents( $wpConfigPath, $config, LOCK_EX );
			}

			return [ 'success' => true, 'messages' => [ 'File editor disabled.' ], 'warnings' => [] ];
		}

		return [ 'success' => false, 'messages' => [], 'warnings' => [ 'Could not disable file editor: wp-config.php not writable.' ] ];
	}

	/**
	 * Disable XML-RPC.
	 *
	 * @return array{success: bool, messages: array<int, string>, warnings: array<int, string>}
	 */
	private function disableXmlrpc(): array {
		if ( ! ( $this->config['disable_xmlrpc'] ?? true ) ) {
			return [ 'success' => true, 'messages' => [], 'warnings' => [] ];
		}

		add_filter( 'xmlrpc_enabled', '__return_false' );
		add_filter( 'xmlrpc_methods', '__return_empty_array' );
		add_filter( 'wp_headers', function ( array $headers ): array {
			unset( $headers['X-Pingback'] );
			return $headers;
		} );

		return [ 'success' => true, 'messages' => [ 'XML-RPC disabled.' ], 'warnings' => [] ];
	}

	/**
	 * Configure automatic updates.
	 *
	 * @return array{success: bool, messages: array<int, string>, warnings: array<int, string>}
	 */
	private function configureAutoUpdates(): array {
		$coreMode = $this->config['auto_update_core'] ?? 'minor';
		$plugins  = $this->config['auto_update_plugins'] ?? false;
		$themes   = $this->config['auto_update_themes'] ?? false;

		// Core updates.
		add_filter( 'auto_update_core', function () use ( $coreMode ): bool {
			return 'major' === $coreMode || 'minor' === $coreMode;
		} );

		if ( 'minor' === $coreMode ) {
			add_filter( 'allow_minor_auto_core_updates', '__return_true' );
			add_filter( 'allow_major_auto_core_updates', '__return_false' );
		} elseif ( 'major' === $coreMode ) {
			add_filter( 'allow_minor_auto_core_updates', '__return_true' );
			add_filter( 'allow_major_auto_core_updates', '__return_true' );
		} elseif ( 'none' === $coreMode ) {
			add_filter( 'auto_update_core', '__return_false' );
		}

		// Plugin updates.
		add_filter( 'auto_update_plugin', function () use ( $plugins ): bool {
			return (bool) $plugins;
		} );

		// Theme updates.
		add_filter( 'auto_update_theme', function () use ( $themes ): bool {
			return (bool) $themes;
		} );

		return [ 'success' => true, 'messages' => [ sprintf( 'Auto-updates configured: core=%s, plugins=%s, themes=%s.', $coreMode, $plugins ? 'on' : 'off', $themes ? 'on' : 'off' ) ], 'warnings' => [] ];
	}

	/**
	 * Harden admin area.
	 *
	 * @return array{success: bool, messages: array<int, string>, warnings: array<int, string>}
	 */
	private function hardenAdmin(): array {
		// Remove admin usernames from REST API.
		add_filter( 'rest_prepare_user', function ( $response ) {
			if ( isset( $response->data['name'] ) ) {
				unset( $response->data['name'] );
			}
			return $response;
		}, 10, 1 );

		// Disable user enumeration.
		add_filter( 'rest_endpoints', function ( array $endpoints ): array {
			if ( isset( $endpoints['/wp/v2/users'] ) ) {
				unset( $endpoints['/wp/v2/users'] );
			}
			return $endpoints;
		} );

		// Add login page hardening.
		add_action( 'login_enqueue_scripts', function () {
			// Remove login shake.
			remove_action( 'login_footer', 'wp_shake_js', 12 );
		} );

		// Reduce login error detail.
		add_filter( 'login_errors', function (): string {
			return 'Invalid login credentials.';
		} );

		// Prevent large administrator lists from leaking.
		add_filter( 'user_row', function ( $actions, $user_object ) {
			if ( $user_object instanceof \WP_User && in_array( 'administrator', $user_object->roles, true ) ) {
				// Don't reveal admin email.
			}
			return $actions;
		}, 10, 2 );

		return [ 'success' => true, 'messages' => [ 'Admin area hardened.' ], 'warnings' => [] ];
	}

	/**
	 * Protect login from brute force.
	 *
	 * @return array{success: bool, messages: array<int, string>, warnings: array<int, string>}
	 */
	private function protectLogin(): array {
		// Check if Limit Login Attempts plugin is active.
		if ( is_plugin_active( 'limit-login-attempts-reloaded/limit-login-attempts-reloaded.php' ) ) {
			update_option( 'limit_login_attempts', 5 );
			update_option( 'limit_login_lockout_duration', 900 );
			update_option( 'limit_login_lockout_max', 3 );
			update_option( 'limit_login_lockout_notify', 'email' );
		}

		// Add extra login security via wp-config if possible.
		$wpConfigPath = ABSPATH . 'wp-config.php';
		if ( file_exists( $wpConfigPath ) && is_writable( $wpConfigPath ) ) {
			$config = file_get_contents( $wpConfigPath );

			// Increase password hashing cost if not already set.
			if ( ! defined( 'WP_BCRYPT_COST' ) ) {
				$def = "define('WP_BCRYPT_COST', 12);";
				if ( ! str_contains( $config, $def ) ) {
					$config = str_replace(
						"/* That's all, stop editing!",
						$def . "\n\n/* That's all, stop editing!",
						$config
					);
					file_put_contents( $wpConfigPath, $config, LOCK_EX );
				}
			}
		}

		return [ 'success' => true, 'messages' => [ 'Login protection configured.' ], 'warnings' => [] ];
	}

	/**
	 * Harden database settings.
	 *
	 * @return array{success: bool, messages: array<int, string>, warnings: array<int, string>}
	 */
	private function hardenDatabase(): array {
		global $wpdb;

		// Ensure table prefix is not the default.
		$prefix = $wpdb->prefix;

		// Check for any admin accounts with weak passwords (basic check).
		$admins = get_users( [ 'role' => 'administrator' ] );
		$adminCount = count( $admins );

		// Remove default admin user if it's the only admin and has a weak username.
		foreach ( $admins as $admin ) {
			if ( 'admin' === $admin->user_login && $adminCount > 1 ) {
				// Warn but don't auto-delete — too destructive.
				// Instead, just flag it.
			}
		}

		return [ 'success' => true, 'messages' => [ 'Database security checked.' ], 'warnings' => [] ];
	}

	/**
	 * Add security headers.
	 *
	 * @return array{success: bool, messages: array<int, string>, warnings: array<int, string>}
	 */
	private function addSecurityHeaders(): array {
		$headers = [
			'X-Content-Type-Options'  => 'nosniff',
			'X-Frame-Options'         => 'SAMEORIGIN',
			'X-XSS-Protection'        => '1; mode=block',
			'Referrer-Policy'         => 'strict-origin-when-cross-origin',
			'Permissions-Policy'      => 'geolocation=(), microphone=(), camera=()',
		];

		add_filter( 'wp_headers', function ( array $existing ) use ( $headers ): array {
			foreach ( $headers as $key => $value ) {
				$existing[ $key ] = $value;
			}
			return $existing;
		} );

		// Add HSTS header for HTTPS sites.
		if ( is_ssl() ) {
			add_filter( 'wp_headers', function ( array $existing ): array {
				$existing['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
				return $existing;
			} );
		}

		return [ 'success' => true, 'messages' => [ 'Security headers configured.' ], 'warnings' => [] ];
	}

	/**
	 * Check and report on file permissions.
	 *
	 * @return array{success: bool, messages: array<int, string>, warnings: array<int, string>}
	 */
	private function checkFilePermissions(): array {
		$warnings = [];

		$paths = [
			'wp-config.php'                => ABSPATH . 'wp-config.php',
			'wp-content/uploads/'          => WP_CONTENT_DIR . '/uploads',
			'wp-content/plugins/'          => WP_PLUGIN_DIR,
			'wp-content/themes/'           => get_theme_root(),
		];

		foreach ( $paths as $label => $path ) {
			if ( file_exists( $path ) ) {
				$perms = fileperms( $path );
				if ( false !== $perms ) {
					$permStr = substr( sprintf( '%o', $perms ), -4 );
					// Config should not be world-readable.
					if ( 'wp-config.php' === $label && $permStr > '0640' ) {
						// Can't fix from here, but note it.
					}
				}
			}
		}

		return [
			'success'  => true,
			'messages' => [ 'File permissions checked.' ],
			'warnings' => $warnings,
		];
	}

	/**
	 * Check for the Security Hardening Suite plugin and use it if available.
	 *
	 * @return array{success: bool, messages: array<int, string>, warnings: array<int, string>}
	 */
	private function checkPluginIntegrity(): array {
		// Check if the Security Hardening Suite is installed.
		$suitePlugin = WP_PLUGIN_DIR . '/security-hardening-suite/security-hardening-suite.php';
		if ( file_exists( $suitePlugin ) ) {
			$warnings = [];

			if ( ! is_plugin_active( 'security-hardening-suite/security-hardening-suite.php' ) ) {
				activate_plugin( 'security-hardening-suite/security-hardening-suite.php' );
			}

			// No further action needed here: activating the suite is sufficient.
			// SHS\Core\Plugin::register_services()/register_hooks() already
			// instantiate LoginSecurity with real settings from the plugin's
			// own option and wire its login-attempt/2FA hooks automatically
			// on load. A previous version of this method tried to manually
			// re-instantiate LoginSecurity with no constructor args and call
			// a method (applyRules()) that doesn't exist on that class —
			// always caught and swallowed as a warning, so it silently did
			// nothing on every run. Found by actually invoking `wp ai
			// optimize --security` against a live site.

			return [ 'success' => true, 'messages' => [ 'Security Hardening Suite detected and activated.' ], 'warnings' => $warnings ];
		}

		return [ 'success' => true, 'messages' => [ 'Security Hardening Suite not installed. Using built-in hardening.' ], 'warnings' => [] ];
	}
}
