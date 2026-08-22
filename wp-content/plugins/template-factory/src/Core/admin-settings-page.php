<?php
/**
 * Admin page: Template Factory Settings.
 *
 * @package TemplateFactory\Core
 * @since   1.0.0
 */

defined( 'ABSPATH' ) || exit;

// Save settings.
if ( isset( $_POST['tfactory_save_settings'], $_POST['tfactory_nonce'] ) ) {
	if ( wp_verify_nonce( sanitize_key( $_POST['tfactory_nonce'] ), 'tfactory_settings' ) && current_user_can( 'manage_options' ) ) {
		$settings = array(
			'default_post_status'       => sanitize_key( $_POST['default_post_status'] ?? 'draft' ),
			'default_post_author'       => (int) ( $_POST['default_post_author'] ?? get_current_user_id() ),
			'image_sizes'               => array_map( 'sanitize_text_field', explode( ',', ( $_POST['image_sizes'] ?? 'full,large,medium,thumbnail' ) ) ),
			'seo_enabled'               => ! empty( $_POST['seo_enabled'] ),
			'ai_api_key'                => sanitize_text_field( $_POST['ai_api_key'] ?? '' ),
			'ai_provider'               => sanitize_key( $_POST['ai_provider'] ?? 'openai' ),
			'ai_model'                  => sanitize_text_field( $_POST['ai_model'] ?? 'gpt-4' ),
			'generate_featured_images'  => ! empty( $_POST['generate_featured_images'] ),
			'enable_versioning'         => ! empty( $_POST['enable_versioning'] ),
			'max_versions_per_template' => min( (int) ( $_POST['max_versions_per_template'] ?? 25 ), 100 ),
		);

		update_option( TF_OPTION_NAME, $settings );
		echo '<div class="notice notice-success"><p>' . esc_html__( 'Settings saved.', 'template-factory' ) . '</p></div>';
	}
}

$settings = get_option( TF_OPTION_NAME, array() );

$defaults = array(
	'default_post_status'       => 'draft',
	'default_post_author'       => get_current_user_id(),
	'image_sizes'               => array( 'full', 'large', 'medium', 'thumbnail' ),
	'seo_enabled'               => true,
	'ai_api_key'                => '',
	'ai_provider'               => 'openai',
	'ai_model'                  => 'gpt-4',
	'generate_featured_images'  => true,
	'enable_versioning'         => true,
	'max_versions_per_template' => 25,
);

$settings = wp_parse_args( $settings, $defaults );
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Template Factory Settings', 'template-factory' ); ?></h1>

	<form method="post" action="">
		<?php wp_nonce_field( 'tfactory_settings', 'tfactory_nonce' ); ?>

		<h2><?php esc_html_e( 'Default Generation Options', 'template-factory' ); ?></h2>
		<table class="form-table">
			<tr>
				<th scope="row">
					<label for="default_post_status"><?php esc_html_e( 'Default Post Status', 'template-factory' ); ?></label>
				</th>
				<td>
					<select name="default_post_status" id="default_post_status">
						<option value="draft" <?php selected( $settings['default_post_status'], 'draft' ); ?>><?php esc_html_e( 'Draft', 'template-factory' ); ?></option>
						<option value="publish" <?php selected( $settings['default_post_status'], 'publish' ); ?>><?php esc_html_e( 'Publish', 'template-factory' ); ?></option>
						<option value="pending" <?php selected( $settings['default_post_status'], 'pending' ); ?>><?php esc_html_e( 'Pending Review', 'template-factory' ); ?></option>
					</select>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label for="image_sizes"><?php esc_html_e( 'Image Sizes', 'template-factory' ); ?></label>
				</th>
				<td>
					<input type="text" name="image_sizes" id="image_sizes" value="<?php echo esc_attr( implode( ',', $settings['image_sizes'] ) ); ?>" class="regular-text" />
					<p class="description"><?php esc_html_e( 'Comma-separated list of WP image sizes to use.', 'template-factory' ); ?></p>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'SEO', 'template-factory' ); ?></h2>
		<table class="form-table">
			<tr>
				<th scope="row"><?php esc_html_e( 'Enable SEO', 'template-factory' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="seo_enabled" value="1" <?php checked( $settings['seo_enabled'] ); ?> />
						<?php esc_html_e( 'Auto-generate SEO meta tags from template definitions', 'template-factory' ); ?>
					</label>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Versioning', 'template-factory' ); ?></h2>
		<table class="form-table">
			<tr>
				<th scope="row"><?php esc_html_e( 'Enable Versioning', 'template-factory' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="enable_versioning" value="1" <?php checked( $settings['enable_versioning'] ); ?> />
						<?php esc_html_e( 'Track template versions and allow rollback', 'template-factory' ); ?>
					</label>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label for="max_versions"><?php esc_html_e( 'Max Versions per Template', 'template-factory' ); ?></label>
				</th>
				<td>
					<input type="number" name="max_versions_per_template" id="max_versions" value="<?php echo esc_attr( $settings['max_versions_per_template'] ); ?>" min="5" max="100" class="small-text" />
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'AI Integration', 'template-factory' ); ?></h2>
		<table class="form-table">
			<tr>
				<th scope="row">
					<label for="ai_provider"><?php esc_html_e( 'Provider', 'template-factory' ); ?></label>
				</th>
				<td>
					<select name="ai_provider" id="ai_provider">
						<option value="openai" <?php selected( $settings['ai_provider'], 'openai' ); ?>><?php esc_html_e( 'OpenAI', 'template-factory' ); ?></option>
					</select>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label for="ai_model"><?php esc_html_e( 'Model', 'template-factory' ); ?></label>
				</th>
				<td>
					<input type="text" name="ai_model" id="ai_model" value="<?php echo esc_attr( $settings['ai_model'] ); ?>" class="regular-text" />
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label for="ai_api_key"><?php esc_html_e( 'API Key', 'template-factory' ); ?></label>
				</th>
				<td>
					<input type="password" name="ai_api_key" id="ai_api_key" value="<?php echo esc_attr( $settings['ai_api_key'] ); ?>" class="regular-text" />
					<p class="description"><?php esc_html_e( 'Your OpenAI API key (or other provider key).', 'template-factory' ); ?></p>
				</td>
			</tr>

			<tr>
				<th scope="row"><?php esc_html_e( 'Featured Images', 'template-factory' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="generate_featured_images" value="1" <?php checked( $settings['generate_featured_images'] ); ?> />
						<?php esc_html_e( 'Auto-generate featured images when available', 'template-factory' ); ?>
					</label>
				</td>
			</tr>
		</table>

		<p class="submit">
			<button type="submit" name="tfactory_save_settings" class="button button-primary">
				<?php esc_html_e( 'Save Settings', 'template-factory' ); ?>
			</button>
		</p>
	</form>
</div>
