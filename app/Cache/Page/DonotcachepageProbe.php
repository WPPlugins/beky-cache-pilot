<?php

namespace Beky\CachePilot\Cache\Page;

defined( 'ABSPATH' ) || exit;

/**
 * Best-effort context when {@see DONOTCACHEPAGE} is evaluated (PHP cannot attribute constant definition to a caller after the fact).
 */
final class DonotcachepageProbe
{
    public static function getHint(): string
    {
        if ( ! defined( 'DONOTCACHEPAGE' ) ) {
            return 'DONOTCACHEPAGE undefined';
        }

        $val = constant( 'DONOTCACHEPAGE' );
        if ( ! $val ) {
            return 'DONOTCACHEPAGE=false';
        }

        if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
            return 'DONOTCACHEPAGE=true';
        }

        return 'DONOTCACHEPAGE=true | debug=enabled';
    }
}
