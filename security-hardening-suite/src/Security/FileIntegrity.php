<?php
/**
 * File integrity monitoring class.
 *
 * @package SHS\Security
 * @since   1.0.0
 */

namespace SHS\Security;

use SHS\Utils\Logger;

/**
 * Monitors the integrity of WordPress core, plugin, and theme files
 * by hashing them and comparing against a stored baseline.
 *
 * @since 1.0.0
 */
class FileIntegrity {

    /**
     * The hashing algorithm to use.
     *
     * @since 1.0.0
     * @var   string
     */
    private string $algo = 'sha256';

    /**
     * Maximum file size in bytes to hash (50 MB).
     *
     * @since 1.0.0
     * @var   int
     */
    private int $max_file_size = 52428800;

    /**
     * List of directories to scan.
     *
     * @since 1.0.0
     * @var   array
     */
    private array $scan_directories = array();

    /**
     * File extensions considered as PHP/executable files for integrity checking.
     *
     * @since 1.0.0
     * @var   array
     */
    private array $executable_extensions = array( 'php', 'phtml', 'php4', 'php5', 'php7', 'php8', 'inc', 'html', 'htm', 'js', 'svg' );

    /**
     * Constructor. Sets up the directories to scan.
     *
     * @since 1.0.0
     */
    public function __construct() {
        $this->scan_directories = array(
            'core'    => ABSPATH . 'wp-admin',
            'core2'   => ABSPATH . WPINC,
            'plugins' => WP_PLUGIN_DIR,
            'themes'  => get_theme_root(),
        );
    }

    /**
     * Builds the baseline hash database for all monitored directories.
     *
     * @since 1.0.0
     * @return int Number of files hashed.
     */
    public function build_baseline(): int {
        $baseline = array();
        $count    = 0;

        foreach ( $this->scan_directories as $scope => $directory ) {
            if ( ! is_dir( $directory ) ) {
                continue;
            }

            $files = $this->get_files_recursive( $directory );

            foreach ( $files as $file ) {
                $relative_path = $this->get_relative_path( $file, $directory );
                $hash          = $this->hash_file( $file );

                if ( false !== $hash ) {
                    $baseline[ $scope ][ $relative_path ] = $hash;
                    ++$count;
                }
            }
        }

        // Also hash mu-plugins, and uploads only when explicitly enabled
        // (uploads change constantly and would flood the change feed with
        // false positives on every user upload).
        $extra_dirs = array(
            'mu_plugins' => WPMU_PLUGIN_DIR,
        );

        $settings = get_option( SHS_OPTION_NAME, array() );
        if ( ! empty( $settings['file_integrity_include_uploads'] ) ) {
            $extra_dirs['uploads'] = wp_upload_dir()['basedir'];
        }

        foreach ( $extra_dirs as $scope => $directory ) {
            if ( ! is_dir( $directory ) ) {
                continue;
            }

            $files = $this->get_files_recursive( $directory );

            foreach ( $files as $file ) {
                $relative_path = $this->get_relative_path( $file, $directory );
                $hash          = $this->hash_file( $file );

                if ( false !== $hash ) {
                    $baseline[ $scope ][ $relative_path ] = $hash;
                    ++$count;
                }
            }
        }

        $data = array(
            'timestamp' => time(),
            'baseline'  => $baseline,
        );

        // Non-autoloaded: this can hold thousands of hashes and must not be
        // loaded into memory on every front-end request.
        update_option( SHS_INTEGRITY_OPTION, $data, false );

        Logger::log( "File integrity baseline built: {$count} files hashed." );

        return $count;
    }

    /**
     * Runs a scheduled integrity check and logs changes.
     *
     * @since 1.0.0
     * @return array Array of changes detected.
     */
    public function run_scheduled_check(): array {
        $settings = get_option( SHS_OPTION_NAME, array() );

        if ( empty( $settings['file_integrity_enabled'] ) ) {
            return array();
        }

        $changes = $this->check_integrity();

        if ( ! empty( $changes ) ) {
            $message = sprintf(
                'File integrity check found %d changes: %d new, %d modified, %d deleted.',
                count( $changes['new'] ) + count( $changes['modified'] ) + count( $changes['deleted'] ),
                count( $changes['new'] ),
                count( $changes['modified'] ),
                count( $changes['deleted'] )
            );

            Logger::log( $message, 'warning' );

            // Send alert email to admin.
            $this->send_alert( $changes );
        } else {
            Logger::log( 'File integrity check passed — no changes detected.' );
        }

        return $changes;
    }

    /**
     * Performs an integrity check against the stored baseline.
     *
     * @since 1.0.0
     * @return array Associative array with 'new', 'modified', 'deleted' keys.
     */
    public function check_integrity(): array {
        $stored = get_option( SHS_INTEGRITY_OPTION, null );

        if ( null === $stored || ! isset( $stored['baseline'] ) ) {
            return array(
                'new'      => array(),
                'modified' => array(),
                'deleted'  => array(),
                'error'    => __( 'No baseline found. Please run an initial scan.', 'security-hardening-suite' ),
            );
        }

        $baseline = $stored['baseline'];
        $changes  = array(
            'new'      => array(),
            'modified' => array(),
            'deleted'  => array(),
        );

        // Check current files against baseline.
        foreach ( $baseline as $scope => $scope_files ) {
            $directory = $this->get_directory_for_scope( $scope );
            if ( ! $directory || ! is_dir( $directory ) ) {
                continue;
            }

            $current_files = $this->get_files_recursive( $directory );

            // Check for new and modified files.
            foreach ( $current_files as $file ) {
                $relative_path = $this->get_relative_path( $file, $directory );

                if ( ! isset( $scope_files[ $relative_path ] ) ) {
                    $changes['new'][] = array(
                        'scope'    => $scope,
                        'file'     => $relative_path,
                        'fullpath' => $file,
                    );
                } else {
                    $current_hash = $this->hash_file( $file );
                    if ( false !== $current_hash && $current_hash !== $scope_files[ $relative_path ] ) {
                        $changes['modified'][] = array(
                            'scope'    => $scope,
                            'file'     => $relative_path,
                            'fullpath' => $file,
                            'old_hash' => $scope_files[ $relative_path ],
                            'new_hash' => $current_hash,
                        );
                    }
                }
            }

            // Check for deleted files.
            foreach ( $scope_files as $relative_path => $_hash ) {
                $full_path = $directory . '/' . $relative_path;
                if ( ! file_exists( $full_path ) ) {
                    $changes['deleted'][] = array(
                        'scope'    => $scope,
                        'file'     => $relative_path,
                        'fullpath' => $full_path,
                    );
                }
            }
        }

        return $changes;
    }

    /**
     * Returns the integrity scan results for the admin UI.
     *
     * @since 1.0.0
     * @return array Current integrity status.
     */
    public function get_status(): array {
        $stored = get_option( SHS_INTEGRITY_OPTION, null );

        if ( null === $stored ) {
            return array(
                'baseline_exists' => false,
                'last_scan'       => 0,
                'file_count'      => 0,
            );
        }

        $count = 0;
        if ( isset( $stored['baseline'] ) ) {
            foreach ( $stored['baseline'] as $scope_files ) {
                $count += count( $scope_files );
            }
        }

        return array(
            'baseline_exists' => true,
            'last_scan'       => $stored['timestamp'] ?? 0,
            'file_count'      => $count,
        );
    }

    /**
     * Sends an alert email about integrity changes to the site admin.
     *
     * @since 1.0.0
     * @param array $changes Changes detected.
     * @return bool Whether the email was sent.
     */
    private function send_alert( array $changes ): bool {
        $to      = get_option( 'admin_email' );
        $subject = sprintf(
            /* translators: %s: site name */
            __( '[%s] File Integrity Alert — Changes Detected', 'security-hardening-suite' ),
            get_bloginfo( 'name' )
        );

        $message = sprintf(
            /* translators: %s: site URL */
            __( 'Security Hardening Suite detected file changes on %s.', 'security-hardening-suite' ),
            home_url()
        ) . "\n\n";

        if ( ! empty( $changes['new'] ) ) {
            $message .= __( 'New files:', 'security-hardening-suite' ) . "\n";
            foreach ( $changes['new'] as $change ) {
                $message .= '  - [' . $change['scope'] . '] ' . $change['file'] . "\n";
            }
            $message .= "\n";
        }

        if ( ! empty( $changes['modified'] ) ) {
            $message .= __( 'Modified files:', 'security-hardening-suite' ) . "\n";
            foreach ( $changes['modified'] as $change ) {
                $message .= '  - [' . $change['scope'] . '] ' . $change['file'] . "\n";
            }
            $message .= "\n";
        }

        if ( ! empty( $changes['deleted'] ) ) {
            $message .= __( 'Deleted files:', 'security-hardening-suite' ) . "\n";
            foreach ( $changes['deleted'] as $change ) {
                $message .= '  - [' . $change['scope'] . '] ' . $change['file'] . "\n";
            }
            $message .= "\n";
        }

        $message .= sprintf(
            /* translators: %s: admin URL */
            __( 'Log in to review: %s', 'security-hardening-suite' ),
            admin_url( 'tools.php?page=shs-settings&tab=file-integrity' )
        ) . "\n";

        $headers = array( 'Content-Type: text/plain; charset=UTF-8' );

        return wp_mail( $to, $subject, $message, $headers );
    }

    /**
     * Gets all files recursively in a directory, filtered by extension.
     *
     * @since 1.0.0
     * @param string $directory Directory to scan.
     * @return array Array of file paths.
     */
    private function get_files_recursive( string $directory ): array {
        $files        = array();
        $dir_iterator = new \RecursiveDirectoryIterator( $directory, \RecursiveDirectoryIterator::SKIP_DOTS );

        $filter = new \RecursiveCallbackFilterIterator(
            $dir_iterator,
            function ( \SplFileInfo $current ) {
                // Skip .git, node_modules, cache directories.
                $skip_dirs = array( '.git', 'node_modules', '.svn', '.hg', 'cache', 'backup' );
                if ( $current->isDir() ) {
                    return ! in_array( $current->getBasename(), $skip_dirs, true );
                }

                // Only include files with executable-like extensions.
                $ext = strtolower( $current->getExtension() );
                return in_array( $ext, $this->executable_extensions, true );
            }
        );

        $iterator = new \RecursiveIteratorIterator( $filter );

        foreach ( $iterator as $file ) {
            if ( $file->isFile() && $file->getSize() <= $this->max_file_size ) {
                $files[] = $file->getRealPath();
            }
        }

        sort( $files );
        return $files;
    }

    /**
     * Hashes a file using the configured algorithm.
     *
     * @since 1.0.0
     * @param string $file_path Absolute path to the file.
     * @return string|false Hash string or false on failure.
     */
    private function hash_file( string $file_path ) {
        if ( ! file_exists( $file_path ) || ! is_readable( $file_path ) ) {
            return false;
        }

        if ( filesize( $file_path ) > $this->max_file_size ) {
            return false;
        }

        $hash = hash_file( $this->algo, $file_path );
        return false !== $hash ? $hash : false;
    }

    /**
     * Gets the relative path of a file within a directory.
     *
     * @since 1.0.0
     * @param string $file_path   Absolute file path.
     * @param string $directory   Base directory.
     * @return string Relative path.
     */
    private function get_relative_path( string $file_path, string $directory ): string {
        $directory = trailingslashit( $directory );
        return str_replace( '\\', '/', substr( $file_path, strlen( $directory ) ) );
    }

    /**
     * Returns the absolute directory path for a scope key.
     *
     * @since 1.0.0
     * @param string $scope Scope key.
     * @return string|false Directory path or false.
     */
    private function get_directory_for_scope( string $scope ) {
        $map = array(
            'core'       => ABSPATH . 'wp-admin',
            'core2'      => ABSPATH . WPINC,
            'plugins'    => WP_PLUGIN_DIR,
            'themes'     => get_theme_root(),
            'mu_plugins' => WPMU_PLUGIN_DIR,
            'uploads'    => wp_upload_dir()['basedir'],
        );

        return $map[ $scope ] ?? false;
    }

    /**
     * Returns the algorithm name used for hashing.
     *
     * @since 1.0.0
     * @return string
     */
    public function get_algorithm(): string {
        return $this->algo;
    }
}
