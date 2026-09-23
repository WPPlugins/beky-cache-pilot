<?php

namespace Beky\CachePilot\Core;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Cache\Page\CacheStorage;
use Beky\CachePilot\Helpers\StoragePaths;
use Beky\CachePilot\Intelligence\Schema;

class Activator
{
    public static function activate(): void
    {
        if ( ! current_user_can( 'activate_plugins' ) ) {
            return;
        }

        self::migrateLegacySettings();
        self::migrateLegacyCronHooks();
        self::ensureStorageDirectories();
        Schema::install();
        flush_rewrite_rules();
    }

    private static function migrateLegacySettings(): void
    {
        $current = get_option( 'beky_cachepilot_settings', null );

        if ( is_array( $current ) ) {
            return;
        }

        $legacy = get_option( LegacyBridge::settingsOptionName(), null );

        if ( is_array( $legacy ) ) {
            update_option( 'beky_cachepilot_settings', $legacy );
        }
    }

    private static function migrateLegacyCronHooks(): void
    {
        $legacy = [
            LegacyBridge::pageCacheExpirationCronHook(),
            LegacyBridge::pageCacheWarmCronHook(),
        ];

        foreach ( $legacy as $oldHook ) {
            wp_clear_scheduled_hook( $oldHook );
        }
    }

    /**
     * Absolute path to the plugin root (trailing slash).
     */
    private static function pluginBasePath(): string
    {
        if ( defined( 'BEKY_CACHEPILOT_FILE' ) && is_string( BEKY_CACHEPILOT_FILE ) && '' !== BEKY_CACHEPILOT_FILE ) {
            return plugin_dir_path( BEKY_CACHEPILOT_FILE );
        }

        return trailingslashit( wp_normalize_path( dirname( __DIR__, 2 ) ) );
    }

    private static function ensureStorageDirectories(): void
    {
        $base = self::pluginBasePath();
        $location = CacheStorage::resolveHtmlCacheLocation( $base );
        if ( ! empty( $location['writable'] ) ) {
            CacheStorage::ensureDirectoryTree( $location['root'] );
        }

        $logDir = StoragePaths::resolveLogDirectory();
        if ( '' !== $logDir ) {
            wp_mkdir_p( $logDir );
        }
    }
}
