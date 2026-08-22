<?php
declare(strict_types=1);

namespace Tests\Performance\Report;

use ModernTheme\Performance\Report\Recommendation;
use PHPUnit\Framework\TestCase;

/**
 * @covers \ModernTheme\Performance\Report\Recommendation
 */
class RecommendationTest extends TestCase {

    public function testGetTitle(): void {
        $rec = new Recommendation( 'Enable caching', 'Description here' );
        self::assertSame( 'Enable caching', $rec->getTitle() );
    }

    public function testGetDescription(): void {
        $rec = new Recommendation( 'Test', 'A detailed description.' );
        self::assertSame( 'A detailed description.', $rec->getDescription() );
    }

    public function testGetImpactDefault(): void {
        $rec = new Recommendation( 'Test', 'Desc' );
        self::assertSame( Recommendation::IMPACT_MEDIUM, $rec->getImpact() );
    }

    public function testGetImpactHigh(): void {
        $rec = new Recommendation( 'Test', 'Desc', Recommendation::IMPACT_HIGH );
        self::assertSame( Recommendation::IMPACT_HIGH, $rec->getImpact() );
    }

    public function testGetImpactLow(): void {
        $rec = new Recommendation( 'Test', 'Desc', Recommendation::IMPACT_LOW );
        self::assertSame( Recommendation::IMPACT_LOW, $rec->getImpact() );
    }

    public function testGetEffortDefault(): void {
        $rec = new Recommendation( 'Test', 'Desc' );
        self::assertSame( Recommendation::EFFORT_MEDIUM, $rec->getEffort() );
    }

    public function testGetEffortLow(): void {
        $rec = new Recommendation( 'Test', 'Desc', Recommendation::IMPACT_HIGH, Recommendation::EFFORT_LOW );
        self::assertSame( Recommendation::EFFORT_LOW, $rec->getEffort() );
    }

    public function testGetEffortHigh(): void {
        $rec = new Recommendation( 'Test', 'Desc', Recommendation::IMPACT_HIGH, Recommendation::EFFORT_HIGH );
        self::assertSame( Recommendation::EFFORT_HIGH, $rec->getEffort() );
    }

    public function testGetCategoryDefault(): void {
        $rec = new Recommendation( 'Test', 'Desc' );
        self::assertSame( Recommendation::CATEGORY_GENERAL, $rec->getCategory() );
    }

    public function testGetCategoryCaching(): void {
        $rec = new Recommendation( 'Test', 'Desc', Recommendation::IMPACT_HIGH, Recommendation::EFFORT_MEDIUM, Recommendation::CATEGORY_CACHING );
        self::assertSame( Recommendation::CATEGORY_CACHING, $rec->getCategory() );
    }

    public function testGetStepsReturnsArray(): void {
        $steps = [ 'Step 1', 'Step 2', 'Step 3' ];
        $rec = new Recommendation( 'Test', 'Desc', Recommendation::IMPACT_HIGH, Recommendation::EFFORT_LOW, Recommendation::CATEGORY_GENERAL, $steps );

        self::assertSame( $steps, $rec->getSteps() );
        self::assertCount( 3, $rec->getSteps() );
    }

    public function testGetStepsEmptyByDefault(): void {
        $rec = new Recommendation( 'Test', 'Desc' );
        self::assertSame( [], $rec->getSteps() );
    }

    public function testGetEstimatedImprovementDefault(): void {
        $rec = new Recommendation( 'Test', 'Desc' );
        self::assertSame( 0, $rec->getEstimatedImprovement() );
    }

    public function testGetEstimatedImprovement(): void {
        $rec = new Recommendation( 'Test', 'Desc', Recommendation::IMPACT_HIGH, Recommendation::EFFORT_LOW, Recommendation::CATEGORY_GENERAL, [], 25 );
        self::assertSame( 25, $rec->getEstimatedImprovement() );
    }

    public function testGetMetricKeyDefaultIsNull(): void {
        $rec = new Recommendation( 'Test', 'Desc' );
        self::assertNull( $rec->getMetricKey() );
    }

    public function testGetMetricKey(): void {
        $rec = new Recommendation( 'Test', 'Desc', Recommendation::IMPACT_HIGH, Recommendation::EFFORT_LOW, Recommendation::CATEGORY_GENERAL, [], 25, 'ttfb' );
        self::assertSame( 'ttfb', $rec->getMetricKey() );
    }

    public function testEstimatedImprovementClampedToZero(): void {
        $rec = new Recommendation( 'Test', 'Desc', Recommendation::IMPACT_HIGH, Recommendation::EFFORT_LOW, Recommendation::CATEGORY_GENERAL, [], -50 );
        self::assertSame( 0, $rec->getEstimatedImprovement() );
    }

    public function testEstimatedImprovementClampedToOneHundred(): void {
        $rec = new Recommendation( 'Test', 'Desc', Recommendation::IMPACT_HIGH, Recommendation::EFFORT_LOW, Recommendation::CATEGORY_GENERAL, [], 200 );
        self::assertSame( 100, $rec->getEstimatedImprovement() );
    }

    public function testPriorityScoreHighImpactLowEffort(): void {
        $rec = new Recommendation( 'Test', 'Desc', Recommendation::IMPACT_HIGH, Recommendation::EFFORT_LOW );
        // 3 * (4 - 1) = 9
        self::assertSame( 9, $rec->getPriorityScore() );
    }

    public function testPriorityScoreHighImpactMediumEffort(): void {
        $rec = new Recommendation( 'Test', 'Desc', Recommendation::IMPACT_HIGH, Recommendation::EFFORT_MEDIUM );
        // 3 * (4 - 2) = 6
        self::assertSame( 6, $rec->getPriorityScore() );
    }

    public function testPriorityScoreHighImpactHighEffort(): void {
        $rec = new Recommendation( 'Test', 'Desc', Recommendation::IMPACT_HIGH, Recommendation::EFFORT_HIGH );
        // 3 * (4 - 3) = 3
        self::assertSame( 3, $rec->getPriorityScore() );
    }

    public function testPriorityScoreMediumImpactLowEffort(): void {
        $rec = new Recommendation( 'Test', 'Desc', Recommendation::IMPACT_MEDIUM, Recommendation::EFFORT_LOW );
        // 2 * (4 - 1) = 6
        self::assertSame( 6, $rec->getPriorityScore() );
    }

    public function testPriorityScoreLowImpactLowEffort(): void {
        $rec = new Recommendation( 'Test', 'Desc', Recommendation::IMPACT_LOW, Recommendation::EFFORT_LOW );
        // 1 * (4 - 1) = 3
        self::assertSame( 3, $rec->getPriorityScore() );
    }

    public function testPriorityScoreLowImpactHighEffort(): void {
        $rec = new Recommendation( 'Test', 'Desc', Recommendation::IMPACT_LOW, Recommendation::EFFORT_HIGH );
        // 1 * (4 - 3) = 1
        self::assertSame( 1, $rec->getPriorityScore() );
    }

    public function testPriorityScoreUnknownImpactDefaultsToOne(): void {
        $rec = new Recommendation( 'Test', 'Desc', 'unknown', Recommendation::EFFORT_LOW );
        // 1 * (4 - 1) = 3
        self::assertSame( 3, $rec->getPriorityScore() );
    }

    public function testPriorityScoreUnknownEffortDefaultsToTwo(): void {
        $rec = new Recommendation( 'Test', 'Desc', Recommendation::IMPACT_HIGH, 'unknown' );
        // 3 * (4 - 2) = 6
        self::assertSame( 6, $rec->getPriorityScore() );
    }

    public function testToArrayContainsAllFields(): void {
        $rec = new Recommendation(
            'Enable caching',
            'No page caching detected.',
            Recommendation::IMPACT_HIGH,
            Recommendation::EFFORT_MEDIUM,
            Recommendation::CATEGORY_CACHING,
            [ 'Step 1', 'Step 2' ],
            30,
            'ttfb'
        );

        $array = $rec->toArray();

        self::assertSame( 'Enable caching', $array['title'] );
        self::assertSame( 'No page caching detected.', $array['description'] );
        self::assertSame( Recommendation::IMPACT_HIGH, $array['impact'] );
        self::assertSame( Recommendation::EFFORT_MEDIUM, $array['effort'] );
        self::assertSame( Recommendation::CATEGORY_CACHING, $array['category'] );
        self::assertSame( [ 'Step 1', 'Step 2' ], $array['steps'] );
        self::assertSame( 30, $array['estimated_improvement'] );
        self::assertSame( 'ttfb', $array['metric_key'] );
        self::assertArrayHasKey( 'priority_score', $array );
    }

    public function testConstantsAreCorrect(): void {
        self::assertSame( 'high', Recommendation::IMPACT_HIGH );
        self::assertSame( 'medium', Recommendation::IMPACT_MEDIUM );
        self::assertSame( 'low', Recommendation::IMPACT_LOW );

        self::assertSame( 'high', Recommendation::EFFORT_HIGH );
        self::assertSame( 'medium', Recommendation::EFFORT_MEDIUM );
        self::assertSame( 'low', Recommendation::EFFORT_LOW );

        self::assertSame( 'page-speed', Recommendation::CATEGORY_PAGE_SPEED );
        self::assertSame( 'database', Recommendation::CATEGORY_DATABASE );
        self::assertSame( 'assets', Recommendation::CATEGORY_ASSETS );
        self::assertSame( 'images', Recommendation::CATEGORY_IMAGES );
        self::assertSame( 'caching', Recommendation::CATEGORY_CACHING );
        self::assertSame( 'hosting', Recommendation::CATEGORY_HOSTING );
        self::assertSame( 'general', Recommendation::CATEGORY_GENERAL );
    }
}
