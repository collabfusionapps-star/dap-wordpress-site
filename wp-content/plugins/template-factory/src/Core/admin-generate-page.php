<?php
/**
 * Admin page: Generate pages from templates.
 *
 * @package TemplateFactory\Core
 * @since   1.0.0
 */

defined( 'ABSPATH' ) || exit;

$registry = tfactory_run()->get_registry();
list( $templates ) = $registry->list( array( 'status' => 'published', 'limit' => 200 ) );
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Generate Pages', 'template-factory' ); ?></h1>

	<div class="tfactory-generate-form">
		<form method="post" action="">
			<?php wp_nonce_field( 'tfactory_generate', 'tfactory_nonce' ); ?>

			<table class="form-table">
				<tr>
					<th scope="row">
						<label for="tfactory-template"><?php esc_html_e( 'Template', 'template-factory' ); ?></label>
					</th>
					<td>
						<select name="template_id" id="tfactory-template" class="regular-text" required>
							<option value=""><?php esc_html_e( '— Select Template —', 'template-factory' ); ?></option>
							<?php foreach ( $templates as $tpl ) : ?>
								<option value="<?php echo esc_attr( $tpl['id'] ); ?>">
									<?php echo esc_html( sprintf( '%s (%s)', $tpl['name'], $tpl['type'] ) ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>

				<tr>
					<th scope="row">
						<label for="tfactory-count"><?php esc_html_e( 'Number of pages', 'template-factory' ); ?></label>
					</th>
					<td>
						<input type="number" name="count" id="tfactory-count" value="1" min="1" max="500" class="small-text" />
						<p class="description"><?php esc_html_e( 'How many pages to generate (max 500).', 'template-factory' ); ?></p>
					</td>
				</tr>

				<tr>
					<th scope="row">
						<label for="tfactory-title-prefix"><?php esc_html_e( 'Title Prefix', 'template-factory' ); ?></label>
					</th>
					<td>
						<input type="text" name="title_prefix" id="tfactory-title-prefix" value="" class="regular-text" placeholder="<?php esc_attr_e( 'Defaults to template name', 'template-factory' ); ?>" />
					</td>
				</tr>

				<tr>
					<th scope="row">
						<label for="tfactory-status"><?php esc_html_e( 'Post Status', 'template-factory' ); ?></label>
					</th>
					<td>
						<select name="post_status" id="tfactory-status">
							<option value="publish"><?php esc_html_e( 'Published', 'template-factory' ); ?></option>
							<option value="draft" selected><?php esc_html_e( 'Draft', 'template-factory' ); ?></option>
							<option value="pending"><?php esc_html_e( 'Pending Review', 'template-factory' ); ?></option>
						</select>
					</td>
				</tr>
			</table>

			<p class="submit">
				<button type="submit" name="tfactory_action" value="generate_pages" class="button button-primary">
					<?php esc_html_e( 'Generate Pages', 'template-factory' ); ?>
				</button>
			</p>
		</form>
	</div>

	<?php
	// Handle form submission.
	if ( isset( $_POST['tfactory_action'], $_POST['tfactory_nonce'] ) && 'generate_pages' === $_POST['tfactory_action'] ) {
		if ( ! wp_verify_nonce( sanitize_key( $_POST['tfactory_nonce'] ), 'tfactory_generate' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Security check failed.', 'template-factory' ) . '</p></div>';
		} elseif ( ! current_user_can( 'manage_options' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Insufficient permissions.', 'template-factory' ) . '</p></div>';
		} else {
			$template_id = (int) ( $_POST['template_id'] ?? 0 );
			$count       = min( (int) ( $_POST['count'] ?? 1 ), 500 );
			$title_prefix = sanitize_text_field( wp_unslash( $_POST['title_prefix'] ?? '' ) );
			$post_status  = sanitize_key( $_POST['post_status'] ?? 'draft' );

			try {
				$generator = tfactory_run()->get_generator();
				$results   = $generator->generate_pages( $template_id, $count, array(
					'post_status' => $post_status,
				) );

				echo '<div class="notice notice-success"><p>' .
					sprintf(
						esc_html__( 'Generated %1$d page(s) successfully. %2$d failed.', 'template-factory' ),
						(int) $results['success'],
						(int) $results['failed']
					) .
					'</p></div>';

				if ( ! empty( $results['page_ids'] ) ) {
					echo '<ul>';
					foreach ( $results['page_ids'] as $pid ) {
						echo '<li><a href="' . esc_url( get_edit_post_link( $pid ) ) . '">' .
							esc_html( get_the_title( $pid ) ) . ' (ID: ' . esc_html( $pid ) . ')</a></li>';
					}
					echo '</ul>';
				}
			} catch ( \Exception $e ) {
				echo '<div class="notice notice-error"><p>' . esc_html( $e->getMessage() ) . '</p></div>';
			}
		}
	}
	?>
</div>
