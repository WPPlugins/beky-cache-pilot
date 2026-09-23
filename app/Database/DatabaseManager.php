<?php

namespace Beky\CachePilot\Database;

defined( 'ABSPATH' ) || exit;

class DatabaseManager
{
    public function getOption( string $name, $default = null )
    {
        return get_option( $name, $default );
    }

    public function updateOption( string $name, $value ): bool
    {
        return update_option( $name, $value );
    }
}
