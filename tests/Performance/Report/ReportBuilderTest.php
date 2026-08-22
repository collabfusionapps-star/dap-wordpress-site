<?php
declare(strict_types=1);

namespace Tests\Performance\Report;

use ModernTheme\Performance\Report\Recommendation;
use ModernTheme\Performance\Report\ReportBuilder;
use PHPUnit\Framework\TestCase;

/**
 * @covers \ModernTheme\Performance\Report\ReportBuilder
 */
class ReportBuilderTest extends TestCase {

    private ReportBuilder $builder;

    protected function setUp(): void {
        $this->builder = new ReportBuilder();
    }

    public function testSetUrlReturnsSelf(): void {
        $result = $this->builder->setUrl( 'https://example.com' );
        self::assertSame( $this->builder, $result );
    }

    public function testSetScoreClampsToZero(): void {
        $this->builder->setScore( -50 );
        $report = $this->builder->build();
        self::assertSame( 0, $report['score'] );
    }

    public function testSetScoreClampsToOneHundred(): void {
        $this->builder->setScore( 200 );
        $report = $this->builder->build();
        self::assertSame( 100, $report['score'] );
    }

    public function testSetScoreNormalValue(): void {
        $this->builder->setScore( 85 );
        $report = $this->builder->build();
        self::assertSame( 85, $report['score'] );
    }

    public function testAddRecommendationReturnsSelf(): void {
        $rec = new Recommendation( 'Test', 'Desc' );
        $result = $this->builder->addRecommendation( $rec );
        self::assertSame( $this->builder, $result );
    }

    public function testAddRecommendationsAddsMultiple(): void {
        $rec1 = new Recommendation( 'Test 1', 'Desc 1' );
        $rec2 = new Recommendation( 'Test 2', 'Desc 2' );

        $this->builder->addRecommendations( [ $rec1, $rec2 ] );
        $report = $this->builder->build();

        self::assertCount( 2, $report['recommendations'] );
    }

    public function testAddRecommendationsEmptyArray(): void {
        $this->builder->addRecommendations( [] );
        $report = $this->builder->build();

        self::assertCount( 0, $report['recommendations'] );
    }

    public function testSetMetricReturnsSelf(): void {
        $result = $this->builder->setMetric( 'ttfb', 1200 );
        self::assertSame( $this->builder, $result );
    }

    public function testSetMetricsSetsMultiple(): void {
        $this->builder->setMetrics( [ 'ttfb' => 1200, 'lcp' => 3000 ] );
        $report = $this->builder->build();

        self::assertSame( 1200, $report['metrics']['ttfb'] );
        self::assertSame( 3000, $report['metrics']['lcp'] );
    }

    public function testSetMetadataReturnsSelf(): void {
        $result = $this->builder->setMetadata( 'environment', 'production' );
        self::assertSame( $this->builder, $result );
    }

    public function testSetMetadataStoresValue(): void {
        $this->builder->setMetadata( 'environment', 'production' );
        $report = $this->builder->build();

        self::assertSame( 'production', $report['metadata']['environment'] );
    }

    public function testAddErrorReturnsSelf(): void {
        $result = $this->builder->addError( 'Something went wrong' );
        self::assertSame( $this->builder, $result );
    }

    public function testAddErrorRecordsError(): void {
        $this->builder->addError( 'Error 1' );
        $this->builder->addError( 'Error 2' );
        $report = $this->builder->build();

        self::assertCount( 2, $report['errors'] );
        self::assertSame( 'Error 1', $report['errors'][0] );
        self::assertSame( 'Error 2', $report['errors'][1] );
    }

    public function testBuildReturnsAllExpectedKeys(): void {
        $report = $this->builder->build();

        $expectedKeys = [ 'url', 'score', 'generated_at', 'metadata', 'metrics', 'recommendations', 'categories', 'errors', 'summary' ];
        foreach ( $expectedKeys as $key ) {
            self::assertArrayHasKey( $key, $report, "Missing key: $key" );
        }
    }

    public function testBuildUrlDefaultsToNull(): void {
        $report = $this->builder->build();
        self::assertNull( $report['url'] );
    }

    public function testBuildScoreDefaultsToNull(): void {
        $report = $this->builder->build();
        self::assertNull( $report['score'] );
    }

    public function testBuildRecommendationsAreSortedByPriorityDescending(): void {
        $low = new Recommendation( 'Low', 'Desc', Recommendation::IMPACT_LOW, Recommendation::EFFORT_HIGH );
        $high = new Recommendation( 'High', 'Desc', Recommendation::IMPACT_HIGH, Recommendation::EFFORT_LOW );
        $medium = new Recommendation( 'Medium', 'Desc', Recommendation::IMPACT_MEDIUM, Recommendation::EFFORT_MEDIUM );

        $this->builder->addRecommendations( [ $low, $high, $medium ] );
        $report = $this->builder->build();

        // High priority (9) should be first, then medium (4), then low (1).
        self::assertSame( 'High', $report['recommendations'][0]['title'] );
        self::assertSame( 'Medium', $report['recommendations'][1]['title'] );
        self::assertSame( 'Low', $report['recommendations'][2]['title'] );
    }

    public function testBuildSummaryCountsImpactLevels(): void {
        $this->builder->addRecommendation( new Recommendation( 'A', 'Desc', Recommendation::IMPACT_HIGH ) );
        $this->builder->addRecommendation( new Recommendation( 'B', 'Desc', Recommendation::IMPACT_HIGH ) );
        $this->builder->addRecommendation( new Recommendation( 'C', 'Desc', Recommendation::IMPACT_MEDIUM ) );
        $this->builder->addRecommendation( new Recommendation( 'D', 'Desc', Recommendation::IMPACT_LOW ) );

        $report = $this->builder->build();

        self::assertSame( 4, $report['summary']['total_recommendations'] );
        self::assertSame( 2, $report['summary']['high_impact'] );
        self::assertSame( 1, $report['summary']['medium_impact'] );
        self::assertSame( 1, $report['summary']['low_impact'] );
    }

    public function testBuildSummaryGradeA(): void {
        $this->builder->setScore( 95 );
        $report = $this->builder->build();
        self::assertSame( 'A', $report['summary']['grade'] );
    }

    public function testBuildSummaryGradeB(): void {
        $this->builder->setScore( 80 );
        $report = $this->builder->build();
        self::assertSame( 'B', $report['summary']['grade'] );
    }

    public function testBuildSummaryGradeC(): void {
        $this->builder->setScore( 60 );
        $report = $this->builder->build();
        self::assertSame( 'C', $report['summary']['grade'] );
    }

    public function testBuildSummaryGradeD(): void {
        $this->builder->setScore( 40 );
        $report = $this->builder->build();
        self::assertSame( 'D', $report['summary']['grade'] );
    }

    public function testBuildSummaryGradeF(): void {
        $this->builder->setScore( 20 );
        $report = $this->builder->build();
        self::assertSame( 'F', $report['summary']['grade'] );
    }

    public function testBuildSummaryGradeNAWhenScoreNull(): void {
        $report = $this->builder->build();
        self::assertSame( 'N/A', $report['summary']['grade'] );
    }

    public function testBuildCategoryBreakdownGroupsByCategory(): void {
        $rec1 = new Recommendation( 'A', 'Desc', Recommendation::IMPACT_HIGH, Recommendation::EFFORT_LOW, Recommendation::CATEGORY_CACHING );
        $rec2 = new Recommendation( 'B', 'Desc', Recommendation::IMPACT_MEDIUM, Recommendation::EFFORT_LOW, Recommendation::CATEGORY_CACHING );
        $rec3 = new Recommendation( 'C', 'Desc', Recommendation::IMPACT_LOW, Recommendation::EFFORT_LOW, Recommendation::CATEGORY_IMAGES );

        $this->builder->addRecommendations( [ $rec1, $rec2, $rec3 ] );
        $report = $this->builder->build();

        self::assertArrayHasKey( 'caching', $report['categories'] );
        self::assertArrayHasKey( 'images', $report['categories'] );
        self::assertSame( 2, $report['categories']['caching']['count'] );
        self::assertSame( 1, $report['categories']['images']['count'] );
    }

    public function testBuildCategoryBreakdownTopImpact(): void {
        $rec1 = new Recommendation( 'A', 'Desc', Recommendation::IMPACT_LOW, Recommendation::EFFORT_LOW, Recommendation::CATEGORY_CACHING );
        $rec2 = new Recommendation( 'B', 'Desc', Recommendation::IMPACT_HIGH, Recommendation::EFFORT_LOW, Recommendation::CATEGORY_CACHING );

        $this->builder->addRecommendations( [ $rec1, $rec2 ] );
        $report = $this->builder->build();

        self::assertSame( 'high', $report['categories']['caching']['top_impact'] );
    }

    public function testBuildCategoryBreakdownAveragePriority(): void {
        $rec1 = new Recommendation( 'A', 'Desc', Recommendation::IMPACT_HIGH, Recommendation::EFFORT_LOW, Recommendation::CATEGORY_CACHING );
        // priority score = 3 * (4-1) = 9
        $rec2 = new Recommendation( 'B', 'Desc', Recommendation::IMPACT_LOW, Recommendation::EFFORT_HIGH, Recommendation::CATEGORY_CACHING );
        // priority score = 1 * (4-3) = 1

        $this->builder->addRecommendations( [ $rec1, $rec2 ] );
        $report = $this->builder->build();

        self::assertSame( 5.0, $report['categories']['caching']['average_priority'] );
    }

    public function testBuildRecommendationArrayContainsPriorityScore(): void {
        $rec = new Recommendation( 'Test', 'Desc', Recommendation::IMPACT_HIGH, Recommendation::EFFORT_LOW );
        $this->builder->addRecommendation( $rec );
        $report = $this->builder->build();

        self::assertArrayHasKey( 'priority_score', $report['recommendations'][0] );
        self::assertSame( 9, $report['recommendations'][0]['priority_score'] );
    }

    public function testBuildWithNoRecommendations(): void {
        $report = $this->builder->build();

        self::assertSame( [], $report['recommendations'] );
        self::assertSame( [], $report['categories'] );
        self::assertSame( 0, $report['summary']['total_recommendations'] );
        self::assertSame( 0, $report['summary']['high_impact'] );
        self::assertSame( 0, $report['summary']['medium_impact'] );
        self::assertSame( 0, $report['summary']['low_impact'] );
    }
}
