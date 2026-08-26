<?php

namespace Beky\CachePilot\Cache\Page\Capture;

/**
 * WP Bakery flushes nested buffers before shutdown. Accumulate every chunk while
 * passing output through so Smart Slider 3 can inject head assets normally.
 */
final class WpBakeryPageCaptureStrategy extends AbstractPageCaptureStrategy
{
    private PageCaptureState $state;

    public function getId(): string
    {
        return 'wp_bakery';
    }

    public function usesEarlyBufferHook(): bool
    {
        return true;
    }

    public function startCapture( PageCaptureState $state ): void
    {
        $this->state = $state;
        $state->accumulator = '';
        $state->outputDelivered = false;
        $state->usesChunkHandler = true;

        $handler = [ $this, 'handleCaptureChunk' ];
        if ( defined( 'PHP_OUTPUT_HANDLER_STRICT' ) ) {
            ob_start( $handler, 0, \PHP_OUTPUT_HANDLER_STRICT );
        } else {
            ob_start( $handler, 0, $this->standardObFlags() );
        }

        $state->bufferStarted = true;
        $state->captureBufferFloor = ob_get_level();
    }

    /**
     * @param string $buffer
     * @param int    $phase
     */
    public function handleCaptureChunk( $buffer, $phase ): string
    {
        if ( is_string( $buffer ) && '' !== $buffer ) {
            $final = defined( 'PHP_OUTPUT_HANDLER_FINAL' ) ? ( $phase & \PHP_OUTPUT_HANDLER_FINAL ) : false;
            if ( ! ( $final && ( '' === $buffer || $buffer === substr( $this->state->accumulator, -strlen( $buffer ) ) ) ) ) {
                $this->state->accumulator .= $buffer;
            }
        }

        // Passthrough keeps Smart Slider output-buffer injection working; cache uses the accumulator.
        return is_string( $buffer ) ? $buffer : '';
    }

    public function finalizeCapture( PageCaptureState $state ): CaptureFinalizeResult
    {
        if ( ! $state->bufferStarted ) {
            return CaptureFinalizeResult::empty( 'buffer_not_started', '' );
        }

        $html = $this->finalizeChunkHandlerCapture( $state );

        if ( '' === trim( $html ) ) {
            return CaptureFinalizeResult::empty(
                'empty_html_after_buffer_drain',
                'len=' . strlen( $html )
                . ' | accumulator=' . strlen( $state->accumulator )
                . ' | strategy=wp_bakery | ob_level=' . ob_get_level()
            );
        }

        if ( ! $this->isLikelyCompleteHtmlDocument( $html ) ) {
            return CaptureFinalizeResult::empty(
                'incomplete_html_document',
                'len=' . strlen( $html )
                . ' | accumulator=' . strlen( $state->accumulator )
                . ' | strategy=wp_bakery'
            );
        }

        $shouldEcho = ! headers_sent();

        return new CaptureFinalizeResult( $html, $shouldEcho );
    }
}
