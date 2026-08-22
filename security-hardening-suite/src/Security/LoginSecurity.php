<?php
/**
 * Login security class.
 *
 * @package SHS\Security
 * @since   1.0.0
 */

namespace SHS\Security;

use SHS\Utils\Helpers;
use SHS\Utils\Logger;

/**
 * Handles login attempt limiting, lockout management, CAPTCHA support,
 * 2FA/TOTP authentication, and user profile settings.
 *
 * @since 1.0.0
 */
class LoginSecurity {

    /**
     * Plugin settings.
     *
     * @since 1.0.0
     * @var   array
     */
    private array $settings;

    /**
     * TOTP/2FA handler instance.
     *
     * @since 1.0.0
     * @var   TwoFactorAuth
     */
    private TwoFactorAuth $totp;

    /**
     * Option name for storing login attempt logs.
     *
     * @since 1.0.0
     * @var   string
     */
    private string $attempts_option = 'shs_login_attempts';

    /**
     * Constructor.
     *
     * @since 1.0.0
     * @param array $settings Plugin settings.
     */
    public function __construct( array $settings ) {
        $this->settings = $settings;
        $this->totp     = new TwoFactorAuth();
    }

    /**
     * Returns the TOTP instance for use by AJAX handlers.
     *
     * @since 1.0.0
     * @return TwoFactorAuth
     */
    public function get_totp(): TwoFactorAuth {
        return $this->totp;
    }

    /**
     * Called when a login attempt fails. Logs the attempt and checks thresholds.
     *
     * @since 1.0.0
     * @param string $username Username that failed.
     * @return void
     */
    public function on_login_failed( string $username ): void {
        if ( empty( $this->settings['login_limit_enabled'] ) ) {
            return;
        }

        $ip = $this->get_ip_address();

        $attempts = $this->get_attempts();

        // Log the attempt.
        $attempts[] = array(
            'ip'       => $ip,
            'username' => $username,
            'time'     => time(),
        );

        // Keep only the last 100 attempts.
        if ( count( $attempts ) > 100 ) {
            $attempts = array_slice( $attempts, -100 );
        }

        update_option( $this->attempts_option, $attempts );

        // Check if user should be locked out.
        $recent_attempts = $this->get_recent_attempts( $ip );
        $max_attempts    = ! empty( $this->settings['login_max_attempts'] ) ? absint( $this->settings['login_max_attempts'] ) : 5;

        if ( count( $recent_attempts ) >= $max_attempts ) {
            $this->lockout_ip( $ip );
            Logger::log( sprintf( 'IP %s locked out after %d failed attempts.', $ip, count( $recent_attempts ) ), 'warning' );
        }
    }

    /**
     * Called on successful login. Clears failed attempts for the IP.
     *
     * @since 1.0.0
     * @param string $user_login Username.
     * @param object $user       WP_User object.
     * @return void
     */
    public function on_login_success( string $user_login, $user ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- args are required by the wp_login action signature.
        if ( empty( $this->settings['login_limit_enabled'] ) ) {
            return;
        }

        $ip = $this->get_ip_address();

        // Clear recent attempts for this IP.
        $attempts = $this->get_attempts();
        $attempts = array_filter(
            $attempts,
            function ( $attempt ) use ( $ip ) {
                return $attempt['ip'] !== $ip;
            }
        );

        update_option( $this->attempts_option, array_values( $attempts ) );
    }

    /**
     * Filters authentication to check for lockouts and TOTP.
     *
     * @since 1.0.0
     * @param null|object $user     WP_User or null.
     * @param string      $username Username.
     * @param string      $password Password.
     * @return null|object|\WP_Error
     */
    public function check_login_attempts( $user, string $username, string $password ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- $username/$password are required by the authenticate filter signature.
        if ( empty( $this->settings['login_limit_enabled'] ) ) {
            return $user;
        }

        $ip = $this->get_ip_address();

        if ( $this->is_ip_locked_out( $ip ) ) {
            Logger::log( sprintf( 'Blocked login attempt from locked-out IP: %s', $ip ), 'warning' );

            return new \WP_Error(
                'shs_locked_out',
                sprintf(
                    /* translators: %d: number of minutes the login is locked out for. */
                    __(
                        '<strong>Login temporarily locked.</strong> Too many failed attempts. Please try again in %d minutes.',
                        'security-hardening-suite'
                    ),
                    ! empty( $this->settings['login_lockout_duration'] ) ? absint( $this->settings['login_lockout_duration'] ) : 15
                )
            );
        }

        return $user;
    }

    /**
     * Renders additional login fields (CAPTCHA, TOTP) on the login form.
     *
     * @since 1.0.0
     * @return void
     */
    public function render_login_fields(): void {
        // CAPTCHA field.
        if ( ! empty( $this->settings['captcha_enabled'] ) && ! empty( $this->settings['captcha_site_key'] ) ) {
            ?>
            <p>
                <div class="g-recaptcha" data-sitekey="<?php echo esc_attr( $this->settings['captcha_site_key'] ); ?>"></div>
                <?php // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- reCAPTCHA must be loaded from Google's host. ?>
                <script src="https://www.google.com/recaptcha/api.js" async defer></script>
            </p>
            <?php
        }

        // TOTP field — shown only when the authenticating user has 2FA enabled.
        if ( ! empty( $this->settings['totp_enabled'] ) ) {
            ?>
            <p>
                <label for="shs_totp_code">
                    <?php esc_html_e( 'Authenticator Code', 'security-hardening-suite' ); ?>
                </label>
                <input type="text" name="shs_totp_code" id="shs_totp_code" class="input" value="" size="20" autocomplete="one-time-code" />
            </p>
            <?php
        }
    }

    /**
     * Filters the login message to show lockout information.
     *
     * @since 1.0.0
     * @param string $message Current login message.
     * @return string Modified message.
     */
    public function login_message( string $message ): string {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only login-message flag, no state change.
        if ( isset( $_GET['shs_2fa'] ) && 'required' === $_GET['shs_2fa'] ) {
            $message .= '<div id="login_error">'
                . esc_html__( 'Please enter your authenticator code to complete login.', 'security-hardening-suite' )
                . '</div>';
        }

        return $message;
    }

    /**
     * Validates CAPTCHA response from the login form.
     *
     * @since 1.0.0
     * @param string $response CAPTCHA response token.
     * @return bool True if valid.
     */
    public function validate_captcha( string $response ): bool {
        if ( empty( $this->settings['captcha_enabled'] ) || empty( $this->settings['captcha_secret_key'] ) ) {
            return true; // CAPTCHA not required.
        }

        $secret = $this->settings['captcha_secret_key'];

        $verify = wp_remote_post(
            'https://www.google.com/recaptcha/api/siteverify',
            array(
                'body' => array(
                    'secret'   => $secret,
                    'response' => $response,
                    'remoteip' => $this->get_ip_address(),
                ),
            )
        );

        if ( is_wp_error( $verify ) ) {
            Logger::log( 'CAPTCHA verification failed: ' . $verify->get_error_message(), 'error' );
            return true; // Fail open on network errors.
        }

        $body = json_decode( wp_remote_retrieve_body( $verify ), true );

        return isset( $body['success'] ) && true === $body['success'];
    }

    /**
     * Shows the 2FA section on the user profile page.
     *
     * @since 1.0.0
     * @param \WP_User $user The user being edited.
     * @return void
     */
    public function user_profile_2fa_section( \WP_User $user ): void {
        if ( empty( $this->settings['totp_enabled'] ) ) {
            return;
        }

        $is_enabled  = $this->totp->is_enabled_for_user( $user->ID );
        $secret      = $this->totp->get_or_create_secret( $user->ID );
        $otpauth_uri = $this->totp->get_otpauth_uri( $secret, $user->user_email );
        ?>
        <h2><?php esc_html_e( 'Two-Factor Authentication', 'security-hardening-suite' ); ?></h2>
        <table class="form-table">
            <tr>
                <th scope="row">
                    <?php esc_html_e( 'TOTP (2FA) Status', 'security-hardening-suite' ); ?>
                </th>
                <td>
                    <?php if ( $is_enabled ) : ?>
                        <p style="color:green;">
                            <strong><?php esc_html_e( 'Enabled', 'security-hardening-suite' ); ?></strong>
                        </p>
                        <p>
                            <label>
                                <input type="checkbox" name="shs_disable_totp" value="1" />
                                <?php esc_html_e( 'Disable two-factor authentication', 'security-hardening-suite' ); ?>
                            </label>
                        </p>
                    <?php else : ?>
                        <p style="color:#888;">
                            <strong><?php esc_html_e( 'Disabled', 'security-hardening-suite' ); ?></strong>
                        </p>
                        <div id="shs-totp-setup" style="margin-top:10px;">
                            <p><?php esc_html_e( 'Scan this QR code with your authenticator app (Google Authenticator, Authy, etc.):', 'security-hardening-suite' ); ?></p>
                            <div id="shs-qr-code" style="margin:10px 0;"></div>
                            <p><?php esc_html_e( 'Or manually enter this secret:', 'security-hardening-suite' ); ?></p>
                            <code id="shs-totp-secret" style="font-size:1.1em;padding:4px 8px;"><?php echo esc_html( $secret ); ?></code>
                            <p style="margin-top:10px;">
                                <label for="shs_totp_verify_code">
                                    <?php esc_html_e( 'Verify by entering a code from your authenticator app:', 'security-hardening-suite' ); ?>
                                </label>
                            </p>
                            <p>
                                <input type="text" id="shs_totp_verify_code" name="shs_totp_verify_code" class="regular-text" maxlength="6" autocomplete="off" />
                                <input type="password" id="shs_totp_confirm_password" name="shs_totp_confirm_password" class="regular-text" placeholder="<?php esc_attr_e( 'Your password (to confirm)', 'security-hardening-suite' ); ?>" autocomplete="current-password" />
                                <button type="button" id="shs-verify-totp" class="button button-secondary">
                                    <?php esc_html_e( 'Verify & Enable', 'security-hardening-suite' ); ?>
                                </button>
                                <span id="shs-totp-verify-result"></span>
                            </p>
                        </div>
                        <script>
                            jQuery(function($) {
                                var uri = '<?php echo esc_js( $otpauth_uri ); ?>';

                                // Render QR code using a lightweight approach (API-based).
                                var qrUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=' + encodeURIComponent(uri);
                                $('#shs-qr-code').html('<img src="' + qrUrl + '" alt="QR Code" width="200" height="200" style="border:1px solid #ddd;" />');

                                $('#shs-verify-totp').on('click', function() {
                                    var code = $('#shs_totp_verify_code').val();
                                    var password = $('#shs_totp_confirm_password').val();
                                    if (!code) {
                                        $('#shs-totp-verify-result').html('<span style="color:red;"><?php echo esc_js( __( 'Please enter a code.', 'security-hardening-suite' ) ); ?></span>');
                                        return;
                                    }

                                    $.ajax({
                                        url: '<?php echo esc_js( admin_url( 'admin-ajax.php' ) ); ?>',
                                        type: 'POST',
                                        data: {
                                            action: 'shs_verify_totp_setup',
                                            code: code,
                                            password: password,
                                            user_id: <?php echo esc_js( (string) $user->ID ); ?>,
                                            _ajax_nonce: '<?php echo esc_js( wp_create_nonce( 'shs_totp_verify' ) ); ?>'
                                        },
                                        success: function(response) {
                                            if (response.success) {
                                                $('#shs-totp-verify-result').html('<span style="color:green;"><?php echo esc_js( __( 'Verified! Two-factor authentication is now enabled.', 'security-hardening-suite' ) ); ?></span>');
                                                $('#shs-verify-totp').prop('disabled', true);
                                                setTimeout(function() { location.reload(); }, 1500);
                                            } else {
                                                $('#shs-totp-verify-result').html('<span style="color:red;">' + (response.data && response.data.message ? response.data.message : response.data) + '</span>');
                                            }
                                        }
                                    });
                                });
                            });
                        </script>
                    <?php endif; ?>
                </td>
            </tr>
        </table>
        <?php
    }

    /**
     * Saves user profile TOTP settings.
     *
     * @since 1.0.0
     * @param int $user_id User ID being saved.
     * @return void
     */
    public function save_user_2fa_settings( int $user_id ): void {
        if ( ! current_user_can( 'edit_user', $user_id ) ) {
            return;
        }

        // The profile form nonce is verified by WordPress before the
        // personal_options_update / edit_user_profile_update hooks run.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if ( isset( $_POST['shs_disable_totp'] ) && ! empty( $_POST['shs_disable_totp'] ) ) {
            $this->totp->disable_for_user( $user_id );
        }
    }

    /**
     * Check TOTP during login authentication.
     *
     * Hooked to the 'authenticate' filter. Only interferes when the
     * user has passed primary authentication (i.e. $user is a WP_User).
     *
     * @since 1.0.0
     * @param \WP_User|\WP_Error|null $user     Authenticated user or error/null.
     * @param string                  $username Username (unused, kept for filter compat).
     * @return \WP_User|\WP_Error|null
     */
    public function check_totp_login( $user, string $username ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- $username is required by the authenticate filter signature.
        if ( empty( $this->settings['totp_enabled'] ) ) {
            return $user;
        }

        if ( ! ( $user instanceof \WP_User ) ) {
            return $user;
        }

        if ( ! $this->totp->is_enabled_for_user( $user->ID ) ) {
            return $user;
        }

        // Rate-limit TOTP verification to slow down brute force of the
        // 6-digit code: allow 5 failures per 15-minute window per user.
        $transient_key = 'shs_totp_attempts_' . $user->ID;
        $attempts      = (int) get_transient( $transient_key );

        if ( $attempts >= 5 ) {
            Logger::log( sprintf( 'TOTP verification locked for user: %s (too many failures).', $user->user_login ), 'warning' );

            return new \WP_Error(
                'shs_totp_locked',
                __( 'Too many invalid authenticator codes. Please try again in a few minutes.', 'security-hardening-suite' )
            );
        }

        // The login form has no nonce; this runs in the authenticate filter.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $code = isset( $_POST['shs_totp_code'] ) ? sanitize_text_field( wp_unslash( $_POST['shs_totp_code'] ) ) : '';

        if ( empty( $code ) ) {
            // TOTP code required but not provided.
            return new \WP_Error(
                'shs_totp_required',
                __( 'Please enter your authenticator code.', 'security-hardening-suite' )
            );
        }

        $secret = get_user_meta( $user->ID, 'shs_totp_secret', true );

        if ( ! $this->totp->validate_code( $secret, $code ) ) {
            set_transient( $transient_key, $attempts + 1, 15 * MINUTE_IN_SECONDS );
            Logger::log( sprintf( 'Failed TOTP verification for user: %s', $user->user_login ), 'warning' );

            return new \WP_Error(
                'shs_totp_invalid',
                __( 'Invalid authenticator code. Please try again.', 'security-hardening-suite' )
            );
        }

        // Clear the failure count once a correct code is presented.
        delete_transient( $transient_key );

        return $user;
    }

    /**
     * Retrieves the stored login attempts.
     *
     * @since 1.0.0
     * @return array
     */
    private function get_attempts(): array {
        $attempts = get_option( $this->attempts_option, array() );
        return is_array( $attempts ) ? $attempts : array();
    }

    /**
     * Gets recent attempts for a specific IP within the lockout duration window.
     *
     * @since 1.0.0
     * @param string $ip IP address.
     * @return array Recent attempts.
     */
    private function get_recent_attempts( string $ip ): array {
        $duration = ! empty( $this->settings['login_lockout_duration'] ) ? absint( $this->settings['login_lockout_duration'] ) * 60 : 900;
        $cutoff   = time() - $duration;
        $attempts = $this->get_attempts();

        $recent = array_filter(
            $attempts,
            function ( $attempt ) use ( $ip, $cutoff ) {
                return $attempt['ip'] === $ip && $attempt['time'] >= $cutoff;
            }
        );

        return array_values( $recent );
    }

    /**
     * Locks out an IP address.
     *
     * @since 1.0.0
     * @param string $ip IP address.
     * @return void
     */
    private function lockout_ip( string $ip ): void {
        $lockouts = get_option( 'shs_ip_lockouts', array() );
        $duration = ! empty( $this->settings['login_lockout_duration'] ) ? absint( $this->settings['login_lockout_duration'] ) * 60 : 900;

        $lockouts[ $ip ] = time() + $duration;

        // Keep only last 1000 entries.
        if ( count( $lockouts ) > 1000 ) {
            $lockouts = array_slice( $lockouts, -1000, null, true );
        }

        update_option( 'shs_ip_lockouts', $lockouts );
    }

    /**
     * Checks if an IP is currently locked out.
     *
     * @since 1.0.0
     * @param string $ip IP address.
     * @return bool True if locked out.
     */
    private function is_ip_locked_out( string $ip ): bool {
        $lockouts = get_option( 'shs_ip_lockouts', array() );

        if ( ! isset( $lockouts[ $ip ] ) ) {
            return false;
        }

        if ( time() >= $lockouts[ $ip ] ) {
            // Lockout expired; clean up.
            unset( $lockouts[ $ip ] );
            update_option( 'shs_ip_lockouts', $lockouts );
            return false;
        }

        return true;
    }

    /**
     * Unlocks a user (clears all lockouts for IPs associated with that user).
     *
     * @since 1.0.0
     * @param int $user_id User ID.
     * @return void
     */
    public function unlock_user( int $user_id ): void {
        // Clear all lockouts.
        delete_option( 'shs_ip_lockouts' );
        Logger::log( sprintf( 'All IP lockouts cleared by user ID: %d', $user_id ) );
    }

    /**
     * Returns login lockout statistics.
     *
     * @since 1.0.0
     * @return array Statistics.
     */
    public function get_stats(): array {
        $attempts = $this->get_attempts();
        $lockouts = get_option( 'shs_ip_lockouts', array() );

        // Count attempts in the last 24 hours.
        $last_24h = array_filter(
            $attempts,
            function ( $a ) {
                return $a['time'] >= time() - DAY_IN_SECONDS;
            }
        );

        return array(
            'total_attempts_24h' => count( $last_24h ),
            'active_lockouts'    => count( $lockouts ),
            'total_attempts'     => count( $attempts ),
        );
    }

    /**
     * Gets the client IP address, respecting proxy headers only from a
     * configured trusted proxy. Delegates to the shared helper so lockout
     * logic and the rest of the plugin resolve IPs identically.
     *
     * @since 1.0.0
     * @return string
     */
    private function get_ip_address(): string {
        return Helpers::get_ip_address();
    }
}
