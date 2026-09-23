<?php

namespace Beky\CachePilot\Builders\Standard;

defined( 'ABSPATH' ) || exit;

/**
 * Coordinates compatibility for shortcode/page builders (WP Bakery, Beaver Builder, SiteOrigin).
 */
final class StandardBuilderCompatibility
{
    public function initialize(): void
    {
        $detector = new StandardBuilderDetector();
        if ( ! $detector->isAnyAvailable() ) {
            return;
        }

        ( new StandardBuilderSafeMode( $detector ) )->register();
        do_action( 'beky_cachepilot_standard_builder_layer_registered', $detector );
    }
}
