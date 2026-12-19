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

class Uninstaller
{
    public static function run(): void
    {
        // No capability check: uninstall.php only runs when WordPress defines
        // WP_UNINSTALL_PLUGIN for an authorised uninstall. A current_user_can()
        // check here made WP-CLI / scripted uninstalls (no current user) skip
        // all cleanup.
        CacheUninstallCleaner::purgeAll();
        ( new TransientCacheManager() )->clear();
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
        delete_site_option( 'beky_cachepilot_db_version' );

        $legacy = LegacyBridge::settingsOptionName();
        delete_option( $legacy );
        delete_site_option( $legacy );
    }
}
