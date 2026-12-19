<?php

namespace Beky\CachePilot\Cache\Asset;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Helpers\Filesystem;

/**
 * Resolves a writable static asset cache directory under wp-content.
 */
final class AssetCacheStorage
{
    /**
     * @var string[]
     */
    public const TYPE_DIRECTORIES = [ 'css', 'js', 'images', 'fonts', 'videos', 'meta' ];

    /**
     * @return array{root: string, source: string, writable: bool}
     */
    public static function resolveAssetCacheLocation( string $pluginBasePath ): array
    {
        unset( $pluginBasePath );

        // Per site on a network, like the page cache: a purge on one site removes only the
        // copies that site's cached pages point to.
        $siteSuffix = is_multisite() ? '/site-' . (int) get_current_blog_id() : '';
        $contentRoot = wp_normalize_path( WP_CONTENT_DIR . '/cache/beky-cachepilot/assets' . $siteSuffix );

        $uploadsRoot = '';
        $uploadDir   = wp_upload_dir();
        if ( empty( $uploadDir['error'] ) && ! empty( $uploadDir['basedir'] ) ) {
            $uploadsRoot = wp_normalize_path( trailingslashit( $uploadDir['basedir'] ) . 'beky-cachepilot/cache/assets' );
        }

        $filtered = apply_filters( 'beky_cachepilot_static_asset_cache_storage_root', '', '' );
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
        $paths = [ $cacheRoot ];
        foreach ( self::TYPE_DIRECTORIES as $type ) {
            $paths[] = trailingslashit( $cacheRoot ) . $type;
        }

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

        foreach ( self::TYPE_DIRECTORIES as $type ) {
            $typeIndex = trailingslashit( $cacheRoot ) . $type . '/index.php';
            if ( ! file_exists( $typeIndex ) ) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Cache guard file.
                @file_put_contents( $typeIndex, "<?php\n// Silence is golden.\n", LOCK_EX );
            }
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
