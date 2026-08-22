<?php
/**
 * Asset Service
 *
 * Analyzes frontend assets (CSS and JavaScript) for render-blocking
 * resources, enqueue strategy issues, and optimization opportunities.
 * Generates recommendations for defer/async, inline critical CSS,
 * minification, and dependency management.
 *
 * @package ModernTheme\Performance
 * @since   1.0.0
 */

declare(strict_types=1);

namespace ModernTheme\Performance\Services;

use ModernTheme\Performance\Report\Recommendation;

/**
 * Inspects enqueued styles and scripts for performance improvements.
 */
class AssetService {

	/**
	 * List of script handles that should be deferred.
	 *
	 * @var array<int, string>
	 */
	private array $deferableScripts;

	/**
	 * List of style handles that should be loaded asynchronously.
	 *
	 * @var array<int, string>
	 */
	private array $asyncStyles;

	/**
	 * Constructor.
	 *
	 * @param array<int, string> $deferableScripts Optional. Script handles to defer.
	 * @param array<int, string> $asyncStyles      Optional. Style handles to load asynchronously.
	 */
	public function __construct(
		array $deferableScripts = [],
		array $asyncStyles = []
	) {
		$this->deferableScripts = $deferableScripts;
		$this->asyncStyles      = $asyncStyles;
	}

	/**
	 * Analyze current enqueued assets by inspecting registered scripts and styles.
	 *
	 * @return array<string, mixed> Asset analysis.
	 */
	public function analyze(): array {
		global $wp_scripts, $wp_styles;

		$scripts = [];
		if ( $wp_scripts instanceof \WP_Scripts ) {
			foreach ( $wp_scripts->queue as $handle ) {
				$obj = $wp_scripts->registered[ $handle ] ?? null;
				if ( null === $obj ) {
					continue;
				}
				$scripts[] = [
					'handle'      => $handle,
					'src'         => $obj->src ?? '',
					'in_footer'   => (bool) $obj->extra['group'] ?? false,
					'deps'        => $obj->deps ?? [],
					'version'     => $obj->ver ?? '',
					'is_standard' => $obj->extra['group'] ?? 0,
				];
			}
		}

		$styles = [];
		if ( $wp_styles instanceof \WP_Styles ) {
			foreach ( $wp_styles->queue as $handle ) {
				$obj = $wp_styles->registered[ $handle ] ?? null;
				if ( null === $obj ) {
					continue;
				}
				$styles[] = [
					'handle'  => $handle,
					'src'     => $obj->src ?? '',
					'deps'    => $obj->deps ?? [],
					'version' => $obj->ver ?? '',
					'media'   => $obj->args ?? 'all',
				];
			}
		}

		$headerScripts = 0;
		foreach ( $scripts as $script ) {
			if ( ! $script['in_footer'] ) {
				$headerScripts++;
			}
		}

		return [
			'scripts'               => $scripts,
			'styles'                => $styles,
			'total_scripts'         => count( $scripts ),
			'total_styles'          => count( $styles ),
			'header_scripts'        => $headerScripts,
			'deferable_scripts'     => $this->deferableScripts,
			'async_styles'          => $this->asyncStyles,
			'has_jquery'            => in_array( 'jquery', array_column( $scripts, 'handle' ), true ),
			'has_jquery_migrate'    => in_array( 'jquery-migrate', array_column( $scripts, 'handle' ), true ),
		];
	}

	/**
	 * Generate recommendations from the asset analysis.
	 *
	 * @param array<string, mixed> $analysis Analysis results from self::analyze().
	 * @return array<int, Recommendation>
	 */
	public function generateRecommendations( array $analysis ): array {
		$recommendations = [];

		// Header scripts (not deferred).
		if ( $analysis['header_scripts'] > 3 ) {
			$recommendations[] = new Recommendation(
				'Move scripts to footer or add defer attributes',
				sprintf(
					'%d scripts are loaded in the <head> section without defer/async. Each blocks HTML parsing until downloaded and executed.',
					$analysis['header_scripts']
				),
				Recommendation::IMPACT_HIGH,
				Recommendation::EFFORT_MEDIUM,
				Recommendation::CATEGORY_ASSETS,
				[
					'Add `defer` attribute to non-critical scripts using the `script_loader_tag` filter.',
					'Move scripts to footer: pass `true` as 5th parameter to `wp_enqueue_script()`.',
					'Inline critical scripts and load non-critical ones asynchronously.',
				],
				12,
				'fcp'
			);
		}

		// Total script count.
		if ( $analysis['total_scripts'] > 15 ) {
			$recommendations[] = new Recommendation(
				'Reduce total number of JavaScript files',
				sprintf(
					'%d JavaScript files are enqueued. Each file adds HTTP overhead and parse time.',
					$analysis['total_scripts']
				),
				Recommendation::IMPACT_MEDIUM,
				Recommendation::EFFORT_MEDIUM,
				Recommendation::CATEGORY_ASSETS,
				[
					'Concatenate scripts using a build tool (webpack, esbuild).',
					'Use `wp_deregister_script()` to remove unnecessary third-party scripts.',
					'Load scripts conditionally only on pages where they are needed.',
				],
				8
			);
		}

		// Total stylesheet count.
		if ( $analysis['total_styles'] > 5 ) {
			$recommendations[] = new Recommendation(
				'Consolidate and inline critical CSS',
				sprintf(
					'%d stylesheets are enqueued. Each is render-blocking by default.',
					$analysis['total_styles']
				),
				Recommendation::IMPACT_HIGH,
				Recommendation::EFFORT_HIGH,
				Recommendation::CATEGORY_ASSETS,
				[
					'Extract critical above-fold CSS and inline it in the <head>.',
					'Load non-critical CSS asynchronously with `media="print"` then switching to `media="all"` onload.',
					'Consolidate small stylesheets into larger bundles.',
					'Use `loadCSS` technique for asynchronous stylesheet loading.',
				],
				15,
				'lcp'
			);
		}

		// jQuery and jQuery Migrate.
		if ( $analysis['has_jquery'] && $analysis['has_jquery_migrate'] ) {
			$recommendations[] = new Recommendation(
				'Remove jQuery Migrate',
				'jQuery Migrate is loaded alongside jQuery. If your theme/plugins are compatible with jQuery 3.x, the migrate script is unnecessary.',
				Recommendation::IMPACT_MEDIUM,
				Recommendation::EFFORT_LOW,
				Recommendation::CATEGORY_ASSETS,
				[
					'Add filter to deregister jquery-migrate: `add_filter("wp_default_scripts", fn($scripts) => $scripts->remove("jquery-migrate"));`.',
					'Test thoroughly after removal to ensure no console errors.',
				],
				3
			);
		}

		return $recommendations;
	}
}
