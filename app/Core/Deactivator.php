<?php

namespace Beky\CachePilot\Core;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Cache\Asset\WpContentBrowserHeaders;
use Beky\CachePilot\Cache\Asset\WpIncludesBrowserHeaders;
use Beky\CachePilot\Cache\Page\CacheScheduler;

class Deactivator
{
    public static function deactivate(): void
    {
        if ( ! current_user_can( 'activate_plugins' ) ) {
            return;
        }

        CacheScheduler::clearSchedules();
        ( new WpContentBrowserHeaders() )->removeHtaccess();
        ( new WpIncludesBrowserHeaders() )->removeHtaccess();
        flush_rewrite_rules();
    }
}
