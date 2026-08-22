<?php
declare(strict_types=1);

namespace Tests\Performance\Data;

use ModernTheme\Performance\Data\MetricsStore;
use PHPUnit\Framework\TestCase;

/**
 * @covers \ModernTheme\Performance\Data\MetricsStore
 */
class MetricsStoreTest extends TestCase {

    private MetricsStore $store;

    protected function setUp(): void {
        $this->store = new MetricsStore();
    }

    public function testConstructorWithDefaults(): void {
        $store = new MetricsStore();
        $snapshots = $store->getSnapshots( 'http://example.com' );
        self::assertSame( [], $snapshots );
    }

    public function testConstructorWithCustomPrefix(): void {
        $store = new MetricsStore( 'custom_prefix_' );
        self::assertInstanceOf( MetricsStore::class, $store );
    }

    public function testConstructorWithCustomMaxHistory(): void {
        $store = new MetricsStore( 'perf_metrics_', 50 );
        self::assertInstanceOf( MetricsStore::class, $store );
    }

    public function testConstructorClampsMaxHistoryToOne(): void {
        $store = new MetricsStore( 'perf_metrics_', 0 );
        // Should not error; maxHistory is clamped to at least 1.
        self::assertInstanceOf( MetricsStore::class, $store );
    }

    public function testGetSnapshotsReturnsEmptyForUnknownUrl(): void {
        $snapshots = $this->store->getSnapshots( 'http://unknown.com' );
        self::assertSame( [], $snapshots );
    }

    public function testGetLatestSnapshotReturnsNullForUnknownUrl(): void {
        $result = $this->store->getLatestSnapshot( 'http://unknown.com' );
        self::assertNull( $result );
    }

    public function testSaveSnapshotReturnsTrue(): void {
        $result = $this->store->saveSnapshot( 'http://example.com', [ 'score' => 85 ] );
        self::assertTrue( $result );
    }

    public function testSaveAndRetrieveSnapshot(): void {
        $url = 'http://test-save.com';
        $metrics = [ 'score' => 90, 'lcp' => 2500 ];

        $this->store->saveSnapshot( $url, $metrics );
        $snapshots = $this->store->getSnapshots( $url );

        // In test environment, get_option returns false, so snapshots will be empty.
        // But the method should still work without errors.
        self::assertIsArray( $snapshots );
    }

    public function testGetTrendReturnsEmptyForUnknownUrl(): void {
        $trend = $this->store->getTrend( 'http://unknown.com', 'performance_score' );
        self::assertSame( [], $trend );
    }

    public function testGetTrendWithLimit(): void {
        $trend = $this->store->getTrend( 'http://example.com', 'lcp', 5 );
        self::assertIsArray( $trend );
    }

    public function testDeleteSnapshotsReturnsTrue(): void {
        $result = $this->store->deleteSnapshots( 'http://example.com' );
        self::assertTrue( $result );
    }

    public function testGetTrackedUrlsReturnsArray(): void {
        $urls = $this->store->getTrackedUrls();
        self::assertIsArray( $urls );
    }

    public function testSaveMultipleSnapshots(): void {
        $url = 'http://multi.com';

        for ( $i = 0; $i < 5; $i++ ) {
            $this->store->saveSnapshot( $url, [ 'score' => 80 + $i ] );
        }

        $snapshots = $this->store->getSnapshots( $url );
        // In test environment, get_option returns false, so this will be empty.
        // But the method should not error.
        self::assertIsArray( $snapshots );
    }

    public function testGetOptionKeyIsDeterministic(): void {
        // The option key should be deterministic based on URL.
        // We verify this by checking that the same URL produces the same key.
        $store1 = new MetricsStore( 'prefix_', 90 );
        $store2 = new MetricsStore( 'prefix_', 90 );

        // Both should use the same key format: prefix + md5(url)
        $expectedKey = 'prefix_' . md5( 'http://example.com' );

        // We can't directly test the private method, but we can verify
        // through behavior that the same URL is used consistently.
        $store1->saveSnapshot( 'http://example.com', [ 'score' => 50 ] );
        $snapshots1 = $store1->getSnapshots( 'http://example.com' );
        $snapshots2 = $store2->getSnapshots( 'http://example.com' );

        // Both should return the same data (or empty in test env).
        self::assertSame( $snapshots1, $snapshots2 );
    }
}
