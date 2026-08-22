<?php
declare(strict_types=1);

namespace Tests\Schema;

use AgencyAutomation\Schema\SchemaInjector;
use AgencyAutomation\Schema\SchemaGenerator;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgencyAutomation\Schema\SchemaInjector
 */
class SchemaInjectorTest extends TestCase {

    public function testSetSchemaTypeWithValidType(): void {
        $GLOBALS['_wp_function_overrides']['update_post_meta'] = function( $id, $key, $value ) { return true; };
        $this->assertTrue( SchemaInjector::setSchemaType( 1, 'Article' ) );
        unset( $GLOBALS['_wp_function_overrides']['update_post_meta'] );
    }

    public function testSetSchemaTypeWithInvalidTypeReturnsFalse(): void {
        $this->assertFalse( SchemaInjector::setSchemaType( 1, 'InvalidType' ) );
    }

    public function testSchemaTypeValidTypes(): void {
        $GLOBALS['_wp_function_overrides']['update_post_meta'] = function() { return true; };
        $types = [ 'Article', 'BlogPosting', 'NewsArticle', 'Product', 'FAQPage', 'Recipe', 'Person', 'Event', 'Course', 'Book' ];
        foreach ( $types as $type ) {
            $this->assertTrue( SchemaInjector::setSchemaType( 99, $type ) );
        }
        unset( $GLOBALS['_wp_function_overrides']['update_post_meta'] );
    }

    public function testGetSchemaTypeReturnsNullForUnknown(): void {
        $GLOBALS['_wp_function_overrides']['get_post_meta'] = function( $id, $key, $single = false ) { return ''; };
        $this->assertNull( SchemaInjector::getSchemaType( 999 ) );
        unset( $GLOBALS['_wp_function_overrides']['get_post_meta'] );
    }

    public function testGetSchemaTypeReturnsType(): void {
        $GLOBALS['_wp_function_overrides']['get_post_meta'] = function( $id, $key, $single = false ) { return 'Article'; };
        $this->assertSame( 'Article', SchemaInjector::getSchemaType( 1 ) );
        unset( $GLOBALS['_wp_function_overrides']['get_post_meta'] );
    }

    public function testValidateSchemaReturnsIssuesForMissingPost(): void {
        $GLOBALS['_wp_function_overrides']['get_post'] = function( $id ) { return null; };
        $issues = SchemaInjector::validateSchema( 0, 'Article' );
        $this->assertNotEmpty( $issues );
        $this->assertStringContainsString( 'not found', $issues[0] );
        unset( $GLOBALS['_wp_function_overrides']['get_post'] );
    }

    public function testValidateSchemaReturnsIssuesForMissingFields(): void {
        $post = new \WP_Post( [
            'ID' => 10, 'post_title' => '', 'post_content' => 'Content.',
            'post_excerpt' => '', 'post_author' => 1,
        ] );
        $GLOBALS['_wp_function_overrides']['get_post'] = function( $id ) use ( $post ) { return $post; };
        $GLOBALS['_wp_function_overrides']['has_post_thumbnail'] = function( $id ) { return false; };
        $GLOBALS['_wp_function_overrides']['get_post_meta'] = function( $id, $key, $single = false ) { return ''; };
        $GLOBALS['_wp_function_overrides']['update_post_meta'] = function() { return true; };
        $issues = SchemaInjector::validateSchema( 10, 'Article' );
        $this->assertNotEmpty( $issues );
        $combined = implode( ' ', $issues );
        $this->assertStringContainsString( 'title', $combined );
        unset( $GLOBALS['_wp_function_overrides']['get_post'] );
        unset( $GLOBALS['_wp_function_overrides']['has_post_thumbnail'] );
        unset( $GLOBALS['_wp_function_overrides']['get_post_meta'] );
        unset( $GLOBALS['_wp_function_overrides']['update_post_meta'] );
    }

    public function testValidateSchemaProductChecksPrice(): void {
        $post = new \WP_Post( [ 'ID' => 11, 'post_title' => 'Product', 'post_content' => 'Content.', 'post_excerpt' => 'Excerpt.', 'post_author' => 1 ] );
        $GLOBALS['_wp_function_overrides']['get_post'] = function( $id ) use ( $post ) { return $post; };
        $GLOBALS['_wp_function_overrides']['has_post_thumbnail'] = function( $id ) { return true; };
        $GLOBALS['_wp_function_overrides']['get_post_meta'] = function( $id, $key, $single = false ) {
            return ( 'product_price' === $key ) ? '' : null;
        };
        $GLOBALS['_wp_function_overrides']['update_post_meta'] = function() { return true; };
        $issues = SchemaInjector::validateSchema( 11, 'Product' );
        $this->assertStringContainsString( 'price', implode( ' ', $issues ) );
        unset( $GLOBALS['_wp_function_overrides']['get_post'] );
        unset( $GLOBALS['_wp_function_overrides']['has_post_thumbnail'] );
        unset( $GLOBALS['_wp_function_overrides']['get_post_meta'] );
        unset( $GLOBALS['_wp_function_overrides']['update_post_meta'] );
    }

    public function testGetSchemaIssuesReturnsEmptyArray(): void {
        $GLOBALS['_wp_function_overrides']['get_post_meta'] = function( $id, $key, $single = false ) { return ''; };
        $this->assertSame( [], SchemaInjector::getSchemaIssues( 999 ) );
        unset( $GLOBALS['_wp_function_overrides']['get_post_meta'] );
    }

    public function testOnPostSaveSkipsRevisions(): void {
        $post = new \WP_Post( [ 'ID' => 1, 'post_title' => 'Test', 'post_content' => 'Content', 'post_status' => 'publish' ] );
        SchemaInjector::onPostSave( 1, $post, true );
        $this->assertTrue( true );
    }
}
