<?php
/**
 * Client Report Generator
 *
 * Combines a performance audit report — produced by the existing
 * ModernTheme\Performance\Report\ReportBuilder / ReportFormatter pipeline
 * that already powers `wp perf audit` (see
 * src/performance/Command/PerfCommand.php) — with security hardening
 * findings from AgencyAutomation\Automation\Optimizer\SecurityOptimizer::harden()
 * into a single, polished, client-facing document (HTML or Markdown).
 *
 * This class deliberately does not gather or compute any performance or
 * security data itself. It only renders data that has already been
 * produced elsewhere, and reuses ReportFormatter's existing rendering
 * logic (formatHtml()/formatTable()) wherever practical so the
 * performance section always matches the labels, scoring, and structure
 * already used by `wp perf audit` and `wp perf report` — rather than
 * re-implementing a second copy of that formatting logic here.
 *
 * @package AgencyAutomation\Automation\Report
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Report;

use ModernTheme\Performance\Report\ReportBuilder;
use ModernTheme\Performance\Report\ReportFormatter;

/**
 * Renders a single client-facing report from performance + security data.
 */
class ClientReportGenerator {

	public const FORMAT_HTML     = 'html';
	public const FORMAT_MARKDOWN = 'md';

	/**
	 * Note shown when no performance data was supplied.
	 *
	 * @var string
	 */
	private const NO_PERFORMANCE_DATA_NOTE = 'No performance audit data available for this report.';

	/**
	 * Note shown when no security findings were supplied.
	 *
	 * @var string
	 */
	private const NO_SECURITY_DATA_NOTE = 'No security scan data available for this report.';

	/**
	 * Performance report builder.
	 *
	 * Stored for parity with the rest of the performance reporting
	 * pipeline (PerfCommand also pairs a ReportBuilder with a
	 * ReportFormatter) and to keep this class's dependencies swappable
	 * via DI. It is intentionally NOT mutated by generate(): ReportBuilder
	 * is a stateful, fluent builder with no reset() method, and this
	 * generator's $performanceData parameter is expected to already be a
	 * *built* report array (the shape returned by ReportBuilder::build(),
	 * as produced by PerfCommand::audit()). Feeding that array back into a
	 * shared, long-lived builder instance would accumulate recommendations
	 * across repeated generate() calls on the same generator instance,
	 * which would silently corrupt later reports — so it is left unused
	 * for actual rendering.
	 *
	 * @var ReportBuilder
	 */
	private ReportBuilder $builder;

	/**
	 * Performance report formatter. Its formatHtml()/formatTable() methods
	 * do the actual reuse work: rendering scores, metrics, and
	 * recommendations exactly as `wp perf audit` already does.
	 *
	 * @var ReportFormatter
	 */
	private ReportFormatter $formatter;

	/**
	 * Constructor.
	 *
	 * @param ReportBuilder   $builder   Performance report builder.
	 * @param ReportFormatter $formatter Performance report formatter.
	 */
	public function __construct( ReportBuilder $builder, ReportFormatter $formatter ) {
		$this->builder   = $builder;
		$this->formatter = $formatter;
	}

	/**
	 * Generate a single client-facing report combining performance and
	 * security data.
	 *
	 * Never throws on missing/malformed input: every section degrades
	 * gracefully to a short note, and the method always returns a
	 * non-empty string.
	 *
	 * @param array<string, mixed> $performanceData   Structured performance report,
	 *                                                 matching ReportBuilder::build()'s
	 *                                                 output shape (url, score, metrics,
	 *                                                 recommendations, categories, errors,
	 *                                                 summary). May be empty.
	 * @param array<string, mixed> $securityFindings  SecurityOptimizer::harden()'s output
	 *                                                 shape (success, performed, warnings).
	 *                                                 May be empty.
	 * @param string                $clientName        Client-facing name/heading for the report.
	 * @param string                $format             Output format: 'html' (default) or 'md'.
	 * @return string Rendered report. Always non-empty.
	 */
	public function generate( array $performanceData, array $securityFindings, string $clientName, string $format = self::FORMAT_HTML ): string {
		$clientName = '' !== trim( $clientName ) ? trim( $clientName ) : 'Valued Client';
		$format     = strtolower( trim( $format ) );

		try {
			if ( self::FORMAT_MARKDOWN === $format ) {
				$output = $this->generateMarkdown( $performanceData, $securityFindings, $clientName );
			} else {
				$output = $this->generateHtml( $performanceData, $securityFindings, $clientName );
			}
		} catch ( \Throwable $e ) {
			// Absolute last resort — should be unreachable given the guards
			// throughout, but the contract is "never fatal, always a string".
			$output = $this->generateFallback( $clientName, $format, $e );
		}

		return '' !== trim( $output ) ? $output : $this->generateFallback( $clientName, $format, null );
	}

	/**
	 * Build the HTML report.
	 *
	 * @param array<string, mixed> $performanceData  Performance report array.
	 * @param array<string, mixed> $securityFindings SecurityOptimizer output array.
	 * @param string                $clientName        Client name.
	 * @return string HTML document.
	 */
	private function generateHtml( array $performanceData, array $securityFindings, string $clientName ): string {
		$clientNameHtml = $this->esc( $clientName );
		$generated      = $this->esc( $this->generatedOn() );

		$performanceSection = $this->buildPerformanceHtmlSection( $performanceData );
		$securitySection    = $this->buildSecurityHtmlSection( $securityFindings );
		$reusedStyles       = $this->extractReusedStyles( $performanceData );

		return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Client Report - {$clientNameHtml}</title>
<style>
  *, *::before, *::after {box-sizing: border-box;}
  body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; max-width: 960px; margin: 0 auto; padding: 2rem; background: #f5f7fa; color: #1a1a2e; }
  .report-shell { background: #fff; border-radius: 12px; padding: 2rem; box-shadow: 0 2px 12px rgba(0,0,0,0.08); }
  h1 { margin-top: 0; color: #1a1a2e; border-bottom: 3px solid #2b6cb0; padding-bottom: 0.5rem; }
  h2 { color: #16213e; margin-top: 2.5rem; border-top: 1px solid #e2e8f0; padding-top: 1.5rem; }
  .meta-line { color: #666; font-size: 0.9rem; margin-bottom: 1.5rem; }
  .empty-note { background: #f8f9fa; border-left: 4px solid #a0aec0; border-radius: 6px; padding: 1rem; color: #4a5568; font-style: italic; }
  .security-list { list-style: none; padding: 0; margin: 0.5rem 0; }
  .security-list li { padding: 0.5rem 0.75rem; border-radius: 6px; margin-bottom: 0.4rem; }
  .security-performed { background: #d4edda; color: #155724; }
  .security-warning { background: #fff3cd; color: #856404; }
  .security-summary { display: flex; gap: 1rem; margin: 1rem 0; }
  .security-summary-item { flex: 1; text-align: center; background: #f8f9fa; border-radius: 8px; padding: 1rem; }
  .security-summary-item .num { font-size: 1.75rem; font-weight: 700; }
  .performance-container { margin-top: 1rem; }
  .report-footer { font-size: 0.85rem; color: #666; text-align: center; margin-top: 2.5rem; }
  {$reusedStyles}
</style>
</head>
<body>
<div class="report-shell">
  <h1>{$clientNameHtml}</h1>
  <p class="meta-line">Generated on {$generated}</p>

  <h2>Performance Overview</h2>
  {$performanceSection}

  <h2>Security Findings</h2>
  {$securitySection}

  <p class="report-footer">Prepared by your WordPress agency's automated reporting tools.</p>
</div>
</body>
</html>
HTML;
	}

	/**
	 * Build the Markdown report.
	 *
	 * @param array<string, mixed> $performanceData  Performance report array.
	 * @param array<string, mixed> $securityFindings SecurityOptimizer output array.
	 * @param string                $clientName        Client name.
	 * @return string Markdown document.
	 */
	private function generateMarkdown( array $performanceData, array $securityFindings, string $clientName ): string {
		$lines   = [];
		$lines[] = '# ' . $clientName;
		$lines[] = '';
		$lines[] = '_Generated on ' . $this->generatedOn() . '_';
		$lines[] = '';
		$lines[] = '## Performance Overview';
		$lines[] = '';
		$lines[] = $this->buildPerformanceMarkdownSection( $performanceData );
		$lines[] = '';
		$lines[] = '## Security Findings';
		$lines[] = '';
		$lines[] = $this->buildSecurityMarkdownSection( $securityFindings );
		$lines[] = '';
		$lines[] = '---';
		$lines[] = "_Prepared by your WordPress agency's automated reporting tools._";

		return implode( "\n", $lines );
	}

	/**
	 * Render the performance section for HTML output, reusing
	 * ReportFormatter::formatHtml() rather than re-implementing metric and
	 * recommendation rendering.
	 *
	 * @param array<string, mixed> $performanceData Performance report array.
	 * @return string HTML fragment.
	 */
	private function buildPerformanceHtmlSection( array $performanceData ): string {
		if ( empty( $performanceData ) ) {
			return $this->emptyNoteHtml( self::NO_PERFORMANCE_DATA_NOTE );
		}

		try {
			$full = $this->formatter->formatHtml( $performanceData );
		} catch ( \Throwable $e ) {
			return $this->emptyNoteHtml( self::NO_PERFORMANCE_DATA_NOTE );
		}

		// ReportFormatter::formatHtml() renders a full standalone document.
		// Rather than nesting a second <html>/<head>/<body> inside this
		// client report, pull out just the inner <div class="container">
		// markup it already built (scores, metrics table, recommendation
		// cards) and embed that fragment directly.
		if ( preg_match( '/<div class="container">(.*)<\/div>\s*<\/body>/s', $full, $matches ) ) {
			return '<div class="container performance-container">' . $matches[1] . '</div>';
		}

		// Formatter output didn't match the expected shape — degrade
		// gracefully rather than embedding a broken/partial document.
		return $this->emptyNoteHtml( self::NO_PERFORMANCE_DATA_NOTE );
	}

	/**
	 * Extract the reusable <style> rules from ReportFormatter::formatHtml()
	 * so the embedded performance fragment (score badges, recommendation
	 * cards, metrics table) keeps its original styling instead of
	 * appearing unstyled.
	 *
	 * @param array<string, mixed> $performanceData Performance report array.
	 * @return string Raw CSS rules (without the surrounding <style> tag), or an empty string.
	 */
	private function extractReusedStyles( array $performanceData ): string {
		if ( empty( $performanceData ) ) {
			return '';
		}

		try {
			$full = $this->formatter->formatHtml( $performanceData );
		} catch ( \Throwable $e ) {
			return '';
		}

		if ( preg_match( '/<style>(.*?)<\/style>/s', $full, $matches ) ) {
			return $matches[1];
		}

		return '';
	}

	/**
	 * Render the performance section for Markdown output, reusing
	 * ReportFormatter::formatTable() (the same rendering `wp perf audit`
	 * uses for terminal output) inside a fenced code block.
	 *
	 * @param array<string, mixed> $performanceData Performance report array.
	 * @return string Markdown fragment.
	 */
	private function buildPerformanceMarkdownSection( array $performanceData ): string {
		if ( empty( $performanceData ) ) {
			return '> ' . self::NO_PERFORMANCE_DATA_NOTE;
		}

		try {
			$table = $this->formatter->formatTable( $performanceData );
		} catch ( \Throwable $e ) {
			return '> ' . self::NO_PERFORMANCE_DATA_NOTE;
		}

		$table = trim( (string) $table );

		if ( '' === $table ) {
			return '> ' . self::NO_PERFORMANCE_DATA_NOTE;
		}

		return "```\n" . $table . "\n```";
	}

	/**
	 * Render the security findings section for HTML output.
	 *
	 * SecurityOptimizer has no dedicated formatter class to reuse (it
	 * returns a plain performed/warnings array), so this section is built
	 * directly from that array.
	 *
	 * @param array<string, mixed> $securityFindings SecurityOptimizer::harden() output.
	 * @return string HTML fragment.
	 */
	private function buildSecurityHtmlSection( array $securityFindings ): string {
		$performed = $this->stringList( $securityFindings['performed'] ?? [] );
		$warnings  = $this->stringList( $securityFindings['warnings'] ?? [] );

		if ( empty( $performed ) && empty( $warnings ) ) {
			return $this->emptyNoteHtml( self::NO_SECURITY_DATA_NOTE );
		}

		$summaryHtml = sprintf(
			'<div class="security-summary">
	<div class="security-summary-item"><div class="num" style="color:#155724">%d</div><div>Hardened</div></div>
	<div class="security-summary-item"><div class="num" style="color:#856404">%d</div><div>Warnings</div></div>
</div>',
			count( $performed ),
			count( $warnings )
		);

		$itemsHtml = '<ul class="security-list">';
		foreach ( $performed as $item ) {
			$itemsHtml .= sprintf( '<li class="security-performed">&#10003; %s</li>', $this->esc( $item ) );
		}
		foreach ( $warnings as $item ) {
			$itemsHtml .= sprintf( '<li class="security-warning">&#9888; %s</li>', $this->esc( $item ) );
		}
		$itemsHtml .= '</ul>';

		return $summaryHtml . $itemsHtml;
	}

	/**
	 * Render the security findings section for Markdown output.
	 *
	 * @param array<string, mixed> $securityFindings SecurityOptimizer::harden() output.
	 * @return string Markdown fragment.
	 */
	private function buildSecurityMarkdownSection( array $securityFindings ): string {
		$performed = $this->stringList( $securityFindings['performed'] ?? [] );
		$warnings  = $this->stringList( $securityFindings['warnings'] ?? [] );

		if ( empty( $performed ) && empty( $warnings ) ) {
			return '> ' . self::NO_SECURITY_DATA_NOTE;
		}

		$lines = [];

		if ( ! empty( $performed ) ) {
			$lines[] = '**Hardening steps performed:**';
			$lines[] = '';
			foreach ( $performed as $item ) {
				$lines[] = '- [x] ' . $item;
			}
			$lines[] = '';
		}

		if ( ! empty( $warnings ) ) {
			$lines[] = '**Warnings:**';
			$lines[] = '';
			foreach ( $warnings as $item ) {
				$lines[] = '- [ ] ' . $item;
			}
		}

		return trim( implode( "\n", $lines ) );
	}

	/**
	 * Filter a mixed array down to a list of non-empty strings so
	 * malformed security data can never fatal this generator.
	 *
	 * @param mixed $value Candidate list.
	 * @return array<int, string>
	 */
	private function stringList( mixed $value ): array {
		if ( ! is_array( $value ) ) {
			return [];
		}

		$list = [];
		foreach ( $value as $item ) {
			if ( is_string( $item ) && '' !== trim( $item ) ) {
				$list[] = $item;
			} elseif ( is_scalar( $item ) ) {
				$list[] = (string) $item;
			}
		}

		return $list;
	}

	/**
	 * Wrap a graceful-degradation note in HTML markup.
	 *
	 * @param string $note Note text.
	 * @return string HTML fragment.
	 */
	private function emptyNoteHtml( string $note ): string {
		return sprintf( '<p class="empty-note">%s</p>', $this->esc( $note ) );
	}

	/**
	 * HTML-escape a string, using WordPress's esc_html() when available
	 * and falling back to htmlspecialchars() otherwise so this class never
	 * fatals if loaded outside a full WordPress bootstrap.
	 *
	 * @param string $text Raw text.
	 * @return string Escaped text.
	 */
	private function esc( string $text ): string {
		if ( function_exists( 'esc_html' ) ) {
			return esc_html( $text );
		}

		return htmlspecialchars( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * Get a human-readable "generated on" timestamp, using WordPress's
	 * current_time() when available.
	 *
	 * @return string ISO-8601 timestamp.
	 */
	private function generatedOn(): string {
		if ( function_exists( 'current_time' ) ) {
			return (string) current_time( 'c' );
		}

		return gmdate( 'c' );
	}

	/**
	 * Absolute-last-resort fallback so generate() never returns an empty
	 * string, even if something unexpected happens while rendering.
	 *
	 * @param string          $clientName Client name.
	 * @param string          $format      Requested format.
	 * @param \Throwable|null $error       Optional exception that triggered the fallback.
	 * @return string Minimal report body.
	 */
	private function generateFallback( string $clientName, string $format, ?\Throwable $error ): string {
		$suffix = $error instanceof \Throwable ? ' (' . $error->getMessage() . ')' : '';

		if ( self::FORMAT_MARKDOWN === $format ) {
			return "# {$clientName}\n\nUnable to render a full report at this time.{$suffix}\n\n"
				. '> ' . self::NO_PERFORMANCE_DATA_NOTE . "\n\n"
				. '> ' . self::NO_SECURITY_DATA_NOTE;
		}

		return sprintf(
			'<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Client Report - %1$s</title></head>'
			. '<body><h1>%1$s</h1><p>Unable to render a full report at this time.%2$s</p>'
			. '<p class="empty-note">%3$s</p><p class="empty-note">%4$s</p></body></html>',
			$this->esc( $clientName ),
			$this->esc( $suffix ),
			$this->esc( self::NO_PERFORMANCE_DATA_NOTE ),
			$this->esc( self::NO_SECURITY_DATA_NOTE )
		);
	}
}
