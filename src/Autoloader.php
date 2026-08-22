<?php
/**
 * Agency Automation Autoloader
 *
 * @package AgencyAutomation
 * @since   1.0.0
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

spl_autoload_register( function ( string $class ): void {
    // Convert namespace separators to directory separators.
    $prefix = 'AgencyAutomation\\';

    if ( str_starts_with( $class, $prefix ) ) {
        $relative = substr( $class, strlen( $prefix ) );
        $file     = __DIR__ . '/' . str_replace( '\\', '/', $relative ) . '.php';

        if ( file_exists( $file ) ) {
            require_once $file;
        }
    }

    // ModernTheme\Performance namespace.
    $prefix2 = 'ModernTheme\\Performance\\';
    if ( str_starts_with( $class, $prefix2 ) ) {
        $relative = substr( $class, strlen( $prefix2 ) );
        $file     = __DIR__ . '/performance/' . str_replace( '\\', '/', $relative ) . '.php';

        if ( file_exists( $file ) ) {
            require_once $file;
        }
    }

    // AgencyAutomation\Schema namespace.
    $prefix3 = 'AgencyAutomation\\Schema\\';
    if ( str_starts_with( $class, $prefix3 ) ) {
        $relative = substr( $class, strlen( $prefix3 ) );
        $file     = __DIR__ . '/schema/' . str_replace( '\\', '/', $relative ) . '.php';

        if ( file_exists( $file ) ) {
            require_once $file;
        }
    }
} );
