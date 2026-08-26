<?php
/**
 * Minimal PSR-4 autoloader when Composer vendor is not present.
 *
 * @package Beky CachePilot
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the Beky\CachePilot\ PSR-4 prefix against the app/ directory.
 */
final class Beky_CachePilot_Autoload
{
    private const PREFIX = 'Beky\\CachePilot\\';

    private const BASE_DIR = 'app/';

    public static function register( string $pluginDir ): void
    {
        $base = wp_normalize_path( trailingslashit( $pluginDir ) . self::BASE_DIR );

        spl_autoload_register(
            static function ( string $class ) use ( $base ): void {
                if ( 0 !== strpos( $class, self::PREFIX ) ) {
                    return;
                }

                $relative = substr( $class, strlen( self::PREFIX ) );
                $relative = str_replace( '\\', '/', $relative );
                $file = $base . $relative . '.php';

                if ( is_readable( $file ) ) {
                    require_once $file;
                }
            }
        );
    }
}
