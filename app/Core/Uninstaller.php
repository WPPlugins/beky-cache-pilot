<?php

namespace Beky\CachePilot\Core;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Cache\Asset\AssetChangeWatcher;
use Beky\CachePilot\Cache\CacheUninstallCleaner;
use Beky\CachePilot\Cache\External\ExternalCachePurger;
use Beky\CachePilot\Cache\TransientCacheManager;
use Beky\CachePilot\Intelligence\AppliedFixStore;
use Beky\CachePilot\Intelligence\Modules\MeasuredLcpTargetModule;
use Beky\CachePilot\Intelligence\Schema;
use Beky\CachePilot\Cache\EarlyServe\EarlyServeInstaller;
use Beky\CachePilot\Cache\EarlyServe\EarlyServeManager;
use Beky\CachePilot\Cache\Page\CacheScheduler;

class Uninstaller
{
    public static function run(): void
    {
        // No capability check: uninstall.php only runs when WordPress defines
        // WP_UNINSTALL_PLUGIN for an authorised uninstall. A current_user_can()
        // check here made WP-CLI / scripted uninstalls (no current user) skip
        // all cleanup.
        ( new EarlyServeInstaller() )->uninstall();

        if ( is_multisite() ) {
            // The plugin is removed from the whole network: clean every site.
            $siteIds = get_sites( [ 'fields' => 'ids', 'number' => 0 ] );
            foreach ( (array) $siteIds as $siteId ) {
                switch_to_blog( (int) $siteId );
                self::cleanupSite();
                restore_current_blog();
            }
        } else {
            self::cleanupSite();
        }

        // Shared files last (page caches of every site, early-serving configs).
        CacheUninstallCleaner::purgeAll();
    }

    private static function cleanupSite(): void
    {
        ( new TransientCacheManager() )->clear();
        delete_option( EarlyServeManager::STATUS_OPTION );
        delete_option( 'beky_cachepilot_early_serve_sig' );
        delete_option( 'beky_cachepilot_db_cleanup_last' );
        delete_option( 'beky_cachepilot_sitemap_cursor' );
        delete_option( SelfUpdate::DEFERRED_PURGE_OPTION );
        delete_transient( 'beky_cachepilot_sitemap_urls' );
        \Beky\CachePilot\Tools\DatabaseCleaner::clearSchedule();
        CacheScheduler::clearSchedules();
        Schema::dropTables();
        AppliedFixStore::deleteOption();
        ExternalCachePurger::deleteOptions();
        AssetChangeWatcher::deleteOptions();
        AssetChangeWatcher::clearSchedule();
        ExternalCachePurger::clearSchedules();
        MeasuredLcpTargetModule::deleteOption();
        self::cleanupOptions();
    }

    private static function cleanupOptions(): void
    {
        delete_option( 'beky_cachepilot_settings' );
        delete_site_option( 'beky_cachepilot_settings' );
        delete_option( 'beky_cachepilot_warm_last_run' );
        // Version_Lock record; left behind it would block reinstalling an older build.
        delete_option( 'beky_cachepilot_db_version' );
        delete_option( SettingsMigrator::VERSION_OPTION );
        delete_site_option( 'beky_cachepilot_db_version' );

        $legacy = LegacyBridge::settingsOptionName();
        delete_option( $legacy );
        delete_site_option( $legacy );
    }
}
