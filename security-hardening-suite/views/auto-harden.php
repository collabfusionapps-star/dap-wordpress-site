<?php
/**
 * Auto-Harden tab view.
 *
 * @package SHS\Views
 * @since   1.0.0
 *
 * @var array $settings Plugin settings.
 * @var array $status   Current hardening status.
 */

defined( 'WPINC' ) || die;
?>
<div class="shs-auto-harden">
    <h2><?php esc_html_e( 'Automatic Security Hardening', 'security-hardening-suite' ); ?></h2>
    <p class="description">
        <?php esc_html_e( 'Configure which security hardening measures are applied automatically. These settings modify your wp-config.php file and .htaccess to implement security best practices.', 'security-hardening-suite' ); ?>
    </p>

    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
        <?php wp_nonce_field( 'shs_save_settings', '_shs_nonce' ); ?>
        <input type="hidden" name="action" value="shs_save_settings" />

        <table class="form-table shs-settings-table">
            <tbody>
                <tr>
                    <th scope="row">
                        <label for="shs-auto-harden"><?php esc_html_e( 'Enable Auto-Hardening', 'security-hardening-suite' ); ?></label>
                    </th>
                    <td>
                        <label class="shs-toggle">
                            <input type="checkbox" id="shs-auto-harden" name="shs[auto_harden]" value="1" <?php checked( $settings['auto_harden'] ?? 0, 1 ); ?> />
                            <span class="shs-toggle-slider"></span>
                        </label>
                        <p class="description">
                            <?php esc_html_e( 'Automatically apply hardening measures on activation and settings save.', 'security-hardening-suite' ); ?>
                        </p>
                    </td>
                </tr>

                <tr>
                    <th scope="row"><?php esc_html_e( 'Disable File Editor', 'security-hardening-suite' ); ?></th>
                    <td>
                        <label class="shs-toggle">
                            <input type="checkbox" name="shs[disable_file_edit]" value="1" <?php checked( $settings['disable_file_edit'] ?? 0, 1 ); ?> />
                            <span class="shs-toggle-slider"></span>
                        </label>
                        <p class="description">
                            <?php esc_html_e( 'Disables the built-in WordPress file editor (DISALLOW_FILE_EDIT). Prevents attackers from editing theme/plugin files via the admin dashboard.', 'security-hardening-suite' ); ?>
                        </p>
                        <?php if ( defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT ) : ?>
                            <span class="shs-status-pass"><?php esc_html_e( 'Active', 'security-hardening-suite' ); ?></span>
                        <?php endif; ?>
                    </td>
                </tr>

                <tr>
                    <th scope="row"><?php esc_html_e( 'Disable XML-RPC', 'security-hardening-suite' ); ?></th>
                    <td>
                        <label class="shs-toggle">
                            <input type="checkbox" name="shs[disable_xmlrpc]" value="1" <?php checked( $settings['disable_xmlrpc'] ?? 0, 1 ); ?> />
                            <span class="shs-toggle-slider"></span>
                        </label>
                        <p class="description">
                            <?php esc_html_e( 'Disables XML-RPC to prevent brute force amplification attacks and unauthorized access. Adds .htaccess rules for defense-in-depth.', 'security-hardening-suite' ); ?>
                        </p>
                    </td>
                </tr>

                <tr>
                    <th scope="row"><?php esc_html_e( 'Disable Directory Listing', 'security-hardening-suite' ); ?></th>
                    <td>
                        <label class="shs-toggle">
                            <input type="checkbox" name="shs[disable_directory_listing]" value="1" <?php checked( $settings['disable_directory_listing'] ?? 0, 1 ); ?> />
                            <span class="shs-toggle-slider"></span>
                        </label>
                        <p class="description">
                            <?php esc_html_e( 'Adds Options -Indexes to .htaccess to prevent directory listing, hiding your file structure from visitors.', 'security-hardening-suite' ); ?>
                        </p>
                    </td>
                </tr>

                <tr>
                    <th scope="row"><?php esc_html_e( 'Harden wp-config.php', 'security-hardening-suite' ); ?></th>
                    <td>
                        <label class="shs-toggle">
                            <input type="checkbox" name="shs[harden_wp_config]" value="1" <?php checked( $settings['harden_wp_config'] ?? 0, 1 ); ?> />
                            <span class="shs-toggle-slider"></span>
                        </label>
                        <p class="description">
                            <?php esc_html_e( 'Adds security constants to wp-config.php: WP_AUTO_UPDATE_CORE, FORCE_SSL_ADMIN, and application password restrictions.', 'security-hardening-suite' ); ?>
                        </p>
                    </td>
                </tr>

                <tr>
                    <th scope="row"><?php esc_html_e( 'Disable Application Passwords', 'security-hardening-suite' ); ?></th>
                    <td>
                        <label class="shs-toggle">
                            <input type="checkbox" name="shs[disable_application_passwords]" value="1" <?php checked( $settings['disable_application_passwords'] ?? 0, 1 ); ?> />
                            <span class="shs-toggle-slider"></span>
                        </label>
                        <p class="description">
                            <?php esc_html_e( 'Disables the application passwords feature to reduce the API authentication attack surface.', 'security-hardening-suite' ); ?>
                        </p>
                    </td>
                </tr>
            </tbody>
        </table>

        <p class="submit">
            <button type="submit" class="button button-primary">
                <?php esc_html_e( 'Save Hardening Settings', 'security-hardening-suite' ); ?>
            </button>
        </p>
    </form>

    <div class="shs-section">
        <h3><?php esc_html_e( 'Current Hardening Status', 'security-hardening-suite' ); ?></h3>
        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th><?php esc_html_e( 'Measure', 'security-hardening-suite' ); ?></th>
                    <th><?php esc_html_e( 'Status', 'security-hardening-suite' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $status as $measure => $active ) : ?>
                    <tr>
                        <td><?php echo esc_html( ucwords( str_replace( '_', ' ', $measure ) ) ); ?></td>
                        <td>
                            <?php if ( $active ) : ?>
                                <span class="shs-status-pass">&#10003; <?php esc_html_e( 'Active', 'security-hardening-suite' ); ?></span>
                            <?php else : ?>
                                <span class="shs-status-fail">&#10007; <?php esc_html_e( 'Inactive', 'security-hardening-suite' ); ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
