<?php

namespace Beky\CachePilot\Optimization\Cls;

defined( 'ABSPATH' ) || exit;

/**
 * Detects page-builder background media markup in frontend HTML.
 */
interface ClsLayoutDetectorInterface
{
    /**
     * Builder identifier (e.g. elementor, divi, bricks).
     */
    public function getBuilderId(): string;

    /**
     * Whether the HTML contains background media containers for this builder.
     */
    public function hasBackgroundMedia( string $html ): bool;
}
