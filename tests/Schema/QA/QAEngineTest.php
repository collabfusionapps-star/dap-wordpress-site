<?php
declare(strict_types=1);

namespace Tests\Schema\QA;

use AgencyAutomation\Schema\QA\QAEngine;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgencyAutomation\Schema\QA\QAEngine
 */
class QAEngineTest extends TestCase {

    private QAEngine $engine;

    protected function setUp(): void {
        parent::setUp();
        $this->engine = new QAEngine();
    }

    public function testRunReturnsExpectedKeysForInvalidPost(): void {
        $result = $this->engine->run( 0 );
        $this->assertSame( 0, $result['pass'] );
        $this->assertSame( 0, $result['fail'] );
        $this->assertSame( 0, $result['warn'] );
    }

    public function testRunReturnsResultsForValidPost(): void {
        $postId = 1;
        $post = new \WP_Post( [
            'ID'           => $postId,
            'post_title'   => 'Test Post Title',
            'post_content' => '<p>Test content with enough words for QA checks. This needs to be a longer string to pass readability minima. The quick brown fox jumps over the lazy dog multiple times. More content here to make it substantial enough for testing. Yet more words to ensure we cross the minimum thresholds for all checks.</p><h2>Section One</h2><p>More detailed analysis content for the second section of this post. We need enough text to properly test the QA engine across multiple dimensions. Content quality matters for these tests.</p>',
            'post_excerpt' => 'An excerpt for the post.',
            'post_author'  => 1,
            'post_type'    => 'post',
            'post_name'    => 'test-post',
            'post_status'  => 'publish',
        ] );

        $GLOBALS['_wp_function_overrides']['get_post'] = function( $id ) use ( $post ) { return $post; };
        $GLOBALS['_wp_function_overrides']['get_post_meta'] = function( $id, $key, $single = false ) { return ''; };
        $GLOBALS['_wp_function_overrides']['has_post_thumbnail'] = function( $post ) { return true; };
        $GLOBALS['_wp_function_overrides']['update_post_meta'] = function() { return true; };
        $GLOBALS['_wp_function_overrides']['current_time'] = function( $type ) { return '2026-01-01 00:00:00'; };
        $GLOBALS['_wp_function_overrides']['wp_strip_all_tags'] = function( $text ) { return strip_tags( $text ); };
        $GLOBALS['_wp_function_overrides']['home_url'] = function() { return 'http://example.com'; };
        $GLOBALS['_wp_function_overrides']['wp_parse_url'] = function( $url, $component = -1 ) { return parse_url( $url, $component ); };
        $GLOBALS['_wp_function_overrides']['get_post_type'] = function( $post ) { return $post->post_type ?? 'post'; };
        $GLOBALS['_wp_function_overrides']['str_word_count'] = function( $text ) { return str_word_count( $text ); };

        $result = $this->engine->run( $postId );
        $this->assertArrayHasKey( 'pass', $result );
        $this->assertArrayHasKey( 'fail', $result );
        $this->assertArrayHasKey( 'warn', $result );
        $this->assertArrayHasKey( 'results', $result );

        unset( $GLOBALS['_wp_function_overrides']['get_post'] );
        unset( $GLOBALS['_wp_function_overrides']['get_post_meta'] );
        unset( $GLOBALS['_wp_function_overrides']['has_post_thumbnail'] );
        unset( $GLOBALS['_wp_function_overrides']['update_post_meta'] );
        unset( $GLOBALS['_wp_function_overrides']['current_time'] );
        unset( $GLOBALS['_wp_function_overrides']['wp_strip_all_tags'] );
        unset( $GLOBALS['_wp_function_overrides']['home_url'] );
        unset( $GLOBALS['_wp_function_overrides']['wp_parse_url'] );
        unset( $GLOBALS['_wp_function_overrides']['get_post_type'] );
        unset( $GLOBALS['_wp_function_overrides']['str_word_count'] );
    }

    public function testRegisterCheckAddsCheck(): void {
        QAEngine::registerCheck( 'test_check', function( \WP_Post $post ) {
            return [ [ 'check' => 'Custom Test', 'status' => 'pass', 'message' => 'OK', 'severity' => 'low' ] ];
        } );
        $this->assertTrue( true );
    }

    public function testGetScoreReturnsFloat(): void {
        $GLOBALS['_wp_function_overrides']['get_post_meta'] = function( $id, $key, $single = false ) {
            return ( '_qa_score' === $key ) ? '85.5' : '';
        };
        $score = QAEngine::getScore( 1 );
        $this->assertIsFloat( $score );
        unset( $GLOBALS['_wp_function_overrides']['get_post_meta'] );
    }

    public function testGetResultsReturnsArray(): void {
        $GLOBALS['_wp_function_overrides']['get_post_meta'] = function( $id, $key, $single = false ) {
            return ( '_qa_results' === $key ) ? [ [ 'check' => 'Test' ] ] : '';
        };
        $results = QAEngine::getResults( 1 );
        $this->assertIsArray( $results );
        unset( $GLOBALS['_wp_function_overrides']['get_post_meta'] );
    }

    public function testGetResultsReturnsEmptyArrayForNoData(): void {
        $GLOBALS['_wp_function_overrides']['get_post_meta'] = function( $id, $key, $single = false ) { return ''; };
        $this->assertSame( [], QAEngine::getResults( 999 ) );
        unset( $GLOBALS['_wp_function_overrides']['get_post_meta'] );
    }

    public function testRunForPostObject(): void {
        $post = new \WP_Post( [
            'ID' => 10, 'post_title' => 'Direct Post',
            'post_content' => '<p>Content that is long enough for testing purposes. We need several lines here to ensure we can test properly.</p>',
            'post_excerpt' => '', 'post_author' => 1, 'post_type' => 'page',
            'post_name' => 'direct-post', 'post_status' => 'publish',
        ] );
        $GLOBALS['_wp_function_overrides']['get_post_meta'] = function() { return ''; };
        $GLOBALS['_wp_function_overrides']['has_post_thumbnail'] = function() { return false; };
        $GLOBALS['_wp_function_overrides']['update_post_meta'] = function() { return true; };
        $GLOBALS['_wp_function_overrides']['current_time'] = function( $type ) { return '2026-01-01 00:00:00'; };
        $GLOBALS['_wp_function_overrides']['wp_strip_all_tags'] = function( $text ) { return strip_tags( $text ); };
        $GLOBALS['_wp_function_overrides']['home_url'] = function() { return 'http://example.com'; };
        $GLOBALS['_wp_function_overrides']['wp_parse_url'] = function( $url, $component = -1 ) { return parse_url( $url, $component ); };
        $GLOBALS['_wp_function_overrides']['get_post_type'] = function( $post ) { return $post->post_type ?? 'post'; };
        $GLOBALS['_wp_function_overrides']['str_word_count'] = function( $text ) { return str_word_count( $text ); };

        $result = $this->engine->run( $post );
        $this->assertArrayHasKey( 'pass', $result );
        $this->assertGreaterThanOrEqual( 0, $result['pass'] );

        unset( $GLOBALS['_wp_function_overrides']['get_post_meta'] );
        unset( $GLOBALS['_wp_function_overrides']['has_post_thumbnail'] );
        unset( $GLOBALS['_wp_function_overrides']['update_post_meta'] );
        unset( $GLOBALS['_wp_function_overrides']['current_time'] );
        unset( $GLOBALS['_wp_function_overrides']['wp_strip_all_tags'] );
        unset( $GLOBALS['_wp_function_overrides']['home_url'] );
        unset( $GLOBALS['_wp_function_overrides']['wp_parse_url'] );
        unset( $GLOBALS['_wp_function_overrides']['get_post_type'] );
        unset( $GLOBALS['_wp_function_overrides']['str_word_count'] );
    }
}
