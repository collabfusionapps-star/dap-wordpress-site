<?php
declare(strict_types=1);

namespace Tests\Automation\Generator;

use AgencyAutomation\Automation\Generator\PostGenerator;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgencyAutomation\Automation\Generator\PostGenerator
 */
class PostGeneratorTest extends TestCase {

    private PostGenerator $generator;

    protected function setUp(): void {
        parent::setUp();
        $this->generator = new PostGenerator();
    }

    public function testGenerateReturnsResultArray(): void {
        $result = $this->generator->generate( [ 'count' => 1, 'post_type' => 'post' ] );
        $this->assertArrayHasKey( 'success', $result );
        $this->assertArrayHasKey( 'created', $result );
        $this->assertArrayHasKey( 'errors', $result );
        $this->assertArrayHasKey( 'data', $result );
    }

    public function testGenerateWithDefaultConfig(): void {
        // Default count is 10
        $result = $this->generator->generate( [] );
        $this->assertArrayHasKey( 'success', $result );
        $this->assertGreaterThan( 0, $result['created'] );
    }

    public function testGenerateWithCountZero(): void {
        $result = $this->generator->generate( [ 'count' => 0 ] );
        $this->assertArrayHasKey( 'success', $result );
    }

    public function testCreateSingleReturnsInt(): void {
        $result = $this->generator->createSingle( [
            'post_title'   => 'Single Post',
            'post_content' => '<p>Content</p>',
            'post_type'    => 'post',
        ] );
        $this->assertIsInt( $result );
    }

    public function testCreateSingleWithMeta(): void {
        $result = $this->generator->createSingle( [
            'post_title'   => 'Meta Post',
            'post_content' => '<p>Content</p>',
            'meta'         => [ 'custom_key' => 'custom_value' ],
        ] );
        $this->assertIsInt( $result );
    }

    public function testGetCreatedPostsReturnsArray(): void {
        $this->assertIsArray( $this->generator->getCreatedPosts() );
    }

    public function testGetDescriptionReturnsString(): void {
        $this->assertIsString( $this->generator->getDescription() );
    }

    public function testCreateSingleWithFeaturedImage(): void {
        $result = $this->generator->createSingle( [
            'post_title'    => 'Image Post',
            'post_content'  => '<p>Content</p>',
            'featured_image' => 'http://example.com/image.jpg',
        ] );
        $this->assertIsInt( $result );
    }

    public function testCreateSingleWithCategories(): void {
        $result = $this->generator->createSingle( [
            'post_title'    => 'Cat Post',
            'post_content'  => '<p>Content</p>',
            'post_category' => [ 1, 2 ],
        ] );
        $this->assertIsInt( $result );
    }
}
