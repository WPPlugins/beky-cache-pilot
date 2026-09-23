<?php

namespace Beky\CachePilot\Optimization\Cls\Handlers;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Assets\AssetSettings;
use Beky\CachePilot\Optimization\Cls\ClsLayoutHandlerInterface;

/**
 * Base for page-builder handlers not yet implemented.
 */
abstract class AbstractStubHandler implements ClsLayoutHandlerInterface
{
    /** @var non-empty-string */
    private string $builderId;

    /** @var non-empty-string */
    private string $markupMarker;

    /**
     * @param non-empty-string $builderId
     * @param non-empty-string $markupMarker Substring that identifies builder frontend markup.
     */
    public function __construct( string $builderId, string $markupMarker )
    {
        $this->builderId = $builderId;
        $this->markupMarker = $markupMarker;
    }

    public function getBuilderId(): string
    {
        return $this->builderId;
    }

    public function isBuilderPresent( string $html ): bool
    {
        if ( '' === trim( $html ) ) {
            return false;
        }

        return false !== stripos( $html, $this->markupMarker );
    }

    public function needsOptimization( string $html ): bool
    {
        return false;
    }

    public function buildCss( AssetSettings $settings ): string
    {
        return '';
    }
}
