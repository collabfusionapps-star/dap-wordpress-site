<?php
/**
 * Statistics Block Render Template
 *
 * @package ModernTheme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$stats = get_field( 'stats' );
$columns = (int) ( get_field( 'columns' ) ?: 4 );

if ( empty( $stats ) ) {
	return;
}

$class_name = 'stats-block py-12';
if ( ! empty( $block['className'] ) ) {
	$class_name .= ' ' . $block['className'];
}

$grid_cols = min( max( $columns, 2 ), 4 );
$grid_class = [
	2 => 'md:grid-cols-2',
	3 => 'md:grid-cols-3',
	4 => 'md:grid-cols-4',
];
?>

<section class="<?php echo esc_attr( $class_name ); ?>">
	<div class="container mx-auto px-4">
		<div class="grid grid-cols-1 <?php echo esc_attr( $grid_class[ $grid_cols ] ?? 'md:grid-cols-4' ); ?> gap-8">
			<?php foreach ( $stats as $stat ) : ?>
				<?php
				$number = $stat['number'] ?? '';
				$label  = $stat['label'] ?? '';
				$prefix = $stat['prefix'] ?? '';
				$suffix = $stat['suffix'] ?? '';
				?>
				<div class="text-center p-6">
					<div class="text-4xl md:text-5xl font-bold text-blue-600 dark:text-blue-400 mb-2">
						<?php if ( $prefix ) : ?>
							<span class="text-2xl"><?php echo esc_html( $prefix ); ?></span>
						<?php endif; ?>
						<span class="stat-number"><?php echo esc_html( $number ); ?></span>
						<?php if ( $suffix ) : ?>
							<span class="text-2xl"><?php echo esc_html( $suffix ); ?></span>
						<?php endif; ?>
					</div>
					<?php if ( $label ) : ?>
						<p class="text-gray-600 dark:text-gray-400 font-medium">
							<?php echo esc_html( $label ); ?>
						</p>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</div>
	</div>
</section>
