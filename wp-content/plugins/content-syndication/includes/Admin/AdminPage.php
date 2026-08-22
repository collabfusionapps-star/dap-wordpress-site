<?php
/**
 * Admin settings page with source management.
 *
 * @package ContentSyndication\Admin
 */

namespace ContentSyndication\Admin;

use ContentSyndication\Cron\Scheduler;
use ContentSyndication\Logger\DatabaseLogger;
use ContentSyndication\Manager\SourceManager;

defined( 'ABSPATH' ) || exit;

/**
 * Admin page with Sources, Logs, and Settings tabs.
 *
 * @since 1.0.0
 */
class AdminPage {

	/**
	 * Source manager.
	 *
	 * @var SourceManager
	 */
	private SourceManager $source_manager;

	/**
	 * Logger.
	 *
	 * @var DatabaseLogger
	 */
	private DatabaseLogger $logger;

	/**
	 * Scheduler.
	 *
	 * @var Scheduler
	 */
	private Scheduler $scheduler;

	/**
	 * Page slug.
	 *
	 * @var string
	 */
	const PAGE_SLUG = 'content-syndication';

	/**
	 * Capability required.
	 *
	 * @var string
	 */
	const CAPABILITY = 'manage_options';

	/**
	 * Constructor.
	 *
	 * @param SourceManager  $source_manager Source manager.
	 * @param DatabaseLogger $logger         Logger.
	 * @param Scheduler      $scheduler      Scheduler.
	 */
	public function __construct( SourceManager $source_manager, DatabaseLogger $logger, Scheduler $scheduler ) {
		$this->source_manager = $source_manager;
		$this->logger         = $logger;
		$this->scheduler      = $scheduler;

		add_action( 'admin_menu', array( $this, 'add_menu_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_csynd_save_source', array( $this, 'handle_save_source' ) );
		add_action( 'admin_post_csynd_delete_source', array( $this, 'handle_delete_source' ) );
		add_action( 'admin_post_csynd_run_import', array( $this, 'handle_run_import' ) );
	}

	/**
	 * Register the admin menu page.
	 *
	 * @return void
	 */
	public function add_menu_page(): void {
		add_menu_page(
			__( 'Content Syndication', 'content-syndication' ),
			__( 'Content Syndication', 'content-syndication' ),
			self::CAPABILITY,
			self::PAGE_SLUG,
			array( $this, 'render_page' ),
			'dashicons-rss',
			25
		);
	}

	/**
	 * Enqueue admin CSS/JS.
	 *
	 * @param string $hook Admin page hook.
	 *
	 * @return void
	 */
	public function enqueue_assets( string $hook ): void {
		if ( 'toplevel_page_' . self::PAGE_SLUG !== $hook ) {
			return;
		}

		$asset_url = CSYND_PLUGIN_URL . 'assets/';
		$version   = CSYND_VERSION;

		wp_enqueue_style( 'csynd-admin', $asset_url . 'admin.css', array(), $version );
		wp_enqueue_script( 'csynd-admin', $asset_url . 'admin.js', array( 'jquery' ), $version, true );

		wp_localize_script( 'csynd-admin', 'csyndAdmin', array(
			'nonce'           => wp_create_nonce( 'csynd_admin' ),
			'confirmDelete'   => __( 'Delete this source? This cannot be undone.', 'content-syndication' ),
			'confirmRunImport'=> __( 'Run import now?', 'content-syndication' ),
			'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
		) );
	}

	/**
	 * Render the admin page.
	 *
	 * @return void
	 */
	public function render_page(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'content-syndication' ) );
		}

		$tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'sources'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'Content Syndication', 'content-syndication' ); ?></h1>

			<nav class="nav-tab-wrapper">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&tab=sources' ) ); ?>"
				   class="nav-tab <?php echo 'sources' === $tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Sources', 'content-syndication' ); ?>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&tab=add' ) ); ?>"
				   class="nav-tab <?php echo 'add' === $tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Add Source', 'content-syndication' ); ?>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&tab=logs' ) ); ?>"
				   class="nav-tab <?php echo 'logs' === $tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Logs', 'content-syndication' ); ?>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&tab=settings' ) ); ?>"
				   class="nav-tab <?php echo 'settings' === $tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Settings', 'content-syndication' ); ?>
				</a>
			</nav>

			<div class="tab-content">
				<?php
				switch ( $tab ) {
					case 'sources':
						$this->render_sources_tab();
						break;
					case 'add':
						$this->render_add_edit_tab();
						break;
					case 'edit':
						$this->render_add_edit_tab( (int) ( $_GET['id'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
						break;
					case 'logs':
						$this->render_logs_tab();
						break;
					case 'settings':
						$this->render_settings_tab();
						break;
					default:
						$this->render_sources_tab();
						break;
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the Sources list tab.
	 *
	 * @return void
	 */
	private function render_sources_tab(): void {
		$page    = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$per_page = 20;
		$offset   = ( $page - 1 ) * $per_page;
		$sources  = $this->source_manager->get_all( array(
			'number' => $per_page,
			'offset' => $offset,
		) );
		$total   = $this->source_manager->count();

		?>
		<h2><?php esc_html_e( 'Import Sources', 'content-syndication' ); ?></h2>

		<?php if ( empty( $sources ) ) : ?>
			<div class="notice notice-info">
				<p><?php esc_html_e( 'No sources configured. Add your first import source to get started.', 'content-syndication' ); ?></p>
			</div>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&tab=add' ) ); ?>" class="button button-primary">
				<?php esc_html_e( 'Add Source', 'content-syndication' ); ?>
			</a>
		<?php else : ?>
			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Name', 'content-syndication' ); ?></th>
						<th><?php esc_html_e( 'Feed URL', 'content-syndication' ); ?></th>
						<th><?php esc_html_e( 'Schedule', 'content-syndication' ); ?></th>
						<th><?php esc_html_e( 'Post Type', 'content-syndication' ); ?></th>
						<th><?php esc_html_e( 'Last Import', 'content-syndication' ); ?></th>
						<th><?php esc_html_e( 'Status', 'content-syndication' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'content-syndication' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $sources as $source ) : ?>
						<tr>
							<td>
								<strong><?php echo esc_html( $source->get_name() ); ?></strong>
								<div class="row-actions">
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&tab=edit&id=' . $source->get_id() ) ); ?>">
										<?php esc_html_e( 'Edit', 'content-syndication' ); ?>
									</a>
									|
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
										<?php wp_nonce_field( 'csynd_run_import_' . $source->get_id(), 'csynd_nonce' ); ?>
										<input type="hidden" name="action" value="csynd_run_import">
										<input type="hidden" name="source_id" value="<?php echo esc_attr( $source->get_id() ); ?>">
										<button type="submit" class="button-link" style="color: #2271b1; cursor: pointer;">
											<?php esc_html_e( 'Run Now', 'content-syndication' ); ?>
										</button>
									</form>
									|
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
										<?php wp_nonce_field( 'csynd_delete_source_' . $source->get_id(), 'csynd_nonce' ); ?>
										<input type="hidden" name="action" value="csynd_delete_source">
										<input type="hidden" name="source_id" value="<?php echo esc_attr( $source->get_id() ); ?>">
										<button type="submit" class="button-link" style="color: #b32d2e; cursor: pointer;" onclick="return confirm(csyndAdmin.confirmDelete)">
											<?php esc_html_e( 'Delete', 'content-syndication' ); ?>
										</button>
									</form>
								</div>
							</td>
							<td><code><?php echo esc_url( $source->get_feed_url() ); ?></code></td>
							<td><?php echo esc_html( $source->get_schedule() ?: __( 'Manual', 'content-syndication' ) ); ?></td>
							<td><?php echo esc_html( $source->get_post_type() ); ?></td>
							<td><?php echo esc_html( $source->get_last_import_at() ?: '—' ); ?></td>
							<td>
								<?php if ( $source->is_active() ) : ?>
									<span class="dashicons dashicons-yes-alt" style="color:#46b450;"></span>
									<?php esc_html_e( 'Active', 'content-syndication' ); ?>
								<?php else : ?>
									<span class="dashicons dashicons-dismiss" style="color:#dc3232;"></span>
									<?php esc_html_e( 'Inactive', 'content-syndication' ); ?>
								<?php endif; ?>
							</td>
							<td>
								<code>csynd:<?php echo esc_html( $source->get_id() ); ?></code>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<?php $this->render_pagination( $page, $total, $per_page, 'sources' ); ?>
		<?php endif; ?>
		<?php
	}

	/**
	 * Render the Add/Edit Source form.
	 *
	 * @param int $source_id Source ID for editing.
	 *
	 * @return void
	 */
	private function render_add_edit_tab( int $source_id = 0 ): void {
		$source = $source_id > 0 ? $this->source_manager->get( $source_id ) : null;
		$is_edit = null !== $source;
		$title   = $is_edit
			? sprintf(
				/* translators: %s: Source name */
				__( 'Edit Source: %s', 'content-syndication' ),
				$source->get_name()
			)
			: __( 'Add New Source', 'content-syndication' );

		$defaults = $is_edit ? $source->to_array() : array(
			'name'           => '',
			'feed_url'       => '',
			'source_type'    => 'json',
			'post_type'      => 'post',
			'post_status'    => 'draft',
			'post_author'    => get_current_user_id(),
			'schedule'       => 'manual',
			'retry_limit'    => 3,
			'timeout'        => 30,
			'dedup_strategy' => 'content_hash',
			'dedup_scope'    => 'source',
			'is_active'      => true,
			'field_mapping'  => '',
			'http_headers'   => '',
			'http_body'      => '',
		);

		if ( $is_edit ) {
			$defaults['field_mapping'] = $defaults['field_mapping'] ? wp_json_encode( $defaults['field_mapping'], JSON_PRETTY_PRINT ) : '';
			$defaults['http_headers']  = $defaults['http_headers'] ? wp_json_encode( $defaults['http_headers'], JSON_PRETTY_PRINT ) : '';
			$defaults['http_body']     = $defaults['http_body'] ? wp_json_encode( $defaults['http_body'], JSON_PRETTY_PRINT ) : '';
		}
		?>
		<h2><?php echo esc_html( $title ); ?></h2>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="csynd-source-form">
			<?php wp_nonce_field( 'csynd_save_source', 'csynd_nonce' ); ?>
			<input type="hidden" name="action" value="csynd_save_source">
			<?php if ( $is_edit ) : ?>
				<input type="hidden" name="source_id" value="<?php echo esc_attr( $source->get_id() ); ?>">
			<?php endif; ?>

			<table class="form-table">
				<tr>
					<th scope="row"><label for="name"><?php esc_html_e( 'Source Name', 'content-syndication' ); ?></label></th>
					<td><input type="text" id="name" name="name" class="regular-text"
							   value="<?php echo esc_attr( $defaults['name'] ); ?>" required></td>
				</tr>
				<tr>
					<th scope="row"><label for="feed_url"><?php esc_html_e( 'Feed URL', 'content-syndication' ); ?></label></th>
					<td><input type="url" id="feed_url" name="feed_url" class="regular-text code"
							   value="<?php echo esc_attr( $defaults['feed_url'] ); ?>" required>
						<p class="description"><?php esc_html_e( 'URL of the external API or JSON feed.', 'content-syndication' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="source_type"><?php esc_html_e( 'Source Type', 'content-syndication' ); ?></label></th>
					<td>
						<select id="source_type" name="source_type">
							<option value="json" <?php selected( $defaults['source_type'], 'json' ); ?>>JSON</option>
							<option value="xml" <?php selected( $defaults['source_type'], 'xml' ); ?>>XML (planned)</option>
							<option value="rss" <?php selected( $defaults['source_type'], 'rss' ); ?>>RSS (planned)</option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="post_type"><?php esc_html_e( 'Post Type', 'content-syndication' ); ?></label></th>
					<td><input type="text" id="post_type" name="post_type" class="regular-text"
							   value="<?php echo esc_attr( $defaults['post_type'] ); ?>">
						<p class="description"><?php esc_html_e( 'WordPress post type to create (post, page, or custom).', 'content-syndication' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="post_status"><?php esc_html_e( 'Post Status', 'content-syndication' ); ?></label></th>
					<td>
						<select id="post_status" name="post_status">
							<?php
							$statuses = array( 'draft', 'pending', 'publish', 'private' );
							foreach ( $statuses as $status ) {
								printf(
									'<option value="%s" %s>%s</option>',
									esc_attr( $status ),
									selected( $defaults['post_status'], $status, false ),
									esc_html( ucfirst( $status ) )
								);
							}
							?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="schedule"><?php esc_html_e( 'Schedule', 'content-syndication' ); ?></label></th>
					<td>
						<select id="schedule" name="schedule">
							<option value="manual" <?php selected( $defaults['schedule'], 'manual' ); ?>><?php esc_html_e( 'Manual only', 'content-syndication' ); ?></option>
							<option value="csynd_every_15m" <?php selected( $defaults['schedule'], 'csynd_every_15m' ); ?>><?php esc_html_e( 'Every 15 minutes', 'content-syndication' ); ?></option>
							<option value="csynd_every_30m" <?php selected( $defaults['schedule'], 'csynd_every_30m' ); ?>><?php esc_html_e( 'Every 30 minutes', 'content-syndication' ); ?></option>
							<option value="csynd_hourly" <?php selected( $defaults['schedule'], 'csynd_hourly' ); ?>><?php esc_html_e( 'Every hour', 'content-syndication' ); ?></option>
							<option value="csynd_every_6h" <?php selected( $defaults['schedule'], 'csynd_every_6h' ); ?>><?php esc_html_e( 'Every 6 hours', 'content-syndication' ); ?></option>
							<option value="csynd_daily" <?php selected( $defaults['schedule'], 'csynd_daily' ); ?>><?php esc_html_e( 'Daily', 'content-syndication' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="dedup_strategy"><?php esc_html_e( 'Dedup Strategy', 'content-syndication' ); ?></label></th>
					<td>
						<select id="dedup_strategy" name="dedup_strategy">
							<option value="content_hash" <?php selected( $defaults['dedup_strategy'], 'content_hash' ); ?>><?php esc_html_e( 'Content Hash', 'content-syndication' ); ?></option>
							<option value="source_url" <?php selected( $defaults['dedup_strategy'], 'source_url' ); ?>><?php esc_html_e( 'Source URL', 'content-syndication' ); ?></option>
						</select>
						<p class="description"><?php esc_html_e( 'How to detect duplicate content.', 'content-syndication' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="dedup_scope"><?php esc_html_e( 'Dedup Scope', 'content-syndication' ); ?></label></th>
					<td>
						<select id="dedup_scope" name="dedup_scope">
							<option value="source" <?php selected( $defaults['dedup_scope'], 'source' ); ?>><?php esc_html_e( 'Per Source', 'content-syndication' ); ?></option>
							<option value="global" <?php selected( $defaults['dedup_scope'], 'global' ); ?>><?php esc_html_e( 'Global (all sources)', 'content-syndication' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="field_mapping"><?php esc_html_e( 'Field Mapping (JSON)', 'content-syndication' ); ?></label></th>
					<td>
						<textarea id="field_mapping" name="field_mapping" class="large-text code" rows="8"><?php echo esc_textarea( $defaults['field_mapping'] ?? '' ); ?></textarea>
						<p class="description">
							<?php esc_html_e( 'JSON object mapping API fields to WordPress post fields. Example:', 'content-syndication' ); ?>
							<code>{"post_title": "title", "post_content": "body", "post_date": "publishedAt", "_meta": {"source_id": "id"}}</code>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="http_headers"><?php esc_html_e( 'Custom HTTP Headers', 'content-syndication' ); ?></label></th>
					<td>
						<textarea id="http_headers" name="http_headers" class="large-text code" rows="4"><?php echo esc_textarea( $defaults['http_headers'] ?? '' ); ?></textarea>
						<p class="description"><?php esc_html_e( 'JSON object of HTTP headers (e.g., Authorization: Bearer xxx).', 'content-syndication' ); ?></p>
					</td>
				</tr>
			</table>

			<p class="submit">
				<button type="submit" class="button button-primary">
					<?php $is_edit ? esc_html_e( 'Update Source', 'content-syndication' ) : esc_html_e( 'Add Source', 'content-syndication' ); ?>
				</button>
			</p>
		</form>
		<?php
	}

	/**
	 * Render the Logs tab.
	 *
	 * @return void
	 */
	private function render_logs_tab(): void {
		$page    = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$per_page = 50;
		$offset   = ( $page - 1 ) * $per_page;
		$source_filter = isset( $_GET['source_id'] ) ? (int) $_GET['source_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$logs    = $this->logger->get_logs( $source_filter, $per_page, $offset );

		?>
		<h2><?php esc_html_e( 'Import Logs', 'content-syndication' ); ?></h2>

		<?php if ( empty( $logs ) ) : ?>
			<div class="notice notice-info">
				<p><?php esc_html_e( 'No import logs yet.', 'content-syndication' ); ?></p>
			</div>
		<?php else : ?>
			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Date', 'content-syndication' ); ?></th>
						<th><?php esc_html_e( 'Source ID', 'content-syndication' ); ?></th>
						<th><?php esc_html_e( 'Status', 'content-syndication' ); ?></th>
						<th><?php esc_html_e( 'Fetched', 'content-syndication' ); ?></th>
						<th><?php esc_html_e( 'Imported', 'content-syndication' ); ?></th>
						<th><?php esc_html_e( 'Skipped', 'content-syndication' ); ?></th>
						<th><?php esc_html_e( 'Failed', 'content-syndication' ); ?></th>
						<th><?php esc_html_e( 'Message', 'content-syndication' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $logs as $log ) : ?>
						<tr>
							<td><?php echo esc_html( $log->started_at ); ?></td>
							<td><?php echo esc_html( $log->source_id ); ?></td>
							<td>
								<?php
								$status_classes = array(
									'success' => 'notice-success',
									'partial' => 'notice-warning',
									'failed'  => 'notice-error',
									'running' => 'notice-info',
								);
								$class = $status_classes[ $log->status ] ?? '';
								?>
								<span class="notice <?php echo esc_attr( $class ); ?>" style="display:inline;padding:2px 8px;">
									<?php echo esc_html( ucfirst( $log->status ) ); ?>
								</span>
							</td>
							<td><?php echo esc_html( $log->items_fetched ); ?></td>
							<td><?php echo esc_html( $log->items_imported ); ?></td>
							<td><?php echo esc_html( $log->items_skipped ); ?></td>
							<td><?php echo esc_html( $log->items_failed ); ?></td>
							<td><?php echo esc_html( $log->error_message ?: '—' ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<?php $this->render_pagination( $page, count( $logs ), $per_page, 'logs' ); ?>
		<?php endif; ?>
		<?php
	}

	/**
	 * Render the Settings tab.
	 *
	 * @return void
	 */
	private function render_settings_tab(): void {
		?>
		<h2><?php esc_html_e( 'Settings', 'content-syndication' ); ?></h2>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'csynd_settings', 'csynd_nonce' ); ?>
			<input type="hidden" name="action" value="csynd_save_settings">

			<table class="form-table">
				<tr>
					<th scope="row"><label for="log_retention"><?php esc_html_e( 'Log Retention', 'content-syndication' ); ?></label></th>
					<td>
						<input type="number" id="log_retention" name="log_retention" class="small-text"
							   value="<?php echo esc_attr( get_option( 'csynd_log_retention_days', 90 ) ); ?>" min="1" max="365">
						<?php esc_html_e( 'days', 'content-syndication' ); ?>
						<p class="description"><?php esc_html_e( 'Automatically purge logs older than this.', 'content-syndication' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="cache_ttl"><?php esc_html_e( 'Feed Cache TTL', 'content-syndication' ); ?></label></th>
					<td>
						<input type="number" id="cache_ttl" name="cache_ttl" class="small-text"
							   value="<?php echo esc_attr( get_option( 'csynd_cache_ttl', 300 ) ); ?>" min="0" max="86400">
						<?php esc_html_e( 'seconds', 'content-syndication' ); ?>
						<p class="description"><?php esc_html_e( 'How long to cache fetched feeds (0 to disable).', 'content-syndication' ); ?></p>
					</td>
				</tr>
			</table>

			<p class="submit">
				<button type="submit" class="button button-primary">
					<?php esc_html_e( 'Save Settings', 'content-syndication' ); ?>
				</button>
			</p>
		</form>
		<?php
	}

	/**
	 * Handle the save source form submission.
	 *
	 * @return void
	 */
	public function handle_save_source(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'content-syndication' ) );
		}

		check_admin_referer( 'csynd_save_source', 'csynd_nonce' );

		$source_id = isset( $_POST['source_id'] ) ? (int) $_POST['source_id'] : 0;

		$data = array(
			'name'           => sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ),
			'feed_url'       => esc_url_raw( wp_unslash( $_POST['feed_url'] ?? '' ) ),
			'source_type'    => sanitize_key( $_POST['source_type'] ?? 'json' ),
			'post_type'      => sanitize_key( $_POST['post_type'] ?? 'post' ),
			'post_status'    => sanitize_key( $_POST['post_status'] ?? 'draft' ),
			'schedule'       => sanitize_key( $_POST['schedule'] ?? 'manual' ),
			'dedup_strategy' => sanitize_key( $_POST['dedup_strategy'] ?? 'content_hash' ),
			'dedup_scope'    => sanitize_key( $_POST['dedup_scope'] ?? 'source' ),
			'field_mapping'  => sanitize_textarea_field( wp_unslash( $_POST['field_mapping'] ?? '' ) ),
			'http_headers'   => sanitize_textarea_field( wp_unslash( $_POST['http_headers'] ?? '' ) ),
		);

		try {
			if ( $source_id > 0 ) {
				$this->source_manager->update( $source_id, $data );
				$source = $this->source_manager->get( $source_id );
			} else {
				$source_id = $this->source_manager->create( $data );
				$source = $this->source_manager->get( $source_id );
			}

			// Update cron schedule.
			if ( $source ) {
				$this->scheduler->schedule_source( $source_id, $source->get_schedule() ?? 'manual' );
			}

			$redirect_url = admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&tab=sources&message=saved' );
		} catch ( \Exception $e ) {
			$redirect_url = admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&tab=' . ( $source_id > 0 ? 'add' : 'edit' ) . '&error=' . urlencode( $e->getMessage() ) );
		}

		wp_safe_redirect( $redirect_url );
		exit;
	}

	/**
	 * Handle source deletion.
	 *
	 * @return void
	 */
	public function handle_delete_source(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'content-syndication' ) );
		}

		$source_id = isset( $_POST['source_id'] ) ? (int) $_POST['source_id'] : 0;

		if ( $source_id > 0 ) {
			check_admin_referer( 'csynd_delete_source_' . $source_id, 'csynd_nonce' );
			$this->scheduler->unschedule_source( $source_id );
			$this->source_manager->delete( $source_id );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&tab=sources' ) );
		exit;
	}

	/**
	 * Handle manual import trigger.
	 *
	 * @return void
	 */
	public function handle_run_import(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'content-syndication' ) );
		}

		$source_id = isset( $_POST['source_id'] ) ? (int) $_POST['source_id'] : 0;

		if ( $source_id > 0 ) {
			check_admin_referer( 'csynd_run_import_' . $source_id, 'csynd_nonce' );
			$source = $this->source_manager->get( $source_id );

			if ( $source && $source->is_active() ) {
				$this->scheduler->do_import( $source );
			}
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&tab=sources' ) );
		exit;
	}

	/**
	 * Render simple pagination.
	 *
	 * @param int    $current_page Current page.
	 * @param int    $total        Total items.
	 * @param int    $per_page     Items per page.
	 * @param string $tab          Current tab.
	 *
	 * @return void
	 */
	private function render_pagination( int $current_page, int $total, int $per_page, string $tab ): void {
		$total_pages = ceil( $total / $per_page );
		if ( $total_pages <= 1 ) {
			return;
		}

		$base_url = admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&tab=' . $tab );
		?>
		<div class="tablenav">
			<div class="tablenav-pages">
				<span class="displaying-num">
					<?php
					printf(
						/* translators: %d: total items */
						esc_html( _n( '%d item', '%d items', $total, 'content-syndication' ) ),
						$total
					);
					?>
				</span>
				<?php
				for ( $i = 1; $i <= $total_pages; $i++ ) {
					if ( $i === $current_page ) {
						printf( '<span class="button disabled">%d</span>', $i );
					} else {
						printf(
							'<a href="%s&paged=%d" class="button">%d</a>',
							esc_url( $base_url ),
							$i,
							$i
						);
					}
				}
				?>
			</div>
		</div>
		<?php
	}
}
