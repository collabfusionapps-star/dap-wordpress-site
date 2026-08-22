<?php
declare(strict_types=1);

namespace Tests\Performance\Services;

use ModernTheme\Performance\Report\Recommendation;
use ModernTheme\Performance\Services\DatabaseService;
use PHPUnit\Framework\TestCase;

/**
 * @covers \ModernTheme\Performance\Services\DatabaseService
 */
class DatabaseServiceTest extends TestCase {

    public function testConstructorWithDefaults(): void {
        $service = new DatabaseService();
        $analysis = $service->analyze();

        self::assertIsArray( $analysis );
        self::assertArrayHasKey( 'tables', $analysis );
        self::assertArrayHasKey( 'autoloaded_options', $analysis );
        self::assertArrayHasKey( 'transients', $analysis );
        self::assertArrayHasKey( 'revisions', $analysis );
        self::assertArrayHasKey( 'post_meta_bloat', $analysis );
        self::assertArrayHasKey( 'missing_indexes', $analysis );
    }

    public function testConstructorWithCustomThresholds(): void {
        $service = new DatabaseService( 1024, 100, 5 );
        $analysis = $service->analyze();

        self::assertIsArray( $analysis );
    }

    public function testAnalyzeReturnsEmptyTables(): void {
        $service = new DatabaseService();
        $analysis = $service->analyze();

        self::assertIsArray( $analysis['tables'] );
    }

    public function testAnalyzeReturnsEmptyAutoloadedOptions(): void {
        $service = new DatabaseService();
        $analysis = $service->analyze();

        self::assertArrayHasKey( 'total_size_bytes', $analysis['autoloaded_options'] );
        self::assertSame( 0, $analysis['autoloaded_options']['total_size_bytes'] );
        self::assertSame( [], $analysis['autoloaded_options']['options'] );
    }

    public function testAnalyzeReturnsEmptyTransients(): void {
        $service = new DatabaseService();
        $analysis = $service->analyze();

        self::assertArrayHasKey( 'count', $analysis['transients'] );
        self::assertSame( 0, $analysis['transients']['count'] );
        self::assertArrayHasKey( 'expired_count', $analysis['transients'] );
        self::assertArrayHasKey( 'sample', $analysis['transients'] );
    }

    public function testAnalyzeReturnsEmptyRevisions(): void {
        $service = new DatabaseService();
        $analysis = $service->analyze();

        self::assertArrayHasKey( 'total_revisions', $analysis['revisions'] );
        self::assertSame( 0, $analysis['revisions']['total_revisions'] );
    }

    public function testAnalyzeReturnsEmptyPostMetaBloat(): void {
        $service = new DatabaseService();
        $analysis = $service->analyze();

        self::assertArrayHasKey( 'total_rows', $analysis['post_meta_bloat'] );
        self::assertSame( 0, $analysis['post_meta_bloat']['total_rows'] );
    }

    public function testGenerateRecommendationsReturnsArray(): void {
        $service = new DatabaseService();
        $analysis = $service->analyze();
        $recs = $service->generateRecommendations( $analysis );

        self::assertIsArray( $recs );
        foreach ( $recs as $rec ) {
            self::assertInstanceOf( Recommendation::class, $rec );
        }
    }

    public function testGenerateRecommendationsWithTableOverhead(): void {
        $service = new DatabaseService();
        $analysis = [
            'tables' => [
                [ 'name' => 'wp_posts', 'engine' => 'InnoDB', 'rows' => 1000, 'overhead_bytes' => 20971520 ],
            ],
            'autoloaded_options' => [ 'total_size_bytes' => 0, 'options' => [] ],
            'transients' => [ 'count' => 0, 'expired_count' => 0, 'sample' => [] ],
            'revisions' => [ 'total_revisions' => 0, 'posts_with_revisions' => 0 ],
            'post_meta_bloat' => [ 'total_rows' => 0, 'posts_with_meta' => 0, 'top_keys' => [] ],
            'missing_indexes' => [],
        ];

        $recs = $service->generateRecommendations( $analysis );

        $titles = array_map( fn( $r ) => $r->getTitle(), $recs );
        self::assertContains( 'Optimize database tables with overhead', $titles );
    }

    public function testGenerateRecommendationsWithLargeAutoload(): void {
        $service = new DatabaseService( 100 ); // Low threshold.
        $analysis = [
            'tables' => [],
            'autoloaded_options' => [
                'total_size_bytes' => 5000,
                'options' => [
                    [ 'name' => 'big_option', 'size_bytes' => 5000 ],
                ],
            ],
            'transients' => [ 'count' => 0, 'expired_count' => 0, 'sample' => [] ],
            'revisions' => [ 'total_revisions' => 0, 'posts_with_revisions' => 0 ],
            'post_meta_bloat' => [ 'total_rows' => 0, 'posts_with_meta' => 0, 'top_keys' => [] ],
            'missing_indexes' => [],
        ];

        $recs = $service->generateRecommendations( $analysis );

        $titles = array_map( fn( $r ) => $r->getTitle(), $recs );
        self::assertContains( 'Reduce autoloaded options size', $titles );
    }

    public function testGenerateRecommendationsWithTooManyTransients(): void {
        $service = new DatabaseService( 524288, 100 ); // Low transient threshold.
        $analysis = [
            'tables' => [],
            'autoloaded_options' => [ 'total_size_bytes' => 0, 'options' => [] ],
            'transients' => [ 'count' => 200, 'expired_count' => 50, 'sample' => [] ],
            'revisions' => [ 'total_revisions' => 0, 'posts_with_revisions' => 0 ],
            'post_meta_bloat' => [ 'total_rows' => 0, 'posts_with_meta' => 0, 'top_keys' => [] ],
            'missing_indexes' => [],
        ];

        $recs = $service->generateRecommendations( $analysis );

        $titles = array_map( fn( $r ) => $r->getTitle(), $recs );
        self::assertContains( 'Clean up expired transients', $titles );
    }

    public function testGenerateRecommendationsWithTooManyRevisions(): void {
        $service = new DatabaseService( 524288, 500, 5 );
        $analysis = [
            'tables' => [],
            'autoloaded_options' => [ 'total_size_bytes' => 0, 'options' => [] ],
            'transients' => [ 'count' => 0, 'expired_count' => 0, 'sample' => [] ],
            'revisions' => [ 'total_revisions' => 100, 'posts_with_revisions' => 10 ],
            'post_meta_bloat' => [ 'total_rows' => 0, 'posts_with_meta' => 0, 'top_keys' => [] ],
            'missing_indexes' => [],
        ];

        $recs = $service->generateRecommendations( $analysis );

        $titles = array_map( fn( $r ) => $r->getTitle(), $recs );
        self::assertContains( 'Limit post revisions', $titles );
    }

    public function testGenerateRecommendationsWithPostMetaBloat(): void {
        $service = new DatabaseService();
        $analysis = [
            'tables' => [],
            'autoloaded_options' => [ 'total_size_bytes' => 0, 'options' => [] ],
            'transients' => [ 'count' => 0, 'expired_count' => 0, 'sample' => [] ],
            'revisions' => [ 'total_revisions' => 0, 'posts_with_revisions' => 0 ],
            'post_meta_bloat' => [ 'total_rows' => 150000, 'posts_with_meta' => 5000, 'top_keys' => [] ],
            'missing_indexes' => [],
        ];

        $recs = $service->generateRecommendations( $analysis );

        $titles = array_map( fn( $r ) => $r->getTitle(), $recs );
        self::assertContains( 'Optimize post meta storage', $titles );
    }

    public function testGenerateRecommendationsWithMissingIndexes(): void {
        $service = new DatabaseService();
        $analysis = [
            'tables' => [],
            'autoloaded_options' => [ 'total_size_bytes' => 0, 'options' => [] ],
            'transients' => [ 'count' => 0, 'expired_count' => 0, 'sample' => [] ],
            'revisions' => [ 'total_revisions' => 0, 'posts_with_revisions' => 0 ],
            'post_meta_bloat' => [ 'total_rows' => 0, 'posts_with_meta' => 0, 'top_keys' => [] ],
            'missing_indexes' => [
                [ 'table' => 'wp_postmeta', 'index_name' => 'meta_key_post_id', 'suggestion' => 'postmeta on (meta_key, post_id)' ],
            ],
        ];

        $recs = $service->generateRecommendations( $analysis );

        $titles = array_map( fn( $r ) => $r->getTitle(), $recs );
        self::assertContains( 'Add missing index: postmeta on (meta_key, post_id)', $titles );
    }

    public function testGenerateRecommendationsWithNoIssues(): void {
        $service = new DatabaseService();
        $analysis = [
            'tables' => [],
            'autoloaded_options' => [ 'total_size_bytes' => 0, 'options' => [] ],
            'transients' => [ 'count' => 0, 'expired_count' => 0, 'sample' => [] ],
            'revisions' => [ 'total_revisions' => 0, 'posts_with_revisions' => 0 ],
            'post_meta_bloat' => [ 'total_rows' => 0, 'posts_with_meta' => 0, 'top_keys' => [] ],
            'missing_indexes' => [],
        ];

        $recs = $service->generateRecommendations( $analysis );

        self::assertEmpty( $recs );
    }

    public function testGenerateRecommendationsWithAverageRevisionsAtThreshold(): void {
        $service = new DatabaseService( 524288, 500, 10 );
        $analysis = [
            'tables' => [],
            'autoloaded_options' => [ 'total_size_bytes' => 0, 'options' => [] ],
            'transients' => [ 'count' => 0, 'expired_count' => 0, 'sample' => [] ],
            'revisions' => [ 'total_revisions' => 100, 'posts_with_revisions' => 10 ],
            'post_meta_bloat' => [ 'total_rows' => 0, 'posts_with_meta' => 0, 'top_keys' => [] ],
            'missing_indexes' => [],
        ];

        $recs = $service->generateRecommendations( $analysis );

        // Average is exactly 10, which is not > 10, so no recommendation.
        $titles = array_map( fn( $r ) => $r->getTitle(), $recs );
        self::assertNotContains( 'Limit post revisions', $titles );
    }
}
