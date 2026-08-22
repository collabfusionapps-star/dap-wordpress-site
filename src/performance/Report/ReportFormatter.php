<?php
/**
 * Report Formatter
 *
 * Outputs performance reports in JSON for pipeline consumption and
 * human-readable tables for terminal display. Also supports a basic
 * HTML format for sharing via email or dashboard.
 *
 * @package ModernTheme\Performance
 * @since   1.0.0
 */

declare(strict_types=1);

namespace ModernTheme\Performance\Report;

/**
 * Formats a performance report array into various output formats.
 */
class ReportFormatter {

	/**
	 * Format the report as a JSON string.
	 *
	 * @param array<string, mixed> $report The structured report array.
	 * @return string JSON-encoded report.
	 */
	public function formatJson( array $report ): string {
		return wp_json_encode(
			$report,
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		);
	}

	/**
	 * Format the report as a human-readable table string for the terminal.
	 *
	 * @param array<string, mixed> $report The structured report array.
	 * @return string Table-formatted output.
	 */
	public function formatTable( array $report ): string {
		$output = '';

		// Header.
		$output .= str_repeat( '=', 72 ) . PHP_EOL;
		$output .= '  PERFORMANCE AUDIT REPORT' . PHP_EOL;
		$output .= str_repeat( '=', 72 ) . PHP_EOL;

		// URL and score.
		$output .= sprintf( '  URL:   %s', $report['url'] ?? 'N/A' ) . PHP_EOL;
		$score  = $report['score'] ?? 'N/A';
		$grade  = $report['summary']['grade'] ?? 'N/A';
		$output .= sprintf( '  Score: %d/100 (Grade: %s)', $score, $grade ) . PHP_EOL;
		$output .= sprintf( '  Date:  %s', $report['generated_at'] ?? 'N/A' ) . PHP_EOL;
		$output .= str_repeat( '-', 72 ) . PHP_EOL;

		// Summary.
		$summary = $report['summary'] ?? [];
		$output .= sprintf(
			'  Recommendations: %d total (%d high, %d medium, %d low)',
			$summary['total_recommendations'] ?? 0,
			$summary['high_impact'] ?? 0,
			$summary['medium_impact'] ?? 0,
			$summary['low_impact'] ?? 0
		) . PHP_EOL;

		if ( ! empty( $report['errors'] ) ) {
			$output .= sprintf( '  Errors: %d', count( $report['errors'] ) ) . PHP_EOL;
		}

		$output .= str_repeat( '-', 72 ) . PHP_EOL;

		// Metrics.
		$metrics = $report['metrics'] ?? [];
		if ( ! empty( $metrics ) ) {
			$output .= PHP_EOL . '  KEY METRICS' . PHP_EOL;
			$output .= str_repeat( '-', 72 ) . PHP_EOL;
			$rows = [];
			foreach ( $metrics as $key => $value ) {
				$display = is_scalar( $value ) ? (string) $value : wp_json_encode( $value );
				$rows[]  = [
					'Metric' => $key,
					'Value'  => $display,
				];
			}
			if ( class_exists( '\WP_CLI\Utils' ) ) {
				\WP_CLI\Utils\format_items( 'table', $rows, [ 'Metric', 'Value' ] );
			} else {
				foreach ( $rows as $row ) {
					$output .= sprintf( '  %-30s %s', $row['Metric'], $row['Value'] ) . PHP_EOL;
				}
			}
		}

		// Recommendations.
		$recs = $report['recommendations'] ?? [];
		if ( ! empty( $recs ) ) {
			$output .= PHP_EOL . '  RECOMMENDATIONS (sorted by priority)' . PHP_EOL;
			$output .= str_repeat( '-', 72 ) . PHP_EOL;

			foreach ( $recs as $i => $rec ) {
				$num = $i + 1;
				$output .= sprintf( '  %d. [%s] %s', $num, strtoupper( $rec['impact'] ?? '?' ), $rec['title'] ?? '' ) . PHP_EOL;
				$output .= sprintf( '      Effort: %s | Priority: %d | Est. Improvement: %d%%',
					$rec['effort'] ?? '?',
					$rec['priority_score'] ?? 0,
					$rec['estimated_improvement'] ?? 0
				) . PHP_EOL;

				if ( ! empty( $rec['description'] ) ) {
					$output .= '      ' . wordwrap( $rec['description'], 66, PHP_EOL . '      ' ) . PHP_EOL;
				}

				if ( ! empty( $rec['steps'] ) ) {
					$output .= '      Steps:' . PHP_EOL;
					foreach ( $rec['steps'] as $step ) {
						$output .= '        - ' . $step . PHP_EOL;
					}
				}
				$output .= PHP_EOL;
			}
		}

		$output .= str_repeat( '=', 72 ) . PHP_EOL;

		return $output;
	}

	/**
	 * Format the report as a basic HTML page.
	 *
	 * @param array<string, mixed> $report The structured report array.
	 * @return string HTML markup.
	 */
	public function formatHtml( array $report ): string {
		$score  = $report['score'] ?? 'N/A';
		$grade  = $report['summary']['grade'] ?? 'N/A';
		$url    = esc_html( $report['url'] ?? 'N/A' );

		$recsHtml = '';
		foreach ( $report['recommendations'] ?? [] as $rec ) {
			$impactBadge = sprintf(
				'<span class="badge badge-%s">%s</span>',
				esc_attr( $rec['impact'] ?? 'low' ),
				esc_html( strtoupper( $rec['impact'] ?? '?' ) )
			);
			$effortLabel = esc_html( $rec['effort'] ?? '?' );
			$title       = esc_html( $rec['title'] ?? '' );
			$desc        = esc_html( $rec['description'] ?? '' );

			$stepsHtml = '';
			if ( ! empty( $rec['steps'] ) ) {
				$stepsHtml .= '<ol>';
				foreach ( $rec['steps'] as $step ) {
					$stepsHtml .= sprintf( '<li>%s</li>', esc_html( $step ) );
				}
				$stepsHtml .= '</ol>';
			}

			$recsHtml .= <<<HTML
			<div class="recommendation">
				<div class="rec-header">
					{$impactBadge}
					<span class="effort">Effort: {$effortLabel}</span>
					<span class="improvement">+{$rec['estimated_improvement']}% est.</span>
				</div>
				<h3>{$title}</h3>
				<p>{$desc}</p>
				{$stepsHtml}
			</div>
HTML;
		}

		// Metrics table.
		$metricsRows = '';
		foreach ( $report['metrics'] ?? [] as $key => $value ) {
			$display      = is_scalar( $value ) ? esc_html( (string) $value ) : esc_html( wp_json_encode( $value ) );
			$metricsRows .= sprintf(
				'<tr><td>%s</td><td>%s</td></tr>',
				esc_html( $key ),
				$display
			);
		}

		$errorHtml = '';
		if ( ! empty( $report['errors'] ) ) {
			$errorHtml .= '<div class="errors"><h2>Errors</h2><ul>';
			foreach ( $report['errors'] as $error ) {
				$errorHtml .= sprintf( '<li>%s</li>', esc_html( $error ) );
			}
			$errorHtml .= '</ul></div>';
		}

		$generated = esc_html( $report['generated_at'] ?? '' );

		return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Performance Audit Report - {$url}</title>
<style>
  *, *::before, *::after { box-sizing: border-box; }
  body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; max-width: 960px; margin: 0 auto; padding: 2rem; background: #f5f7fa; color: #1a1a2e; }
  .container { background: #fff; border-radius: 12px; padding: 2rem; box-shadow: 0 2px 12px rgba(0,0,0,0.08); }
  h1 { margin-top: 0; color: #1a1a2e; border-bottom: 3px solid #e94560; padding-bottom: 0.5rem; }
  h2 { color: #16213e; margin-top: 2rem; }
  .score { font-size: 3rem; font-weight: 800; text-align: center; padding: 1rem; border-radius: 12px; margin: 1rem 0; }
  .score-a { background: #d4edda; color: #155724; }
  .score-b { background: #cce5ff; color: #004085; }
  .score-c { background: #fff3cd; color: #856404; }
  .score-d { background: #ffeeba; color: #856404; }
  .score-f { background: #f8d7da; color: #721c24; }
  .summary { display: flex; gap: 1rem; margin: 1.5rem 0; }
  .summary-item { flex: 1; text-align: center; background: #f8f9fa; border-radius: 8px; padding: 1rem; }
  .summary-item .num { font-size: 2rem; font-weight: 700; }
  table { width: 100%; border-collapse: collapse; margin: 1rem 0; }
  th, td { text-align: left; padding: 0.5rem; border-bottom: 1px solid #e2e8f0; }
  th { background: #f1f5f9; font-weight: 600; }
  .recommendation { background: #f8f9fa; border-radius: 8px; padding: 1rem; margin-bottom: 1rem; border-left: 4px solid #e94560; }
  .rec-header { display: flex; gap: 1rem; align-items: center; margin-bottom: 0.5rem; font-size: 0.85rem; }
  .badge { display: inline-block; padding: 0.2rem 0.6rem; border-radius: 4px; font-weight: 700; font-size: 0.75rem; }
  .badge-high { background: #e94560; color: #fff; }
  .badge-medium { background: #f0a500; color: #fff; }
  .badge-low { background: #38b000; color: #fff; }
  .errors { background: #f8d7da; border-radius: 8px; padding: 1rem; margin: 1rem 0; }
  .meta { font-size: 0.85rem; color: #666; text-align: center; margin-top: 2rem; }
</style>
</head>
<body>
<div class="container">
  <h1>Performance Audit Report</h1>
  <p>URL: <a href="{$url}">{$url}</a></p>
  <p>Generated: {$generated}</p>

  <div class="score score-{$grade}">{$score}/100 (Grade: {$grade})</div>

  <div class="summary">
    <div class="summary-item">
      <div class="num">{$report['summary']['total_recommendations']}</div>
      <div>Total</div>
    </div>
    <div class="summary-item">
      <div class="num" style="color:#e94560">{$report['summary']['high_impact']}</div>
      <div>High Impact</div>
    </div>
    <div class="summary-item">
      <div class="num" style="color:#f0a500">{$report['summary']['medium_impact']}</div>
      <div>Medium Impact</div>
    </div>
    <div class="summary-item">
      <div class="num" style="color:#38b000">{$report['summary']['low_impact']}</div>
      <div>Low Impact</div>
    </div>
  </div>

  <h2>Key Metrics</h2>
  <table>
    <thead><tr><th>Metric</th><th>Value</th></tr></thead>
    <tbody>{$metricsRows}</tbody>
  </table>

  <h2>Recommendations</h2>
  {$recsHtml}

  {$errorHtml}

  <p class="meta">Generated by ModernTheme Performance Optimizer</p>
</div>
</body>
</html>
HTML;
	}

	/**
	 * Render a category breakdown as a CLI table.
	 *
	 * @param array<string, array{count: int, average_priority: float, top_impact: string}> $categories Category data.
	 * @return string Formatted table.
	 */
	public function formatCategoryTable( array $categories ): string {
		if ( empty( $categories ) ) {
			return 'No categories to display.' . PHP_EOL;
		}

		$rows = [];
		foreach ( $categories as $slug => $data ) {
			$rows[] = [
				'Category'         => $slug,
				'Recommendations'  => (string) $data['count'],
				'Avg Priority'     => (string) $data['average_priority'],
				'Top Impact'       => $data['top_impact'],
			];
		}

		if ( class_exists( '\WP_CLI\Utils' ) ) {
			ob_start();
			\WP_CLI\Utils\format_items( 'table', $rows, [ 'Category', 'Recommendations', 'Avg Priority', 'Top Impact' ] );
			return ob_get_clean();
		}

		// Fallback plain text.
		$output = '';
		$header = sprintf( '  %-20s %-16s %-14s %s', 'Category', 'Recommendations', 'Avg Priority', 'Top Impact' ) . PHP_EOL;
		$output .= $header;
		$output .= str_repeat( '-', 70 ) . PHP_EOL;
		foreach ( $rows as $row ) {
			$output .= sprintf( '  %-20s %-16s %-14s %s',
				$row['Category'],
				$row['Recommendations'],
				$row['Avg Priority'],
				$row['Top Impact']
			) . PHP_EOL;
		}
		return $output;
	}
}
