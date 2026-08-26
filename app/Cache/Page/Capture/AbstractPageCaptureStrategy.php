<?php

namespace Beky\CachePilot\Cache\Page\Capture;

use Beky\CachePilot\Cache\Page\PageCacheHeadMerger;
use Beky\CachePilot\Cache\Page\PageCacheHtmlInspector;
use Beky\CachePilot\Cache\Page\PageCacheSmartSliderHeadReplenisher;

abstract class AbstractPageCaptureStrategy implements PageCaptureStrategyInterface
{
    protected function drainActiveBuffer( PageCaptureState $state ): string
    {
        $html = $this->drainBufferFromFloor( $state );

        if ( '' === trim( $html ) && '' !== trim( $state->accumulator ) ) {
            $html = $state->accumulator;
        }

        return $html;
    }

    /**
     * Prefer the chunk accumulator body; merge head assets from shutdown remainders only.
     */
    protected function finalizeChunkHandlerCapture( PageCaptureState $state ): string
    {
        if ( ! $state->usesChunkHandler ) {
            return PageCacheSmartSliderHeadReplenisher::replenish( $this->drainActiveBuffer( $state ) );
        }

        $html     = $state->accumulator;
        $captures = [];

        if ( '' !== trim( $html ) ) {
            $captures[] = $html;
        }

        if ( $state->captureBufferFloor > 0 && ob_get_level() >= $state->captureBufferFloor ) {
            $remainder = $this->drainBufferFromFloor( $state );
            if ( '' !== trim( $remainder ) && ! $this->htmlAlreadyContainsSuffix( $html, $remainder ) ) {
                if ( $this->isLikelyCompleteHtmlDocument( $html ) && $this->isLikelyCompleteHtmlDocument( $remainder ) ) {
                    $captures[] = $remainder;
                } else {
                    $html .= $remainder;
                }
            }
        }

        if ( '' === trim( $html ) && [] !== $captures ) {
            $html = $captures[0];
        }

        foreach ( $captures as $capture ) {
            if ( $capture === $html ) {
                continue;
            }

            $html = PageCacheSmartSliderHeadReplenisher::mergeFromAlternateCapture( $html, $capture );
            $html = PageCacheHeadMerger::mergeIntoPrimary( $html, $capture );
        }

        return PageCacheSmartSliderHeadReplenisher::replenish( $html );
    }

    protected function drainBufferFromFloor( PageCaptureState $state ): string
    {
        $html = '';

        if ( $state->captureBufferFloor > 0 && ob_get_level() >= $state->captureBufferFloor ) {
            while ( ob_get_level() >= $state->captureBufferFloor ) {
                $chunk = ob_get_clean();
                if ( false === $chunk ) {
                    break;
                }
                $html = $chunk . $html;
            }
        }

        return $html;
    }

    protected function htmlAlreadyContainsSuffix( string $html, string $suffix ): bool
    {
        if ( '' === trim( $suffix ) ) {
            return true;
        }

        $html   = rtrim( $html );
        $suffix = rtrim( $suffix );

        if ( '' === $suffix || $suffix === substr( $html, -strlen( $suffix ) ) ) {
            return true;
        }

        if ( strlen( $suffix ) > 128 && false !== strpos( $html, $suffix ) ) {
            return true;
        }

        return false;
    }

    protected function isLikelyCompleteHtmlDocument( string $html ): bool
    {
        return PageCacheHtmlInspector::isLikelyCompleteHtmlDocument( $html );
    }

    protected function standardObFlags(): int
    {
        return \PHP_OUTPUT_HANDLER_CLEANABLE | \PHP_OUTPUT_HANDLER_FLUSHABLE | \PHP_OUTPUT_HANDLER_REMOVABLE;
    }
}
