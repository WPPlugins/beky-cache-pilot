<?php

namespace Beky\CachePilot\Optimization\Cls;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Assets\AssetSettings;

/**
 * Generates layout-stabilizing CSS for a page builder's background media.
 */
interface ClsLayoutCssGeneratorInterface
{
    /**
     * Builder identifier matching the paired detector.
     */
    public function getBuilderId(): string;

    /**
     * Lightweight CSS rules for reserving space before background media loads.
     */
    public function buildCss( AssetSettings $settings ): string;
}
