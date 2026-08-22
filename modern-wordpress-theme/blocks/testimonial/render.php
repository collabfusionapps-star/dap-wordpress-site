<?php
/**
 * Testimonial Block Render Template
 *
 * @package ModernTheme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$quote   = get_field( 'quote' ) ?: '';
$name    = get_field( 'name' ) ?: '';
$company = get_field( 'company' ) ?: '';
$rating  = (int) ( get_field( 'rating' ) ?: 5 );
$avatar  = get_field( 'avatar' );
?>

<blockquote class="testimonial-block relative bg-white dark:bg-gray-900 rounded-xl p-8 shadow-sm border border-gray-200 dark:border-gray-800">
	<!-- Quote icon -->
	<div class="text-blue-100 dark:text-blue-900 mb-4" aria-hidden="true">
		<svg class="w-10 h-10" fill="currentColor" viewBox="0 0 24 24">
			<path d="M14.017 21v-7.391c0-5.704 3.731-9.57 8.983-10.609l.995 2.151c-2.432.917-3.995 3.638-3.995 5.849h4v10h-9.983zm-14.017 0v-7.391c0-5.704 3.748-9.57 9-10.609l.996 2.151c-2.433.917-3.996 3.638-3.996 5.849h3.983v10h-9.983z" />
		</svg>
	</div>

	<!-- Quote text -->
	<?php if ( $quote ) : ?>
		<p class="text-lg text-gray-700 dark:text-gray-300 leading-relaxed mb-6 italic">
			"<?php echo esc_html( $quote ); ?>"
		</p>
	<?php endif; ?>

	<!-- Rating stars -->
	<?php if ( $rating > 0 ) : ?>
		<div class="flex gap-1 mb-4" aria-label="<?php echo esc_attr( sprintf( __( 'Rating: %d out of 5', 'modern-theme' ), $rating ) ); ?>">
			<?php for ( $i = 1; $i <= 5; $i++ ) : ?>
				<svg class="w-5 h-5 <?php echo $i <= $rating ? 'text-yellow-400' : 'text-gray-300 dark:text-gray-600'; ?>" fill="currentColor" viewBox="0 0 20 20">
					<path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z" />
				</svg>
			<?php endfor; ?>
		</div>
	<?php endif; ?>

	<!-- Author -->
	<footer class="flex items-center gap-4">
		<?php if ( $avatar ) : ?>
			<img src="<?php echo esc_url( $avatar['url'] ?? $avatar ); ?>"
				 alt="<?php echo esc_attr( $name ); ?>"
				 class="w-12 h-12 rounded-full object-cover"
				 loading="lazy">
		<?php else : ?>
			<div class="w-12 h-12 rounded-full bg-blue-100 dark:bg-blue-900 flex items-center justify-center text-blue-600 dark:text-blue-400 font-bold text-lg" aria-hidden="true">
				<?php echo esc_html( strtoupper( substr( $name, 0, 1 ) ) ); ?>
			</div>
		<?php endif; ?>
		<div>
			<?php if ( $name ) : ?>
				<cite class="not-italic font-semibold text-gray-900 dark:text-white block">
					<?php echo esc_html( $name ); ?>
				</cite>
			<?php endif; ?>
			<?php if ( $company ) : ?>
				<span class="text-sm text-gray-500 dark:text-gray-400">
					<?php echo esc_html( $company ); ?>
				</span>
			<?php endif; ?>
		</div>
	</footer>
</blockquote>
