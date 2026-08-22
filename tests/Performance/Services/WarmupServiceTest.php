<?php
declare(strict_types=1);

namespace Tests\Performance\Services;

use ModernTheme\Performance\Services\WarmupService;
use PHPUnit\Framework\TestCase;

/**
 * @covers \ModernTheme\Performance\Services\WarmupService
 */
class WarmupServiceTest extends TestCase {

    private WarmupService $service;

    protected function setUp(): void {
        parent::setUp();
        $this->service = new WarmupService();
    }

    public function testConstructorWithDefaults(): void {
        $this->assertInstanceOf( WarmupService::class, new WarmupService() );
    }

    public function testConstructorWithCustomValues(): void {
        $this->assertInstanceOf( WarmupService::class, new WarmupService( 10, 30, false ) );
    }

    public function testIsValidUrlReturnsTrueForHttp(): void {
        $this->assertTrue( $this->service->isValidUrl( 'http://example.com' ) );
    }

    public function testIsValidUrlReturnsTrueForHttps(): void {
        $this->assertTrue( $this->service->isValidUrl( 'https://example.com' ) );
    }

    public function testIsValidUrlReturnsFalseForInvalid(): void {
        $this->assertFalse( $this->service->isValidUrl( 'ftp://example.com' ) );
        $this->assertFalse( $this->service->isValidUrl( '' ) );
        $this->assertFalse( $this->service->isValidUrl( 'not-a-url' ) );
    }

    public function testWarmupReturnsResultStructure(): void {
        $result = $this->service->warmup( [] );
        $this->assertArrayHasKey( 'total', $result );
        $this->assertArrayHasKey( 'success', $result );
        $this->assertArrayHasKey( 'failed', $result );
        $this->assertArrayHasKey( 'errors', $result );
        $this->assertArrayHasKey( 'duration', $result );
        $this->assertSame( 0, $result['total'] );
    }

    public function testWarmupWithUrls(): void {
        $GLOBALS['_wp_function_overrides']['wp_remote_get'] = function( $url, $args = [] ) {
            return [ 'response' => [ 'code' => 200 ], 'body' => 'OK', 'headers' => [] ];
        };
        $GLOBALS['_wp_function_overrides']['wp_remote_retrieve_response_code'] = function( $response ) { return 200; };
        $GLOBALS['_wp_function_overrides']['is_wp_error'] = function( $thing ) { return false; };
        $result = $this->service->warmup( [ 'http://example.com/page1', 'http://example.com/page2' ] );
        $this->assertSame( 2, $result['total'] );
        $this->assertSame( 2, $result['success'] );
        unset( $GLOBALS['_wp_function_overrides']['wp_remote_get'] );
        unset( $GLOBALS['_wp_function_overrides']['wp_remote_retrieve_response_code'] );
        unset( $GLOBALS['_wp_function_overrides']['is_wp_error'] );
    }

    public function testGetDefaultUrlsReturnsArray(): void {
        $GLOBALS['_wp_function_overrides']['home_url'] = function() { return 'http://example.com'; };
        $GLOBALS['_wp_function_overrides']['get_post_types'] = function( $args = [], $output = 'names' ) { return []; };
        $GLOBALS['_wp_function_overrides']['get_taxonomies'] = function( $args = [], $output = 'objects' ) { return []; };
        $urls = $this->service->getDefaultUrls( 10 );
        $this->assertIsArray( $urls );
        $this->assertContains( 'http://example.com/', $urls );
        unset( $GLOBALS['_wp_function_overrides']['home_url'] );
        unset( $GLOBALS['_wp_function_overrides']['get_post_types'] );
        unset( $GLOBALS['_wp_function_overrides']['get_taxonomies'] );
    }

    public function testWarmupMeasuresDuration(): void {
        $result = $this->service->warmup( [] );
        $this->assertGreaterThanOrEqual( 0, $result['duration'] );
    }
}
