<?php

namespace Beky\CachePilot\Optimization\Cls;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Assets\AssetSettings;

/**
 * Page-builder handler for layout-stability (CLS) optimizations.
 *
 * Each handler detects its builder in frontend HTML, determines whether
 * optimization is required for the current page, and returns CSS to inject.
 */
interface ClsLayoutHandlerInterface
{
    /**
     * Builder identifier (e.g. elementor, divi, bricks).
     */
    public function getBuilderId(): string;

    /**
     * Whether the HTML contains this builder's frontend markup.
     */
    public function isBuilderPresent( string $html ): bool;

    /**
     * Whether this page needs layout-stability CSS from this handler.
     */
    public function needsOptimization( string $html ): bool;

    /**
     * Lightweight CSS rules for reserving space before dynamic layout loads.
     */
    public function buildCss( AssetSettings $settings ): string;
}
