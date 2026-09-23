<?php

namespace Beky\CachePilot\Traits;

defined( 'ABSPATH' ) || exit;

trait SingletonTrait
{
    private static ?self $instance = null;

    public static function instance( ...$args )
    {
        if ( null === static::$instance ) {
            static::$instance = new static( ...$args );
        }

        return static::$instance;
    }

    private function __clone()
    {
    }

    public function __wakeup()
    {
    }
}
