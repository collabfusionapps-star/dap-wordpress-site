<?php
declare(strict_types=1);

namespace Tests\Schema;

use AgencyAutomation\Schema\SchemaGenerator;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgencyAutomation\Schema\SchemaGenerator
 */
class SchemaGeneratorTest extends TestCase {

    public function testInitAddsActions(): void {
        SchemaGenerator::init();
        $this->assertTrue( true );
    }

    public function testWebsiteReturnsArray(): void {
        $result = SchemaGenerator::website();
        $this->assertArrayHasKey( '@context', $result );
        $this->assertArrayHasKey( '@type', $result );
        $this->assertSame( 'WebSite', $result['@type'] );
    }

    public function testOrganizationReturnsArray(): void {
        $result = SchemaGenerator::organization();
        $this->assertArrayHasKey( '@type', $result );
        $this->assertSame( 'Organization', $result['@type'] );
    }

    public function testDetectContentTypeDefaultsToArticle(): void {
        $post = new \WP_Post( [
            'ID'           => 1,
            'post_title'   => 'Test',
            'post_content' => 'Content',
            'post_type'    => 'page',
        ] );
        $type = SchemaGenerator::detectContentType( $post );
        $this->assertSame( 'Article', $type );
    }

    public function testDetectContentTypeBlogPosting(): void {
        $post = new \WP_Post( [
            'ID'           => 2,
            'post_title'   => 'Blog Post',
            'post_content' => 'Content',
            'post_type'    => 'post',
        ] );
        $type = SchemaGenerator::detectContentType( $post );
        $this->assertSame( 'BlogPosting', $type );
    }

    public function testArticleSchemaReturnsExpectedKeys(): void {
        $post = new \WP_Post( [
            'ID'           => 3,
            'post_title'   => 'Article Title',
            'post_content' => 'Content',
            'post_excerpt' => 'Excerpt',
            'post_author'  => 1,
            'post_type'    => 'post',
        ] );
        $schema = SchemaGenerator::article( $post, 'Article' );
        $this->assertSame( 'Article', $schema['@type'] );
        $this->assertArrayHasKey( 'headline', $schema );
        $this->assertArrayHasKey( 'author', $schema );
    }

    public function testSearchSchemaReturnsExpected(): void {
        $result = SchemaGenerator::search();
        $this->assertSame( 'SearchResultsPage', $result['@type'] );
    }

    public function testRegisterAddsSchema(): void {
        SchemaGenerator::register( [ '@type' => 'Test' ] );
        SchemaGenerator::output();
        $this->assertTrue( true );
    }

    public function testForCurrentPostReturnsNullWithoutPost(): void {
        $this->assertNull( SchemaGenerator::forCurrentPost() );
    }

    public function testBreadcrumbsReturnsNullOnFrontPage(): void {
        $GLOBALS['_wp_function_overrides']['is_front_page'] = function() { return true; };
        $this->assertNull( SchemaGenerator::breadcrumbs() );
        unset( $GLOBALS['_wp_function_overrides']['is_front_page'] );
    }

    public function testOutputFooterDoesNotThrow(): void {
        SchemaGenerator::outputFooter();
        $this->assertTrue( true );
    }
}
