<?php

namespace Beky\CachePilot\Builders\Bricks;

defined( 'ABSPATH' ) || exit;

class BricksCompatibility
{
    public function initialize(): void
    {
        add_filter( 'beky_cachepilot_should_optimize', [ $this, 'shouldOptimize' ], 10, 2 );
    }

    public function shouldOptimize( bool $allowed, string $context ): bool
    {
        if ( class_exists( '\\Bricks\\App' ) ) {
            return false;
        }

        return $allowed;
    }
}
