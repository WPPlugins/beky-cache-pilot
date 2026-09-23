<?php

namespace Beky\CachePilot\Builders\Elementor;

defined( 'ABSPATH' ) || exit;

/**
 * Coordinates Elementor-specific compatibility (detection, safe mode, light optimizer, dynamic scan).
 */
class ElementorCompatibility
{
    public function initialize(): void
    {
        $detector = new ElementorDetector();
        if ( ! $detector->isAvailable() ) {
            return;
        }

        $scanner = new ElementorDynamicContentScanner( $detector );
        $scanner->register();

        ( new ElementorSafeMode( $detector, $scanner ) )->register();
        ( new ElementorOptimizer( $detector ) )->register();

        do_action( 'beky_cachepilot_elementor_layer_registered', $detector, $scanner );
    }
}
