<?php

namespace Beky\CachePilot\Helpers;

/**
 * Thin wrapper around WordPress filesystem helpers for cache storage operations.
 */
final class Filesystem
{
    private static ?\WP_Filesystem_Base $instance = null;

    public static function isWritable( string $path ): bool
    {
        return wp_is_writable( $path );
    }

    public static function deleteFile( string $path ): bool
    {
        if ( ! file_exists( $path ) ) {
            return true;
        }

        if ( function_exists( 'wp_delete_file' ) ) {
            return (bool) wp_delete_file( $path );
        }

        $fs = self::getInstance();

        return null !== $fs && $fs->delete( $path, false, 'f' );
    }

    public static function moveFile( string $source, string $destination ): bool
    {
        $fs = self::getInstance();
        if ( null !== $fs ) {
            return $fs->move( $source, $destination, true );
        }

        return false;
    }

    public static function deleteDirectory( string $path ): bool
    {
        $fs = self::getInstance();
        if ( null !== $fs ) {
            return $fs->delete( $path, true, 'd' );
        }

        return false;
    }

    public static function chmodDirectory( string $path, int $mode ): bool
    {
        $fs = self::getInstance();
        if ( null !== $fs ) {
            return $fs->chmod( $path, $mode );
        }

        return false;
    }

    private static function getInstance(): ?\WP_Filesystem_Base
    {
        if ( null !== self::$instance ) {
            return self::$instance;
        }

        global $wp_filesystem;

        if ( ! function_exists( 'WP_Filesystem' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        if ( ! WP_Filesystem() ) {
            return null;
        }

        if ( $wp_filesystem instanceof \WP_Filesystem_Base ) {
            self::$instance = $wp_filesystem;

            return self::$instance;
        }

        return null;
    }
}
