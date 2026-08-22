<?php
/**
 * Change Detection tab view.
 *
 * @package SHS\Views
 * @since   1.0.0
 *
 * @var array $settings       Plugin settings.
 * @var array $user_changes   User changes detected.
 * @var array $plugin_changes Plugin changes detected.
 * @var array $theme_changes  Theme changes detected.
 */

defined( 'WPINC' ) || die;
?>
<div class="shs-change-detection">
    <h2><?php esc_html_e( 'Unauthorized Change Detection', 'security-hardening-suite' ); ?></h2>
    <p class="description">
        <?php esc_html_e( 'This monitors for new administrator users, unfamiliar plugins/themes, and other unexpected changes to your WordPress installation. Alerts are sent by email.', 'security-hardening-suite' ); ?>
    </p>

    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
        <?php wp_nonce_field( 'shs_save_settings', '_shs_nonce' ); ?>
        <input type="hidden" name="action" value="shs_save_settings" />

        <table class="form-table">
            <tr>
                <th scope="row"><?php esc_html_e( 'Enable Change Detection', 'security-hardening-suite' ); ?></th>
                <td>
                    <label class="shs-toggle">
                        <input type="checkbox" name="shs[change_detection_enabled]" value="1" <?php checked( $settings['change_detection_enabled'] ?? 0, 1 ); ?> />
                        <span class="shs-toggle-slider"></span>
                    </label>
                    <p class="description">
                        <?php esc_html_e( 'Enables hourly monitoring of users, plugins, and themes for unauthorized changes. Alerts are sent to the site admin email.', 'security-hardening-suite' ); ?>
                    </p>
                </td>
            </tr>
        </table>

        <p class="submit">
            <button type="submit" class="button button-primary">
                <?php esc_html_e( 'Save Settings', 'security-hardening-suite' ); ?>
            </button>
        </p>
    </form>

    <hr />

    <!-- Users -->
    <div class="shs-section">
        <h3><?php esc_html_e( 'Administrator User Changes', 'security-hardening-suite' ); ?></h3>
        <?php if ( ! empty( $user_changes ) ) : ?>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'Type', 'security-hardening-suite' ); ?></th>
                        <th><?php esc_html_e( 'Details', 'security-hardening-suite' ); ?></th>
                        <th><?php esc_html_e( 'Time', 'security-hardening-suite' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $user_changes as $change ) : ?>
                        <tr>
                            <td>
                                <?php if ( 'new_admin' === $change['type'] ) : ?>
                                    <span class="shs-status-fail"><?php esc_html_e( 'New Administrator', 'security-hardening-suite' ); ?></span>
                                <?php elseif ( 'removed_admin' === $change['type'] ) : ?>
                                    <span class="shs-status-warning"><?php esc_html_e( 'Administrator Removed', 'security-hardening-suite' ); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ( 'new_admin' === $change['type'] ) : ?>
                                    <?php echo esc_html( $change['user'] ); ?> (<?php echo esc_html( $change['email'] ?? '' ); ?>)
                                <?php elseif ( 'removed_admin' === $change['type'] ) : ?>
                                    <?php
                                    /* translators: %d: user ID. */
                                    printf( esc_html__( 'User ID: %d', 'security-hardening-suite' ), esc_html( $change['id'] ) );
                                    ?>
                                <?php endif; ?>
                            </td>
                            <td><?php echo esc_html( \SHS\Utils\Helpers::format_timestamp( $change['time'] ) ); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else : ?>
            <p><?php esc_html_e( 'No administrator changes detected since the last snapshot.', 'security-hardening-suite' ); ?></p>
        <?php endif; ?>
    </div>

    <!-- Plugins -->
    <div class="shs-section">
        <h3><?php esc_html_e( 'Plugin Changes', 'security-hardening-suite' ); ?></h3>
        <?php if ( ! empty( $plugin_changes ) ) : ?>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'Type', 'security-hardening-suite' ); ?></th>
                        <th><?php esc_html_e( 'Name', 'security-hardening-suite' ); ?></th>
                        <th><?php esc_html_e( 'Version', 'security-hardening-suite' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $plugin_changes as $change ) : ?>
                        <tr>
                            <td>
                                <?php if ( 'new_plugin' === $change['type'] ) : ?>
                                    <span class="shs-status-warning"><?php esc_html_e( 'New Plugin', 'security-hardening-suite' ); ?></span>
                                <?php elseif ( 'removed_plugin' === $change['type'] ) : ?>
                                    <span class="shs-status-warning"><?php esc_html_e( 'Plugin Removed', 'security-hardening-suite' ); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php echo esc_html( $change['name'] ?? $change['slug'] ); ?>
                                <?php if ( ! empty( $change['author'] ) ) : ?>
                                    <br /><small><?php esc_html_e( 'by', 'security-hardening-suite' ); ?> <?php echo esc_html( $change['author'] ); ?></small>
                                <?php endif; ?>
                            </td>
                            <td><?php echo esc_html( $change['version'] ?? '--' ); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else : ?>
            <p><?php esc_html_e( 'No plugin changes detected since the last snapshot.', 'security-hardening-suite' ); ?></p>
        <?php endif; ?>
    </div>

    <!-- Themes -->
    <div class="shs-section">
        <h3><?php esc_html_e( 'Theme Changes', 'security-hardening-suite' ); ?></h3>
        <?php if ( ! empty( $theme_changes ) ) : ?>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'Type', 'security-hardening-suite' ); ?></th>
                        <th><?php esc_html_e( 'Name', 'security-hardening-suite' ); ?></th>
                        <th><?php esc_html_e( 'Version', 'security-hardening-suite' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $theme_changes as $change ) : ?>
                        <tr>
                            <td>
                                <?php if ( 'new_theme' === $change['type'] ) : ?>
                                    <span class="shs-status-warning"><?php esc_html_e( 'New Theme', 'security-hardening-suite' ); ?></span>
                                <?php elseif ( 'removed_theme' === $change['type'] ) : ?>
                                    <span class="shs-status-warning"><?php esc_html_e( 'Theme Removed', 'security-hardening-suite' ); ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo esc_html( $change['name'] ?? $change['slug'] ); ?></td>
                            <td><?php echo esc_html( $change['version'] ?? '--' ); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else : ?>
            <p><?php esc_html_e( 'No theme changes detected since the last snapshot.', 'security-hardening-suite' ); ?></p>
        <?php endif; ?>
    </div>
</div>
