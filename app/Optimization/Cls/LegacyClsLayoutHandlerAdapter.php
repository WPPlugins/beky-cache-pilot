<?php

namespace Beky\CachePilot\Optimization\Cls;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Assets\AssetSettings;

/**
 * Adapts legacy detector + generator pairs to the handler interface.
 *
 * @internal
 */
final class LegacyClsLayoutHandlerAdapter implements ClsLayoutHandlerInterface
{
    private ClsLayoutDetectorInterface $detector;

    private ClsLayoutCssGeneratorInterface $generator;

    public function __construct(
        ClsLayoutDetectorInterface $detector,
        ClsLayoutCssGeneratorInterface $generator
    ) {
        $this->detector = $detector;
        $this->generator = $generator;
    }

    public function getBuilderId(): string
    {
        return $this->detector->getBuilderId();
    }

    public function isBuilderPresent( string $html ): bool
    {
        return $this->detector->hasBackgroundMedia( $html );
    }

    public function needsOptimization( string $html ): bool
    {
        return $this->detector->hasBackgroundMedia( $html );
    }

    public function buildCss( AssetSettings $settings ): string
    {
        return $this->generator->buildCss( $settings );
    }
}
