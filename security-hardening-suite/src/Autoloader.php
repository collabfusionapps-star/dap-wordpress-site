<?php
/**
 * PSR-4 Autoloader for the SHS namespace.
 *
 * @package SHS
 * @since   1.0.0
 */

namespace SHS;

/**
 * Autoloader class.
 *
 * Registers a PSR-4 autoloader for the SHS namespace, mapping it to
 * the plugin's /src directory.
 *
 * @since 1.0.0
 */
class Autoloader {

    /**
     * Root namespace prefix.
     *
     * @since 1.0.0
     * @var   string
     */
    protected static string $prefix = 'SHS\\';

    /**
     * Base directory for the namespace prefix.
     *
     * @since 1.0.0
     * @var   string
     */
    protected static string $base_dir = '';

    /**
     * Registers the autoloader with SPL.
     *
     * @since 1.0.0
     * @return bool True on success, false on failure.
     */
    public static function register(): bool {
        self::$base_dir = defined( 'SHS_PLUGIN_DIR' ) ? SHS_PLUGIN_DIR . 'src/' : '';

        return spl_autoload_register( array( __CLASS__, 'autoload' ) );
    }

    /**
     * Loads the class file for a given class name.
     *
     * @since 1.0.0
     * @param string $class_name Fully-qualified class name.
     * @return void
     */
    public static function autoload( string $class_name ): void {
        // Does the class use our namespace prefix?
        $prefix_len = strlen( self::$prefix );
        if ( strncmp( self::$prefix, $class_name, $prefix_len ) !== 0 ) {
            return;
        }

        if ( empty( self::$base_dir ) ) {
            return;
        }

        // Get the relative class name (strip the prefix).
        $relative_class = substr( $class_name, $prefix_len );

        // Build the file path:
        // - Replace namespace separators with directory separators.
        // - Prepend the base directory.
        // - Append .php.
        $file = self::$base_dir . str_replace( '\\', '/', $relative_class ) . '.php';

        if ( file_exists( $file ) ) {
            require_once $file;
        }
    }
}
