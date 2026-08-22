<?php
declare(strict_types=1);

namespace Tests\Automation\Report;

use AgencyAutomation\Automation\Report\ClientReportGenerator;
use ModernTheme\Performance\Report\Recommendation;
use ModernTheme\Performance\Report\ReportBuilder;
use ModernTheme\Performance\Report\ReportFormatter;
use PHPUnit\Framework\TestCase;

/**
 * Pure data-to-string rendering tests — no HTTP mocking needed.
 *
 * @covers \AgencyAutomation\Automation\Report\ClientReportGenerator
 */
class ClientReportGeneratorTest extends TestCase {

	private ClientReportGenerator $generator;

	protected function setUp(): void {
		$this->generator = new ClientReportGenerator( new ReportBuilder(), new ReportFormatter() );
	}

	/**
	 * Build a realistic, non-empty performance report array matching the
	 * shape ReportBuilder::build() produces (and that PerfCommand::audit()
	 * hands to ReportFormatter).
	 *
	 * @return array<string, mixed>
	 */
	private function realisticPerformanceData(): array {
		$builder = new ReportBuilder();
		$builder->setUrl( 'https://client-site.example.com' );
		$builder->setScore( 82 );
		$builder->setMetadata( 'strategy', 'mobile' );
		$builder->setMetrics(
			[
				'lcp'             => '2.1 s',
				'cls'             => '0.05',
				'db_tables'       => 24,
				'assets_scripts'  => 18,
				'cache_page_cache' => true,
			]
		);
		$builder->addRecommendation(
			new Recommendation(
				'Enable a page caching layer',
				'No full-page cache was detected. Enabling one significantly reduces server response time.',
				Recommendation::IMPACT_HIGH,
				Recommendation::EFFORT_LOW,
				Recommendation::CATEGORY_CACHING,
				[ 'Install a caching plugin.', 'Verify cache headers are present.' ],
				18,
				'ttfb'
			)
		);
		$builder->addRecommendation(
			new Recommendation(
				'Compress hero images',
				'Several images exceed the recommended file size.',
				Recommendation::IMPACT_MEDIUM,
				Recommendation::EFFORT_LOW,
				Recommendation::CATEGORY_IMAGES,
				[ 'Convert to WebP.', 'Resize to display dimensions.' ],
				10
			)
		);

		return $builder->build();
	}

	/**
	 * Build a realistic security findings array matching
	 * SecurityOptimizer::harden()'s output shape.
	 *
	 * @return array{success: bool, performed: array<int, string>, warnings: array<int, string>}
	 */
	private function realisticSecurityFindings(): array {
		return [
			'success'   => false,
			'performed' => [
				'WordPress salts updated.',
				'File editor disabled.',
				'XML-RPC disabled.',
				'Security headers configured.',
			],
			'warnings'  => [
				'Could not disable file editor: wp-config.php not writable.',
			],
		];
	}

	public function testGenerateHtmlWithRealisticDataProducesNonEmptyHtmlContainingClientNameAndSections(): void {
		$html = $this->generator->generate(
			$this->realisticPerformanceData(),
			$this->realisticSecurityFindings(),
			'Acme Corporation',
			'html'
		);

		self::assertNotSame( '', trim( $html ) );
		self::assertStringContainsString( '<!DOCTYPE html>', $html );
		self::assertStringContainsString( 'Acme Corporation', $html );
		self::assertStringContainsString( 'Performance Overview', $html );
		self::assertStringContainsString( 'Security Findings', $html );

		// Reused ReportFormatter output should be present verbatim (recommendation title, badges).
		self::assertStringContainsString( 'Enable a page caching layer', $html );

		// Security findings rendered.
		self::assertStringContainsString( 'WordPress salts updated.', $html );
		self::assertStringContainsString( 'Could not disable file editor', $html );
	}

	public function testGenerateMarkdownProducesValidMarkdownWithHeadingsAndSections(): void {
		$md = $this->generator->generate(
			$this->realisticPerformanceData(),
			$this->realisticSecurityFindings(),
			'Acme Corporation',
			'md'
		);

		self::assertNotSame( '', trim( $md ) );
		self::assertStringStartsWith( '# Acme Corporation', $md );
		self::assertStringContainsString( '## Performance Overview', $md );
		self::assertStringContainsString( '## Security Findings', $md );

		// Reused ReportFormatter::formatTable() output should appear inside a code fence.
		self::assertStringContainsString( '```', $md );

		// Security findings rendered.
		self::assertStringContainsString( 'WordPress salts updated.', $md );
	}

	public function testGenerateWithEmptySecurityFindingsDegradesGracefullyInHtml(): void {
		$html = $this->generator->generate(
			$this->realisticPerformanceData(),
			[],
			'Acme Corporation',
			'html'
		);

		self::assertNotSame( '', trim( $html ) );
		self::assertStringContainsString( 'No security scan data available', $html );
		// Performance section should still render normally.
		self::assertStringContainsString( 'Enable a page caching layer', $html );
	}

	public function testGenerateWithEmptyPerformanceDataDegradesGracefullyInMarkdown(): void {
		$md = $this->generator->generate(
			[],
			$this->realisticSecurityFindings(),
			'Acme Corporation',
			'md'
		);

		self::assertNotSame( '', trim( $md ) );
		self::assertStringContainsString( 'No performance audit data available', $md );
		// Security section should still render normally.
		self::assertStringContainsString( 'WordPress salts updated.', $md );
	}

	public function testGenerateWithBothEmptyNeverFatalsAndReturnsNonEmptyString(): void {
		$html = $this->generator->generate( [], [], '', 'html' );
		$md   = $this->generator->generate( [], [], '', 'md' );

		self::assertNotSame( '', trim( $html ) );
		self::assertNotSame( '', trim( $md ) );
		self::assertStringContainsString( 'No performance audit data available', $html );
		self::assertStringContainsString( 'No security scan data available', $html );
		self::assertStringContainsString( 'No performance audit data available', $md );
		self::assertStringContainsString( 'No security scan data available', $md );
	}

	public function testGenerateDefaultsToHtmlFormat(): void {
		$report = $this->generator->generate(
			$this->realisticPerformanceData(),
			$this->realisticSecurityFindings(),
			'Acme Corporation'
		);

		self::assertStringContainsString( '<!DOCTYPE html>', $report );
	}

	public function testGenerateFallsBackToDefaultClientNameWhenBlank(): void {
		$html = $this->generator->generate( [], [], '   ', 'html' );

		self::assertStringContainsString( 'Valued Client', $html );
	}

	public function testGenerateIsSafeToCallMultipleTimesOnSameInstance(): void {
		// Regression guard: the injected ReportBuilder must not accumulate
		// state (e.g. recommendations) across repeated generate() calls.
		$first  = $this->generator->generate( $this->realisticPerformanceData(), [], 'Client A', 'md' );
		$second = $this->generator->generate( $this->realisticPerformanceData(), [], 'Client B', 'md' );

		self::assertStringContainsString( 'Client A', $first );
		self::assertStringContainsString( 'Client B', $second );

		// Both should show the same two recommendations, not an
		// accumulating/duplicated set.
		self::assertSame(
			substr_count( $first, 'Enable a page caching layer' ),
			substr_count( $second, 'Enable a page caching layer' )
		);
	}
}
