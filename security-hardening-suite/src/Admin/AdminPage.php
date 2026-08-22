<?php
/**
 * Admin page class.
 *
 * @package SHS\Admin
 * @since   1.0.0
 */

namespace SHS\Admin;

use SHS\Utils\Logger;

/**
 * Registers the admin settings page under Tools, enqueues assets,
 * renders views, and handles admin notices.
 *
 * @since 1.0.0
 */
class AdminPage {

    /**
     * Array of service references.
     *
     * @since 1.0.0
     * @var   array
     */
    private array $services;

    /**
     * Current active tab.
     *
     * @since 1.0.0
     * @var   string
     */
    private string $current_tab = 'dashboard';

    /**
     * Available tabs.
     *
     * @since 1.0.0
     * @var   array
     */
    private array $tabs = array();

    /**
     * Constructor.
     *
     * Deliberately does not build $tabs here: AdminPage is instantiated
     * from Plugin::register_services(), which runs during plugins_loaded —
     * before the init hook where this plugin's textdomain is loaded.
     * Calling __() this early triggers WordPress's "translation loading
     * triggered too early" notice. $tabs is built lazily on first use
     * instead (both call sites run on admin_menu/page-render, well after
     * init).
     *
     * @since 1.0.0
     * @param array $services Plugin service instances.
     */
    public function __construct( array $services ) {
        $this->services = $services;
    }

    /**
     * Lazily builds and returns the tab label map.
     *
     * @since 1.0.0
     * @return array<string, string>
     */
    private function get_tabs(): array {
        if ( empty( $this->tabs ) ) {
            $this->tabs = array(
                'dashboard'        => __( 'Dashboard', 'security-hardening-suite' ),
                'auto-harden'      => __( 'Auto-Harden', 'security-hardening-suite' ),
                'security-headers' => __( 'Security Headers', 'security-hardening-suite' ),
                'file-integrity'   => __( 'File Integrity', 'security-hardening-suite' ),
                'change-detection' => __( 'Change Detection', 'security-hardening-suite' ),
                'login-security'   => __( 'Login Security', 'security-hardening-suite' ),
                'reports'          => __( 'Reports & Logs', 'security-hardening-suite' ),
            );
        }

        return $this->tabs;
    }

    /**
     * Registers the admin menu page.
     *
     * @since 1.0.0
     * @return void
     */
    public function register_menu(): void {
        add_management_page(
            __( 'Security Hardening Suite', 'security-hardening-suite' ),
            __( 'Security Suite', 'security-hardening-suite' ),
            'manage_options',
            'shs-settings',
            array( $this, 'render_page' )
        );
    }

    /**
     * Enqueues admin styles and scripts.
     *
     * @since 1.0.0
     * @param string $hook Current admin page hook.
     * @return void
     */
    public function enqueue_assets( string $hook ): void {
        if ( 'tools_page_shs-settings' !== $hook ) {
            return;
        }

        wp_enqueue_style(
            'shs-admin',
            SHS_PLUGIN_URL . 'assets/css/admin.css',
            array(),
            SHS_VERSION
        );

        wp_enqueue_script(
            'shs-admin',
            SHS_PLUGIN_URL . 'assets/js/admin.js',
            array( 'jquery' ),
            SHS_VERSION,
            true
        );

        wp_localize_script(
            'shs-admin',
            'shsData',
            array(
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'nonce'   => wp_create_nonce( 'shs_ajax_nonce' ),
                'strings' => array(
                    'scanning'        => __( 'Scanning...', 'security-hardening-suite' ),
                    'scanComplete'    => __( 'Scan Complete', 'security-hardening-suite' ),
                    'scanError'       => __( 'Scan Error', 'security-hardening-suite' ),
                    'confirmClearLog' => __( 'Are you sure you want to clear all audit log entries?', 'security-hardening-suite' ),
                ),
            )
        );

        // Enqueue jQuery QR code if on profile page or TOTP settings.
        if ( $this->is_totp_tab() ) {
            wp_enqueue_script( 'jquery' );
        }
    }

    /**
     * Renders the admin page wrapper and current tab.
     *
     * @since 1.0.0
     * @return void
     */
    public function render_page(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions.', 'security-hardening-suite' ) );
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab switch, sanitized, no state change.
        $this->current_tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'dashboard';

        if ( ! array_key_exists( $this->current_tab, $this->get_tabs() ) ) {
            $this->current_tab = 'dashboard';
        }

        $settings = get_option( SHS_OPTION_NAME, array() );
        ?>
        <div class="wrap shs-wrap">
            <h1>
                <?php echo esc_html__( 'Security Hardening Suite', 'security-hardening-suite' ); ?>
            </h1>

            <?php $this->render_tabs(); ?>

            <div class="shs-content">
                <?php
                switch ( $this->current_tab ) {
                    case 'dashboard':
                        $this->render_dashboard( $settings );
                        break;
                    case 'auto-harden':
                        $this->render_auto_harden( $settings );
                        break;
                    case 'security-headers':
                        $this->render_security_headers( $settings );
                        break;
                    case 'file-integrity':
                        $this->render_file_integrity();
                        break;
                    case 'change-detection':
                        $this->render_change_detection();
                        break;
                    case 'login-security':
                        $this->render_login_security( $settings );
                        break;
                    case 'reports':
                        $this->render_reports();
                        break;
                }
                ?>
            </div>
        </div>
        <?php
    }

    /**
     * Renders the tab navigation.
     *
     * @since 1.0.0
     * @return void
     */
    private function render_tabs(): void {
        ?>
        <nav class="nav-tab-wrapper shs-nav-tab-wrapper">
            <?php foreach ( $this->get_tabs() as $tab_key => $tab_label ) : ?>
                <a
                    href="
                    <?php
                    echo esc_url(
                        add_query_arg(
                            array(
                                'page' => 'shs-settings',
                                'tab'  => $tab_key,
                            ),
                            admin_url( 'tools.php' )
                        )
                    );
                    ?>
                            "
                    class="nav-tab <?php echo $this->current_tab === $tab_key ? 'nav-tab-active' : ''; ?>"
                >
                    <?php echo esc_html( $tab_label ); ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <?php
    }

    /**
     * Renders the Dashboard tab.
     *
     * @since 1.0.0
     * @param array $settings Plugin settings.
     * @return void
     */
    private function render_dashboard( array $settings ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- $settings is consumed by the included view template.
        $hardener = $this->services['auto_hardener'] ?? null;
        $headers  = $this->services['security_headers'] ?? null;
        $login    = $this->services['login_security'] ?? null;

        $hardening_status = $hardener ? $hardener->get_status() : array();
        $header_status    = $headers ? $headers->get_status() : array();
        $login_stats      = $login ? $login->get_stats() : array();

        $report_generator = $this->services['report_generator'] ?? null;
        $report           = $report_generator ? $report_generator->generate() : array();
        $score            = $report['score'] ?? 0;
        $findings_summary = $report['summary'] ?? array();

        include SHS_PLUGIN_DIR . 'views/dashboard.php';
    }

    /**
     * Renders the Auto-Harden tab.
     *
     * @since 1.0.0
     * @param array $settings Plugin settings.
     * @return void
     */
    private function render_auto_harden( array $settings ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- $settings is consumed by the included view template.
        $hardener = $this->services['auto_hardener'] ?? null;
        $status   = $hardener ? $hardener->get_status() : array();

        include SHS_PLUGIN_DIR . 'views/auto-harden.php';
    }

    /**
     * Renders the Security Headers tab.
     *
     * @since 1.0.0
     * @param array $settings Plugin settings.
     * @return void
     */
    private function render_security_headers( array $settings ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- $settings is consumed by the included view template.
        $headers = $this->services['security_headers'] ?? null;
        $status  = $headers ? $headers->get_status() : array();

        include SHS_PLUGIN_DIR . 'views/security-headers.php';
    }

    /**
     * Renders the File Integrity tab.
     *
     * @since 1.0.0
     * @return void
     */
    private function render_file_integrity(): void {
        $integrity = $this->services['file_integrity'] ?? null;
        $status    = $integrity ? $integrity->get_status() : array();

        $baseline_exists = $status['baseline_exists'] ?? false;
        $last_scan       = $status['last_scan'] ?? 0;
        $file_count      = $status['file_count'] ?? 0;

        $changes = array();
        if ( $baseline_exists && $integrity ) {
            $changes = $integrity->check_integrity();
        }

        include SHS_PLUGIN_DIR . 'views/file-integrity.php';
    }

    /**
     * Renders the Change Detection tab.
     *
     * @since 1.0.0
     * @return void
     */
    private function render_change_detection(): void {
        $detection = $this->services['change_detection'] ?? null;
        $settings  = get_option( SHS_OPTION_NAME, array() );

        $user_changes   = $detection ? $detection->check_user_changes() : array();
        $plugin_changes = $detection ? $detection->check_plugin_changes() : array();
        $theme_changes  = $detection ? $detection->check_theme_changes() : array();

        include SHS_PLUGIN_DIR . 'views/change-detection.php';
    }

    /**
     * Renders the Login Security tab.
     *
     * @since 1.0.0
     * @param array $settings Plugin settings.
     * @return void
     */
    private function render_login_security( array $settings ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- $settings is consumed by the included view template.
        $login = $this->services['login_security'] ?? null;
        $stats = $login ? $login->get_stats() : array();

        include SHS_PLUGIN_DIR . 'views/login-security.php';
    }

    /**
     * Renders the Reports tab.
     *
     * @since 1.0.0
     * @return void
     */
    private function render_reports(): void {
        $generator = $this->services['report_generator'] ?? null;
        $report    = $generator ? $generator->generate() : array();
        $log       = Logger::get_log();

        include SHS_PLUGIN_DIR . 'views/reports.php';
    }

    /**
     * Checks if the current tab is related to TOTP.
     *
     * @since 1.0.0
     * @return bool
     */
    private function is_totp_tab(): bool {
        return 'login-security' === $this->current_tab;
    }

    /**
     * Displays admin notices for plugin updates, errors, etc.
     *
     * @since 1.0.0
     * @return void
     */
    public function admin_notices(): void {
        $screen = get_current_screen();
        if ( ! $screen || 'tools_page_shs-settings' !== $screen->id ) {
            return;
        }

        // Show "updated" notice after settings save.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice flag, no state change.
        if ( isset( $_GET['updated'] ) && '1' === $_GET['updated'] ) {
            ?>
            <div class="notice notice-success is-dismissible">
                <p><strong><?php esc_html_e( 'Settings saved successfully.', 'security-hardening-suite' ); ?></strong></p>
            </div>
            <?php
        }

        // Show email sent status.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice flag, no state change.
        if ( isset( $_GET['sent'] ) ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice flag, no state change.
            if ( '1' === $_GET['sent'] ) {
                ?>
                <div class="notice notice-success is-dismissible">
                    <p><strong><?php esc_html_e( 'Security report emailed successfully.', 'security-hardening-suite' ); ?></strong></p>
                </div>
                <?php
            } else {
                ?>
                <div class="notice notice-error is-dismissible">
                    <p><strong><?php esc_html_e( 'Failed to send the security report email. Check your WordPress email configuration.', 'security-hardening-suite' ); ?></strong></p>
                </div>
                <?php
            }
        }
    }
}
