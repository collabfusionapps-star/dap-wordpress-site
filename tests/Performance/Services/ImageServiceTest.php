<?php
declare(strict_types=1);

namespace Tests\Performance\Services;

use ModernTheme\Performance\Report\Recommendation;
use ModernTheme\Performance\Services\ImageService;
use PHPUnit\Framework\TestCase;

/**
 * @covers \ModernTheme\Performance\Services\ImageService
 */
class ImageServiceTest extends TestCase {

    public function testConstructorWithDefaults(): void {
        $service = new ImageService();
        $analysis = $service->analyze();

        self::assertIsArray( $analysis );
        self::assertArrayHasKey( 'total_scanned', $analysis );
        self::assertSame( 0, $analysis['total_scanned'] );
    }

    public function testConstructorWithCustomDimensions(): void {
        $service = new ImageService( 1920, 1080, 102400 );
        $analysis = $service->analyze();

        self::assertIsArray( $analysis );
    }

    public function testAnalyzeReturnsExpectedKeys(): void {
        $service = new ImageService();
        $analysis = $service->analyze();

        self::assertArrayHasKey( 'total_scanned', $analysis );
        self::assertArrayHasKey( 'missing_dimensions', $analysis );
        self::assertArrayHasKey( 'oversized', $analysis );
        self::assertArrayHasKey( 'no_webp', $analysis );
        self::assertArrayHasKey( 'large_file_size', $analysis );
        self::assertArrayHasKey( 'missing_alt_text', $analysis );
        self::assertArrayHasKey( 'not_lazy_loaded', $analysis );
        self::assertArrayHasKey( 'total_large_images', $analysis );
        self::assertArrayHasKey( 'total_missing_alt', $analysis );
    }

    public function testGenerateRecommendationsWithOversizedImages(): void {
        $service = new ImageService();
        $analysis = [
            'total_scanned'          => 5,
            'missing_dimensions'     => [],
            'oversized'              => [
                [ 'id' => 1, 'title' => 'Big Image', 'width' => 4000, 'height' => 3000 ],
            ],
            'no_webp'                => [],
            'large_file_size'        => [],
            'missing_alt_text'       => [],
            'not_lazy_loaded'        => [],
            'total_large_images'     => 1,
            'total_missing_alt'      => 0,
        ];

        $recs = $service->generateRecommendations( $analysis );

        $titles = array_map( fn( $r ) => $r->getTitle(), $recs );
        self::assertContains( 'Resize oversized images', $titles );
    }

    public function testGenerateRecommendationsWithLargeFileSizes(): void {
        $service = new ImageService();
        $analysis = [
            'total_scanned'          => 5,
            'missing_dimensions'     => [],
            'oversized'              => [],
            'no_webp'                => [],
            'large_file_size'        => [
                [ 'id' => 1, 'title' => 'Big File', 'size' => 500000 ],
            ],
            'missing_alt_text'       => [],
            'not_lazy_loaded'        => [],
            'total_large_images'     => 0,
            'total_missing_alt'      => 0,
        ];

        $recs = $service->generateRecommendations( $analysis );

        $titles = array_map( fn( $r ) => $r->getTitle(), $recs );
        self::assertContains( 'Compress oversized images', $titles );
    }

    public function testGenerateRecommendationsWithMissingWebP(): void {
        $service = new ImageService();
        $analysis = [
            'total_scanned'          => 5,
            'missing_dimensions'     => [],
            'oversized'              => [],
            'no_webp'                => [
                [ 'id' => 1, 'title' => 'No WebP', 'mime' => 'image/jpeg' ],
            ],
            'large_file_size'        => [],
            'missing_alt_text'       => [],
            'not_lazy_loaded'        => [],
            'total_large_images'     => 0,
            'total_missing_alt'      => 0,
        ];

        $recs = $service->generateRecommendations( $analysis );

        $titles = array_map( fn( $r ) => $r->getTitle(), $recs );
        self::assertContains( 'Serve images in next-gen formats (WebP/AVIF)', $titles );
    }

    public function testGenerateRecommendationsWithMissingAltText(): void {
        $service = new ImageService();
        $analysis = [
            'total_scanned'          => 5,
            'missing_dimensions'     => [],
            'oversized'              => [],
            'no_webp'                => [],
            'large_file_size'        => [],
            'missing_alt_text'       => [
                [ 'id' => 1, 'title' => 'No Alt' ],
            ],
            'not_lazy_loaded'        => [],
            'total_large_images'     => 0,
            'total_missing_alt'      => 1,
        ];

        $recs = $service->generateRecommendations( $analysis );

        $titles = array_map( fn( $r ) => $r->getTitle(), $recs );
        self::assertContains( 'Add alt text to images', $titles );
    }

    public function testGenerateRecommendationsWithNoIssues(): void {
        $service = new ImageService();
        $analysis = [
            'total_scanned'          => 0,
            'missing_dimensions'     => [],
            'oversized'              => [],
            'no_webp'                => [],
            'large_file_size'        => [],
            'missing_alt_text'       => [],
            'not_lazy_loaded'        => [],
            'total_large_images'     => 0,
            'total_missing_alt'      => 0,
        ];

        $recs = $service->generateRecommendations( $analysis );

        // Lazy loading is enabled by default in our stub, so no recommendation.
        self::assertEmpty( $recs );
    }

    public function testGenerateRecommendationsReturnsRecommendationObjects(): void {
        $service = new ImageService();
        $analysis = [
            'total_scanned'          => 1,
            'missing_dimensions'     => [],
            'oversized'              => [
                [ 'id' => 1, 'title' => 'Big', 'width' => 4000, 'height' => 3000 ],
            ],
            'no_webp'                => [],
            'large_file_size'        => [],
            'missing_alt_text'       => [],
            'not_lazy_loaded'        => [],
            'total_large_images'     => 1,
            'total_missing_alt'      => 0,
        ];

        $recs = $service->generateRecommendations( $analysis );

        foreach ( $recs as $rec ) {
            self::assertInstanceOf( Recommendation::class, $rec );
        }
    }
}
