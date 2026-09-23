<?php

namespace Beky\CachePilot\Cache\Asset;

defined( 'ABSPATH' ) || exit;

/**
 * Removes a Cache Pilot "# BEGIN … # END" block from an .htaccess file.
 *
 * insert_with_markers( $path, $marker, [] ) empties the block but leaves the
 * marker comments behind, and the wp-content / wp-includes files only exist
 * because Cache Pilot created them. Remove the whole block, and the file itself
 * when nothing else is left in it.
 */
final class HtaccessMarkerBlock
{
    public static function remove( string $path, string $marker ): bool
    {
        if ( ! file_exists( $path ) ) {
            return true;
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local .htaccess file.
        $contents = file_get_contents( $path );
        if ( ! is_string( $contents ) ) {
            return false;
        }

        $quoted = preg_quote( $marker, '/' );
        $pattern = '/^[ \t]*# BEGIN ' . $quoted . '[ \t]*\R.*?^[ \t]*# END ' . $quoted . '[ \t]*(?:\R|$)/ms';
        $remaining = preg_replace( $pattern, '', $contents );
        if ( ! is_string( $remaining ) || $remaining === $contents ) {
            return true;
        }

        if ( '' === trim( $remaining ) ) {
            wp_delete_file( $path );

            return ! file_exists( $path );
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Local .htaccess file.
        return false !== file_put_contents( $path, $remaining, LOCK_EX );
    }
}
