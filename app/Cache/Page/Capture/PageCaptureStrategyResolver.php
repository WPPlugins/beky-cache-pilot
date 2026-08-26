<?php

namespace Beky\CachePilot\Cache\Page\Capture;

use Beky\CachePilot\Builders\Elementor\ElementorDetector;
use Beky\CachePilot\Builders\Standard\StandardBuilderDetector;

final class PageCaptureStrategyResolver
{
    private ElementorDetector $elementorDetector;

    private StandardBuilderDetector $standardBuilderDetector;

    private DefaultPageCaptureStrategy $defaultStrategy;

    private WpBakeryPageCaptureStrategy $wpBakeryStrategy;

    public function __construct(
        ?ElementorDetector $elementorDetector = null,
        ?StandardBuilderDetector $standardBuilderDetector = null
    ) {
        $this->elementorDetector = $elementorDetector ?? new ElementorDetector();
        $this->standardBuilderDetector = $standardBuilderDetector ?? new StandardBuilderDetector();
        $this->defaultStrategy = new DefaultPageCaptureStrategy();
        $this->wpBakeryStrategy = new WpBakeryPageCaptureStrategy();
    }

    public function resolveForCurrentRequest(): PageCaptureStrategyInterface
    {
        $postId = $this->standardBuilderDetector->resolveFrontendContentPostId();

        $filtered = apply_filters( 'beky_cachepilot_page_capture_strategy', null, $postId, $this );
        if ( $filtered instanceof PageCaptureStrategyInterface ) {
            return $filtered;
        }

        if ( $postId >= 1 && $this->shouldUseWpBakeryCapture( $postId ) ) {
            return $this->wpBakeryStrategy;
        }

        return $this->defaultStrategy;
    }

    private function shouldUseWpBakeryCapture( int $postId ): bool
    {
        if ( ! $this->standardBuilderDetector->isWpBakeryAvailable() ) {
            return false;
        }

        if ( $this->standardBuilderDetector->isWpBakeryEditorRequest() ) {
            return false;
        }

        if ( $this->elementorDetector->isAvailable()
            && $this->elementorDetector->isBuiltWithElementor( $postId ) ) {
            return false;
        }

        return $this->standardBuilderDetector->isBuiltWithWpBakery( $postId );
    }
}
