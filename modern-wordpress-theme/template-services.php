<?php
/**
 * Template Name: Services Page
 *
 * Dedicated /services page. The homepage shows a 6-item preview of the
 * `service` CPT; this template is the full listing plus supporting content,
 * styled to match template-front.php's services section rather than the
 * bare page.php fallback it replaces.
 *
 * @package ModernTheme
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
?>

<main id="main-content" class="main-content">

	<section class="py-20 bg-gray-50 dark:bg-gray-900/50">
		<div class="container mx-auto px-4 text-center">
			<?php the_title( '<h1 class="text-4xl md:text-5xl font-bold mb-4 text-gray-900 dark:text-white">', '</h1>' ); ?>
			<div class="prose dark:prose-invert mx-auto max-w-2xl text-gray-600 dark:text-gray-400">
				<?php while ( have_posts() ) : the_post(); the_content(); endwhile; ?>
			</div>
		</div>
	</section>

	<section class="py-20">
		<div class="container mx-auto px-4">
			<?php
			$services = new WP_Query(
				[
					'post_type'      => 'service',
					'posts_per_page' => -1,
					'orderby'        => 'date',
					'order'          => 'ASC',
				]
			);
			if ( $services->have_posts() ) :
				?>
				<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
					<?php
					while ( $services->have_posts() ) :
						$services->the_post();
						$icon = get_field( 'service_icon' ) ?: 'dashicons-admin-generic';
						?>
						<div class="bg-white dark:bg-gray-900 rounded-xl p-8 shadow-sm border border-gray-200 dark:border-gray-800 hover:shadow-md transition-shadow">
							<div class="w-12 h-12 rounded-lg bg-blue-100 dark:bg-blue-900 flex items-center justify-center mb-4">
								<span class="dashicons <?php echo esc_attr( $icon ); ?> text-blue-600 dark:text-blue-400" style="font-size:24px;width:24px;height:24px;" aria-hidden="true"></span>
							</div>
							<h2 class="text-xl font-semibold mb-2 text-gray-900 dark:text-white"><?php the_title(); ?></h2>
							<div class="text-gray-600 dark:text-gray-400 text-sm leading-relaxed"><?php the_excerpt(); ?></div>
						</div>
						<?php
					endwhile;
					wp_reset_postdata();
					?>
				</div>
			<?php endif; ?>
		</div>
	</section>

	<section class="py-20 bg-blue-600">
		<div class="container mx-auto px-4 text-center">
			<h2 class="text-3xl md:text-4xl font-bold text-white mb-4"><?php esc_html_e( 'Not sure which service fits?', 'modern-theme' ); ?></h2>
			<p class="text-blue-100 mb-8 max-w-xl mx-auto"><?php esc_html_e( "Tell us about your project and we'll recommend the right approach.", 'modern-theme' ); ?></p>
			<a href="<?php echo esc_url( home_url( '/contact/' ) ); ?>" class="inline-flex items-center gap-2 px-8 py-4 text-lg font-semibold rounded-lg bg-white text-blue-600 hover:bg-gray-100 transition-all duration-200">
				<?php esc_html_e( 'Contact Us', 'modern-theme' ); ?>
				<span aria-hidden="true">&rarr;</span>
			</a>
		</div>
	</section>

</main>

<?php
get_footer();
