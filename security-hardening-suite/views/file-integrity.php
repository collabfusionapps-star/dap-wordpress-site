<?php
/**
 * File Integrity tab view.
 *
 * @package SHS\Views
 * @since   1.0.0
 *
 * @var bool  $baseline_exists Whether a baseline has been built.
 * @var int   $last_scan       Timestamp of last scan.
 * @var int   $file_count      Number of files in baseline.
 * @var array $changes         Changes detected since baseline.
 */

defined( 'WPINC' ) || die;
?>
<div class="shs-file-integrity">
    <h2><?php esc_html_e( 'File Integrity Monitoring', 'security-hardening-suite' ); ?></h2>
    <p class="description">
        <?php esc_html_e( 'File integrity monitoring hashes core, plugin, and theme files and alerts you when files change. This helps detect unauthorized modifications, malware injections, and hacked files.', 'security-hardening-suite' ); ?>
    </p>

    <?php if ( ! $baseline_exists ) : ?>
        <div class="notice notice-warning">
            <p>
                <?php esc_html_e( 'No integrity baseline exists yet. Run an initial scan to build the baseline.', 'security-hardening-suite' ); ?>
            </p>
        </div>
    <?php else : ?>
        <div class="shs-integrity-info">
            <p>
                <strong><?php esc_html_e( 'Last Scan:', 'security-hardening-suite' ); ?></strong>
                <?php echo esc_html( \SHS\Utils\Helpers::format_timestamp( $last_scan ) ); ?>
                &nbsp;|&nbsp;
                <strong><?php esc_html_e( 'Files Tracked:', 'security-hardening-suite' ); ?></strong>
                <?php echo esc_html( number_format_i18n( $file_count ) ); ?>
            </p>
        </div>

        <?php if ( ! empty( $changes['error'] ) ) : ?>
            <div class="notice notice-error">
                <p><?php echo esc_html( $changes['error'] ); ?></p>
            </div>
        <?php endif; ?>

        <div class="shs-integrity-results">
            <?php if ( ! empty( $changes['new'] ) || ! empty( $changes['modified'] ) || ! empty( $changes['deleted'] ) ) : ?>
                <div class="notice notice-warning">
                    <p>
                        <strong><?php esc_html_e( 'Changes Detected:', 'security-hardening-suite' ); ?></strong>
                        <?php
                        printf(
                            /* translators: 1: new files, 2: modified files, 3: deleted files */
                            esc_html__( '%1$d new, %2$d modified, %3$d deleted', 'security-hardening-suite' ),
                            count( $changes['new'] ),
                            count( $changes['modified'] ),
                            count( $changes['deleted'] )
                        );
                        ?>
                    </p>
                </div>

                <?php if ( ! empty( $changes['new'] ) ) : ?>
                    <h3><?php esc_html_e( 'New Files', 'security-hardening-suite' ); ?></h3>
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th><?php esc_html_e( 'Scope', 'security-hardening-suite' ); ?></th>
                                <th><?php esc_html_e( 'File', 'security-hardening-suite' ); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ( $changes['new'] as $new_file ) : ?>
                                <tr>
                                    <td><?php echo esc_html( $new_file['scope'] ); ?></td>
                                    <td><code><?php echo esc_html( $new_file['file'] ); ?></code></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>

                <?php if ( ! empty( $changes['modified'] ) ) : ?>
                    <h3><?php esc_html_e( 'Modified Files', 'security-hardening-suite' ); ?></h3>
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th><?php esc_html_e( 'Scope', 'security-hardening-suite' ); ?></th>
                                <th><?php esc_html_e( 'File', 'security-hardening-suite' ); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ( $changes['modified'] as $mod_file ) : ?>
                                <tr>
                                    <td><?php echo esc_html( $mod_file['scope'] ); ?></td>
                                    <td><code><?php echo esc_html( $mod_file['file'] ); ?></code></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>

                <?php if ( ! empty( $changes['deleted'] ) ) : ?>
                    <h3><?php esc_html_e( 'Deleted Files', 'security-hardening-suite' ); ?></h3>
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th><?php esc_html_e( 'Scope', 'security-hardening-suite' ); ?></th>
                                <th><?php esc_html_e( 'File', 'security-hardening-suite' ); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ( $changes['deleted'] as $del_file ) : ?>
                                <tr>
                                    <td><?php echo esc_html( $del_file['scope'] ); ?></td>
                                    <td><code><?php echo esc_html( $del_file['file'] ); ?></code></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            <?php else : ?>
                <div class="notice notice-success">
                    <p><?php esc_html_e( 'No file changes detected. All tracked files match the baseline.', 'security-hardening-suite' ); ?></p>
                </div>
            <?php endif; ?>
        </div>

        <p>
            <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=shs_reset_integrity' ), 'shs_reset_integrity', '_shs_nonce' ) ); ?>" class="button button-secondary">
                <?php esc_html_e( 'Rebuild Baseline', 'security-hardening-suite' ); ?>
            </a>
        </p>
    <?php endif; ?>

    <div class="shs-scan-actions">
        <h3><?php esc_html_e( 'Run Integrity Scan', 'security-hardening-suite' ); ?></h3>
        <p>
            <button id="shs-run-integrity-scan" class="button button-primary">
                <?php esc_html_e( 'Run Full Scan Now', 'security-hardening-suite' ); ?>
            </button>
            <span id="shs-scan-status"></span>
        </p>
        <div id="shs-scan-results" style="display:none;"></div>
    </div>
</div>
