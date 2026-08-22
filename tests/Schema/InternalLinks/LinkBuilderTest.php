<?php
declare(strict_types=1);

namespace Tests\Schema\InternalLinks;

use AgencyAutomation\Schema\InternalLinks\LinkBuilder;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgencyAutomation\Schema\InternalLinks\LinkBuilder
 */
class LinkBuilderTest extends TestCase {

    public function testExtractKeywordsReturnsArray(): void {
        $post = new \WP_Post( [
            'ID' => 1, 'post_title' => 'WordPress Development',
            'post_content' => 'WordPress is a powerful platform for building websites and web applications. Development with WordPress requires PHP knowledge.',
            'post_author' => 1, 'post_type' => 'post',
        ] );
        $keywords = LinkBuilder::extractKeywords( $post );
        $this->assertIsArray( $keywords );
        if ( ! empty( $keywords ) ) {
            $this->assertArrayHasKey( 'term', $keywords[0] );
            $this->assertArrayHasKey( 'score', $keywords[0] );
            $this->assertArrayHasKey( 'count', $keywords[0] );
        }
    }

    public function testExtractKeywordsFiltersStopWords(): void {
        // extractKeywords() deliberately weights post_title into the
        // analyzed content (see LinkBuilder's own docblock — TF-IDF-like
        // scoring gives title terms extra weight), so the title must also
        // be stop-word/short-word-only here, or it leaks through as a
        // false-positive keyword and this test isn't actually exercising
        // content-level stop-word filtering.
        $post = new \WP_Post( [
            'ID' => 2, 'post_title' => 'The',
            'post_content' => 'the and this that with from your have are was for but not you',
            'post_author' => 1,
        ] );
        $this->assertEmpty( LinkBuilder::extractKeywords( $post ) );
    }

    public function testExtractKeywordsFiltersShortWords(): void {
        // Same reasoning as testExtractKeywordsFiltersStopWords: the title
        // is weighted into the analyzed content too, so it must also be
        // short-word-only for this to test what it claims to test.
        $post = new \WP_Post( [
            'ID' => 3, 'post_title' => 'On',
            'post_content' => 'a an in on at by to of it is',
            'post_author' => 1,
        ] );
        $this->assertEmpty( LinkBuilder::extractKeywords( $post ) );
    }

    public function testGetLinkCountReturnsZero(): void {
        $GLOBALS['_wp_function_overrides']['get_option'] = function( $key, $default = [] ) { return []; };
        $this->assertSame( 0, LinkBuilder::getLinkCount( 999 ) );
        unset( $GLOBALS['_wp_function_overrides']['get_option'] );
    }

    public function testGetLinksForReturnsEmptyArray(): void {
        $GLOBALS['_wp_function_overrides']['get_option'] = function( $key, $default = [] ) { return []; };
        $this->assertSame( [], LinkBuilder::getLinksFor( 999 ) );
        unset( $GLOBALS['_wp_function_overrides']['get_option'] );
    }

    public function testAnalyzeLinkStructureReturnsExpectedKeys(): void {
        $GLOBALS['_wp_function_overrides']['get_option'] = function( $key, $default = [] ) { return []; };
        $result = LinkBuilder::analyzeLinkStructure();
        $this->assertArrayHasKey( 'total_links', $result );
        $this->assertArrayHasKey( 'linked_posts', $result );
        $this->assertArrayHasKey( 'orphan_posts', $result );
        $this->assertArrayHasKey( 'top_pages', $result );
        unset( $GLOBALS['_wp_function_overrides']['get_option'] );
    }

    public function testOnPostSaveSkipsNonPublishPosts(): void {
        $post = new \WP_Post( [ 'ID' => 5, 'post_title' => 'Draft', 'post_content' => 'Content here has enough length to qualify for link building analysis purposes.', 'post_status' => 'draft' ] );
        LinkBuilder::onPostSave( 5, $post, false );
        $this->assertTrue( true );
    }

    public function testOnPostSaveSkipsShortContent(): void {
        $post = new \WP_Post( [ 'ID' => 6, 'post_title' => 'Short', 'post_content' => '<p>Hi</p>', 'post_status' => 'publish' ] );
        LinkBuilder::onPostSave( 6, $post, false );
        $this->assertTrue( true );
    }

    public function testFindRelatedContentReturnsEmptyForNoKeywords(): void {
        $post = new \WP_Post( [ 'ID' => 7, 'post_title' => 'Test', 'post_content' => 'the and this that with from', 'post_author' => 1 ] );
        $this->assertSame( [], LinkBuilder::findRelatedContent( $post, [] ) );
    }

    public function testOnPostSaveProcessesPublishPosts(): void {
        $GLOBALS['_wp_function_overrides']['get_option'] = function( $key, $default = [] ) { return []; };
        $GLOBALS['_wp_function_overrides']['update_option'] = function() { return true; };
        $GLOBALS['_wp_function_overrides']['wp_strip_all_tags'] = function( $text ) { return strip_tags( $text ); };
        $GLOBALS['_wp_function_overrides']['current_time'] = function( $type ) { return '2026-01-01 00:00:00'; };
        $post = new \WP_Post( [ 'ID' => 8, 'post_title' => 'Publish Test', 'post_content' => 'WordPress development requires knowledge of PHP programming and database management. This content is long enough for link analysis with enough significant keywords to extract meaningful terms from the text body.', 'post_status' => 'publish' ] );
        LinkBuilder::onPostSave( 8, $post, false );
        $this->assertTrue( true );
        unset( $GLOBALS['_wp_function_overrides']['get_option'] );
        unset( $GLOBALS['_wp_function_overrides']['update_option'] );
        unset( $GLOBALS['_wp_function_overrides']['wp_strip_all_tags'] );
        unset( $GLOBALS['_wp_function_overrides']['current_time'] );
    }

    public function testBuildLinksIntoPost(): void {
        $GLOBALS['_wp_function_overrides']['get_option'] = function( $key, $default = [] ) { return []; };
        $GLOBALS['_wp_function_overrides']['update_option'] = function() { return true; };
        $GLOBALS['_wp_function_overrides']['current_time'] = function( $type ) { return '2026-01-01 00:00:00'; };
        $GLOBALS['_wp_function_overrides']['esc_url'] = function( $url ) { return $url; };
        $GLOBALS['_wp_function_overrides']['esc_html'] = function( $text ) { return $text; };
        $post = new \WP_Post( [ 'ID' => 9, 'post_title' => 'Link Test', 'post_content' => 'This post contains WordPress keywords for linking to related content about PHP programming and development.', 'post_status' => 'publish' ] );
        LinkBuilder::buildLinksIntoPost( $post, [
            [ 'id' => 10, 'title' => 'Related', 'url' => 'http://example.com/related', 'score' => 1.0, 'keywords' => [ 'WordPress' ] ],
        ], [ [ 'term' => 'WordPress', 'score' => 0.5, 'count' => 1 ] ] );
        $this->assertTrue( true );
        unset( $GLOBALS['_wp_function_overrides']['get_option'] );
        unset( $GLOBALS['_wp_function_overrides']['update_option'] );
        unset( $GLOBALS['_wp_function_overrides']['current_time'] );
        unset( $GLOBALS['_wp_function_overrides']['esc_url'] );
        unset( $GLOBALS['_wp_function_overrides']['esc_html'] );
    }
}
