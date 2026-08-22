<?php
/**
 * Reports & Logs tab view.
 *
 * @package SHS\Views
 * @since   1.0.0
 *
 * @var array $report Full security report.
 * @var array $log    Audit log entries.
 */

defined( 'WPINC' ) || die;
?>
<div class="shs-reports">
    <div class="shs-section">
        <h2><?php esc_html_e( 'Security Report', 'security-hardening-suite' ); ?></h2>
        <p class="description">
            <?php esc_html_e( 'Comprehensive security report with findings, severity ratings, and recommended remediation steps.', 'security-hardening-suite' ); ?>
        </p>

        <div class="shs-report-meta">
            <p>
                <strong><?php esc_html_e( 'Generated:', 'security-hardening-suite' ); ?></strong>
                <?php echo esc_html( $report['generated_at'] ?? '--' ); ?>
                &nbsp;|&nbsp;
                <strong><?php esc_html_e( 'WordPress:', 'security-hardening-suite' ); ?></strong>
                <?php echo esc_html( $report['wp_version'] ?? '--' ); ?>
                &nbsp;|&nbsp;
                <strong><?php esc_html_e( 'PHP:', 'security-hardening-suite' ); ?></strong>
                <?php echo esc_html( $report['php_version'] ?? '--' ); ?>
                &nbsp;|&nbsp;
                <strong><?php esc_html_e( 'Score:', 'security-hardening-suite' ); ?></strong>
                <span class="shs-score-inline <?php echo $report['score'] >= 80 ? 'shs-score-good' : ( $report['score'] >= 50 ? 'shs-score-fair' : 'shs-score-poor' ); ?>">
                    <?php echo esc_html( $report['score'] ?? 0 ); ?>/100
                </span>
            </p>
        </div>

        <?php if ( ! empty( $report['summary'] ) ) : ?>
            <div class="shs-report-summary">
                <h3><?php esc_html_e( 'Summary', 'security-hardening-suite' ); ?></h3>
                <ul>
                    <li><span class="shs-status-pass">&#10003;</span> <?php echo esc_html( $report['summary']['pass'] ?? 0 ); ?> <?php esc_html_e( 'passing', 'security-hardening-suite' ); ?></li>
                    <li><span class="shs-status-warning">&#9888;</span> <?php echo esc_html( $report['summary']['warning'] ?? 0 ); ?> <?php esc_html_e( 'warnings', 'security-hardening-suite' ); ?></li>
                    <li><span class="shs-status-fail">&#10007;</span> <?php echo esc_html( $report['summary']['fail'] ?? 0 ); ?> <?php esc_html_e( 'failing', 'security-hardening-suite' ); ?></li>
                </ul>
            </div>
        <?php endif; ?>

        <?php if ( ! empty( $report['findings'] ) ) : ?>
            <h3><?php esc_html_e( 'Detailed Findings', 'security-hardening-suite' ); ?></h3>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'Category', 'security-hardening-suite' ); ?></th>
                        <th><?php esc_html_e( 'Check', 'security-hardening-suite' ); ?></th>
                        <th><?php esc_html_e( 'Status', 'security-hardening-suite' ); ?></th>
                        <th><?php esc_html_e( 'Severity', 'security-hardening-suite' ); ?></th>
                        <th><?php esc_html_e( 'Details', 'security-hardening-suite' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $report['findings'] as $finding ) : ?>
                        <tr class="shs-finding-<?php echo esc_attr( $finding['status'] ); ?>">
                            <td><?php echo esc_html( ucfirst( $finding['section'] ) ); ?></td>
                            <td><?php echo esc_html( $finding['label'] ); ?></td>
                            <td>
                                <span class="shs-status-badge <?php echo esc_attr( \SHS\Utils\Helpers::status_class( $finding['status'] ) ); ?>">
                                    <?php echo esc_html( \SHS\Utils\Helpers::status_label( $finding['status'] ) ); ?>
                                </span>
                            </td>
                            <td>
                                <span class="shs-severity-badge <?php echo esc_attr( \SHS\Utils\Helpers::severity_badge_class( $finding['severity'] ?? 'info' ) ); ?>">
                                    <?php echo esc_html( ucfirst( $finding['severity'] ?? 'info' ) ); ?>
                                </span>
                            </td>
                            <td><?php echo esc_html( $finding['detail'] ?? '' ); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <?php if ( ! empty( $report['remediation'] ) ) : ?>
            <div class="shs-section">
                <h3><?php esc_html_e( 'Remediation Steps', 'security-hardening-suite' ); ?></h3>
                <ol class="shs-remediation-list">
                    <?php foreach ( $report['remediation'] as $step ) : ?>
                        <li><?php echo esc_html( $step ); ?></li>
                    <?php endforeach; ?>
                </ol>
            </div>
        <?php endif; ?>

        <!-- Email Report Form -->
        <div class="shs-section">
            <h3><?php esc_html_e( 'Email Report', 'security-hardening-suite' ); ?></h3>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php wp_nonce_field( 'shs_send_report', '_shs_nonce' ); ?>
                <input type="hidden" name="action" value="shs_send_report" />
                <p>
                    <label for="shs-report-email">
                        <?php esc_html_e( 'Send to:', 'security-hardening-suite' ); ?>
                    </label>
                    <input type="email" id="shs-report-email" name="shs_report_email" value="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>" class="regular-text" />
                    <button type="submit" class="button button-secondary">
                        <?php esc_html_e( 'Send Report', 'security-hardening-suite' ); ?>
                    </button>
                </p>
            </form>
        </div>
    </div>

    <hr />

    <!-- Audit Log -->
    <div class="shs-section">
        <h2><?php esc_html_e( 'Audit Log', 'security-hardening-suite' ); ?></h2>
        <p class="description">
            <?php esc_html_e( 'Recent plugin activity logged for security auditing.', 'security-hardening-suite' ); ?>
            <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=shs_clear_log' ), 'shs_clear_log', '_shs_nonce' ) ); ?>" class="button button-secondary button-small" onclick="return confirm('<?php esc_attr_e( 'Are you sure you want to clear all log entries?', 'security-hardening-suite' ); ?>');">
                <?php esc_html_e( 'Clear Log', 'security-hardening-suite' ); ?>
            </a>
        </p>

        <?php if ( ! empty( $log ) ) : ?>
            <table class="wp-list-table widefat fixed striped shs-log-table">
                <thead>
                    <tr>
                        <th width="160"><?php esc_html_e( 'Time', 'security-hardening-suite' ); ?></th>
                        <th width="80"><?php esc_html_e( 'Level', 'security-hardening-suite' ); ?></th>
                        <th><?php esc_html_e( 'Message', 'security-hardening-suite' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $log as $entry ) : ?>
                        <tr class="shs-log-<?php echo esc_attr( $entry['level'] ?? 'info' ); ?>">
                            <td><?php echo esc_html( $entry['time'] ?? '' ); ?></td>
                            <td>
                                <span class="shs-log-level shs-log-<?php echo esc_attr( $entry['level'] ?? 'info' ); ?>">
                                    <?php echo esc_html( ucfirst( $entry['level'] ?? 'info' ) ); ?>
                                </span>
                            </td>
                            <td><?php echo esc_html( $entry['message'] ?? '' ); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <p class="description">
                <?php
                /* translators: %d: number of log entries. */
                printf( esc_html__( 'Showing %d log entries.', 'security-hardening-suite' ), count( $log ) );
                ?>
            </p>
        <?php else : ?>
            <p><?php esc_html_e( 'No log entries yet.', 'security-hardening-suite' ); ?></p>
        <?php endif; ?>
    </div>

    <!-- Vulnerability Check -->
    <div class="shs-section">
        <h2><?php esc_html_e( 'Vulnerability Scanner', 'security-hardening-suite' ); ?></h2>
        <p class="description">
            <?php esc_html_e( 'Check for known vulnerabilities in WordPress core, installed plugins, and themes using the WPScan API.', 'security-hardening-suite' ); ?>
        </p>

        <?php
        $shs_settings     = get_option( 'shs_settings', array() );
        $wpscan_api_token = isset( $shs_settings['wpscan_api_token'] ) ? $shs_settings['wpscan_api_token'] : '';
        ?>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <?php wp_nonce_field( 'shs_save_settings', '_shs_nonce' ); ?>
            <input type="hidden" name="action" value="shs_save_settings" />
            <p>
                <label for="shs-wpscan-api-token">
                    <?php esc_html_e( 'WPScan API token:', 'security-hardening-suite' ); ?>
                </label>
                <input type="password" id="shs-wpscan-api-token" name="shs[wpscan_api_token]" value="<?php echo esc_attr( $wpscan_api_token ); ?>" class="regular-text" autocomplete="off" />
                <button type="submit" class="button button-secondary">
                    <?php esc_html_e( 'Save Token', 'security-hardening-suite' ); ?>
                </button>
            </p>
        </form>

        <p>
            <button id="shs-run-vuln-check" class="button button-secondary">
                <?php esc_html_e( 'Run Vulnerability Check', 'security-hardening-suite' ); ?>
            </button>
            <span id="shs-vuln-status"></span>
        </p>
        <div id="shs-vuln-results" style="display:none;"></div>
    </div>
</div>
