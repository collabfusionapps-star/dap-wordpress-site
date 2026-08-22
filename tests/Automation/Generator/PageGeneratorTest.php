<?php
declare(strict_types=1);

namespace Tests\Automation\Generator;

use AgencyAutomation\Automation\Generator\PageGenerator;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgencyAutomation\Automation\Generator\PageGenerator
 */
class PageGeneratorTest extends TestCase {

    private PageGenerator $generator;

    protected function setUp(): void {
        parent::setUp();
        $this->generator = new PageGenerator();
    }

    public function testGenerateReturnsResultArray(): void {
        $result = $this->generator->generate( [ 'pages' => [
            [ 'slug' => 'test-page', 'title' => 'Test Page', 'content' => '<p>Content</p>' ],
        ] ] );
        $this->assertArrayHasKey( 'success', $result );
        $this->assertArrayHasKey( 'created', $result );
        $this->assertArrayHasKey( 'errors', $result );
    }

    public function testGenerateWithEmptyConfig(): void {
        $result = $this->generator->generate( [] );
        $this->assertTrue( $result['success'] );
        $this->assertSame( 0, $result['created'] );
    }

    public function testGenerateWithEmptyPages(): void {
        $result = $this->generator->generate( [ 'pages' => [] ] );
        $this->assertTrue( $result['success'] );
        $this->assertSame( 0, $result['created'] );
    }

    public function testGetDescriptionReturnsString(): void {
        $this->assertIsString( $this->generator->getDescription() );
    }

    public function testGetCreatedPagesReturnsArray(): void {
        $this->assertIsArray( $this->generator->getCreatedPages() );
    }

    public function testGenerateWithoutSlugReturnsError(): void {
        $result = $this->generator->generate( [ 'pages' => [
            [ 'title' => 'No Slug' ],
        ] ] );
        $this->assertNotEmpty( $result['errors'] );
    }

    public function testGenerateWithMultiplePages(): void {
        $result = $this->generator->generate( [ 'pages' => [
            [ 'slug' => 'page-one', 'title' => 'Page One', 'content' => '<p>One</p>' ],
            [ 'slug' => 'page-two', 'title' => 'Page Two', 'content' => '<p>Two</p>' ],
        ] ] );
        $this->assertArrayHasKey( 'data', $result );
    }

    public function testGenerateWithOverwriteOption(): void {
        $result = $this->generator->generate( [ 'pages' => [
            [ 'slug' => 'overwrite-test', 'title' => 'Overwrite', 'content' => '<p>Test</p>' ],
        ], 'overwrite' => true ] );
        $this->assertArrayHasKey( 'data', $result );
    }

    public function testGenerateWithParentRelationship(): void {
        $result = $this->generator->generate( [ 'pages' => [
            [ 'slug' => 'parent-page', 'title' => 'Parent', 'content' => '<p>Parent</p>', 'menu_order' => 1 ],
            [ 'slug' => 'child-page', 'title' => 'Child', 'content' => '<p>Child</p>', 'parent' => 'parent-page', 'menu_order' => 2 ],
        ] ] );
        $this->assertArrayHasKey( 'data', $result );
    }
}
