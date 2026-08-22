<?php
/**
 * Template Name: Portfolio Page
 *
 * Dedicated /portfolio page — full `portfolio` CPT listing with client name
 * and project link, styled to match template-front.php's "Featured Work"
 * preview section rather than the bare page.php fallback it replaces.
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
			$portfolio = new WP_Query(
				[
					'post_type'      => 'portfolio',
					'posts_per_page' => -1,
				]
			);
			if ( $portfolio->have_posts() ) :
				?>
				<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
					<?php
					while ( $portfolio->have_posts() ) :
						$portfolio->the_post();
						$client      = get_field( 'client_name' );
						$project_url = get_field( 'project_url' );
						?>
						<div class="group block rounded-xl overflow-hidden border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 hover:shadow-lg transition-shadow">
							<?php if ( has_post_thumbnail() ) : ?>
								<div class="aspect-[4/3] overflow-hidden bg-gray-100 dark:bg-gray-800">
									<?php the_post_thumbnail( 'medium_large', [ 'class' => 'w-full h-full object-cover group-hover:scale-105 transition-transform duration-300', 'loading' => 'lazy' ] ); ?>
								</div>
							<?php endif; ?>
							<div class="p-6">
								<h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-1"><?php the_title(); ?></h2>
								<?php if ( $client ) : ?>
									<p class="text-sm text-gray-500 dark:text-gray-400 mb-3"><?php echo esc_html( $client ); ?></p>
								<?php endif; ?>
								<div class="text-sm text-gray-600 dark:text-gray-400 leading-relaxed mb-3"><?php the_excerpt(); ?></div>
								<?php if ( $project_url ) : ?>
									<a href="<?php echo esc_url( $project_url ); ?>" class="text-sm font-medium text-blue-600 dark:text-blue-400 hover:underline" target="_blank" rel="noopener noreferrer">
										<?php esc_html_e( 'View project', 'modern-theme' ); ?> &rarr;
									</a>
								<?php endif; ?>
							</div>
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
			<h2 class="text-3xl md:text-4xl font-bold text-white mb-4"><?php esc_html_e( 'Have a project in mind?', 'modern-theme' ); ?></h2>
			<p class="text-blue-100 mb-8 max-w-xl mx-auto"><?php esc_html_e( "We'd love to add it to this list.", 'modern-theme' ); ?></p>
			<a href="<?php echo esc_url( home_url( '/contact/' ) ); ?>" class="inline-flex items-center gap-2 px-8 py-4 text-lg font-semibold rounded-lg bg-white text-blue-600 hover:bg-gray-100 transition-all duration-200">
				<?php esc_html_e( 'Start a Project', 'modern-theme' ); ?>
				<span aria-hidden="true">&rarr;</span>
			</a>
		</div>
	</section>

</main>

<?php
get_footer();
