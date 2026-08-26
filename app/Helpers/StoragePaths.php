<?php

namespace Beky\CachePilot\Helpers;

/**
 * Writable paths outside the plugin directory.
 */
final class StoragePaths
{
    public static function resolveLogFile(): string
    {
        $dir = self::resolveLogDirectory();
        if ( '' === $dir ) {
            return '';
        }

        if ( ! wp_mkdir_p( $dir ) ) {
            return '';
        }

        $index = trailingslashit( $dir ) . 'index.php';
        if ( ! file_exists( $index ) ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Log directory guard.
            @file_put_contents( $index, "<?php\n// Silence is golden.\n", LOCK_EX );
        }

        return trailingslashit( $dir ) . 'beky-cachepilot.log';
    }

    public static function resolveLogDirectory(): string
    {
        $uploadDir = wp_upload_dir();
        if ( empty( $uploadDir['error'] ) && ! empty( $uploadDir['basedir'] ) ) {
            return wp_normalize_path( trailingslashit( $uploadDir['basedir'] ) . 'beky-cachepilot/logs' );
        }

        if ( defined( 'WP_CONTENT_DIR' ) ) {
            return wp_normalize_path( WP_CONTENT_DIR . '/beky-cachepilot/logs' );
        }

        return '';
    }
}
