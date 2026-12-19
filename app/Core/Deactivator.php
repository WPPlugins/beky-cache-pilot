<?php

namespace Beky\CachePilot\Core;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Cache\Asset\AssetChangeWatcher;
use Beky\CachePilot\Cache\EarlyServe\EarlyServeManager;
use Beky\CachePilot\Cache\Asset\WpContentBrowserHeaders;
use Beky\CachePilot\Cache\External\ExternalCachePurger;
use Beky\CachePilot\Cache\Asset\WpIncludesBrowserHeaders;
use Beky\CachePilot\Cache\Page\CacheScheduler;

class Deactivator
{
    /**
     * @param bool $networkWide True when deactivated for a whole network.
     */
    public static function deactivate( $networkWide = false ): void
    {
        // No capability check: this only runs from WordPress's deactivation hook, which is
        // already authorised. A current_user_can() check made WP-CLI deactivation (no current
        // user) leave the cron events and .htaccess rules behind.
        CacheScheduler::clearSchedules();
        if ( $networkWide ) {
            // No site may keep serving cached pages once the plugin is off network-wide.
            EarlyServeManager::disableEverywhere();
        } else {
            EarlyServeManager::disableForSite();
        }
        AssetChangeWatcher::clearSchedule();
        \Beky\CachePilot\Tools\DatabaseCleaner::clearSchedule();
        ExternalCachePurger::clearSchedules();
        ( new WpContentBrowserHeaders() )->removeHtaccess();
        ( new WpIncludesBrowserHeaders() )->removeHtaccess();
        flush_rewrite_rules();
    }
}
