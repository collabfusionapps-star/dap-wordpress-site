<?php
/**
 * Login Security tab view.
 *
 * @package SHS\Views
 * @since   1.0.0
 *
 * @var array $settings Plugin settings.
 * @var array $stats    Login security statistics.
 */

defined( 'WPINC' ) || die;
?>
<div class="shs-login-security">
    <h2><?php esc_html_e( 'Login Security', 'security-hardening-suite' ); ?></h2>
    <p class="description">
        <?php esc_html_e( 'Protect the WordPress login page against brute force attacks, set up two-factor authentication (2FA/TOTP), and manage CAPTCHA integration.', 'security-hardening-suite' ); ?>
    </p>

    <div class="shs-stats-box">
        <div class="shs-stat-item">
            <span class="shs-stat-number"><?php echo esc_html( $stats['total_attempts_24h'] ?? 0 ); ?></span>
            <span class="shs-stat-desc"><?php esc_html_e( 'Failed attempts (24h)', 'security-hardening-suite' ); ?></span>
        </div>
        <div class="shs-stat-item">
            <span class="shs-stat-number"><?php echo esc_html( $stats['active_lockouts'] ?? 0 ); ?></span>
            <span class="shs-stat-desc"><?php esc_html_e( 'Active lockouts', 'security-hardening-suite' ); ?></span>
        </div>
        <div class="shs-stat-item">
            <span class="shs-stat-number"><?php echo esc_html( $stats['total_attempts'] ?? 0 ); ?></span>
            <span class="shs-stat-desc"><?php esc_html_e( 'Total logged attempts', 'security-hardening-suite' ); ?></span>
        </div>
    </div>

    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
        <?php wp_nonce_field( 'shs_save_settings', '_shs_nonce' ); ?>
        <input type="hidden" name="action" value="shs_save_settings" />

        <table class="form-table shs-settings-table">
            <tbody>
                <!-- Login Attempt Limiting -->
                <tr>
                    <th scope="row"><?php esc_html_e( 'Login Attempt Limiting', 'security-hardening-suite' ); ?></th>
                    <td>
                        <label class="shs-toggle">
                            <input type="checkbox" name="shs[login_limit_enabled]" value="1" <?php checked( $settings['login_limit_enabled'] ?? 0, 1 ); ?> />
                            <span class="shs-toggle-slider"></span>
                        </label>
                        <p class="description">
                            <?php esc_html_e( 'Limits failed login attempts to prevent brute force attacks.', 'security-hardening-suite' ); ?>
                        </p>
                        <div class="shs-sub-settings" style="margin-top:10px;<?php echo empty( $settings['login_limit_enabled'] ) ? 'display:none;' : ''; ?>">
                            <p>
                                <label>
                                    <?php esc_html_e( 'Max failed attempts:', 'security-hardening-suite' ); ?>
                                    <input type="number" name="shs[login_max_attempts]" value="<?php echo esc_attr( $settings['login_max_attempts'] ?? 5 ); ?>" min="1" max="100" step="1" class="small-text" />
                                </label>
                            </p>
                            <p>
                                <label>
                                    <?php esc_html_e( 'Lockout duration (minutes):', 'security-hardening-suite' ); ?>
                                    <input type="number" name="shs[login_lockout_duration]" value="<?php echo esc_attr( $settings['login_lockout_duration'] ?? 15 ); ?>" min="1" max="1440" step="1" class="small-text" />
                                </label>
                            </p>
                        </div>
                    </td>
                </tr>

                <!-- reCAPTCHA -->
                <tr>
                    <th scope="row"><?php esc_html_e( 'Google reCAPTCHA', 'security-hardening-suite' ); ?></th>
                    <td>
                        <label class="shs-toggle">
                            <input type="checkbox" name="shs[captcha_enabled]" value="1" <?php checked( $settings['captcha_enabled'] ?? 0, 1 ); ?> />
                            <span class="shs-toggle-slider"></span>
                        </label>
                        <p class="description">
                            <?php esc_html_e( 'Adds reCAPTCHA v2 Checkbox to the login form.', 'security-hardening-suite' ); ?>
                        </p>
                        <div class="shs-sub-settings" style="margin-top:10px;<?php echo empty( $settings['captcha_enabled'] ) ? 'display:none;' : ''; ?>">
                            <p>
                                <label>
                                    <?php esc_html_e( 'Site Key:', 'security-hardening-suite' ); ?>
                                    <input type="text" name="shs[captcha_site_key]" value="<?php echo esc_attr( $settings['captcha_site_key'] ?? '' ); ?>" class="regular-text" />
                                </label>
                            </p>
                            <p>
                                <label>
                                    <?php esc_html_e( 'Secret Key:', 'security-hardening-suite' ); ?>
                                    <input type="password" name="shs[captcha_secret_key]" value="<?php echo esc_attr( $settings['captcha_secret_key'] ?? '' ); ?>" class="regular-text" />
                                </label>
                            </p>
                            <p class="description">
                                <?php esc_html_e( 'Get your keys from the Google reCAPTCHA admin console.', 'security-hardening-suite' ); ?>
                                <a href="https://www.google.com/recaptcha/admin" target="_blank" rel="noopener noreferrer">
                                    <?php esc_html_e( 'Get reCAPTCHA Keys', 'security-hardening-suite' ); ?>
                                </a>
                            </p>
                        </div>
                    </td>
                </tr>

                <!-- TOTP / 2FA -->
                <tr>
                    <th scope="row"><?php esc_html_e( 'Two-Factor Authentication (TOTP)', 'security-hardening-suite' ); ?></th>
                    <td>
                        <label class="shs-toggle">
                            <input type="checkbox" name="shs[totp_enabled]" value="1" <?php checked( $settings['totp_enabled'] ?? 0, 1 ); ?> />
                            <span class="shs-toggle-slider"></span>
                        </label>
                        <p class="description">
                            <?php esc_html_e( 'Enables Time-based One-Time Password (TOTP) authentication as a second factor. Users configure 2FA in their profile settings.', 'security-hardening-suite' ); ?>
                        </p>
                        <?php if ( ! empty( $settings['totp_enabled'] ) ) : ?>
                            <p class="description">
                                <a href="<?php echo esc_url( admin_url( 'profile.php' ) ); ?>">
                                    <?php esc_html_e( 'Configure your own 2FA in your profile.', 'security-hardening-suite' ); ?>
                                </a>
                            </p>
                        <?php endif; ?>
                    </td>
                </tr>
            </tbody>
        </table>

        <p class="submit">
            <button type="submit" class="button button-primary">
                <?php esc_html_e( 'Save Login Security Settings', 'security-hardening-suite' ); ?>
            </button>
        </p>
    </form>

    <?php if ( ! empty( $stats['active_lockouts'] ) ) : ?>
    <div class="shs-section">
        <h3><?php esc_html_e( 'Unlock Users', 'security-hardening-suite' ); ?></h3>
        <p>
            <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=shs_unlock_user&user_id=0' ), 'shs_unlock_user', '_shs_nonce' ) ); ?>" class="button button-secondary" onclick="return confirm('<?php esc_attr_e( 'Unlock all locked IPs?', 'security-hardening-suite' ); ?>');">
                <?php esc_html_e( 'Clear All Lockouts', 'security-hardening-suite' ); ?>
            </a>
        </p>
    </div>
    <?php endif; ?>
</div>
