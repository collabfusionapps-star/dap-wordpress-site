<?php
/**
 * Admin page: All Templates list.
 *
 * @package TemplateFactory\Core
 * @since   1.0.0
 */

defined( 'ABSPATH' ) || exit;

$registry  = tfactory_run()->get_registry();
$generator = tfactory_run()->get_generator();

list( $templates, $total ) = $registry->list( array( 'limit' => 500 ) );
$counts = $registry->count_by_status();
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Template Factory', 'template-factory' ); ?></h1>

	<div class="tfactory-status-cards">
		<div class="tfactory-card">
			<span class="tfactory-card-number"><?php echo esc_html( $counts['published'] ); ?></span>
			<span class="tfactory-card-label"><?php esc_html_e( 'Published', 'template-factory' ); ?></span>
		</div>
		<div class="tfactory-card">
			<span class="tfactory-card-number"><?php echo esc_html( $counts['draft'] ); ?></span>
			<span class="tfactory-card-label"><?php esc_html_e( 'Drafts', 'template-factory' ); ?></span>
		</div>
		<div class="tfactory-card">
			<span class="tfactory-card-number"><?php echo esc_html( $counts['archived'] ); ?></span>
			<span class="tfactory-card-label"><?php esc_html_e( 'Archived', 'template-factory' ); ?></span>
		</div>
		<div class="tfactory-card">
			<span class="tfactory-card-number"><?php echo esc_html( count( $generator->get_registered_post_types() ) ); ?></span>
			<span class="tfactory-card-label"><?php esc_html_e( 'Registered CPTs', 'template-factory' ); ?></span>
		</div>
	</div>

	<h2><?php esc_html_e( 'All Templates', 'template-factory' ); ?></h2>

	<?php if ( empty( $templates ) ) : ?>
		<div class="notice notice-info">
			<p><?php esc_html_e( 'No templates yet. Use WP-CLI to create one:', 'template-factory' ); ?></p>
			<code>wp factory template create "Landing Page" --type=page</code>
		</div>
	<?php else : ?>
		<table class="wp-list-table widefat fixed striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'ID', 'template-factory' ); ?></th>
					<th><?php esc_html_e( 'Name', 'template-factory' ); ?></th>
					<th><?php esc_html_e( 'Slug', 'template-factory' ); ?></th>
					<th><?php esc_html_e( 'Type', 'template-factory' ); ?></th>
					<th><?php esc_html_e( 'Status', 'template-factory' ); ?></th>
					<th><?php esc_html_e( 'Version', 'template-factory' ); ?></th>
					<th><?php esc_html_e( 'Updated', 'template-factory' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $templates as $tpl ) : ?>
					<tr>
						<td><?php echo esc_html( $tpl['id'] ); ?></td>
						<td><strong><?php echo esc_html( $tpl['name'] ); ?></strong></td>
						<td><code><?php echo esc_html( $tpl['slug'] ); ?></code></td>
						<td><?php echo esc_html( $tpl['type'] ); ?></td>
						<td>
							<span class="tfactory-status tfactory-status--<?php echo esc_attr( $tpl['status'] ); ?>">
								<?php echo esc_html( ucfirst( $tpl['status'] ) ); ?>
							</span>
						</td>
						<td><?php echo esc_html( $tpl['version'] ); ?></td>
						<td><?php echo esc_html( $tpl['updated_at'] ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<p class="description"><?php printf( esc_html__( 'Total: %d template(s)', 'template-factory' ), (int) $total ); ?></p>
	<?php endif; ?>
</div>

<style>
.tfactory-status-cards {
	display: flex;
	gap: 16px;
	margin: 20px 0;
}
.tfactory-card {
	background: #fff;
	border: 1px solid #c3c4c7;
	border-radius: 4px;
	padding: 20px 24px;
	min-width: 120px;
	text-align: center;
	box-shadow: 0 1px 1px rgba(0,0,0,.04);
}
.tfactory-card-number {
	display: block;
	font-size: 28px;
	font-weight: 600;
	color: #1d2327;
}
.tfactory-card-label {
	display: block;
	font-size: 13px;
	color: #646970;
	margin-top: 4px;
}
.tfactory-status {
	display: inline-block;
	padding: 2px 8px;
	border-radius: 3px;
	font-size: 12px;
	font-weight: 500;
	text-transform: uppercase;
}
.tfactory-status--published { background: #edfad6; color: #2c6615; }
.tfactory-status--draft { background: #f0f0f1; color: #646970; }
.tfactory-status--archived { background: #fcf9e8; color: #996800; }
</style>
