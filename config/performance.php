<?php
/**
 * Performance Optimization Configuration
 *
 * Central configuration for the performance audit and optimization system.
 * Modify these values to match your environment and requirements.
 *
 * @package ModernTheme\Performance
 * @since   1.0.0
 */

declare(strict_types=1);

/**
 * Configuration array.
 *
 * @return array<string, mixed>
 */
return [

	/*
	|--------------------------------------------------------------------------
	| PageSpeed Insights API
	|--------------------------------------------------------------------------
	|
	| Google PageSpeed Insights API v5 configuration. An API key is optional
	| but recommended to increase the daily quota from ~200 to ~25,000 requests.
	|
	| Get an API key: https://developers.google.com/speed/docs/insights/v5/get-started
	|
	| 'api_key' — Your Google API key (leave empty for anonymous usage).
	| 'timeout' — HTTP request timeout in seconds.
	|
	*/
	'pagespeed' => [
		'api_key' => '',
		'timeout' => 30,
	],

	/*
	|--------------------------------------------------------------------------
	| Database Analysis
	|--------------------------------------------------------------------------
	|
	| Thresholds that trigger database optimization recommendations.
	|
	| 'autoload_threshold'  — Autoloaded options total size in bytes before
	|                          we recommend cleanup. Default 524288 (512 KB).
	| 'transient_threshold' — Number of transients before cleanup is advised.
	| 'revision_threshold'  — Average revisions per post before we recommend
	|                          limiting them.
	|
	*/
	'database' => [
		'autoload_threshold'  => 524288,
		'transient_threshold' => 500,
		'revision_threshold'  => 10,
	],

	/*
	|--------------------------------------------------------------------------
	| Image Optimization
	|--------------------------------------------------------------------------
	|
	| Thresholds for detecting oversized or unoptimized images.
	|
	| 'max_width'     — Maximum recommended image width in pixels.
	| 'max_height'    — Maximum recommended image height in pixels.
	| 'max_file_size' — Maximum recommended file size in bytes (300 KB default).
	|
	*/
	'images' => [
		'max_width'     => 2560,
		'max_height'    => 2560,
		'max_file_size' => 307200,
	],

	/*
	|--------------------------------------------------------------------------
	| Reporting
	|--------------------------------------------------------------------------
	|
	| Report generation settings.
	|
	| 'default_format' — Default output format: 'table', 'json', or 'html'.
	| 'history_limit'  — Maximum number of historical snapshots to retain per URL.
	|
	*/
	'reporting' => [
		'default_format' => 'table',
		'history_limit'  => 90,
	],

	/*
	|--------------------------------------------------------------------------
	| Cache Warming
	|--------------------------------------------------------------------------
	|
	| Default settings for the cache warmer.
	|
	| 'concurrency' – Number of simultaneous URL requests.
	| 'timeout'     – Per-request timeout in seconds.
	| 'max_urls'    – Maximum URLs to warm in auto-discover mode.
	|
	*/
	'warmup' => [
		'concurrency' => 5,
		'timeout'     => 10,
		'max_urls'    => 100,
	],

	/*
	|--------------------------------------------------------------------------
	| Monitoring
	|--------------------------------------------------------------------------
	|
	| Monitoring dashboard settings.
	|
	| 'metric_prefix' — Option key prefix for stored metrics.
	| 'trend_days'    — Number of days of historical data to display.
	|
	*/
	'monitoring' => [
		'metric_prefix' => 'perf_metrics_',
		'trend_days'    => 30,
	],
];
