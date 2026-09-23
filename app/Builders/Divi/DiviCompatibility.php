<?php

namespace Beky\CachePilot\Builders\Divi;

defined( 'ABSPATH' ) || exit;

class DiviCompatibility
{
    public function initialize(): void
    {
        add_filter( 'beky_cachepilot_should_optimize', [ $this, 'shouldOptimize' ], 10, 2 );
    }

    public function shouldOptimize( bool $allowed, string $context ): bool
    {
        if ( function_exists( 'et_core_page_resource_paths' ) ) {
            return false;
        }

        return $allowed;
    }
}
