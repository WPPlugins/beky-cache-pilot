<?php

namespace Beky\CachePilot\Database;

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
