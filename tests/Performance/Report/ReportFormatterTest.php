<?php
declare(strict_types=1);

namespace Tests\Performance\Report;

use ModernTheme\Performance\Report\Recommendation;
use ModernTheme\Performance\Report\ReportFormatter;
use PHPUnit\Framework\TestCase;

/**
 * @covers \ModernTheme\Performance\Report\ReportFormatter
 */
class ReportFormatterTest extends TestCase {

    private ReportFormatter $formatter;

    protected function setUp(): void {
        $this->formatter = new ReportFormatter();
    }

    private function getSampleReport(): array {
        return [
            'url'         => 'https://example.com',
            'score'       => 75,
            'generated_at'=> '2024-01-15T10:00:00+00:00',
            'metadata'    => [ 'environment' => 'production' ],
            'metrics'     => [ 'ttfb' => 1200, 'lcp' => 3000 ],
            'recommendations' => [
                [
                    'title'                => 'Enable page caching',
                    'description'          => 'No page caching detected.',
                    'impact'               => 'high',
                    'effort'               => 'medium',
                    'category'             => 'caching',
                    'steps'                => [ 'Install WP Rocket', 'Configure CDN' ],
                    'estimated_improvement'=> 30,
                    'metric_key'           => 'ttfb',
                    'priority_score'       => 6,
                ],
            ],
            'categories'  => [
                'caching' => [ 'count' => 1, 'average_priority' => 6.0, 'top_impact' => 'high' ],
            ],
            'errors'      => [ 'Minor warning' ],
            'summary'     => [
                'total_recommendations' => 1,
                'high_impact'           => 1,
                'medium_impact'         => 0,
                'low_impact'            => 0,
                'grade'                 => 'B',
                'category_breakdown'    => [],
            ],
        ];
    }

    public function testFormatJsonReturnsValidJsonString(): void {
        $report = $this->getSampleReport();
        $json = $this->formatter->formatJson( $report );

        self::assertIsString( $json );
        $decoded = json_decode( $json, true );
        self::assertIsArray( $decoded );
        self::assertSame( 'https://example.com', $decoded['url'] );
        self::assertSame( 75, $decoded['score'] );
    }

    public function testFormatJsonContainsRecommendations(): void {
        $report = $this->getSampleReport();
        $json = $this->formatter->formatJson( $report );
        $decoded = json_decode( $json, true );

        self::assertCount( 1, $decoded['recommendations'] );
        self::assertSame( 'Enable page caching', $decoded['recommendations'][0]['title'] );
    }

    public function testFormatJsonPreservesUnicode(): void {
        $report = [ 'title' => 'Café résumé' ];
        $json = $this->formatter->formatJson( $report );
        $decoded = json_decode( $json, true );

        self::assertSame( 'Café résumé', $decoded['title'] );
    }

    public function testFormatJsonIsPrettyPrinted(): void {
        $report = [ 'key' => 'value' ];
        $json = $this->formatter->formatJson( $report );

        self::assertStringContainsString( "\n", $json );
        self::assertStringContainsString( '  ', $json );
    }

    public function testFormatTableReturnsString(): void {
        $report = $this->getSampleReport();
        $output = $this->formatter->formatTable( $report );

        self::assertIsString( $output );
    }

    public function testFormatTableContainsHeader(): void {
        $report = $this->getSampleReport();
        $output = $this->formatter->formatTable( $report );

        self::assertStringContainsString( 'PERFORMANCE AUDIT REPORT', $output );
    }

    public function testFormatTableContainsUrl(): void {
        $report = $this->getSampleReport();
        $output = $this->formatter->formatTable( $report );

        self::assertStringContainsString( 'https://example.com', $output );
    }

    public function testFormatTableContainsScore(): void {
        $report = $this->getSampleReport();
        $output = $this->formatter->formatTable( $report );

        self::assertStringContainsString( '75/100', $output );
    }

    public function testFormatTableContainsGrade(): void {
        $report = $this->getSampleReport();
        $output = $this->formatter->formatTable( $report );

        self::assertStringContainsString( 'Grade: B', $output );
    }

    public function testFormatTableContainsSummary(): void {
        $report = $this->getSampleReport();
        $output = $this->formatter->formatTable( $report );

        self::assertStringContainsString( 'Recommendations:', $output );
        self::assertStringContainsString( 'high', $output );
    }

    public function testFormatTableContainsErrors(): void {
        $report = $this->getSampleReport();
        $output = $this->formatter->formatTable( $report );

        self::assertStringContainsString( 'Errors: 1', $output );
    }

    public function testFormatTableContainsMetrics(): void {
        $report = $this->getSampleReport();
        $output = $this->formatter->formatTable( $report );

        self::assertStringContainsString( 'KEY METRICS', $output );
        self::assertStringContainsString( 'ttfb', $output );
    }

    public function testFormatTableContainsRecommendations(): void {
        $report = $this->getSampleReport();
        $output = $this->formatter->formatTable( $report );

        self::assertStringContainsString( 'RECOMMENDATIONS', $output );
        self::assertStringContainsString( 'Enable page caching', $output );
    }

    public function testFormatTableShowsSteps(): void {
        $report = $this->getSampleReport();
        $output = $this->formatter->formatTable( $report );

        self::assertStringContainsString( 'Steps:', $output );
        self::assertStringContainsString( 'Install WP Rocket', $output );
    }

    public function testFormatTableWithEmptyMetrics(): void {
        $report = $this->getSampleReport();
        $report['metrics'] = [];
        $output = $this->formatter->formatTable( $report );

        self::assertIsString( $output );
    }

    public function testFormatTableWithEmptyRecommendations(): void {
        $report = $this->getSampleReport();
        $report['recommendations'] = [];
        $output = $this->formatter->formatTable( $report );

        self::assertIsString( $output );
    }

    public function testFormatTableWithEmptyErrors(): void {
        $report = $this->getSampleReport();
        $report['errors'] = [];
        $output = $this->formatter->formatTable( $report );

        self::assertStringNotContainsString( 'Errors:', $output );
    }

    public function testFormatTableWithNullScore(): void {
        $report = $this->getSampleReport();
        $report['score'] = null;
        $output = $this->formatter->formatTable( $report );

        self::assertStringContainsString( '0/100', $output );
    }

    public function testFormatHtmlReturnsHtmlString(): void {
        $report = $this->getSampleReport();
        $html = $this->formatter->formatHtml( $report );

        self::assertIsString( $html );
        self::assertStringContainsString( '<!DOCTYPE html>', $html );
        self::assertStringContainsString( '<html', $html );
    }

    public function testFormatHtmlContainsUrl(): void {
        $report = $this->getSampleReport();
        $html = $this->formatter->formatHtml( $report );

        self::assertStringContainsString( 'https://example.com', $html );
    }

    public function testFormatHtmlContainsScoreAndGrade(): void {
        $report = $this->getSampleReport();
        $html = $this->formatter->formatHtml( $report );

        self::assertStringContainsString( '75/100', $html );
        self::assertStringContainsString( 'Grade: B', $html );
    }

    public function testFormatHtmlContainsRecommendations(): void {
        $report = $this->getSampleReport();
        $html = $this->formatter->formatHtml( $report );

        self::assertStringContainsString( 'Enable page caching', $html );
        self::assertStringContainsString( 'No page caching detected.', $html );
        self::assertStringContainsString( 'Install WP Rocket', $html );
    }

    public function testFormatHtmlContainsMetrics(): void {
        $report = $this->getSampleReport();
        $html = $this->formatter->formatHtml( $report );

        self::assertStringContainsString( 'ttfb', $html );
        self::assertStringContainsString( '1200', $html );
    }

    public function testFormatHtmlContainsErrors(): void {
        $report = $this->getSampleReport();
        $html = $this->formatter->formatHtml( $report );

        self::assertStringContainsString( 'Minor warning', $html );
        self::assertStringContainsString( 'Errors', $html );
    }

    public function testFormatHtmlContainsImpactBadge(): void {
        $report = $this->getSampleReport();
        $html = $this->formatter->formatHtml( $report );

        self::assertStringContainsString( 'badge-high', $html );
        self::assertStringContainsString( 'HIGH', $html );
    }

    public function testFormatHtmlEscaping(): void {
        $report = $this->getSampleReport();
        $report['recommendations'][0]['title'] = '<script>alert(1)</script>';
        $html = $this->formatter->formatHtml( $report );

        self::assertStringNotContainsString( '<script>alert(1)</script>', $html );
        self::assertStringContainsString( '&lt;script&gt;', $html );
    }

    public function testFormatHtmlWithEmptyRecommendations(): void {
        $report = $this->getSampleReport();
        $report['recommendations'] = [];
        $html = $this->formatter->formatHtml( $report );

        self::assertStringContainsString( '<!DOCTYPE html>', $html );
    }

    public function testFormatHtmlWithNullScore(): void {
        $report = $this->getSampleReport();
        $report['score'] = null;
        $html = $this->formatter->formatHtml( $report );

        self::assertStringContainsString( 'N/A', $html );
    }

    public function testFormatCategoryTableReturnsString(): void {
        $categories = [
            'caching' => [ 'count' => 3, 'average_priority' => 6.5, 'top_impact' => 'high' ],
            'images'  => [ 'count' => 2, 'average_priority' => 3.0, 'top_impact' => 'medium' ],
        ];

        $output = $this->formatter->formatCategoryTable( $categories );
        self::assertIsString( $output );
        self::assertStringContainsString( 'caching', $output );
        self::assertStringContainsString( 'images', $output );
        self::assertStringContainsString( 'high', $output );
    }

    public function testFormatCategoryTableEmpty(): void {
        $output = $this->formatter->formatCategoryTable( [] );
        self::assertStringContainsString( 'No categories', $output );
    }

    public function testFormatTableWithNonScalarMetric(): void {
        $report = $this->getSampleReport();
        $report['metrics']['complex'] = [ 'nested' => 'value' ];
        $output = $this->formatter->formatTable( $report );

        self::assertStringContainsString( 'complex', $output );
    }
}
