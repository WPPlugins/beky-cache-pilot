<?php

namespace Beky\CachePilot\Cache\Page;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Helpers\Filesystem;

/**
 * Resolves a writable HTML cache directory (wp-content or uploads only).
 */
final class CacheStorage
{
    /**
     * @return array{root: string, source: string, writable: bool}
     */
    public static function resolveHtmlCacheLocation( string $pluginBasePath ): array
    {
        unset( $pluginBasePath );

        // Each site of a network gets its own folder, so one site's purge leaves the others.
        $siteSuffix = is_multisite() ? '/site-' . (int) get_current_blog_id() : '';

        $contentRoot = wp_normalize_path( WP_CONTENT_DIR . '/cache/beky-cachepilot/html' . $siteSuffix );

        $uploadsRoot = '';
        $uploadDir   = wp_upload_dir();
        if ( empty( $uploadDir['error'] ) && ! empty( $uploadDir['basedir'] ) ) {
            // Uploads are already per site on a network.
            $uploadsRoot = wp_normalize_path( trailingslashit( $uploadDir['basedir'] ) . 'beky-cachepilot/cache/html' );
        }

        $filtered = apply_filters( 'beky_cachepilot_page_cache_storage_root', '', '' );
        if ( is_string( $filtered ) && '' !== $filtered ) {
            $filtered = wp_normalize_path( $filtered );
        } else {
            $filtered = '';
        }

        $candidates = [];
        if ( '' !== $filtered ) {
            $candidates[] = [ 'root' => $filtered, 'source' => 'filter' ];
        }
        $candidates[] = [ 'root' => $contentRoot, 'source' => 'wp_content' ];
        if ( '' !== $uploadsRoot ) {
            $candidates[] = [ 'root' => $uploadsRoot, 'source' => 'uploads' ];
        }

        $seen = [];
        foreach ( $candidates as $candidate ) {
            $root = $candidate['root'];
            if ( isset( $seen[ $root ] ) ) {
                continue;
            }
            $seen[ $root ] = true;

            if ( self::ensureDirectoryTree( $root ) ) {
                return $candidate + [ 'writable' => true ];
            }
        }

        return [
            'root'     => $contentRoot,
            'source'   => 'wp_content',
            'writable' => false,
        ];
    }

    public static function ensureDirectoryTree( string $cacheRoot ): bool
    {
        $paths = [
            $cacheRoot,
            trailingslashit( $cacheRoot ) . 'desktop',
            trailingslashit( $cacheRoot ) . 'mobile',
        ];

        foreach ( $paths as $path ) {
            if ( ! wp_mkdir_p( $path ) ) {
                return false;
            }
            self::tryRelaxDirectoryPermissions( $path );
        }

        $index = trailingslashit( $cacheRoot ) . 'index.php';
        if ( ! file_exists( $index ) ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Cache guard file.
            @file_put_contents( $index, "<?php\n// Silence is golden.\n", LOCK_EX );
        }

        return is_dir( $cacheRoot ) && self::isWritable( $cacheRoot );
    }

    public static function isWritable( string $path ): bool
    {
        return Filesystem::isWritable( $path );
    }

    private static function tryRelaxDirectoryPermissions( string $path ): void
    {
        if ( 'WIN' === strtoupper( substr( PHP_OS, 0, 3 ) ) ) {
            return;
        }

        if ( is_dir( $path ) ) {
            Filesystem::chmodDirectory( $path, 0775 );
        }
    }
}
