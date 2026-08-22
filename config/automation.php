<?php
/**
 * Automation Module Configuration
 *
 * Central configuration for the site generation, provisioning, and deployment
 * automation system. All environment-sensitive values use wp_get_environment_type()
 * or constant fallbacks for multi-environment safety.
 *
 * @package AgencyAutomation\Automation
 * @since   1.0.0
 */

declare(strict_types=1);

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Environment type short-circuit for local dev.
 * Production values are loaded from constants or env vars.
 */
$env = wp_get_environment_type(); // local, development, staging, production

return [

	/*
	 * CloudPanel API configuration.
	 * Used by the CloudPanel provisioner to create sites, databases, and vhosts.
	 */
	'cloudpanel' => [
		'api_url'     => defined( 'CLOUDPANEL_API_URL' ) ? CLOUDPANEL_API_URL : ( getenv( 'CLOUDPANEL_API_URL' ) ?: '' ),
		'api_key'     => defined( 'CLOUDPANEL_API_KEY' ) ? CLOUDPANEL_API_KEY : ( getenv( 'CLOUDPANEL_API_KEY' ) ?: '' ),
		'api_timeout' => 60,
		'server_ip'   => defined( 'CLOUDPANEL_SERVER_IP' ) ? CLOUDPANEL_SERVER_IP : ( getenv( 'CLOUDPANEL_SERVER_IP' ) ?: '' ),
	],

	/*
	 * Default WordPress configuration applied to every new site.
	 */
	'wordpress' => [
		'version'            => 'latest',
		'locale'             => get_locale(),
		'admin_user'         => defined( 'WP_AUTO_ADMIN_USER' ) ? WP_AUTO_ADMIN_USER : 'admin',
		'admin_email'        => defined( 'WP_AUTO_ADMIN_EMAIL' ) ? WP_AUTO_ADMIN_EMAIL : ( getenv( 'WP_AUTO_ADMIN_EMAIL' ) ?: 'admin@example.com' ),
		'table_prefix'       => 'wp_',
		'plugins'            => [
			'always_install' => [
				'wordpress-seo',
				'limit-login-attempts-reloaded',
				'redis-cache',
				'wp-mail-smtp',
				'akismet',
				'sucuri-scanner',
			],
			'by_blueprint'   => true, // Blueprints define additional plugins.
		],
		'theme'              => 'modern-wordpress-theme',
		'initial_permalink'  => '/%postname%/',
		'default_category'   => 'Uncategorized',
		'default_tag'        => 'General',
		'date_format'        => 'F j, Y',
		'time_format'        => 'g:i a',
		'timezone'           => 'UTC',
		'blogdescription'    => 'Just another WordPress site', // Overridden by blueprints.
	],

	/*
	 * Server provisioning defaults.
	 */
	'provisioning' => [
		'os'                    => 'ubuntu-22-04',
		'php_version'           => '8.2',
		'mysql_version'         => '8.0',
		'ssl_provider'          => 'letsencrypt',
		'ssl_email'             => defined( 'SSL_EMAIL' ) ? SSL_EMAIL : ( getenv( 'SSL_EMAIL' ) ?: 'admin@example.com' ),
		'firewall_rules'        => [
			'ssh',
			'http',
			'https',
			'mysql' => [
				'enabled' => false,
				'source'  => '', // Empty = no external MySQL access.
			],
		],
		'opcache_memory'        => 256,        // MB
		'opcache_max_files'     => 10000,
		'realpath_cache_ttl'    => 3600,
		'upload_max_filesize'   => '128M',
		'post_max_size'         => '128M',
		'max_execution_time'    => 300,
		'memory_limit'          => '256M',
		'max_input_vars'        => 5000,
		'redis_max_memory'      => '256mb',
		'nginx_client_max_body' => '128M',
	],

	/*
	 * Content generation defaults.
	 * These are used by the content generators when creating pages and posts.
	 */
	'content' => [
		'default_lorem'        => true,   // Fallback when no AI provider configured.
		'featured_image_size'  => [1200, 628],
		'image_placeholder'    => 'https://placehold.co/1200x628/EEE/999?text=%s',
		'post_generation_delay' => 500,   // ms between post creations.
		'max_pages_per_site'   => 50,
		'max_posts_per_site'   => 200,
		'excerpt_length'       => 160,
	],

	/*
	 * Post-install optimization settings.
	 */
	'optimization' => [
		'run_performance_audit'       => true,
		'run_security_harden'         => true,
		'setup_page_cache'            => true,
		'setup_object_cache'          => true,
		'enable_compression'          => true,
		'enable_browser_caching'      => true,
		'disable_xmlrpc'              => true,
		'disable_file_editor'         => true,
		'disable_core_updates_email'  => true,
		'remove_wp_version'           => true,
		'auto_update_core'            => 'minor',
		'auto_update_plugins'         => false,
		'auto_update_themes'          => false,
		'heartbeat_interval'          => 60,
		'heartbeat_location'          => 'dashboard', // dashboard, frontend, or disabled.
		'revision_limit'              => 5,
		'trash_days'                  => 7,
		'autosave_interval'           => 300,
		'image_quality'               => 82,          // JPEG quality %
		'webp_conversion'             => true,
		'lazy_load'                   => true,
		'cdn_url'                     => defined( 'CDN_URL' ) ? CDN_URL : ( getenv( 'CDN_URL' ) ?: '' ),
		'cloudflare_email'            => defined( 'CLOUDFLARE_EMAIL' ) ? CLOUDFLARE_EMAIL : ( getenv( 'CLOUDFLARE_EMAIL' ) ?: '' ),
		'cloudflare_api_key'          => defined( 'CLOUDFLARE_API_KEY' ) ? CLOUDFLARE_API_KEY : ( getenv( 'CLOUDFLARE_API_KEY' ) ?: '' ),
	],

	/*
	 * Monitoring and alerting configuration.
	 */
	'monitoring' => [
		'new_relic_app_name'  => defined( 'NEW_RELIC_APP_NAME' ) ? NEW_RELIC_APP_NAME : ( getenv( 'NEW_RELIC_APP_NAME' ) ?: '' ),
		'new_relic_license'   => defined( 'NEW_RELIC_LICENSE_KEY' ) ? NEW_RELIC_LICENSE_KEY : ( getenv( 'NEW_RELIC_LICENSE_KEY' ) ?: '' ),
		'sentry_dsn'          => defined( 'SENTRY_DSN' ) ? SENTRY_DSN : ( getenv( 'SENTRY_DSN' ) ?: '' ),
		'slack_webhook'       => defined( 'SLACK_WEBHOOK_URL' ) ? SLACK_WEBHOOK_URL : ( getenv( 'SLACK_WEBHOOK_URL' ) ?: '' ),
		'enable_uptime_check' => true,
		'uptime_interval'     => 300, // seconds
		'alert_email'         => defined( 'ALERT_EMAIL' ) ? ALERT_EMAIL : ( getenv( 'ALERT_EMAIL' ) ?: '' ),
	],

	/*
	 * Backup defaults.
	 */
	'backup' => [
		's3_bucket'           => defined( 'BACKUP_S3_BUCKET' ) ? BACKUP_S3_BUCKET : ( getenv( 'BACKUP_S3_BUCKET' ) ?: '' ),
		's3_region'           => defined( 'BACKUP_S3_REGION' ) ? BACKUP_S3_REGION : ( getenv( 'BACKUP_S3_REGION' ) ?: 'us-east-1' ),
		's3_access_key'       => defined( 'BACKUP_S3_ACCESS_KEY' ) ? BACKUP_S3_ACCESS_KEY : ( getenv( 'BACKUP_S3_ACCESS_KEY' ) ?: '' ),
		's3_secret_key'       => defined( 'BACKUP_S3_SECRET_KEY' ) ? BACKUP_S3_SECRET_KEY : ( getenv( 'BACKUP_S3_SECRET_KEY' ) ?: '' ),
		'retention_daily'     => 7,
		'retention_weekly'    => 4,
		'retention_monthly'   => 3,
		'schedule'            => 'daily',     // daily, hourly, or custom cron expression.
	],

	/*
	 * Google Cloud Platform / Cloud Run configuration.
	 * Used by GcpProvisioner (wp ai gcp-deploy) to deploy containerized
	 * services and optionally attach a Cloud SQL instance.
	 */
	'gcp' => [
		'project_id'                 => defined( 'GCP_PROJECT_ID' ) ? GCP_PROJECT_ID : ( getenv( 'GCP_PROJECT_ID' ) ?: '' ),
		'region'                     => defined( 'GCP_REGION' ) ? GCP_REGION : ( getenv( 'GCP_REGION' ) ?: 'us-central1' ),
		'service_account_email'      => defined( 'GCP_SERVICE_ACCOUNT_EMAIL' ) ? GCP_SERVICE_ACCOUNT_EMAIL : ( getenv( 'GCP_SERVICE_ACCOUNT_EMAIL' ) ?: '' ),
		'service_account_private_key' => defined( 'GCP_SERVICE_ACCOUNT_PRIVATE_KEY' ) ? GCP_SERVICE_ACCOUNT_PRIVATE_KEY : ( getenv( 'GCP_SERVICE_ACCOUNT_PRIVATE_KEY' ) ?: '' ),
		'cloud_sql_instance'         => defined( 'GCP_CLOUD_SQL_INSTANCE' ) ? GCP_CLOUD_SQL_INSTANCE : ( getenv( 'GCP_CLOUD_SQL_INSTANCE' ) ?: '' ),
	],

	/*
	 * CRM / analytics middleware connectors. Each connector implements
	 * MiddlewareConnectorInterface and is dispatched from bootstrap.php's
	 * ai_dispatch_middleware_event() on site-generation and uptime events.
	 */
	'middleware' => [
		'hubspot' => [
			'webhook_url' => defined( 'HUBSPOT_WEBHOOK_URL' ) ? HUBSPOT_WEBHOOK_URL : ( getenv( 'HUBSPOT_WEBHOOK_URL' ) ?: '' ),
			'api_key'     => defined( 'HUBSPOT_API_KEY' ) ? HUBSPOT_API_KEY : ( getenv( 'HUBSPOT_API_KEY' ) ?: '' ),
		],
		'ga4' => [
			'measurement_id' => defined( 'GA4_MEASUREMENT_ID' ) ? GA4_MEASUREMENT_ID : ( getenv( 'GA4_MEASUREMENT_ID' ) ?: '' ),
			'api_secret'     => defined( 'GA4_API_SECRET' ) ? GA4_API_SECRET : ( getenv( 'GA4_API_SECRET' ) ?: '' ),
		],
	],

];
