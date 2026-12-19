<?php

namespace Beky\CachePilot\Core;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Cache\Page\CacheStorage;
use Beky\CachePilot\Helpers\StoragePaths;
use Beky\CachePilot\Intelligence\Schema;

class Activator
{
    /**
     * @param bool $networkWide True when activated for a whole network.
     */
    public static function activate( $networkWide = false ): void
    {
        // No capability check: WordPress only fires the activation hook for an
        // authorised activation; the check skipped WP-CLI activations.
        if ( $networkWide && is_multisite() ) {
            foreach ( (array) get_sites( [ 'fields' => 'ids', 'number' => 0 ] ) as $siteId ) {
                switch_to_blog( (int) $siteId );
                self::activateSite( true );
                restore_current_blog();
            }

            return;
        }

        self::activateSite();
    }

    /**
     * A site added to a network where the plugin is network-active.
     *
     * @param \WP_Site|mixed $site
     */
    public static function onNewSite( $site ): void
    {
        if ( ! is_object( $site ) || ! isset( $site->blog_id ) ) {
            return;
        }
        // Not loaded on front-end signups (wp-activate.php), REST and some CLI paths.
        if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        if ( ! defined( 'BEKY_CACHEPILOT_BASENAME' ) || ! is_plugin_active_for_network( BEKY_CACHEPILOT_BASENAME ) ) {
            return;
        }
        switch_to_blog( (int) $site->blog_id );
        self::activateSite( true );
        restore_current_blog();
    }

    private static function activateSite( bool $switched = false ): void
    {
        self::migrateLegacySettings();
        self::migrateLegacyCronHooks();
        self::ensureStorageDirectories();
        Schema::install();
        if ( $switched ) {
            // After switch_to_blog() WordPress would build this site's rewrite rules from
            // the current site's permalink setup and break its URLs; dropping them makes
            // the site rebuild its own on its next request.
            delete_option( 'rewrite_rules' );
        } else {
            flush_rewrite_rules();
        }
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
