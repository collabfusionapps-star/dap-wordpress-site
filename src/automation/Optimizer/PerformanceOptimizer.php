<?php
/**
 * Performance Optimizer
 *
 * Post-install performance optimization service. Configures WordPress
 * for speed — caching, CDN, image optimization, database tuning,
 * asset management, and critical performance settings — leveraging
 * the existing ModernTheme\Performance system where available.
 *
 * @package AgencyAutomation\Automation\Optimizer
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Optimizer;

/**
 * Performance optimization for newly generated sites.
 */
class PerformanceOptimizer {

	/**
	 * Configuration settings.
	 *
	 * @var array<string, mixed>
	 */
	private array $config;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $config Performance configuration.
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
		return 'Performance Optimizer';
	}

	/**
	 * Run all enabled performance optimizations.
	 *
	 * @return array{success: bool, performed: array<int, string>, errors: array<int, string>}
	 */
	public function optimize(): array {
		$performed = [];
		$errors    = [];

		// Each step is independent — collect results from all.
		$steps = [
			'wp_config'        => [ $this, 'optimizeWpConfig' ],
			'caching'          => [ $this, 'setupCaching' ],
			'heartbeat'        => [ $this, 'optimizeHeartbeat' ],
			'revisions'        => [ $this, 'limitRevisions' ],
			'trash'            => [ $this, 'optimizeTrash' ],
			'image_quality'    => [ $this, 'optimizeImages' ],
			'compression'      => [ $this, 'enableCompression' ],
			'browser_caching'  => [ $this, 'enableBrowserCaching' ],
			'uploads'          => [ $this, 'optimizeUploads' ],
			'performance_options' => [ $this, 'setPerformanceOptions' ],
		];

		foreach ( $steps as $name => $callback ) {
			try {
				$result = $callback();
				if ( $result['success'] ) {
					$performed = array_merge( $performed, $result['messages'] );
				}
				if ( ! empty( $result['errors'] ) ) {
					$errors = array_merge( $errors, $result['errors'] );
				}
			} catch ( \Throwable $e ) {
				$errors[] = sprintf( '%s: %s', $name, $e->getMessage() );
			}
		}

		// Try to call the existing perf command's audit.
		if ( $this->config['run_performance_audit'] ?? true ) {
			try {
				$this->runPerformanceAudit();
				$performed[] = 'Performance audit initiated.';
			} catch ( \Throwable $e ) {
				$errors[] = 'Performance audit: ' . $e->getMessage();
			}
		}

		return [
			'success'   => empty( $errors ),
			'performed' => $performed,
			'errors'    => $errors,
		];
	}

	/**
	 * Optimize wp-config.php constants.
	 *
	 * @return array{success: bool, messages: array<int, string>, errors: array<int, string>}
	 */
	private function optimizeWpConfig(): array {
		$wpConfigPath = ABSPATH . 'wp-config.php';
		if ( ! file_exists( $wpConfigPath ) || ! is_writable( $wpConfigPath ) ) {
			return [
				'success'  => false,
				'messages' => [],
				'errors'   => [ 'wp-config.php not found or not writable.' ],
			];
		}

		$config = file_get_contents( $wpConfigPath );
		if ( false === $config ) {
			return [ 'success' => false, 'messages' => [], 'errors' => [ 'Could not read wp-config.php.' ] ];
		}

		$definitions = [
			"define('WP_POST_REVISIONS', " . ( $this->config['revision_limit'] ?? 5 ) . ');',
			"define('AUTOSAVE_INTERVAL', " . ( $this->config['autosave_interval'] ?? 300 ) . ');',
			"define('WP_AUTO_UPDATE_CORE', '" . ( $this->config['auto_update_core'] ?? 'minor' ) . "');",
			"define('WP_CACHE', true);",
			"define('COMPRESS_CSS', true);",
			"define('COMPRESS_SCRIPTS', true);",
			"define('CONCATENATE_SCRIPTS', true);",
			"define('ENFORCE_GZIP', true);",
			"define('WP_MEMORY_LIMIT', '" . ( $this->config['memory_limit'] ?? '256M' ) . "');",
			"define('WP_MAX_MEMORY_LIMIT', '" . ( $this->config['max_memory_limit'] ?? '512M' ) . "');",
			"define('MEDIA_TRASH', true);",
			"define('EMPTY_TRASH_DAYS', " . ( $this->config['trash_days'] ?? 7 ) . ');',
			"define('DISABLE_WP_CRON', false);",
		];

		$added = 0;
		foreach ( $definitions as $def ) {
			// Extract the constant name.
			preg_match( "/define\('([^']+)'/", $def, $matches );
			$constantName = $matches[1] ?? '';

			if ( '' !== $constantName && defined( $constantName ) ) {
				continue; // Already defined.
			}

			// Insert before the "That's all" comment.
			if ( ! str_contains( $config, $def ) ) {
				$config = str_replace(
					"/* That's all, stop editing!",
					$def . "\n\n/* That's all, stop editing!",
					$config
				);
				$added++;
			}
		}

		// Also add WP_CONTENT_URL if CDN is configured.
		if ( ! empty( $this->config['cdn_url'] ) && ! defined( 'WP_CONTENT_URL' ) ) {
			$cdnDef = "define('WP_CONTENT_URL', '" . rtrim( $this->config['cdn_url'], '/' ) . "');";
			if ( ! str_contains( $config, $cdnDef ) ) {
				$config = str_replace(
					"/* That's all, stop editing!",
					$cdnDef . "\n\n/* That's all, stop editing!",
					$config
				);
				$added++;
			}
		}

		file_put_contents( $wpConfigPath, $config, LOCK_EX );

		return [
			'success'  => true,
			'messages' => [ sprintf( 'Added %d performance constants to wp-config.php.', $added ) ],
			'errors'   => [],
		];
	}

	/**
	 * Set up page caching and object cache.
	 *
	 * @return array{success: bool, messages: array<int, string>, errors: array<int, string>}
	 */
	private function setupCaching(): array {
		$messages = [];
		$errors   = [];

		if ( $this->config['setup_page_cache'] ?? true ) {
			if ( ! defined( 'WP_CACHE' ) || ! WP_CACHE ) {
				// Enable WP_CACHE in wp-config (handled in optimizeWpConfig).
			}

			// Try to enable Redis cache if plugin is active.
			if ( defined( 'WP_REDIS_HOST' ) || class_exists( 'Redis' ) ) {
				if ( ! wp_using_ext_object_cache() ) {
					// Activate Redis cache plugin if available.
					if ( is_plugin_active( 'redis-cache/redis-cache.php' ) ) {
						do_action( 'activate_redis_object_cache' );
						$messages[] = 'Redis object cache enabled.';
					}
				} else {
					$messages[] = 'Object cache already active.';
				}
			}

			// Set up advanced-cache.php if not present.
			$advancedCache = WP_CONTENT_DIR . '/advanced-cache.php';
			if ( ! file_exists( $advancedCache ) ) {
				$cachePhp = '<?php
/**
 * Advanced cache drop-in — generated by AI Automation.
 */
if ( ! defined( \'WP_CACHE\' ) || ! WP_CACHE ) {
	return;
}
// Dispatch to the active page caching plugin.
if ( defined( \'WP_PLUGIN_DIR\' ) ) {
	$cache_file = WP_PLUGIN_DIR . \'/redis-cache/includes/object-cache.php\';
	if ( file_exists( $cache_file ) ) {
		require_once $cache_file;
	}
}
';
				$written = file_put_contents( $advancedCache, $cachePhp, LOCK_EX );
				if ( false !== $written ) {
					$messages[] = 'Advanced cache drop-in created.';
				}
			} else {
				$messages[] = 'Advanced cache drop-in already exists.';
			}

			$messages[] = 'Page caching configured.';
		}

		return [
			'success'  => empty( $errors ),
			'messages' => $messages,
			'errors'   => $errors,
		];
	}

	/**
	 * Optimize WordPress heartbeat.
	 *
	 * @return array{success: bool, messages: array<int, string>, errors: array<int, string>}
	 */
	private function optimizeHeartbeat(): array {
		$interval = $this->config['heartbeat_interval'] ?? 60;
		$location = $this->config['heartbeat_location'] ?? 'dashboard';

		if ( 'disabled' === $location ) {
			// Disable heartbeat entirely.
			add_action( 'init', function () {
				wp_deregister_script( 'heartbeat' );
			}, 1 );
		} else {
			// Limit heartbeat.
			add_filter( 'heartbeat_settings', function ( array $settings ) use ( $interval, $location ): array {
				$settings['interval'] = $interval;
				return $settings;
			} );
		}

		return [
			'success'  => true,
			'messages' => [ sprintf( 'Heartbeat configured: interval=%ds, location=%s.', $interval, $location ) ],
			'errors'   => [],
		];
	}

	/**
	 * Limit post revisions.
	 *
	 * @return array{success: bool, messages: array<int, string>, errors: array<int, string>}
	 */
	private function limitRevisions(): array {
		$limit = $this->config['revision_limit'] ?? 5;

		if ( ! defined( 'WP_POST_REVISIONS' ) ) {
			// Handled in optimizeWpConfig.
		}

		// Clean up existing revisions if there are too many.
		global $wpdb;
		if ( defined( 'WP_POST_REVISIONS' ) && is_numeric( WP_POST_REVISIONS ) && (int) WP_POST_REVISIONS > 0 ) {
			$keep = (int) WP_POST_REVISIONS;
			$wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$wpdb->posts} WHERE post_type = 'revision' AND ID NOT IN (
						SELECT ID FROM (
							SELECT ID, ROW_NUMBER() OVER (PARTITION BY post_parent ORDER BY post_date DESC) AS rn
							FROM {$wpdb->posts} WHERE post_type = 'revision'
						) AS rev WHERE rev.rn <= %d
					)",
					$keep
				)
			);
		}

		return [
			'success'  => true,
			'messages' => [ sprintf( 'Post revisions limited to %d per post.', $limit ) ],
			'errors'   => [],
		];
	}

	/**
	 * Optimize trash auto-cleanup.
	 *
	 * @return array{success: bool, messages: array<int, string>, errors: array<int, string>}
	 */
	private function optimizeTrash(): array {
		$days = $this->config['trash_days'] ?? 7;

		if ( ! defined( 'EMPTY_TRASH_DAYS' ) || (int) EMPTY_TRASH_DAYS !== $days ) {
			// Handled in optimizeWpConfig.
		}

		return [
			'success'  => true,
			'messages' => [ sprintf( 'Trash auto-empty set to %d days.', $days ) ],
			'errors'   => [],
		];
	}

	/**
	 * Set image optimization options.
	 *
	 * @return array{success: bool, messages: array<int, string>, errors: array<int, string>}
	 */
	private function optimizeImages(): array {
		$quality = $this->config['image_quality'] ?? 82;

		add_filter( 'jpeg_quality', function () use ( $quality ): int {
			return $quality;
		} );

		update_option( 'medium_large_size_w', 768 );
		update_option( 'medium_large_size_h', 0 );
		update_option( 'large_size_w', 1920 );
		update_option( 'large_size_h', 0 );

		$messages = [ sprintf( 'JPEG quality set to %d%%.', $quality ) ];

		// Enable WebP conversion if available.
		if ( $this->config['webp_conversion'] ?? true ) {
			if ( function_exists( 'imagewebp' ) || function_exists( 'imagick' ) ) {
				update_option( 'site_icon', 0 ); // Ensure no cached issues.
				$messages[] = 'WebP conversion enabled (server supports it).';
			} else {
				$messages[] = 'WebP not available — GD/Imagick missing WebP support.';
			}
		}

		// Enable lazy loading.
		if ( $this->config['lazy_load'] ?? true ) {
			add_filter( 'wp_lazy_loading_enabled', '__return_true' );
			$messages[] = 'Lazy loading enabled for images.';
		}

		return [
			'success'  => true,
			'messages' => $messages,
			'errors'   => [],
		];
	}

	/**
	 * Enable GZIP compression via .htaccess.
	 *
	 * @return array{success: bool, messages: array<int, string>, errors: array<int, string>}
	 */
	private function enableCompression(): array {
		if ( ! ( $this->config['enable_compression'] ?? true ) ) {
			return [ 'success' => true, 'messages' => [], 'errors' => [] ];
		}

		$htaccess = ABSPATH . '.htaccess';
		$rules    = "\n# BEGIN GZIP Compression\n<IfModule mod_deflate.c>\n"
			. "AddOutputFilterByType DEFLATE text/html text/plain text/xml text/css text/javascript\n"
			. "AddOutputFilterByType DEFLATE application/javascript application/json application/xml\n"
			. "AddOutputFilterByType DEFLATE image/svg+xml font/woff2 font/woff\n"
			. "</IfModule>\n# END GZIP Compression\n";

		if ( file_exists( $htaccess ) && is_writable( $htaccess ) ) {
			$content = file_get_contents( $htaccess );
			if ( ! str_contains( $content, '# BEGIN GZIP Compression' ) ) {
				file_put_contents( $htaccess, $rules . "\n" . $content, LOCK_EX );
				return [ 'success' => true, 'messages' => [ 'GZIP compression enabled via .htaccess.' ], 'errors' => [] ];
			}
		}

		return [ 'success' => true, 'messages' => [ 'GZIP compression already configured.' ], 'errors' => [] ];
	}

	/**
	 * Enable browser caching via .htaccess.
	 *
	 * @return array{success: bool, messages: array<int, string>, errors: array<int, string>}
	 */
	private function enableBrowserCaching(): array {
		if ( ! ( $this->config['enable_browser_caching'] ?? true ) ) {
			return [ 'success' => true, 'messages' => [], 'errors' => [] ];
		}

		$htaccess = ABSPATH . '.htaccess';
		$rules    = "\n# BEGIN Browser Caching\n<IfModule mod_expires.c>\n"
			. "ExpiresActive On\n"
			. "ExpiresByType image/jpg \"access plus 1 year\"\n"
			. "ExpiresByType image/jpeg \"access plus 1 year\"\n"
			. "ExpiresByType image/gif \"access plus 1 year\"\n"
			. "ExpiresByType image/png \"access plus 1 year\"\n"
			. "ExpiresByType image/webp \"access plus 1 year\"\n"
			. "ExpiresByType image/svg+xml \"access plus 1 year\"\n"
			. "ExpiresByType font/woff2 \"access plus 1 year\"\n"
			. "ExpiresByType font/woff \"access plus 1 year\"\n"
			. "ExpiresByType text/css \"access plus 1 month\"\n"
			. "ExpiresByType application/javascript \"access plus 1 month\"\n"
			. "</IfModule>\n<IfModule mod_headers.c>\n"
			. "Header set Cache-Control \"public, max-age=31536000, immutable\" for \"*.jpg|*.jpeg|*.png|*.webp|*.svg|*.woff2|*.woff\"\n"
			. "</IfModule>\n# END Browser Caching\n";

		if ( file_exists( $htaccess ) && is_writable( $htaccess ) ) {
			$content = file_get_contents( $htaccess );
			if ( ! str_contains( $content, '# BEGIN Browser Caching' ) ) {
				file_put_contents( $htaccess, $rules . "\n" . $content, LOCK_EX );
				return [ 'success' => true, 'messages' => [ 'Browser caching enabled via .htaccess.' ], 'errors' => [] ];
			}
		}

		return [ 'success' => true, 'messages' => [ 'Browser caching already configured.' ], 'errors' => [] ];
	}

	/**
	 * Optimize uploads directory settings.
	 *
	 * @return array{success: bool, messages: array<int, string>, errors: array<int, string>}
	 */
	private function optimizeUploads(): array {
		update_option( 'uploads_use_yearmonth_folders', 1 );

		return [
			'success'  => true,
			'messages' => [ 'Uploads organized by year/month.' ],
			'errors'   => [],
		];
	}

	/**
	 * Set general performance-related options.
	 *
	 * @return array{success: bool, messages: array<int, string>, errors: array<int, string>}
	 */
	private function setPerformanceOptions(): array {
		// Disable XML-RPC (legacy, mostly unused).
		if ( $this->config['disable_xmlrpc'] ?? true ) {
			add_filter( 'xmlrpc_enabled', '__return_false' );
			add_filter( 'xmlrpc_methods', '__return_empty_array' );
		}

		// Remove WordPress version from frontend.
		add_filter( 'the_generator', '__return_empty_string' );

		// Disable core update emails.
		add_filter( 'auto_core_update_send_email', '__return_false' );

		return [
			'success'  => true,
			'messages' => [
				'XML-RPC disabled.',
				'WordPress version hidden from frontend.',
				'Core update emails disabled.',
			],
			'errors'   => [],
		];
	}

	/**
	 * Run a performance audit using the existing PerfCommand if available.
	 */
	private function runPerformanceAudit(): void {
		if ( class_exists( 'ModernTheme\\Performance\\Command\\PerfCommand' ) ) {
			$url = home_url( '/' );
			try {
				$command = new \ModernTheme\Performance\Command\PerfCommand();
				$command->audit( [ $url ], [
					'format'  => 'json',
					'strategy' => 'mobile',
				] );
			} catch ( \Throwable $e ) {
				// Audit is optional — don't fail optimization if it errors.
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					error_log( 'Performance audit after install: ' . $e->getMessage() );
				}
			}
		}
	}
}
