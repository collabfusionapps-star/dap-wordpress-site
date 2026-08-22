<?php
/**
 * Audit logger class.
 *
 * @package SHS\Utils
 * @since   1.0.0
 */

namespace SHS\Utils;

/**
 * Simple audit logger that stores structured log entries as a serialized
 * WordPress option. Provides methods to write, retrieve, and clear logs.
 *
 * @since 1.0.0
 */
class Logger {

    /**
     * Maximum number of log entries to retain.
     *
     * @since 1.0.0
     * @var   int
     */
    private static int $max_entries = 500;

    /**
     * Writes a log entry.
     *
     * @since 1.0.0
     * @param string $message Log message.
     * @param string $level   Severity level: 'info', 'warning', 'error'.
     * @return void
     */
    public static function log( string $message, string $level = 'info' ): void {
        $entry = array(
            'time'    => current_time( 'mysql' ),
            'level'   => in_array( $level, array( 'info', 'warning', 'error' ), true ) ? $level : 'info',
            'message' => $message,
        );

        $log = self::get_log();

        // Prepend to have newest first.
        array_unshift( $log, $entry );

        // Trim to max entries.
        if ( count( $log ) > self::$max_entries ) {
            $log = array_slice( $log, 0, self::$max_entries );
        }

        // Non-autoloaded: the audit log is only read on the reports screen.
        update_option( SHS_LOG_OPTION, $log, false );
    }

    /**
     * Retrieves the full audit log.
     *
     * @since 1.0.0
     * @return array Array of log entries.
     */
    public static function get_log(): array {
        $log = get_option( SHS_LOG_OPTION, array() );

        if ( ! is_array( $log ) ) {
            $log = array();
        }

        return $log;
    }

    /**
     * Retrieves log entries filtered by level.
     *
     * @since 1.0.0
     * @param string $level Severity level to filter by.
     * @return array Filtered log entries.
     */
    public static function get_log_by_level( string $level ): array {
        $log = self::get_log();

        return array_filter(
            $log,
            function ( $entry ) use ( $level ) {
                return ( $entry['level'] ?? 'info' ) === $level;
            }
        );
    }

    /**
     * Clears all log entries.
     *
     * @since 1.0.0
     * @return void
     */
    public static function clear_log(): void {
        delete_option( SHS_LOG_OPTION );
    }

    /**
     * Returns the number of log entries.
     *
     * @since 1.0.0
     * @return int
     */
    public static function count(): int {
        return count( self::get_log() );
    }
}
