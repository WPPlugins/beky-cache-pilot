<?php

namespace Beky\CachePilot\Core;

use Beky\CachePilot\Cache\Page\CacheScheduler;

class Deactivator
{
    public static function deactivate(): void
    {
        if ( ! current_user_can( 'activate_plugins' ) ) {
            return;
        }

        CacheScheduler::clearSchedules();
        flush_rewrite_rules();
    }
}
