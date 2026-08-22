<?php
/**
 * Template Name: Careers Page
 *
 * Dedicated /careers page — perks grid + open positions, styled to match
 * template-front.php's section language rather than the bare page.php
 * fallback it replaces.
 *
 * @package ModernTheme
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$perks = [
	[
		'title' => __( 'Remote-first', 'modern-theme' ),
		'desc'  => __( 'Work from anywhere — we\'re built around async collaboration.', 'modern-theme' ),
	],
	[
		'title' => __( 'Flexible hours', 'modern-theme' ),
		'desc'  => __( 'We care about outcomes, not clocked hours.', 'modern-theme' ),
	],
	[
		'title' => __( 'Growth budget', 'modern-theme' ),
		'desc'  => __( 'An annual budget for courses, conferences, and certifications.', 'modern-theme' ),
	],
	[
		'title' => __( 'Health coverage', 'modern-theme' ),
		'desc'  => __( 'Comprehensive medical, dental, and vision from day one.', 'modern-theme' ),
	],
	[
		'title' => __( 'Paid time off', 'modern-theme' ),
		'desc'  => __( 'Generous PTO plus company-wide holidays.', 'modern-theme' ),
	],
	[
		'title' => __( 'Real ownership', 'modern-theme' ),
		'desc'  => __( 'Small teams, direct client contact, and visible impact on every project.', 'modern-theme' ),
	],
];

$openings = [
	[
		'title'    => __( 'Senior Full-Stack Engineer', 'modern-theme' ),
		'location' => __( 'Remote', 'modern-theme' ),
		'type'     => __( 'Full-time', 'modern-theme' ),
	],
	[
		'title'    => __( 'Product Designer (UI/UX)', 'modern-theme' ),
		'location' => __( 'Remote', 'modern-theme' ),
		'type'     => __( 'Full-time', 'modern-theme' ),
	],
	[
		'title'    => __( 'Digital Marketing Strategist', 'modern-theme' ),
		'location' => __( 'Remote', 'modern-theme' ),
		'type'     => __( 'Full-time', 'modern-theme' ),
	],
	[
		'title'    => __( 'DevOps / Cloud Engineer', 'modern-theme' ),
		'location' => __( 'Remote', 'modern-theme' ),
		'type'     => __( 'Contract', 'modern-theme' ),
	],
];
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
			<h2 class="text-3xl md:text-4xl font-bold text-center mb-12 text-gray-900 dark:text-white"><?php esc_html_e( 'Why work with us', 'modern-theme' ); ?></h2>
			<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
				<?php foreach ( $perks as $perk ) : ?>
					<div class="bg-white dark:bg-gray-900 rounded-xl p-8 shadow-sm border border-gray-200 dark:border-gray-800 hover:shadow-md transition-shadow">
						<div class="w-12 h-12 rounded-lg bg-blue-100 dark:bg-blue-900 flex items-center justify-center mb-4" aria-hidden="true">
							<svg class="w-6 h-6 text-blue-600 dark:text-blue-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
								<path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
							</svg>
						</div>
						<h3 class="text-xl font-semibold mb-2 text-gray-900 dark:text-white"><?php echo esc_html( $perk['title'] ); ?></h3>
						<p class="text-gray-600 dark:text-gray-400 text-sm leading-relaxed"><?php echo esc_html( $perk['desc'] ); ?></p>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
	</section>

	<section class="py-20 bg-gray-50 dark:bg-gray-900/50">
		<div class="container mx-auto px-4 max-w-3xl">
			<h2 class="text-3xl md:text-4xl font-bold text-center mb-12 text-gray-900 dark:text-white"><?php esc_html_e( 'Open positions', 'modern-theme' ); ?></h2>
			<div class="space-y-4">
				<?php foreach ( $openings as $job ) : ?>
					<div class="bg-white dark:bg-gray-900 rounded-xl p-6 shadow-sm border border-gray-200 dark:border-gray-800 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
						<div>
							<h3 class="text-lg font-semibold text-gray-900 dark:text-white"><?php echo esc_html( $job['title'] ); ?></h3>
							<p class="text-sm text-gray-500 dark:text-gray-400"><?php echo esc_html( $job['location'] ); ?> &middot; <?php echo esc_html( $job['type'] ); ?></p>
						</div>
						<a href="<?php echo esc_url( home_url( '/contact/' ) ); ?>" class="inline-flex items-center gap-2 px-5 py-2.5 text-sm font-semibold rounded-lg bg-blue-600 text-white hover:bg-blue-700 transition-colors whitespace-nowrap">
							<?php esc_html_e( 'Apply Now', 'modern-theme' ); ?>
						</a>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
	</section>

	<section class="py-20 bg-blue-600">
		<div class="container mx-auto px-4 text-center">
			<h2 class="text-3xl md:text-4xl font-bold text-white mb-4"><?php esc_html_e( "Don't see the right role?", 'modern-theme' ); ?></h2>
			<p class="text-blue-100 mb-8 max-w-xl mx-auto"><?php esc_html_e( "Send us your resume anyway — we're always glad to meet great people.", 'modern-theme' ); ?></p>
			<a href="<?php echo esc_url( home_url( '/contact/' ) ); ?>" class="inline-flex items-center gap-2 px-8 py-4 text-lg font-semibold rounded-lg bg-white text-blue-600 hover:bg-gray-100 transition-all duration-200">
				<?php esc_html_e( 'Get in Touch', 'modern-theme' ); ?>
				<span aria-hidden="true">&rarr;</span>
			</a>
		</div>
	</section>

</main>

<?php
get_footer();
