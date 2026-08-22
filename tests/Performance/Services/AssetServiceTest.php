<?php
declare(strict_types=1);

namespace Tests\Performance\Services;

use ModernTheme\Performance\Report\Recommendation;
use ModernTheme\Performance\Services\AssetService;
use PHPUnit\Framework\TestCase;

/**
 * @covers \ModernTheme\Performance\Services\AssetService
 */
class AssetServiceTest extends TestCase {

    private AssetService $service;

    protected function setUp(): void {
        $this->service = new AssetService();
    }

    public function testConstructorWithDefaults(): void {
        $service = new AssetService();
        $analysis = $service->analyze();

        self::assertSame( [], $analysis['deferable_scripts'] );
        self::assertSame( [], $analysis['async_styles'] );
    }

    public function testConstructorWithCustomDeferableScripts(): void {
        $service = new AssetService( [ 'custom-script' ], [ 'custom-style' ] );
        $analysis = $service->analyze();

        self::assertContains( 'custom-script', $analysis['deferable_scripts'] );
        self::assertContains( 'custom-style', $analysis['async_styles'] );
    }

    public function testAnalyzeReturnsExpectedKeys(): void {
        $analysis = $this->service->analyze();

        self::assertArrayHasKey( 'scripts', $analysis );
        self::assertArrayHasKey( 'styles', $analysis );
        self::assertArrayHasKey( 'total_scripts', $analysis );
        self::assertArrayHasKey( 'total_styles', $analysis );
        self::assertArrayHasKey( 'header_scripts', $analysis );
        self::assertArrayHasKey( 'deferable_scripts', $analysis );
        self::assertArrayHasKey( 'async_styles', $analysis );
        self::assertArrayHasKey( 'has_jquery', $analysis );
        self::assertArrayHasKey( 'has_jquery_migrate', $analysis );
    }

    public function testAnalyzeWithNoScripts(): void {
        $analysis = $this->service->analyze();

        self::assertSame( 0, $analysis['total_scripts'] );
        self::assertSame( 0, $analysis['total_styles'] );
        self::assertSame( 0, $analysis['header_scripts'] );
        self::assertFalse( $analysis['has_jquery'] );
        self::assertFalse( $analysis['has_jquery_migrate'] );
    }

    public function testGenerateRecommendationsReturnsArray(): void {
        $analysis = $this->service->analyze();
        $recs = $this->service->generateRecommendations( $analysis );

        self::assertIsArray( $recs );
        foreach ( $recs as $rec ) {
            self::assertInstanceOf( Recommendation::class, $rec );
        }
    }

    public function testGenerateRecommendationsWithTooManyHeaderScripts(): void {
        $analysis = [
            'scripts'               => [],
            'styles'                => [],
            'total_scripts'         => 10,
            'total_styles'          => 3,
            'header_scripts'        => 5,
            'deferable_scripts'     => [],
            'async_styles'          => [],
            'has_jquery'            => false,
            'has_jquery_migrate'    => false,
        ];

        $recs = $this->service->generateRecommendations( $analysis );

        $titles = array_map( fn( $r ) => $r->getTitle(), $recs );
        self::assertContains( 'Move scripts to footer or add defer attributes', $titles );
    }

    public function testGenerateRecommendationsWithTooManyScripts(): void {
        $analysis = [
            'scripts'               => [],
            'styles'                => [],
            'total_scripts'         => 20,
            'total_styles'          => 3,
            'header_scripts'        => 2,
            'deferable_scripts'     => [],
            'async_styles'          => [],
            'has_jquery'            => false,
            'has_jquery_migrate'    => false,
        ];

        $recs = $this->service->generateRecommendations( $analysis );

        $titles = array_map( fn( $r ) => $r->getTitle(), $recs );
        self::assertContains( 'Reduce total number of JavaScript files', $titles );
    }

    public function testGenerateRecommendationsWithTooManyStyles(): void {
        $analysis = [
            'scripts'               => [],
            'styles'                => [],
            'total_scripts'         => 5,
            'total_styles'          => 8,
            'header_scripts'        => 2,
            'deferable_scripts'     => [],
            'async_styles'          => [],
            'has_jquery'            => false,
            'has_jquery_migrate'    => false,
        ];

        $recs = $this->service->generateRecommendations( $analysis );

        $titles = array_map( fn( $r ) => $r->getTitle(), $recs );
        self::assertContains( 'Consolidate and inline critical CSS', $titles );
    }

    public function testGenerateRecommendationsWithJqueryAndMigrate(): void {
        $analysis = [
            'scripts'               => [],
            'styles'                => [],
            'total_scripts'         => 5,
            'total_styles'          => 3,
            'header_scripts'        => 2,
            'deferable_scripts'     => [],
            'async_styles'          => [],
            'has_jquery'            => true,
            'has_jquery_migrate'    => true,
        ];

        $recs = $this->service->generateRecommendations( $analysis );

        $titles = array_map( fn( $r ) => $r->getTitle(), $recs );
        self::assertContains( 'Remove jQuery Migrate', $titles );
    }

    public function testGenerateRecommendationsWithNoIssues(): void {
        $analysis = [
            'scripts'               => [],
            'styles'                => [],
            'total_scripts'         => 10,
            'total_styles'          => 3,
            'header_scripts'        => 2,
            'deferable_scripts'     => [],
            'async_styles'          => [],
            'has_jquery'            => false,
            'has_jquery_migrate'    => false,
        ];

        $recs = $this->service->generateRecommendations( $analysis );

        self::assertEmpty( $recs );
    }

    public function testGenerateRecommendationsWithExactlyThreeHeaderScripts(): void {
        $analysis = [
            'scripts'               => [],
            'styles'                => [],
            'total_scripts'         => 3,
            'total_styles'          => 3,
            'header_scripts'        => 3,
            'deferable_scripts'     => [],
            'async_styles'          => [],
            'has_jquery'            => false,
            'has_jquery_migrate'    => false,
        ];

        $recs = $this->service->generateRecommendations( $analysis );

        // 3 is not > 3, so no recommendation.
        $titles = array_map( fn( $r ) => $r->getTitle(), $recs );
        self::assertNotContains( 'Move scripts to footer or add defer attributes', $titles );
    }

    public function testGenerateRecommendationsWithExactlyFifteenScripts(): void {
        $analysis = [
            'scripts'               => [],
            'styles'                => [],
            'total_scripts'         => 15,
            'total_styles'          => 3,
            'header_scripts'        => 2,
            'deferable_scripts'     => [],
            'async_styles'          => [],
            'has_jquery'            => false,
            'has_jquery_migrate'    => false,
        ];

        $recs = $this->service->generateRecommendations( $analysis );

        // 15 is not > 15, so no recommendation.
        $titles = array_map( fn( $r ) => $r->getTitle(), $recs );
        self::assertNotContains( 'Reduce total number of JavaScript files', $titles );
    }

    public function testGenerateRecommendationsWithExactlyFiveStyles(): void {
        $analysis = [
            'scripts'               => [],
            'styles'                => [],
            'total_scripts'         => 5,
            'total_styles'          => 5,
            'header_scripts'        => 2,
            'deferable_scripts'     => [],
            'async_styles'          => [],
            'has_jquery'            => false,
            'has_jquery_migrate'    => false,
        ];

        $recs = $this->service->generateRecommendations( $analysis );

        // 5 is not > 5, so no recommendation.
        $titles = array_map( fn( $r ) => $r->getTitle(), $recs );
        self::assertNotContains( 'Consolidate and inline critical CSS', $titles );
    }
}
