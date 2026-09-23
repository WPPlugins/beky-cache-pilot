<?php

namespace Beky\CachePilot\Cache;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Cache\Asset\AssetCacheStorage;
use Beky\CachePilot\Cache\Asset\WpContentBrowserHeaders;
use Beky\CachePilot\Cache\Asset\WpIncludesBrowserHeaders;
use Beky\CachePilot\Cache\Page\CacheScheduler;
use Beky\CachePilot\Cache\Page\CacheStorage;
use Beky\CachePilot\Core\LegacyBridge;
use Beky\CachePilot\Helpers\Filesystem;
use Beky\CachePilot\Helpers\StoragePaths;

/**
 * Removes on-disk cache, browser header rules, and scheduled jobs on plugin uninstall.
 */
final class CacheUninstallCleaner
{
    public static function purgeAll(): void
    {
        CacheScheduler::clearSchedules();
        wp_clear_scheduled_hook( LegacyBridge::pageCacheExpirationCronHook() );
        wp_clear_scheduled_hook( LegacyBridge::pageCacheWarmCronHook() );

        ( new WpContentBrowserHeaders() )->removeHtaccess();
        ( new WpIncludesBrowserHeaders() )->removeHtaccess();

        foreach ( self::collectCacheRoots() as $path ) {
            self::deleteDirectory( $path );
        }
    }

    /**
     * @return string[]
     */
    private static function collectCacheRoots(): array
    {
        $paths = [
            wp_normalize_path( WP_CONTENT_DIR . '/cache/beky-cachepilot' ),
            wp_normalize_path( WP_CONTENT_DIR . '/beky-cachepilot' ),
        ];

        $htmlRoot  = CacheStorage::resolveHtmlCacheLocation( '' )['root'];
        $assetRoot = AssetCacheStorage::resolveAssetCacheLocation( '' )['root'];

        foreach ( [ $htmlRoot, $assetRoot, dirname( $htmlRoot ), dirname( $assetRoot ) ] as $path ) {
            if ( is_string( $path ) && '' !== $path ) {
                $paths[] = wp_normalize_path( $path );
            }
        }

        $uploadDir = wp_upload_dir();
        if ( empty( $uploadDir['error'] ) && ! empty( $uploadDir['basedir'] ) ) {
            $paths[] = wp_normalize_path( trailingslashit( $uploadDir['basedir'] ) . 'beky-cachepilot' );
        }

        $logDir = StoragePaths::resolveLogDirectory();
        if ( '' !== $logDir ) {
            $paths[] = wp_normalize_path( $logDir );
        }

        $paths = array_values( array_unique( array_filter( $paths ) ) );
        usort(
            $paths,
            static function ( string $a, string $b ): int {
                return strlen( $b ) <=> strlen( $a );
            }
        );

        return $paths;
    }

    private static function deleteDirectory( string $path ): void
    {
        $path = wp_normalize_path( untrailingslashit( $path ) );
        if ( '' === $path || ! is_dir( $path ) ) {
            return;
        }

        if ( Filesystem::deleteDirectory( $path ) ) {
            return;
        }

        self::deleteDirectoryContents( $path );
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Fallback when WP_Filesystem is unavailable.
        @rmdir( $path );
    }

    private static function deleteDirectoryContents( string $directory ): void
    {
        $items = @scandir( $directory, SCANDIR_SORT_NONE );
        if ( ! is_array( $items ) ) {
            return;
        }

        foreach ( $items as $item ) {
            if ( '.' === $item || '..' === $item ) {
                continue;
            }

            $path = wp_normalize_path( $directory . '/' . $item );
            if ( is_dir( $path ) ) {
                self::deleteDirectoryContents( $path );
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Uninstall fallback cleanup.
                @rmdir( $path );
                continue;
            }

            Filesystem::deleteFile( $path );
        }
    }
}
