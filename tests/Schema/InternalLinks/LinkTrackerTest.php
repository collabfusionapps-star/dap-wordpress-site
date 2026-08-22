<?php
declare(strict_types=1);

namespace Tests\Schema\InternalLinks;

use AgencyAutomation\Schema\InternalLinks\LinkTracker;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgencyAutomation\Schema\InternalLinks\LinkTracker
 */
class LinkTrackerTest extends TestCase {

    public function testGetTrackingReturnsEmptyArrayInitially(): void {
        $GLOBALS['_wp_function_overrides']['get_option'] = function( $key, $default = [] ) { return []; };
        $this->assertSame( [], LinkTracker::getTracking() );
        unset( $GLOBALS['_wp_function_overrides']['get_option'] );
    }

    public function testGetLinkStatsReturnsDefaultForUnknownPair(): void {
        $GLOBALS['_wp_function_overrides']['get_option'] = function( $key, $default = [] ) { return []; };
        $stats = LinkTracker::getLinkStats( 1, 2 );
        $this->assertSame( 0, $stats['clicks'] );
        $this->assertNull( $stats['first_click'] );
        $this->assertNull( $stats['last_click'] );
        unset( $GLOBALS['_wp_function_overrides']['get_option'] );
    }

    public function testGetTopLinksReturnsEmptyArray(): void {
        $GLOBALS['_wp_function_overrides']['get_option'] = function( $key, $default = [] ) { return []; };
        $this->assertSame( [], LinkTracker::getTopLinks() );
        unset( $GLOBALS['_wp_function_overrides']['get_option'] );
    }

    public function testGetSummaryReturnsDefaults(): void {
        $GLOBALS['_wp_function_overrides']['get_option'] = function( $key, $default = [] ) { return []; };
        $summary = LinkTracker::getSummary();
        $this->assertSame( 0, $summary['total_tracked_links'] );
        $this->assertSame( 0, $summary['total_clicks'] );
        $this->assertSame( 0.0, $summary['avg_clicks_per_link'] );
        unset( $GLOBALS['_wp_function_overrides']['get_option'] );
    }

    public function testInitDoesNotThrow(): void {
        LinkTracker::init();
        $this->assertTrue( true );
    }

    public function testEnqueueTrackingDoesNotThrow(): void {
        LinkTracker::enqueueTracking();
        $this->assertTrue( true );
    }

    public function testHandleClickFailsOnMissingNonce(): void {
        $_POST = [];
        $GLOBALS['_wp_function_overrides']['wp_verify_nonce'] = function( $nonce, $action ) { return false; };
        $GLOBALS['_wp_function_overrides']['wp_send_json_error'] = function( $msg ) { throw new \RuntimeException( $msg ); };
        $this->expectException( \RuntimeException::class );
        LinkTracker::handleClick();
        unset( $GLOBALS['_wp_function_overrides']['wp_verify_nonce'] );
        unset( $GLOBALS['_wp_function_overrides']['wp_send_json_error'] );
    }

    public function testHandleClickSucceedsWithValidData(): void {
        $_POST = [ 'nonce' => 'valid', 'source' => '1', 'target' => '2' ];
        $GLOBALS['_wp_function_overrides']['wp_verify_nonce'] = function( $nonce, $action ) { return true; };
        $GLOBALS['_wp_function_overrides']['get_option'] = function( $key, $default = [] ) { return []; };
        $GLOBALS['_wp_function_overrides']['update_option'] = function() { return true; };
        $GLOBALS['_wp_function_overrides']['current_time'] = function( $type ) { return '2026-01-01 00:00:00'; };
        $GLOBALS['_wp_function_overrides']['wp_send_json_success'] = function( $msg ) { throw new \RuntimeException( 'success:' . $msg ); };
        $this->expectException( \RuntimeException::class );
        $this->expectExceptionMessage( 'success:Tracked' );
        LinkTracker::handleClick();
        unset( $GLOBALS['_wp_function_overrides']['wp_verify_nonce'] );
        unset( $GLOBALS['_wp_function_overrides']['get_option'] );
        unset( $GLOBALS['_wp_function_overrides']['update_option'] );
        unset( $GLOBALS['_wp_function_overrides']['current_time'] );
        unset( $GLOBALS['_wp_function_overrides']['wp_send_json_success'] );
    }
}
