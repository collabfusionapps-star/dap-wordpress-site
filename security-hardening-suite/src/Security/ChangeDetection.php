<?php
/**
 * Unauthorized change detection class.
 *
 * @package SHS\Security
 * @since   1.0.0
 */

namespace SHS\Security;

use SHS\Utils\Logger;

/**
 * Monitors WordPress for unauthorized changes: new admin users, unfamiliar
 * plugins/themes, and wp-content modifications.
 *
 * @since 1.0.0
 */
class ChangeDetection {

    /**
     * Stores the last known state snapshot.
     *
     * @since 1.0.0
     * @var   string
     */
    private string $snapshot_option = 'shs_change_snapshot';

    /**
     * Runs the scheduled change detection check.
     *
     * @since 1.0.0
     * @return array Detected changes.
     */
    public function run_scheduled_check(): array {
        $settings = get_option( SHS_OPTION_NAME, array() );

        if ( empty( $settings['change_detection_enabled'] ) ) {
            return array();
        }

        $changes = array();

        $user_changes   = $this->check_user_changes();
        $plugin_changes = $this->check_plugin_changes();
        $theme_changes  = $this->check_theme_changes();

        if ( ! empty( $user_changes ) ) {
            $changes['users'] = $user_changes;
        }

        if ( ! empty( $plugin_changes ) ) {
            $changes['plugins'] = $plugin_changes;
        }

        if ( ! empty( $theme_changes ) ) {
            $changes['themes'] = $theme_changes;
        }

        if ( ! empty( $changes ) ) {
            $message = sprintf(
                /* translators: 1: number of user changes, 2: number of plugin changes, 3: number of theme changes. */
                __( 'Change detection found: %1$d user changes, %2$d plugin changes, %3$d theme changes.', 'security-hardening-suite' ),
                count( $user_changes ),
                count( $plugin_changes ),
                count( $theme_changes )
            );
            Logger::log( $message, 'warning' );

            $this->send_alert( $changes );
        }

        // Update snapshot after check.
        $this->update_snapshot();

        return $changes;
    }

    /**
     * Called when a new user registers.
     *
     * @since 1.0.0
     * @param int $user_id New user ID.
     * @return void
     */
    public function on_user_register( int $user_id ): void {
        $user = get_userdata( $user_id );
        if ( ! $user ) {
            return;
        }

        Logger::log(
            sprintf(
                'New user registered: %s (ID: %d, roles: %s)',
                $user->user_login,
                $user_id,
                implode( ', ', $user->roles )
            )
        );

        // If the new user has admin roles, send an immediate alert.
        if ( in_array( 'administrator', $user->roles, true ) ) {
            $this->send_alert(
                array(
                    'users' => array(
                        array(
                            'type' => 'new_admin',
                            'user' => $user->user_login,
                            'id'   => $user_id,
                            'time' => time(),
                        ),
                    ),
                )
            );
        }
    }

    /**
     * Called when the admin email is changed.
     *
     * @since 1.0.0
     * @param string $option Option name.
     * @return void
     */
    public function on_admin_email_change( string $option ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- $option is required by the update_option_{$option} hook signature.
        $old_email = get_option( 'admin_email' );
        Logger::log( 'Admin email address change initiated.', 'warning' );

        // Notify the old email address so the previous admin can act.
        $subject = sprintf(
            /* translators: %s: site name */
            __( '[%s] Admin Email Address Changed', 'security-hardening-suite' ),
            get_bloginfo( 'name' )
        );
        $message = sprintf(
            /* translators: 1: site name, 2: old email, 3: site URL */
            __(
                'The admin email address for %1$s was changed from %2$s.

If you did not authorize this change, please log in immediately:
%3$s',
                'security-hardening-suite'
            ),
            get_bloginfo( 'name' ),
            $old_email,
            admin_url()
        ) . "\n\n" . sprintf(
            /* translators: %s: settings page URL */
            __( 'Review recent activity: %s', 'security-hardening-suite' ),
            admin_url( 'tools.php?page=shs-settings&tab=change-detection' )
        );
        wp_mail( $old_email, $subject, $message, array( 'Content-Type: text/plain; charset=UTF-8' ) );
    }

    /**
     * Called after an upgrade process completes.
     *
     * @since 1.0.0
     * @param \WP_Upgrader $upgrader WP_Upgrader instance.
     * @param array        $data     Array of bulk item update data.
     * @return void
     */
    public function on_upgrader_complete( \WP_Upgrader $upgrader, array $data ): void {
        $type   = $data['type'] ?? 'unknown';
        $action = $data['action'] ?? 'update';

        Logger::log(
            sprintf(
                '%s %s completed.',
                ucfirst( $action ),
                $type
            )
        );
    }

    /**
     * Checks for changes in admin users.
     *
     * @since 1.0.0
     * @return array Changes detected.
     */
    public function check_user_changes(): array {
        $snapshot = $this->get_snapshot();
        $changes  = array();

        $current_admins = get_users(
            array(
                'role'   => 'administrator',
                'fields' => array( 'ID', 'user_login', 'user_email', 'user_registered' ),
            )
        );

        $current_admin_ids = array_map(
            function ( $user ) {
                return $user->ID;
            },
            $current_admins
        );

        $previous_admin_ids = $snapshot['admin_ids'] ?? array();

        // New admins.
        $new_ids = array_diff( $current_admin_ids, $previous_admin_ids );
        foreach ( $new_ids as $new_id ) {
            $user = get_userdata( $new_id );
            if ( $user ) {
                $changes[] = array(
                    'type'  => 'new_admin',
                    'user'  => $user->user_login,
                    'id'    => $new_id,
                    'email' => $user->user_email,
                    'time'  => time(),
                );
            }
        }

        // Removed admins.
        $removed_ids = array_diff( $previous_admin_ids, $current_admin_ids );
        foreach ( $removed_ids as $removed_id ) {
            $changes[] = array(
                'type' => 'removed_admin',
                'id'   => $removed_id,
                'time' => time(),
            );
        }

        return $changes;
    }

    /**
     * Checks for new or removed plugins.
     *
     * @since 1.0.0
     * @return array Changes detected.
     */
    public function check_plugin_changes(): array {
        $snapshot = $this->get_snapshot();
        $changes  = array();

        if ( ! function_exists( 'get_plugins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $current_plugins       = get_plugins();
        $current_plugin_slugs  = array_keys( $current_plugins );
        $previous_plugin_slugs = $snapshot['plugins'] ?? array();

        // New plugins.
        $new_plugins = array_diff( $current_plugin_slugs, $previous_plugin_slugs );
        foreach ( $new_plugins as $slug ) {
            if ( isset( $current_plugins[ $slug ] ) ) {
                $changes[] = array(
                    'type'    => 'new_plugin',
                    'slug'    => $slug,
                    'name'    => $current_plugins[ $slug ]['Name'],
                    'version' => $current_plugins[ $slug ]['Version'],
                    'author'  => $current_plugins[ $slug ]['Author'],
                    'time'    => time(),
                );
            }
        }

        // Removed plugins.
        $removed_plugins = array_diff( $previous_plugin_slugs, $current_plugin_slugs );
        foreach ( $removed_plugins as $slug ) {
            $changes[] = array(
                'type' => 'removed_plugin',
                'slug' => $slug,
                'time' => time(),
            );
        }

        return $changes;
    }

    /**
     * Checks for new or removed themes.
     *
     * @since 1.0.0
     * @return array Changes detected.
     */
    public function check_theme_changes(): array {
        $snapshot = $this->get_snapshot();
        $changes  = array();

        $current_themes       = wp_get_themes();
        $current_theme_slugs  = array_keys( $current_themes );
        $previous_theme_slugs = $snapshot['themes'] ?? array();

        // New themes.
        $new_themes = array_diff( $current_theme_slugs, $previous_theme_slugs );
        foreach ( $new_themes as $slug ) {
            if ( isset( $current_themes[ $slug ] ) ) {
                $theme     = $current_themes[ $slug ];
                $changes[] = array(
                    'type'    => 'new_theme',
                    'slug'    => $slug,
                    'name'    => $theme->get( 'Name' ),
                    'version' => $theme->get( 'Version' ),
                    'time'    => time(),
                );
            }
        }

        // Removed themes.
        $removed_themes = array_diff( $previous_theme_slugs, $current_theme_slugs );
        foreach ( $removed_themes as $slug ) {
            $changes[] = array(
                'type' => 'removed_theme',
                'slug' => $slug,
                'time' => time(),
            );
        }

        return $changes;
    }

    /**
     * Sends an alert email about detected changes.
     *
     * @since 1.0.0
     * @param array $changes Detected changes.
     * @return bool Whether the email was sent.
     */
    private function send_alert( array $changes ): bool {
        $to      = get_option( 'admin_email' );
        $subject = sprintf(
            /* translators: %s: site name */
            __( '[%s] Unauthorized Change Detected', 'security-hardening-suite' ),
            get_bloginfo( 'name' )
        );

        $message = sprintf(
            /* translators: %s: site URL. */
            __( 'Security Hardening Suite detected changes on %s.', 'security-hardening-suite' ),
            home_url()
        ) . "\n\n";

        if ( ! empty( $changes['users'] ) ) {
            $message .= __( 'User changes:', 'security-hardening-suite' ) . "\n";
            foreach ( $changes['users'] as $change ) {
                if ( 'new_admin' === $change['type'] ) {
                    $message .= sprintf(
                        /* translators: %s: username */
                        __( '  - New administrator: %s', 'security-hardening-suite' ),
                        $change['user']
                    ) . "\n";
                } elseif ( 'removed_admin' === $change['type'] ) {
                    $message .= sprintf(
                        /* translators: %d: user ID */
                        __( '  - Administrator removed (ID: %d)', 'security-hardening-suite' ),
                        $change['id']
                    ) . "\n";
                }
            }
            $message .= "\n";
        }

        if ( ! empty( $changes['plugins'] ) ) {
            $message .= __( 'Plugin changes:', 'security-hardening-suite' ) . "\n";
            foreach ( $changes['plugins'] as $change ) {
                if ( 'new_plugin' === $change['type'] ) {
                    $message .= sprintf(
                        /* translators: %s: plugin name */
                        __( '  - New plugin: %s', 'security-hardening-suite' ),
                        $change['name']
                    ) . "\n";
                } elseif ( 'removed_plugin' === $change['type'] ) {
                    $message .= sprintf(
                        /* translators: %s: plugin slug */
                        __( '  - Plugin removed: %s', 'security-hardening-suite' ),
                        $change['slug']
                    ) . "\n";
                }
            }
            $message .= "\n";
        }

        if ( ! empty( $changes['themes'] ) ) {
            $message .= __( 'Theme changes:', 'security-hardening-suite' ) . "\n";
            foreach ( $changes['themes'] as $change ) {
                if ( 'new_theme' === $change['type'] ) {
                    $message .= sprintf(
                        /* translators: %s: theme name */
                        __( '  - New theme: %s', 'security-hardening-suite' ),
                        $change['name']
                    ) . "\n";
                } elseif ( 'removed_theme' === $change['type'] ) {
                    $message .= sprintf(
                        /* translators: %s: theme slug */
                        __( '  - Theme removed: %s', 'security-hardening-suite' ),
                        $change['slug']
                    ) . "\n";
                }
            }
            $message .= "\n";
        }

        $message .= sprintf(
            /* translators: %s: admin URL to review the changes. */
            __( 'Log in to review: %s', 'security-hardening-suite' ),
            admin_url( 'tools.php?page=shs-settings&tab=change-detection' )
        ) . "\n";

        $headers = array( 'Content-Type: text/plain; charset=UTF-8' );

        return wp_mail( $to, $subject, $message, $headers );
    }

    /**
     * Retrieves the stored snapshot.
     *
     * @since 1.0.0
     * @return array Snapshot data.
     */
    private function get_snapshot(): array {
        $snapshot = get_option( $this->snapshot_option, array() );

        if ( ! is_array( $snapshot ) ) {
            return array();
        }

        return $snapshot;
    }

    /**
     * Updates the stored snapshot with current state.
     *
     * @since 1.0.0
     * @return void
     */
    private function update_snapshot(): void {
        if ( ! function_exists( 'get_plugins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $current_admins = get_users(
            array(
                'role'   => 'administrator',
                'fields' => array( 'ID' ),
            )
        );

        $snapshot = array(
            'admin_ids' => array_map( 'intval', wp_list_pluck( $current_admins, 'ID' ) ),
            'plugins'   => array_keys( get_plugins() ),
            'themes'    => array_keys( wp_get_themes() ),
            'timestamp' => time(),
        );

        update_option( $this->snapshot_option, $snapshot, false );
    }
}
