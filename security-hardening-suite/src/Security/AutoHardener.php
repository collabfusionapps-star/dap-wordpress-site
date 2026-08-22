<?php
/**
 * Auto-hardening class.
 *
 * @package SHS\Security
 * @since   1.0.0
 */

namespace SHS\Security;

use SHS\Utils\Logger;

/**
 * Applies security hardening configurations automatically on activation
 * and when settings are saved.
 *
 * @since 1.0.0
 */
class AutoHardener {

    /**
     * Applies all hardening measures based on current settings.
     *
     * @since 1.0.0
     * @return array Results array with keys 'success' and 'errors'.
     */
    public function apply_all(): array {
        $results = array(
            'success' => array(),
            'errors'  => array(),
            'skipped' => array(),
        );

        $settings = get_option( SHS_OPTION_NAME, array() );

        // Application passwords are disabled purely at runtime via a filter,
        // so this is always safe and never touches the filesystem.
        if ( ! empty( $settings['disable_application_passwords'] ) ) {
            $this->apply_disable_application_passwords()
                ? $results['success'][] = 'disable_application_passwords'
                : $results['errors'][]  = 'disable_application_passwords';
        }

        // File-system hardening is deferred in local/development environments
        // so it can never break a working site. The runtime measures (the
        // DISALLOW_FILE_EDIT constant and the XML-RPC filter in Plugin) still
        // apply for the current request regardless.
        if ( ! $this->is_safe_to_write_files() ) {
            $file_measures = array( 'disable_file_edit', 'disable_xmlrpc', 'disable_directory_listing', 'harden_wp_config' );
            foreach ( $file_measures as $measure ) {
                if ( ! empty( $settings[ $measure ] ) ) {
                    $results['skipped'][] = $measure;
                }
            }
        } else {
            if ( ! empty( $settings['disable_file_edit'] ) ) {
                $this->apply_disable_file_edit() ? $results['success'][] = 'disable_file_edit' : $results['errors'][] = 'disable_file_edit';
            }

            if ( ! empty( $settings['disable_xmlrpc'] ) ) {
                $this->apply_disable_xmlrpc() ? $results['success'][] = 'disable_xmlrpc' : $results['errors'][] = 'disable_xmlrpc';
            }

            if ( ! empty( $settings['disable_directory_listing'] ) ) {
                $this->apply_disable_directory_listing() ? $results['success'][] = 'disable_directory_listing' : $results['errors'][] = 'disable_directory_listing';
            }

            if ( ! empty( $settings['harden_wp_config'] ) ) {
                $this->apply_harden_wp_config() ? $results['success'][] = 'harden_wp_config' : $results['errors'][] = 'harden_wp_config';
            }
        }

        $message = 'Auto-hardening applied: ' . ( $results['success'] ? implode( ', ', $results['success'] ) : 'none' );
        if ( ! empty( $results['skipped'] ) ) {
            $message .= ' Skipped (unsafe environment): ' . implode( ', ', $results['skipped'] );
        }
        if ( ! empty( $results['errors'] ) ) {
            $message .= ' Errors: ' . implode( ', ', $results['errors'] );
        }

        Logger::log( $message );

        return $results;
    }

    /**
     * Disables the file editor by defining DISALLOW_FILE_EDIT.
     *
     * @since 1.0.0
     * @return bool True if constant is now set, false otherwise.
     */
    public function apply_disable_file_edit(): bool {
        if ( defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT ) {
            return true;
        }

        if ( ! $this->is_safe_to_write_files() ) {
            return false;
        }

        $wp_config_path = $this->find_wp_config();
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- hardening checks write access to wp-config.php directly.
        if ( ! $wp_config_path || ! is_writable( $wp_config_path ) ) {
            return false;
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reads local wp-config.php, not a remote URL.
        $content = (string) file_get_contents( $wp_config_path );
        $next    = false !== strpos( $content, 'DISALLOW_FILE_EDIT' )
            ? preg_replace(
                '/define\(\s*[\'"]DISALLOW_FILE_EDIT[\'"]\s*,.*?\)\s*;/i',
                "define( 'DISALLOW_FILE_EDIT', true );",
                $content
            )
            : preg_replace(
                '/\/\* That\'s all, stop editing! Happy publishing\. \*\//',
                "define( 'DISALLOW_FILE_EDIT', true );\n\n/* That's all, stop editing! Happy publishing. */",
                $content
            );

        return $this->persist_wp_config( $wp_config_path, $content, $next );
    }

    /**
     * Disables XML-RPC by adding an .htaccess rule (defense-in-depth on top
     * of the runtime filter applied by the plugin).
     *
     * @since 1.0.0
     * @return bool True if the rule is present, false otherwise.
     */
    public function apply_disable_xmlrpc(): bool {
        $rules = "<Files xmlrpc.php>\n"
            . "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n"
            . "<IfModule !mod_authz_core.c>\n    Order deny,allow\n    Deny from all\n</IfModule>\n"
            . '</Files>';

        return $this->ensure_htaccess_block( 'Security Hardening Suite - Disable XML-RPC', $rules );
    }

    /**
     * Disables directory listing by adding an .htaccess rule.
     *
     * @since 1.0.0
     * @return bool True if the rule is present, false otherwise.
     */
    public function apply_disable_directory_listing(): bool {
        return $this->ensure_htaccess_block(
            'Security Hardening Suite - Disable Directory Listing',
            'Options -Indexes'
        );
    }

    /**
     * Hardens wp-config.php by ensuring salts and security constants are defined.
     *
     * @since 1.0.0
     * @return bool True on success, false on failure.
     */
    public function apply_harden_wp_config(): bool {
        if ( ! $this->is_safe_to_write_files() ) {
            return false;
        }

        $wp_config_path = $this->find_wp_config();
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- hardening checks write access to wp-config.php directly.
        if ( ! $wp_config_path || ! is_writable( $wp_config_path ) ) {
            return false;
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reads local wp-config.php, not a remote URL.
        $original = (string) file_get_contents( $wp_config_path );
        $content  = $original;

        // Ensure WP_AUTO_UPDATE_CORE is set to true.
        if ( false === strpos( $content, 'WP_AUTO_UPDATE_CORE' ) ) {
            $content = (string) preg_replace(
                '/\/\* That\'s all, stop editing! Happy publishing\. \*\//',
                "define( 'WP_AUTO_UPDATE_CORE', true );\n\n/* That's all, stop editing! Happy publishing. */",
                $content
            );
        }

        // Ensure FORCE_SSL_ADMIN is set when site is HTTPS.
        if ( is_ssl() && false === strpos( $content, 'FORCE_SSL_ADMIN' ) ) {
            $content = (string) preg_replace(
                '/\/\* That\'s all, stop editing! Happy publishing\. \*\//',
                "define( 'FORCE_SSL_ADMIN', true );\n\n/* That's all, stop editing! Happy publishing. */",
                $content
            );
        }

        // Disable application passwords via constant.
        if ( false === strpos( $content, 'WP_APPLICATION_PASSWORDS' ) ) {
            $content = (string) preg_replace(
                '/\/\* That\'s all, stop editing! Happy publishing\. \*\//',
                "define( 'WP_APPLICATION_PASSWORDS', false );\n\n/* That's all, stop editing! Happy publishing. */",
                $content
            );
        }

        return $this->persist_wp_config( $wp_config_path, $original, $content );
    }

    /**
     * Disables application passwords.
     *
     * @since 1.0.0
     * @return bool True.
     */
    public function apply_disable_application_passwords(): bool {
        // Handled at runtime via filter; no persistent change needed.
        return true;
    }

    /**
     * Returns the current status of each hardening measure.
     *
     * @since 1.0.0
     * @return array Associative array of statuses.
     */
    public function get_status(): array {
        return array(
            'disable_file_edit'             => defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT,
            'disable_xmlrpc'                => defined( 'SHS_XMLRPC_DISABLED' ) && SHS_XMLRPC_DISABLED,
            'disable_directory_listing'     => $this->check_directory_listing_disabled(),
            'harden_wp_config'              => defined( 'WP_AUTO_UPDATE_CORE' ) && WP_AUTO_UPDATE_CORE,
            'disable_application_passwords' => defined( 'WP_APPLICATION_PASSWORDS' ),
        );
    }

    /**
     * Checks if directory listing appears to be disabled.
     *
     * @since 1.0.0
     * @return bool
     */
    private function check_directory_listing_disabled(): bool {
        $htaccess_path = ABSPATH . '.htaccess';
        if ( file_exists( $htaccess_path ) ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reads local .htaccess, not a remote URL.
            $content = file_get_contents( $htaccess_path );
            if ( false !== strpos( $content, 'Options -Indexes' ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether file-system hardening is safe in the current environment.
     *
     * Refuses to write wp-config.php/.htaccess in local or development
     * environments so the plugin can never break a working local site.
     *
     * @since 1.0.0
     * @return bool
     */
    private function is_safe_to_write_files(): bool {
        if ( function_exists( 'wp_get_environment_type' ) ) {
            $env = wp_get_environment_type();
            if ( 'local' === $env || 'development' === $env ) {
                Logger::log( 'Skipping file-system hardening in ' . $env . ' environment.', 'info' );
                return false;
            }
        }

        return true;
    }

    /**
     * Writes new wp-config.php content only after PHP lint passes, keeping a
     * timestamped backup so a bad write can be rolled back.
     *
     * @since 1.0.0
     * @param string      $path     Path to wp-config.php.
     * @param string      $original Existing content.
     * @param string|null $next     Proposed content (null if regex failed).
     * @return bool
     */
    private function persist_wp_config( string $path, string $original, $next ): bool {
        if ( null === $next || $next === $original ) {
            return false;
        }

        if ( ! $this->lint_php( $next ) ) {
            Logger::log( 'Refusing to write wp-config.php: new content failed PHP lint.', 'error' );
            return false;
        }

        $this->backup_file( $path );

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
        return false !== file_put_contents( $path, $next );
    }

    /**
     * Appends a delimited block to .htaccess unless it is already present.
     *
     * @since 1.0.0
     * @param string $marker Unique marker name for the block.
     * @param string $rules  Directive lines to wrap.
     * @return bool
     */
    private function ensure_htaccess_block( string $marker, string $rules ): bool {
        if ( ! $this->is_safe_to_write_files() ) {
            return false;
        }

        $htaccess_path = ABSPATH . '.htaccess';

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- hardening checks write access to .htaccess directly.
        if ( ! file_exists( $htaccess_path ) || ! is_writable( $htaccess_path ) ) {
            return false;
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reads local .htaccess, not a remote URL.
        $content = (string) file_get_contents( $htaccess_path );

        if ( false !== strpos( $content, '# BEGIN ' . $marker ) ) {
            return true;
        }

        $block = "\n# BEGIN {$marker}\n{$rules}\n# END {$marker}\n";

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
        return false !== file_put_contents( $htaccess_path, $block, FILE_APPEND );
    }

    /**
     * Copies a file to a timestamped backup next to the original.
     *
     * @since 1.0.0
     * @param string $path Full path to the file.
     * @return bool
     */
    private function backup_file( string $path ): bool {
        if ( ! file_exists( $path ) || ! is_readable( $path ) ) {
            return false;
        }

        $backup = $path . '.shs-bak.' . gmdate( 'YmdHis' );

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy
        return false !== copy( $path, $backup );
    }

    /**
     * Lints proposed PHP content with the PHP CLI to avoid writing a fatal
     * syntax error into a live config file.
     *
     * @since 1.0.0
     * @param string $content PHP source to lint.
     * @return bool
     */
    private function lint_php( string $content ): bool {
        $tmp = tempnam( sys_get_temp_dir(), 'shs-lint-' );

        if ( false === $tmp ) {
            return false;
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
        file_put_contents( $tmp, $content );

        // PHP_BINARY is defined across all PHP 8.x SAPIs; use it directly.
        $php_binary = PHP_BINARY;
        $command    = escapeshellarg( $php_binary ) . ' -l ' . escapeshellarg( $tmp ) . ' 2>&1';

        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec
        exec( $command, $output, $exit_code );

        // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- removes the plugin's own temporary lint file.
        unlink( $tmp );

        return 0 === $exit_code;
    }

    /**
     * Locates the wp-config.php file.
     *
     * @since 1.0.0
     * @return string|false Full path to wp-config.php or false.
     */
    private function find_wp_config() {
        if ( file_exists( ABSPATH . 'wp-config.php' ) ) {
            return ABSPATH . 'wp-config.php';
        }

        if ( file_exists( dirname( ABSPATH ) . '/wp-config.php' ) ) {
            return dirname( ABSPATH ) . '/wp-config.php';
        }

        return false;
    }
}
