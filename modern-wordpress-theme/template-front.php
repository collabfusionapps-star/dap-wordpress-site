<?php
/**
 * Template Name: Corporate Homepage
 *
 * Renders the Corporate blueprint's homepage: hero (Homepage Hero ACF
 * field group), then live previews pulled from the service/portfolio/
 * team_member/testimonial post types the blueprint generates. Styled to
 * match blocks/hero/render.php and blocks/testimonial/render.php rather
 * than inventing a new visual language.
 *
 * @package ModernTheme
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$hero_heading  = get_field( 'hero_heading' ) ?: __( 'We Build Digital Solutions', 'modern-theme' );
$hero_subtext  = get_field( 'hero_subtext' ) ?: '';
$hero_cta_text = get_field( 'hero_cta_text' ) ?: __( 'Get Started', 'modern-theme' );
$hero_cta_link = get_field( 'hero_cta_link' );
$hero_cta_url  = is_array( $hero_cta_link ) ? ( $hero_cta_link['url'] ?? '' ) : ( $hero_cta_link ?: home_url( '/contact/' ) );
$hero_image    = get_field( 'hero_image' );
?>

<main id="main-content" class="main-content">

	<section class="hero-block relative flex items-center min-h-[60vh] overflow-hidden"
		style="<?php echo $hero_image ? 'background-image: url(' . esc_url( $hero_image ) . '); background-size: cover; background-position: center;' : ''; ?>">
		<?php if ( $hero_image ) : ?>
			<div class="absolute inset-0 bg-black" style="opacity: 0.5;"></div>
		<?php endif; ?>
		<div class="relative z-10 container mx-auto px-4 py-24">
			<div class="max-w-3xl">
				<h1 class="text-4xl md:text-5xl lg:text-6xl font-bold leading-tight mb-6 <?php echo $hero_image ? 'text-white' : 'text-gray-900 dark:text-white'; ?>">
					<?php echo esc_html( $hero_heading ); ?>
				</h1>
				<?php if ( $hero_subtext ) : ?>
					<p class="text-lg md:text-xl leading-relaxed mb-8 max-w-2xl <?php echo $hero_image ? 'text-gray-200' : 'text-gray-600 dark:text-gray-400'; ?>">
						<?php echo esc_html( $hero_subtext ); ?>
					</p>
				<?php endif; ?>
				<a href="<?php echo esc_url( $hero_cta_url ); ?>"
					class="inline-flex items-center gap-2 px-8 py-4 text-lg font-semibold rounded-lg bg-blue-600 text-white hover:bg-blue-700 shadow-lg hover:shadow-xl transition-all duration-200">
					<?php echo esc_html( $hero_cta_text ); ?>
					<span aria-hidden="true">&rarr;</span>
				</a>
			</div>
		</div>
	</section>

	<?php
	// -------------------------------------------------------------------
	// Services
	// -------------------------------------------------------------------
	$services = new WP_Query( [
		'post_type'      => 'service',
		'posts_per_page' => 6,
		'orderby'        => 'date',
		'order'          => 'ASC',
	] );
	if ( $services->have_posts() ) :
		?>
		<section class="py-20 bg-gray-50 dark:bg-gray-900/50">
			<div class="container mx-auto px-4">
				<h2 class="text-3xl md:text-4xl font-bold text-center mb-4 text-gray-900 dark:text-white"><?php esc_html_e( 'Our Services', 'modern-theme' ); ?></h2>
				<p class="text-center text-gray-600 dark:text-gray-400 mb-12 max-w-2xl mx-auto"><?php esc_html_e( 'What we do best.', 'modern-theme' ); ?></p>
				<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
					<?php
					while ( $services->have_posts() ) :
						$services->the_post();
						$icon = get_field( 'service_icon' ) ?: 'dashicons-admin-generic';
						?>
						<div class="group bg-white dark:bg-gray-900 rounded-xl overflow-hidden shadow-sm border border-gray-200 dark:border-gray-800 hover:shadow-md transition-shadow">
							<?php if ( has_post_thumbnail() ) : ?>
								<div class="aspect-[16/9] overflow-hidden bg-gray-100 dark:bg-gray-800">
									<?php the_post_thumbnail( 'medium_large', [ 'class' => 'w-full h-full object-cover group-hover:scale-105 transition-transform duration-300', 'loading' => 'lazy' ] ); ?>
								</div>
							<?php endif; ?>
							<div class="p-8">
								<div class="w-12 h-12 rounded-lg bg-blue-100 dark:bg-blue-900 flex items-center justify-center mb-4">
									<span class="dashicons <?php echo esc_attr( $icon ); ?> text-blue-600 dark:text-blue-400" style="font-size:24px;width:24px;height:24px;" aria-hidden="true"></span>
								</div>
								<h3 class="text-xl font-semibold mb-2 text-gray-900 dark:text-white"><?php the_title(); ?></h3>
								<div class="text-gray-600 dark:text-gray-400 text-sm leading-relaxed"><?php the_excerpt(); ?></div>
							</div>
						</div>
						<?php
					endwhile;
					wp_reset_postdata();
					?>
				</div>
			</div>
		</section>
		<?php
	endif;

	// -------------------------------------------------------------------
	// Portfolio
	// -------------------------------------------------------------------
	$portfolio = new WP_Query( [
		'post_type'      => 'portfolio',
		'posts_per_page' => 6,
	] );
	if ( $portfolio->have_posts() ) :
		?>
		<section class="py-20">
			<div class="container mx-auto px-4">
				<h2 class="text-3xl md:text-4xl font-bold text-center mb-4 text-gray-900 dark:text-white"><?php esc_html_e( 'Featured Work', 'modern-theme' ); ?></h2>
				<p class="text-center text-gray-600 dark:text-gray-400 mb-12 max-w-2xl mx-auto"><?php esc_html_e( 'A selection of projects we\'re proud of.', 'modern-theme' ); ?></p>
				<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
					<?php
					while ( $portfolio->have_posts() ) :
						$portfolio->the_post();
						$client = get_field( 'client_name' );
						?>
						<a href="<?php the_permalink(); ?>" class="group block rounded-xl overflow-hidden border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 hover:shadow-lg transition-shadow">
							<?php if ( has_post_thumbnail() ) : ?>
								<div class="aspect-[4/3] overflow-hidden bg-gray-100 dark:bg-gray-800">
									<?php the_post_thumbnail( 'medium_large', [ 'class' => 'w-full h-full object-cover group-hover:scale-105 transition-transform duration-300', 'loading' => 'lazy' ] ); ?>
								</div>
							<?php endif; ?>
							<div class="p-6">
								<h3 class="text-lg font-semibold text-gray-900 dark:text-white mb-1"><?php the_title(); ?></h3>
								<?php if ( $client ) : ?>
									<p class="text-sm text-gray-500 dark:text-gray-400"><?php echo esc_html( $client ); ?></p>
								<?php endif; ?>
							</div>
						</a>
						<?php
					endwhile;
					wp_reset_postdata();
					?>
				</div>
			</div>
		</section>
		<?php
	endif;

	// -------------------------------------------------------------------
	// Team
	// -------------------------------------------------------------------
	$team = new WP_Query( [
		'post_type'      => 'team_member',
		'posts_per_page' => 6,
	] );
	if ( $team->have_posts() ) :
		?>
		<section class="py-20 bg-gray-50 dark:bg-gray-900/50">
			<div class="container mx-auto px-4">
				<h2 class="text-3xl md:text-4xl font-bold text-center mb-12 text-gray-900 dark:text-white"><?php esc_html_e( 'Meet the Team', 'modern-theme' ); ?></h2>
				<div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-6">
					<?php
					while ( $team->have_posts() ) :
						$team->the_post();
						$position = get_field( 'position' );
						?>
						<div class="text-center">
							<?php if ( has_post_thumbnail() ) : ?>
								<div class="w-24 h-24 mx-auto rounded-full overflow-hidden mb-3">
									<?php the_post_thumbnail( 'thumbnail', [ 'class' => 'w-full h-full object-cover', 'loading' => 'lazy' ] ); ?>
								</div>
							<?php else : ?>
								<div class="w-24 h-24 mx-auto rounded-full bg-blue-100 dark:bg-blue-900 flex items-center justify-center text-blue-600 dark:text-blue-400 font-bold text-2xl mb-3" aria-hidden="true">
									<?php echo esc_html( strtoupper( substr( get_the_title(), 0, 1 ) ) ); ?>
								</div>
							<?php endif; ?>
							<h3 class="font-semibold text-gray-900 dark:text-white text-sm"><?php the_title(); ?></h3>
							<?php if ( $position ) : ?>
								<p class="text-xs text-gray-500 dark:text-gray-400"><?php echo esc_html( $position ); ?></p>
							<?php endif; ?>
						</div>
						<?php
					endwhile;
					wp_reset_postdata();
					?>
				</div>
			</div>
		</section>
		<?php
	endif;

	// -------------------------------------------------------------------
	// Testimonials
	// -------------------------------------------------------------------
	$testimonials = new WP_Query( [
		'post_type'      => 'testimonial',
		'posts_per_page' => 3,
	] );
	if ( $testimonials->have_posts() ) :
		?>
		<section class="py-20">
			<div class="container mx-auto px-4">
				<h2 class="text-3xl md:text-4xl font-bold text-center mb-12 text-gray-900 dark:text-white"><?php esc_html_e( 'What Clients Say', 'modern-theme' ); ?></h2>
				<div class="grid grid-cols-1 md:grid-cols-3 gap-6">
					<?php
					while ( $testimonials->have_posts() ) :
						$testimonials->the_post();
						$author  = get_field( 'author_name' );
						$company = get_field( 'author_company' );
						$rating  = (int) ( get_field( 'rating' ) ?: 5 );
						$avatar  = get_field( 'author_avatar' );
						?>
						<blockquote class="relative bg-white dark:bg-gray-900 rounded-xl p-8 shadow-sm border border-gray-200 dark:border-gray-800">
							<div class="flex gap-1 mb-4" aria-hidden="true">
								<?php for ( $i = 1; $i <= 5; $i++ ) : ?>
									<svg class="w-5 h-5 <?php echo $i <= $rating ? 'text-yellow-400' : 'text-gray-300 dark:text-gray-600'; ?>" fill="currentColor" viewBox="0 0 20 20"><path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z" /></svg>
								<?php endfor; ?>
							</div>
							<p class="text-gray-700 dark:text-gray-300 leading-relaxed mb-6 italic">&ldquo;<?php the_content(); ?>&rdquo;</p>
							<footer class="flex items-center gap-4">
								<?php if ( $avatar ) : ?>
									<img src="<?php echo esc_url( is_array( $avatar ) ? $avatar['url'] : $avatar ); ?>" alt="<?php echo esc_attr( $author ); ?>" class="w-12 h-12 rounded-full object-cover" loading="lazy">
								<?php endif; ?>
								<div>
									<?php if ( $author ) : ?><cite class="not-italic font-semibold text-gray-900 dark:text-white block"><?php echo esc_html( $author ); ?></cite><?php endif; ?>
									<?php if ( $company ) : ?><span class="text-sm text-gray-500 dark:text-gray-400"><?php echo esc_html( $company ); ?></span><?php endif; ?>
								</div>
							</footer>
						</blockquote>
						<?php
					endwhile;
					wp_reset_postdata();
					?>
				</div>
			</div>
		</section>
		<?php
	endif;
	?>

	<section class="py-20 bg-blue-600">
		<div class="container mx-auto px-4 text-center">
			<h2 class="text-3xl md:text-4xl font-bold text-white mb-4"><?php esc_html_e( 'Ready to work together?', 'modern-theme' ); ?></h2>
			<p class="text-blue-100 mb-8 max-w-xl mx-auto"><?php esc_html_e( "Tell us about your project and we'll get back to you within one business day.", 'modern-theme' ); ?></p>
			<a href="<?php echo esc_url( home_url( '/contact/' ) ); ?>" class="inline-flex items-center gap-2 px-8 py-4 text-lg font-semibold rounded-lg bg-white text-blue-600 hover:bg-gray-100 transition-all duration-200">
				<?php esc_html_e( 'Contact Us', 'modern-theme' ); ?>
				<span aria-hidden="true">&rarr;</span>
			</a>
		</div>
	</section>

</main>

<?php
get_footer();
