<?php
/**
 * Dashboard tab view.
 *
 * @package SHS\Views
 * @since   1.0.0
 *
 * @var array $hardening_status   Status of auto-hardening measures.
 * @var array $header_status      Status of security headers.
 * @var array $login_stats        Login security statistics.
 * @var array $report             Full security report.
 * @var int   $score              Security score 0-100.
 * @var array $findings_summary   Summary of findings.
 */

defined( 'WPINC' ) || die;
?>
<div class="shs-dashboard">
    <div class="shs-score-card">
        <div class="shs-score-circle <?php echo $score >= 80 ? 'shs-score-good' : ( $score >= 50 ? 'shs-score-fair' : 'shs-score-poor' ); ?>">
            <span class="shs-score-number"><?php echo esc_html( $score ); ?></span>
            <span class="shs-score-label">/ 100</span>
        </div>
        <div class="shs-score-info">
            <h2><?php esc_html_e( 'Security Score', 'security-hardening-suite' ); ?></h2>
            <p>
                <?php
                if ( $score >= 80 ) {
                    esc_html_e( 'Your site has a strong security posture.', 'security-hardening-suite' );
                } elseif ( $score >= 50 ) {
                    esc_html_e( 'Your site has moderate security. Review the findings below.', 'security-hardening-suite' );
                } else {
                    esc_html_e( 'Your site needs immediate security improvements.', 'security-hardening-suite' );
                }
                ?>
            </p>
            <div class="shs-score-details">
                <span class="shs-score-detail shs-pass">
                    <?php echo esc_html( $findings_summary['pass'] ?? 0 ); ?> <?php esc_html_e( 'Pass', 'security-hardening-suite' ); ?>
                </span>
                <span class="shs-score-detail shs-warning">
                    <?php echo esc_html( $findings_summary['warning'] ?? 0 ); ?> <?php esc_html_e( 'Warnings', 'security-hardening-suite' ); ?>
                </span>
                <span class="shs-score-detail shs-fail">
                    <?php echo esc_html( $findings_summary['fail'] ?? 0 ); ?> <?php esc_html_e( 'Failing', 'security-hardening-suite' ); ?>
                </span>
            </div>
        </div>
    </div>

    <div class="shs-quick-stats">
        <div class="shs-stat-box">
            <span class="shs-stat-icon">&#128274;</span>
            <span class="shs-stat-value"><?php echo esc_html( count( $hardening_status ) ); ?></span>
            <span class="shs-stat-label"><?php esc_html_e( 'Hardening Checks', 'security-hardening-suite' ); ?></span>
        </div>
        <div class="shs-stat-box">
            <span class="shs-stat-icon">&#128200;</span>
            <span class="shs-stat-value"><?php echo esc_html( count( $header_status ) ); ?></span>
            <span class="shs-stat-label"><?php esc_html_e( 'Security Headers', 'security-hardening-suite' ); ?></span>
        </div>
        <div class="shs-stat-box">
            <span class="shs-stat-icon">&#128683;</span>
            <span class="shs-stat-value"><?php echo esc_html( $login_stats['active_lockouts'] ?? 0 ); ?></span>
            <span class="shs-stat-label"><?php esc_html_e( 'Active Lockouts', 'security-hardening-suite' ); ?></span>
        </div>
        <div class="shs-stat-box">
            <span class="shs-stat-icon">&#128196;</span>
            <span class="shs-stat-value"><?php echo esc_html( $findings_summary['total'] ?? 0 ); ?></span>
            <span class="shs-stat-label"><?php esc_html_e( 'Total Checks', 'security-hardening-suite' ); ?></span>
        </div>
    </div>

    <?php if ( ! empty( $report['remediation'] ) ) : ?>
    <div class="shs-section">
        <h2><?php esc_html_e( 'Recommended Actions', 'security-hardening-suite' ); ?></h2>
        <ul class="shs-remediation-list">
            <?php foreach ( $report['remediation'] as $step ) : ?>
                <li><?php echo esc_html( $step ); ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>

    <div class="shs-section">
        <h2><?php esc_html_e( 'Security Findings', 'security-hardening-suite' ); ?></h2>
        <table class="wp-list-table widefat fixed striped shs-findings-table">
            <thead>
                <tr>
                    <th><?php esc_html_e( 'Check', 'security-hardening-suite' ); ?></th>
                    <th><?php esc_html_e( 'Status', 'security-hardening-suite' ); ?></th>
                    <th><?php esc_html_e( 'Severity', 'security-hardening-suite' ); ?></th>
                    <th><?php esc_html_e( 'Detail', 'security-hardening-suite' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $report['findings'] ?? array() as $finding ) : ?>
                    <tr class="shs-finding-<?php echo esc_attr( $finding['status'] ); ?>">
                        <td><?php echo esc_html( $finding['label'] ); ?></td>
                        <td>
                            <span class="shs-status-badge <?php echo esc_attr( \SHS\Utils\Helpers::status_class( $finding['status'] ) ); ?>">
                                <?php echo esc_html( \SHS\Utils\Helpers::status_label( $finding['status'] ) ); ?>
                            </span>
                        </td>
                        <td>
                            <span class="shs-severity-badge <?php echo esc_attr( \SHS\Utils\Helpers::severity_badge_class( $finding['severity'] ) ); ?>">
                                <?php echo esc_html( ucfirst( $finding['severity'] ?? 'info' ) ); ?>
                            </span>
                        </td>
                        <td><?php echo esc_html( $finding['detail'] ?? '' ); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
