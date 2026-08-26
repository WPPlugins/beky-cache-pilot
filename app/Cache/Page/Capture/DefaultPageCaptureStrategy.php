<?php

namespace Beky\CachePilot\Cache\Page\Capture;

/**
 * Standard output capture for Elementor, classic/block themes, Beaver Builder, and other builders
 * that work with WordPress' normal shutdown buffer drain.
 */
final class DefaultPageCaptureStrategy extends AbstractPageCaptureStrategy
{
    public function getId(): string
    {
        return 'default';
    }

    public function usesEarlyBufferHook(): bool
    {
        return false;
    }

    public function startCapture( PageCaptureState $state ): void
    {
        $state->accumulator = '';
        $state->outputDelivered = false;
        $state->usesChunkHandler = false;

        ob_start( null, 0, $this->standardObFlags() );
        $state->bufferStarted = true;
        $state->captureBufferFloor = ob_get_level();
    }

    public function finalizeCapture( PageCaptureState $state ): CaptureFinalizeResult
    {
        if ( ! $state->bufferStarted ) {
            return CaptureFinalizeResult::empty( 'buffer_not_started', '' );
        }

        if ( ob_get_level() < $state->captureBufferFloor ) {
            if ( headers_sent() ) {
                return CaptureFinalizeResult::empty(
                    'output_buffer_stack_changed',
                    'ob_get_level=' . ob_get_level() . ' expected>=' . $state->captureBufferFloor
                    . ' | headers_sent=yes | strategy=default'
                );
            }

            return CaptureFinalizeResult::empty(
                'output_buffer_stack_changed',
                'ob_get_level=' . ob_get_level() . ' expected>=' . $state->captureBufferFloor
                . ' | headers_sent=no | strategy=default'
            );
        }

        $html = $this->drainActiveBuffer( $state );

        if ( '' === trim( $html ) ) {
            return CaptureFinalizeResult::empty(
                'empty_html_after_buffer_drain',
                'len=' . strlen( $html ) . ' | strategy=default | ob_level=' . ob_get_level()
            );
        }

        return new CaptureFinalizeResult( $html, ! headers_sent() );
    }
}
