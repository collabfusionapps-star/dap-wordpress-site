<?php
/**
 * Security Headers tab view.
 *
 * @package SHS\Views
 * @since   1.0.0
 *
 * @var array $settings Plugin settings.
 * @var array $status   Security header detection status.
 */

defined( 'WPINC' ) || die;
?>
<div class="shs-security-headers">
    <h2><?php esc_html_e( 'Security Headers', 'security-hardening-suite' ); ?></h2>
    <p class="description">
        <?php esc_html_e( 'HTTP security headers tell browsers how to behave when handling your site\'s content. Properly configured headers protect against XSS, clickjacking, MIME sniffing, and other client-side attacks.', 'security-hardening-suite' ); ?>
    </p>

    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
        <?php wp_nonce_field( 'shs_save_settings', '_shs_nonce' ); ?>
        <input type="hidden" name="action" value="shs_save_settings" />

        <table class="form-table shs-settings-table">
            <tbody>
                <!-- HSTS -->
                <tr>
                    <th scope="row"><?php esc_html_e( 'HTTP Strict-Transport-Security (HSTS)', 'security-hardening-suite' ); ?></th>
                    <td>
                        <label class="shs-toggle">
                            <input type="checkbox" name="shs[hsts_enabled]" value="1" <?php checked( $settings['hsts_enabled'] ?? 0, 1 ); ?> />
                            <span class="shs-toggle-slider"></span>
                        </label>
                        <p class="description">
                            <?php esc_html_e( 'Forces browsers to always connect via HTTPS. Only works when SSL is enabled.', 'security-hardening-suite' ); ?>
                        </p>
                        <div class="shs-sub-settings" style="margin-top:8px;<?php echo empty( $settings['hsts_enabled'] ) ? 'display:none;' : ''; ?>">
                            <label>
                                <?php esc_html_e( 'Max Age (seconds):', 'security-hardening-suite' ); ?>
                                <input type="number" name="shs[hsts_max_age]" value="<?php echo esc_attr( $settings['hsts_max_age'] ?? 31536000 ); ?>" min="0" step="1" class="small-text" />
                            </label>
                            <br />
                            <label>
                                <input type="checkbox" name="shs[hsts_include_subdomains]" value="1" <?php checked( $settings['hsts_include_subdomains'] ?? 0, 1 ); ?> />
                                <?php esc_html_e( 'Include subdomains', 'security-hardening-suite' ); ?>
                            </label>
                        </div>
                        <?php if ( isset( $status['hsts']['detected'] ) && $status['hsts']['detected'] ) : ?>
                            <span class="shs-status-pass"><?php esc_html_e( 'Header detected', 'security-hardening-suite' ); ?></span>
                        <?php endif; ?>
                    </td>
                </tr>

                <!-- CSP -->
                <tr>
                    <th scope="row"><?php esc_html_e( 'Content-Security-Policy (CSP)', 'security-hardening-suite' ); ?></th>
                    <td>
                        <label class="shs-toggle">
                            <input type="checkbox" name="shs[csp_enabled]" value="1" <?php checked( $settings['csp_enabled'] ?? 0, 1 ); ?> />
                            <span class="shs-toggle-slider"></span>
                        </label>
                        <p class="description">
                            <?php esc_html_e( 'Controls which resources (scripts, styles, images) can be loaded, preventing XSS and data injection.', 'security-hardening-suite' ); ?>
                        </p>
                        <div class="shs-sub-settings" style="margin-top:8px;<?php echo empty( $settings['csp_enabled'] ) ? 'display:none;' : ''; ?>">
                            <label for="shs-csp-policy">
                                <?php esc_html_e( 'CSP Policy:', 'security-hardening-suite' ); ?>
                            </label>
                            <br />
                            <textarea id="shs-csp-policy" name="shs[csp_policy]" rows="4" class="large-text code"><?php echo esc_textarea( $settings['csp_policy'] ?? "default-src 'self';" ); ?></textarea>
                            <p class="description">
                                <?php esc_html_e( 'Example: default-src \'self\'; script-src \'self\' \'unsafe-inline\'; style-src \'self\' \'unsafe-inline\'; img-src \'self\' data:;', 'security-hardening-suite' ); ?>
                            </p>
                        </div>
                        <?php if ( isset( $status['csp']['detected'] ) && $status['csp']['detected'] ) : ?>
                            <span class="shs-status-pass"><?php esc_html_e( 'Header detected', 'security-hardening-suite' ); ?></span>
                        <?php endif; ?>
                    </td>
                </tr>

                <!-- X-Frame-Options -->
                <tr>
                    <th scope="row"><?php esc_html_e( 'X-Frame-Options', 'security-hardening-suite' ); ?></th>
                    <td>
                        <label class="shs-toggle">
                            <input type="checkbox" name="shs[x_frame_options]" value="1" <?php checked( $settings['x_frame_options'] ?? 0, 1 ); ?> />
                            <span class="shs-toggle-slider"></span>
                        </label>
                        <p class="description">
                            <?php esc_html_e( 'Prevents your site from being embedded in iframes (clickjacking protection).', 'security-hardening-suite' ); ?>
                        </p>
                        <div class="shs-sub-settings" style="margin-top:8px;<?php echo empty( $settings['x_frame_options'] ) ? 'display:none;' : ''; ?>">
                            <select name="shs[x_frame_value]">
                                <option value="SAMEORIGIN" <?php selected( $settings['x_frame_value'] ?? 'SAMEORIGIN', 'SAMEORIGIN' ); ?>>
                                    <?php esc_html_e( 'SAMEORIGIN (recommended)', 'security-hardening-suite' ); ?>
                                </option>
                                <option value="DENY" <?php selected( $settings['x_frame_value'] ?? '', 'DENY' ); ?>>
                                    <?php esc_html_e( 'DENY', 'security-hardening-suite' ); ?>
                                </option>
                                <option value="ALLOW-FROM" <?php selected( $settings['x_frame_value'] ?? '', 'ALLOW-FROM' ); ?>>
                                    <?php esc_html_e( 'ALLOW-FROM', 'security-hardening-suite' ); ?>
                                </option>
                            </select>
                        </div>
                        <?php if ( isset( $status['xfo']['detected'] ) && $status['xfo']['detected'] ) : ?>
                            <span class="shs-status-pass"><?php esc_html_e( 'Header detected', 'security-hardening-suite' ); ?></span>
                        <?php endif; ?>
                    </td>
                </tr>

                <!-- X-Content-Type-Options -->
                <tr>
                    <th scope="row"><?php esc_html_e( 'X-Content-Type-Options', 'security-hardening-suite' ); ?></th>
                    <td>
                        <label class="shs-toggle">
                            <input type="checkbox" name="shs[x_content_type_options]" value="1" <?php checked( $settings['x_content_type_options'] ?? 0, 1 ); ?> />
                            <span class="shs-toggle-slider"></span>
                        </label>
                        <p class="description">
                            <?php esc_html_e( 'Prevents browsers from MIME-type sniffing, reducing the risk of drive-by download attacks.', 'security-hardening-suite' ); ?>
                        </p>
                        <?php if ( isset( $status['content_type']['detected'] ) && $status['content_type']['detected'] ) : ?>
                            <span class="shs-status-pass"><?php esc_html_e( 'Header detected', 'security-hardening-suite' ); ?></span>
                        <?php endif; ?>
                    </td>
                </tr>

                <!-- Referrer-Policy -->
                <tr>
                    <th scope="row"><?php esc_html_e( 'Referrer-Policy', 'security-hardening-suite' ); ?></th>
                    <td>
                        <label class="shs-toggle">
                            <input type="checkbox" name="shs[referrer_policy]" value="1" <?php checked( $settings['referrer_policy'] ?? 0, 1 ); ?> />
                            <span class="shs-toggle-slider"></span>
                        </label>
                        <p class="description">
                            <?php esc_html_e( 'Controls how much referrer information is included with requests.', 'security-hardening-suite' ); ?>
                        </p>
                        <div class="shs-sub-settings" style="margin-top:8px;<?php echo empty( $settings['referrer_policy'] ) ? 'display:none;' : ''; ?>">
                            <select name="shs[referrer_policy_value]">
                                <option value="strict-origin-when-cross-origin" <?php selected( $settings['referrer_policy_value'] ?? '', 'strict-origin-when-cross-origin' ); ?>>
                                    strict-origin-when-cross-origin (<?php esc_html_e( 'recommended', 'security-hardening-suite' ); ?>)
                                </option>
                                <option value="no-referrer" <?php selected( $settings['referrer_policy_value'] ?? '', 'no-referrer' ); ?>>no-referrer</option>
                                <option value="no-referrer-when-downgrade" <?php selected( $settings['referrer_policy_value'] ?? '', 'no-referrer-when-downgrade' ); ?>>no-referrer-when-downgrade</option>
                                <option value="origin" <?php selected( $settings['referrer_policy_value'] ?? '', 'origin' ); ?>>origin</option>
                                <option value="origin-when-cross-origin" <?php selected( $settings['referrer_policy_value'] ?? '', 'origin-when-cross-origin' ); ?>>origin-when-cross-origin</option>
                                <option value="same-origin" <?php selected( $settings['referrer_policy_value'] ?? '', 'same-origin' ); ?>>same-origin</option>
                                <option value="strict-origin" <?php selected( $settings['referrer_policy_value'] ?? '', 'strict-origin' ); ?>>strict-origin</option>
                                <option value="unsafe-url" <?php selected( $settings['referrer_policy_value'] ?? '', 'unsafe-url' ); ?>>unsafe-url</option>
                            </select>
                        </div>
                        <?php if ( isset( $status['referrer']['detected'] ) && $status['referrer']['detected'] ) : ?>
                            <span class="shs-status-pass"><?php esc_html_e( 'Header detected', 'security-hardening-suite' ); ?></span>
                        <?php endif; ?>
                    </td>
                </tr>

                <!-- Permissions-Policy -->
                <tr>
                    <th scope="row"><?php esc_html_e( 'Permissions-Policy', 'security-hardening-suite' ); ?></th>
                    <td>
                        <label class="shs-toggle">
                            <input type="checkbox" name="shs[permissions_policy]" value="1" <?php checked( $settings['permissions_policy'] ?? 0, 1 ); ?> />
                            <span class="shs-toggle-slider"></span>
                        </label>
                        <p class="description">
                            <?php esc_html_e( 'Restricts which browser APIs (camera, microphone, geolocation, etc.) your site can use.', 'security-hardening-suite' ); ?>
                        </p>
                        <div class="shs-sub-settings" style="margin-top:8px;<?php echo empty( $settings['permissions_policy'] ) ? 'display:none;' : ''; ?>">
                            <label for="shs-permissions-policy">
                                <?php esc_html_e( 'Permissions Policy:', 'security-hardening-suite' ); ?>
                            </label>
                            <br />
                            <textarea id="shs-permissions-policy" name="shs[permissions_policy_value]" rows="3" class="large-text code"><?php echo esc_textarea( $settings['permissions_policy_value'] ?? 'camera=(), microphone=(), geolocation=()' ); ?></textarea>
                            <p class="description">
                                <?php esc_html_e( 'Example: camera=(), microphone=(), geolocation=(), interest-cohort=()', 'security-hardening-suite' ); ?>
                            </p>
                        </div>
                        <?php if ( isset( $status['permissions']['detected'] ) && $status['permissions']['detected'] ) : ?>
                            <span class="shs-status-pass"><?php esc_html_e( 'Header detected', 'security-hardening-suite' ); ?></span>
                        <?php endif; ?>
                    </td>
                </tr>
            </tbody>
        </table>

        <p class="submit">
            <button type="submit" class="button button-primary">
                <?php esc_html_e( 'Save Security Headers', 'security-hardening-suite' ); ?>
            </button>
        </p>
    </form>
</div>
