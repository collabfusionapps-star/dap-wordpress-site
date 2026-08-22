<?php
declare(strict_types=1);

namespace Tests\Performance\Services;

use ModernTheme\Performance\Report\Recommendation;
use ModernTheme\Performance\Services\CacheService;
use PHPUnit\Framework\TestCase;

/**
 * @covers \ModernTheme\Performance\Services\CacheService
 */
class CacheServiceTest extends TestCase {

    private CacheService $service;

    protected function setUp(): void {
        $this->service = new CacheService();
    }

    public function testAnalyzeReturnsArray(): void {
        $result = $this->service->analyze();
        self::assertIsArray( $result );
    }

    public function testAnalyzeReturnsExpectedKeys(): void {
        $result = $this->service->analyze();

        self::assertArrayHasKey( 'has_page_cache', $result );
        self::assertArrayHasKey( 'has_object_cache', $result );
        self::assertArrayHasKey( 'object_cache_type', $result );
        self::assertArrayHasKey( 'htaccess_cache_headers', $result );
        self::assertArrayHasKey( 'server_cache_headers', $result );
        self::assertArrayHasKey( 'opcache_enabled', $result );
        self::assertArrayHasKey( 'opcache_statistics', $result );
        self::assertArrayHasKey( 'wp_cache_constant', $result );
    }

    public function testGenerateRecommendationsReturnsArray(): void {
        $analysis = $this->service->analyze();
        $recs = $this->service->generateRecommendations( $analysis );

        self::assertIsArray( $recs );
        foreach ( $recs as $rec ) {
            self::assertInstanceOf( Recommendation::class, $rec );
        }
    }

    public function testGenerateRecommendationsWhenNoPageCache(): void {
        $analysis = [
            'has_page_cache'         => false,
            'has_object_cache'       => false,
            'object_cache_type'      => 'unknown',
            'htaccess_cache_headers' => false,
            'server_cache_headers'   => [],
            'opcache_enabled'        => false,
            'opcache_statistics'     => [],
            'wp_cache_constant'      => false,
        ];

        $recs = $this->service->generateRecommendations( $analysis );

        // Should recommend page caching, object caching, CDN, browser caching, opcache.
        self::assertGreaterThanOrEqual( 4, count( $recs ) );

        $titles = array_map( fn( $r ) => $r->getTitle(), $recs );
        self::assertContains( 'Enable page caching', $titles );
        self::assertContains( 'Implement object caching (Redis)', $titles );
        self::assertContains( 'Add a CDN for static assets', $titles );
        self::assertContains( 'Set browser caching headers', $titles );
        self::assertContains( 'Enable PHP OpCache', $titles );
    }

    public function testGenerateRecommendationsWhenPageCacheActive(): void {
        $analysis = [
            'has_page_cache'         => true,
            'has_object_cache'       => false,
            'object_cache_type'      => 'unknown',
            'htaccess_cache_headers' => false,
            'server_cache_headers'   => [],
            'opcache_enabled'        => true,
            'opcache_statistics'     => [],
            'wp_cache_constant'      => true,
        ];

        $recs = $this->service->generateRecommendations( $analysis );

        $titles = array_map( fn( $r ) => $r->getTitle(), $recs );
        self::assertContains( 'Review page cache configuration', $titles );
        self::assertNotContains( 'Enable page caching', $titles );
    }

    public function testGenerateRecommendationsWhenObjectCacheActive(): void {
        $analysis = [
            'has_page_cache'         => true,
            'has_object_cache'       => true,
            'object_cache_type'      => 'redis',
            'htaccess_cache_headers' => true,
            'server_cache_headers'   => [ 'cache_control' => 'public' ],
            'opcache_enabled'        => true,
            'opcache_statistics'     => [],
            'wp_cache_constant'      => true,
        ];

        $recs = $this->service->generateRecommendations( $analysis );

        $titles = array_map( fn( $r ) => $r->getTitle(), $recs );
        self::assertContains( 'Optimize object cache (redis) configuration', $titles );
    }

    public function testGenerateRecommendationsWhenOpcacheFull(): void {
        $analysis = [
            'has_page_cache'         => true,
            'has_object_cache'       => true,
            'object_cache_type'      => 'redis',
            'htaccess_cache_headers' => true,
            'server_cache_headers'   => [ 'cache_control' => 'public' ],
            'opcache_enabled'        => true,
            'opcache_statistics'     => [
                'memory_usage_pct'   => 95,
                'used_memory'        => 200000000,
                'available_memory'   => 10000000,
                'cached_scripts'     => 10000,
                'hits'               => 5000,
                'misses'             => 500,
                'cache_full'         => true,
                'hit_rate'           => 90.9,
            ],
            'wp_cache_constant'      => true,
        ];

        $recs = $this->service->generateRecommendations( $analysis );

        $titles = array_map( fn( $r ) => $r->getTitle(), $recs );
        self::assertContains( 'Increase OPcache memory', $titles );
    }

    public function testGenerateRecommendationsWithServerCacheHeaders(): void {
        $analysis = [
            'has_page_cache'         => true,
            'has_object_cache'       => true,
            'object_cache_type'      => 'memcached',
            'htaccess_cache_headers' => true,
            'server_cache_headers'   => [ 'cache_control' => 'public, max-age=3600' ],
            'opcache_enabled'        => true,
            'opcache_statistics'     => [],
            'wp_cache_constant'      => true,
        ];

        $recs = $this->service->generateRecommendations( $analysis );

        // Should not recommend browser caching since headers are present.
        $titles = array_map( fn( $r ) => $r->getTitle(), $recs );
        self::assertNotContains( 'Set browser caching headers', $titles );
    }

    public function testGenerateRecommendationsWithCdnDetected(): void {
        $_SERVER['HTTP_CF_RAY'] = 'abc123';

        $analysis = [
            'has_page_cache'         => true,
            'has_object_cache'       => true,
            'object_cache_type'      => 'redis',
            'htaccess_cache_headers' => true,
            'server_cache_headers'   => [ 'cache_control' => 'public' ],
            'opcache_enabled'        => true,
            'opcache_statistics'     => [],
            'wp_cache_constant'      => true,
        ];

        $recs = $this->service->generateRecommendations( $analysis );

        $titles = array_map( fn( $r ) => $r->getTitle(), $recs );
        self::assertNotContains( 'Add a CDN for static assets', $titles );

        unset( $_SERVER['HTTP_CF_RAY'] );
    }

    public function testGenerateRecommendationsWithMemcached(): void {
        $analysis = [
            'has_page_cache'         => true,
            'has_object_cache'       => true,
            'object_cache_type'      => 'memcached',
            'htaccess_cache_headers' => true,
            'server_cache_headers'   => [ 'cache_control' => 'public' ],
            'opcache_enabled'        => true,
            'opcache_statistics'     => [],
            'wp_cache_constant'      => true,
        ];

        $recs = $this->service->generateRecommendations( $analysis );

        $titles = array_map( fn( $r ) => $r->getTitle(), $recs );
        self::assertContains( 'Optimize object cache (memcached) configuration', $titles );
    }

    public function testGenerateRecommendationsWithDropInCache(): void {
        $analysis = [
            'has_page_cache'         => true,
            'has_object_cache'       => true,
            'object_cache_type'      => 'drop-in',
            'htaccess_cache_headers' => true,
            'server_cache_headers'   => [ 'cache_control' => 'public' ],
            'opcache_enabled'        => true,
            'opcache_statistics'     => [],
            'wp_cache_constant'      => true,
        ];

        $recs = $this->service->generateRecommendations( $analysis );

        $titles = array_map( fn( $r ) => $r->getTitle(), $recs );
        self::assertContains( 'Optimize object cache (drop-in) configuration', $titles );
    }
}
