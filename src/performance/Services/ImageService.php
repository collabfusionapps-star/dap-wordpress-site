<?php
/**
 * Image Service
 *
 * Scans the WordPress media library for optimization opportunities:
 * missing dimensions, large file sizes, missing WebP/AVIF formats,
 * excessive resolution, and missing lazy-load attributes.
 *
 * @package ModernTheme\Performance
 * @since   1.0.0
 */

declare(strict_types=1);

namespace ModernTheme\Performance\Services;

use ModernTheme\Performance\Report\Recommendation;

/**
 * Analyzes images in the media library and the frontend for optimizations.
 */
class ImageService {

	/**
	 * Maximum recommended image width in pixels.
	 *
	 * @var int
	 */
	private int $maxWidth;

	/**
	 * Maximum recommended image height in pixels.
	 *
	 * @var int
	 */
	private int $maxHeight;

	/**
	 * Maximum recommended file size in bytes (e.g., 300 KB).
	 *
	 * @var int
	 */
	private int $maxFileSize;

	/**
	 * Constructor.
	 *
	 * @param int $maxWidth    Optional. Max image width. Default 2560.
	 * @param int $maxHeight   Optional. Max image height. Default 2560.
	 * @param int $maxFileSize Optional. Max file size in bytes. Default 307200 (300 KB).
	 */
	public function __construct(
		int $maxWidth = 2560,
		int $maxHeight = 2560,
		int $maxFileSize = 307200
	) {
		$this->maxWidth    = $maxWidth;
		$this->maxHeight   = $maxHeight;
		$this->maxFileSize = $maxFileSize;
	}

	/**
	 * Analyze the media library for image optimization opportunities.
	 *
	 * @param int $limit Optional. Max attachments to scan. Default 100.
	 * @return array<string, mixed> Image analysis results.
	 */
	public function analyze( int $limit = 100 ): array {
		$attachments = get_posts(
			[
				'post_type'      => 'attachment',
				'post_mime_type' => [ 'image/jpeg', 'image/png', 'image/gif', 'image/webp' ],
				'posts_per_page' => $limit,
				'post_status'    => 'any',
				'orderby'        => 'post_date',
				'order'          => 'DESC',
			]
		);

		$results = [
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

		foreach ( $attachments as $attachment ) {
			$results['total_scanned']++;

			$meta      = wp_get_attachment_metadata( $attachment->ID );
			$file_path = get_attached_file( $attachment->ID );

			// Check dimensions.
			if ( ! $this->hasDimensions( $meta ) ) {
				$results['missing_dimensions'][] = [
					'id'    => $attachment->ID,
					'title' => get_the_title( $attachment ),
					'url'   => wp_get_attachment_url( $attachment->ID ),
				];
			} elseif ( $this->isOverSized( $meta ) ) {
				$results['oversized'][] = [
					'id'     => $attachment->ID,
					'title'  => get_the_title( $attachment ),
					'width'  => $meta['width'] ?? 0,
					'height' => $meta['height'] ?? 0,
				];
				$results['total_large_images']++;
			}

			// Check file size.
			if ( $file_path && file_exists( $file_path ) ) {
				$size = filesize( $file_path );
				if ( $size > $this->maxFileSize ) {
					$results['large_file_size'][] = [
						'id'    => $attachment->ID,
						'title' => get_the_title( $attachment ),
						'size'  => $size,
					];
				}
			}

			// Check for missing WebP.
			$mime = get_post_mime_type( $attachment->ID );
			if ( in_array( $mime, [ 'image/jpeg', 'image/png' ], true ) ) {
				if ( ! $this->hasWebp( $file_path ) ) {
					$results['no_webp'][] = [
						'id'    => $attachment->ID,
						'title' => get_the_title( $attachment ),
						'mime'  => $mime,
					];
				}
			}

			// Check alt text.
			$alt = get_post_meta( $attachment->ID, '_wp_attachment_image_alt', true );
			if ( empty( $alt ) ) {
				$results['missing_alt_text'][] = [
					'id'    => $attachment->ID,
					'title' => get_the_title( $attachment ),
				];
				$results['total_missing_alt']++;
			}
		}

		return $results;
	}

	/**
	 * Generate recommendations from the image analysis.
	 *
	 * @param array<string, mixed> $analysis Analysis results from self::analyze().
	 * @return array<int, Recommendation>
	 */
	public function generateRecommendations( array $analysis ): array {
		$recommendations = [];

		// Check for oversized images.
		if ( $analysis['total_large_images'] > 0 ) {
			$recommendations[] = new Recommendation(
				'Resize oversized images',
				sprintf(
					'%d images exceed %dx%dpx. Large images waste bandwidth and slow LCP.',
					$analysis['total_large_images'],
					$this->maxWidth,
					$this->maxHeight
				),
				Recommendation::IMPACT_HIGH,
				Recommendation::EFFORT_MEDIUM,
				Recommendation::CATEGORY_IMAGES,
				[
					'Resize images to their display dimensions before uploading.',
					sprintf( 'Set big_image_size_threshold: `add_filter("big_image_size_threshold", fn() => %d);`.', $this->maxWidth ),
					'Use a plugin like Imsanity or EWWW IO to auto-resize on upload.',
					'Regenerate thumbnails after changing sizes: `wp media regenerate`.',
				],
				12,
				'lcp'
			);
		}

		// Check for large file sizes.
		if ( count( $analysis['large_file_size'] ) > 0 ) {
			$totalSize = array_sum( array_column( $analysis['large_file_size'], 'size' ) );
			$recommendations[] = new Recommendation(
				'Compress oversized images',
				sprintf(
					'%d images exceed %s in file size (total %s). Lossy compression can reduce size 60-80%% with minimal quality loss.',
					count( $analysis['large_file_size'] ),
					$this->formatBytes( $this->maxFileSize ),
					$this->formatBytes( $totalSize )
				),
				Recommendation::IMPACT_MEDIUM,
				Recommendation::EFFORT_MEDIUM,
				Recommendation::CATEGORY_IMAGES,
				[
					'Run bulk compression with a tool like `wp media optimize` (if using a compression plugin).',
					'Aim for JPEG quality 80-85 for photos, PNG quantization for graphics.',
					'Use a CDN with automatic image optimization (e.g., Cloudflare Polish, imgix).',
				],
				10,
				'total_size'
			);
		}

		// Missing WebP.
		if ( count( $analysis['no_webp'] ) > 0 ) {
			$recommendations[] = new Recommendation(
				'Serve images in next-gen formats (WebP/AVIF)',
				sprintf(
					'%d JPEG/PNG images lack a WebP copy. WebP reduces file size by 25-35%% compared to JPEG with equivalent quality.',
					count( $analysis['no_webp'] )
				),
				Recommendation::IMPACT_HIGH,
				Recommendation::EFFORT_MEDIUM,
				Recommendation::CATEGORY_IMAGES,
				[
					'Use a plugin to auto-generate WebP versions on upload (e.g., WebP Express, EWWW IO).',
					'Serve WebP via <picture> tag or with Content Negotiation (.htaccess rules).',
					'Consider AVIF for even better compression (but check browser support).',
				],
				15,
				'lcp'
			);
		}

		// Missing alt text.
		if ( $analysis['total_missing_alt'] > 0 ) {
			$recommendations[] = new Recommendation(
				'Add alt text to images',
				sprintf(
					'%d images are missing alt text. Alt text improves accessibility and SEO.',
					$analysis['total_missing_alt']
				),
				Recommendation::IMPACT_LOW,
				Recommendation::EFFORT_MEDIUM,
				Recommendation::CATEGORY_IMAGES,
				[
					'Go to Media Library and add descriptive alt text to each image.',
					'Use AI-powered alt text generation tools if volume is high.',
				],
				2
			);
		}

		// Missing lazy-load.
		if ( ! wp_lazy_loading_enabled( 'img', 'wp_get_attachment_image' ) ) {
			$recommendations[] = new Recommendation(
				'Enable native lazy loading for images',
				'WordPress 5.5+ includes native lazy loading. Ensure it is not disabled.',
				Recommendation::IMPACT_MEDIUM,
				Recommendation::EFFORT_LOW,
				Recommendation::CATEGORY_IMAGES,
				[
					'Check that `wp_lazy_loading_enabled()` returns true for images.',
					'Do not remove `loading="lazy"` from images unless above the fold.',
					'Add `loading="lazy"` to iframes as well for YouTube embeds etc.',
				],
				5
			);
		}

		return $recommendations;
	}

	/**
	 * Check if attachment metadata has usable dimensions.
	 *
	 * @param array<string, mixed>|false $meta Attachment metadata.
	 * @return bool True if dimensions exist.
	 */
	private function hasDimensions( $meta ): bool {
		return is_array( $meta ) && isset( $meta['width'] ) && isset( $meta['height'] );
	}

	/**
	 * Check if an image exceeds the maximum dimensions.
	 *
	 * @param array<string, mixed> $meta Attachment metadata.
	 * @return bool True if oversized.
	 */
	private function isOverSized( array $meta ): bool {
		return ( $meta['width'] ?? 0 ) > $this->maxWidth
			|| ( $meta['height'] ?? 0 ) > $this->maxHeight;
	}

	/**
	 * Check if a WebP version exists alongside the original file.
	 *
	 * @param string|false $filePath The attached file path.
	 * @return bool True if WebP file exists.
	 */
	private function hasWebp( $filePath ): bool {
		if ( ! is_string( $filePath ) || '' === $filePath ) {
			return false;
		}

		$webp_path = preg_replace( '/\.(jpe?g|png)$/i', '.webp', $filePath );
		return is_string( $webp_path ) && file_exists( $webp_path );
	}

	/**
	 * Format bytes into a human-readable string.
	 *
	 * @param int $bytes Number of bytes.
	 * @return string Formatted size.
	 */
	private function formatBytes( int $bytes ): string {
		if ( $bytes >= 1073741824 ) {
			return sprintf( '%.1f GB', $bytes / 1073741824 );
		}
		if ( $bytes >= 1048576 ) {
			return sprintf( '%.1f MB', $bytes / 1048576 );
		}
		if ( $bytes >= 1024 ) {
			return sprintf( '%.1f KB', $bytes / 1024 );
		}
		return sprintf( '%d B', $bytes );
	}
}
