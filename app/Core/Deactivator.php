<?php

namespace Beky\CachePilot\Core;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Cache\Asset\AssetChangeWatcher;
use Beky\CachePilot\Cache\Asset\WpContentBrowserHeaders;
use Beky\CachePilot\Cache\External\ExternalCachePurger;
use Beky\CachePilot\Cache\Asset\WpIncludesBrowserHeaders;
use Beky\CachePilot\Cache\Page\CacheScheduler;

class Deactivator
{
    public static function deactivate(): void
    {
        // No capability check: this only runs from WordPress's deactivation hook, which is
        // already authorised. A current_user_can() check made WP-CLI deactivation (no current
        // user) leave the cron events and .htaccess rules behind.
        CacheScheduler::clearSchedules();
        AssetChangeWatcher::clearSchedule();
        ExternalCachePurger::clearSchedules();
        ( new WpContentBrowserHeaders() )->removeHtaccess();
        ( new WpIncludesBrowserHeaders() )->removeHtaccess();
        flush_rewrite_rules();
    }
}
