<?php

namespace Beky\CachePilot\Cache\Page;

/**
 * Full page cache debug: X-Beky-CachePilot-Cache header (WP_DEBUG) and HTML source hints for administrators.
 */
final class PageCacheDebug
{
    public const HEADER_NAME = 'X-Beky-CachePilot-Cache';

    public const REASON_HEADER_NAME = 'X-Beky-CachePilot-Cache-Reason';

    public const HEADER_CACHE_KEY = 'X-Beky-CachePilot-Cache-Key';

    public const HEADER_CACHE_FILE = 'X-Beky-CachePilot-Cache-File';

    public const HEADER_CACHE_EXISTS = 'X-Beky-CachePilot-Cache-Exists';

    public const HEADER_CACHE_FRESH = 'X-Beky-CachePilot-Cache-Fresh';

    public const HEADER_CAPTURE_STRATEGY = 'X-Beky-CachePilot-Capture-Strategy';

    public const STATUS_HIT = 'HIT';

    public const STATUS_MISS = 'MISS';

    public const STATUS_BYPASS = 'BYPASS';

    private string $commentStatus = '';

    private ?string $cacheFilePath = null;

    private ?string $bypassReason = null;

    /** Verbose bypass explanation for temporary HTML debug (WP_DEBUG). */
    private ?string $debugCondition = null;

    private bool $hitCandidate = false;

    /** Temporary HTML note when Elementor dynamic widgets require non-static delivery. */
    private ?string $elementorDynamicNote = null;

    private ?string $cacheKeyMd5 = null;

    private ?string $cacheLookupExists = null;

    private ?string $cacheLookupFresh = null;

    private ?string $cacheWriteSucceeded = null;

    private ?string $captureStrategyId = null;

    public function register(): void
    {
        add_filter( 'beky_cachepilot_output_html', [ $this, 'appendAdminHtmlComments' ], 100000, 1 );
    }

    /**
     * Front-end document requests that should carry cache debug metadata (includes logged-in visitors).
     */
    public function isFrontendRequestForDebug(): bool
    {
        if ( ! in_array( $this->getRequestMethod(), [ 'GET' ], true ) ) {
            return false;
        }

        if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
            return false;
        }

        if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
            return false;
        }

        if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
            return false;
        }

        if ( defined( 'WP_CLI' ) && WP_CLI ) {
            return false;
        }

        if ( function_exists( 'wp_installing' ) && wp_installing() ) {
            return false;
        }

        if ( is_feed() || is_trackback() || is_robots() || is_embed() ) {
            return false;
        }

        return (bool) apply_filters( 'beky_cachepilot_page_cache_debug_is_frontend_request', true, $this );
    }

    public function resetForRequest(): void
    {
        $this->commentStatus = '';
        $this->cacheFilePath = null;
        $this->bypassReason = null;
        $this->debugCondition = null;
        $this->elementorDynamicNote = null;
        $this->hitCandidate = false;
        $this->cacheKeyMd5 = null;
        $this->cacheLookupExists = null;
        $this->cacheLookupFresh = null;
        $this->cacheWriteSucceeded = null;
        $this->captureStrategyId = null;
    }

    public function setCaptureStrategy( string $strategyId ): void
    {
        $strategyId = trim( $strategyId );
        $this->captureStrategyId = '' !== $strategyId ? $strategyId : null;
    }

    public function setElementorDynamicNote( ?string $note ): void
    {
        $this->elementorDynamicNote = ( null !== $note && '' !== $note ) ? $note : null;
    }

    /**
     * @param 'yes'|'no' $exists
     * @param 'yes'|'no'|'n/a' $fresh
     */
    public function setStorageLookupDiagnostics( string $keyMd5, ?string $resolvedPath, string $exists, string $fresh ): void
    {
        $this->cacheKeyMd5 = $keyMd5;
        $this->cacheFilePath = $resolvedPath;
        $this->cacheLookupExists = $exists;
        $this->cacheLookupFresh = $fresh;
    }

    public function setStorageWriteResult( ?string $resolvedPath, bool $succeeded ): void
    {
        $this->cacheWriteSucceeded = $succeeded ? 'yes' : 'no';
        if ( null !== $resolvedPath && '' !== $resolvedPath ) {
            $this->cacheFilePath = $resolvedPath;
        }
    }

    public function emitStorageDiagnosticHeaders(): void
    {
        if ( ! $this->shouldEmitDebugHeaders() || ! $this->isFrontendRequestForDebug() ) {
            return;
        }

        if ( null === $this->cacheKeyMd5 || '' === $this->cacheKeyMd5 ) {
            return;
        }

        $this->sendHeader( self::HEADER_CACHE_KEY, $this->cacheKeyMd5 );

        $file = ( null !== $this->cacheFilePath && '' !== $this->cacheFilePath ) ? $this->cacheFilePath : '(none)';
        $this->sendHeader( self::HEADER_CACHE_FILE, $file );

        $ex = null !== $this->cacheLookupExists ? $this->cacheLookupExists : 'n/a';
        $this->sendHeader( self::HEADER_CACHE_EXISTS, $ex );

        $fr = null !== $this->cacheLookupFresh ? $this->cacheLookupFresh : 'n/a';
        $this->sendHeader( self::HEADER_CACHE_FRESH, $fr );

        if ( null !== $this->captureStrategyId && '' !== $this->captureStrategyId ) {
            $this->sendHeader( self::HEADER_CAPTURE_STRATEGY, $this->captureStrategyId );
        }
    }

    public function isHitCandidate(): bool
    {
        return $this->hitCandidate;
    }

    /**
     * Early classification: BYPASS, MISS, or pending HIT (header deferred until cache is actually served).
     *
     * @param string|null $bypassReason Short code for {@see PageCacheDebug::REASON_HEADER_NAME}.
     * @param string|null $debugCondition Verbose text for temporary HTML debug when {@see WP_DEBUG} is on.
     */
    public function applyEarlyState( string $status, ?string $cacheFilePath, bool $hitCandidate, ?string $bypassReason = null, ?string $debugCondition = null ): void
    {
        $this->hitCandidate = $hitCandidate;
        $this->cacheFilePath = $cacheFilePath;
        $this->bypassReason = self::STATUS_BYPASS === $status ? $bypassReason : null;
        $this->debugCondition = self::STATUS_BYPASS === $status
            ? ( null !== $debugCondition && '' !== $debugCondition ? $debugCondition : $bypassReason )
            : null;

        if ( self::STATUS_BYPASS === $status || self::STATUS_MISS === $status ) {
            $this->commentStatus = $status;
        } else {
            $this->commentStatus = '';
        }

        if ( ! $this->shouldEmitDebugHeaders() || ! $this->isFrontendRequestForDebug() ) {
            return;
        }

        if ( $hitCandidate ) {
            return;
        }

        if ( '' !== $status ) {
            $this->sendHeader( self::HEADER_NAME, $status );
        }

        if ( self::STATUS_BYPASS === $status && null !== $this->bypassReason && '' !== $this->bypassReason ) {
            $this->sendHeader( self::REASON_HEADER_NAME, $this->bypassReason );
        }
    }

    public function confirmServedHit( string $absoluteCacheFilePath ): void
    {
        $this->commentStatus = self::STATUS_HIT;
        $this->cacheFilePath = $absoluteCacheFilePath;
        $this->hitCandidate = false;
        $this->bypassReason = null;
        $this->debugCondition = null;
        $this->elementorDynamicNote = null;
        $this->cacheLookupExists = 'yes';
        $this->cacheLookupFresh = 'yes';
        $this->cacheWriteSucceeded = null;

        if ( ! $this->shouldEmitDebugHeaders() || ! $this->isFrontendRequestForDebug() ) {
            return;
        }

        $this->sendHeader( self::HEADER_NAME, self::STATUS_HIT );
        $this->emitStorageDiagnosticHeaders();
    }

    /**
     * Cached file looked valid at routing time but could not be served (empty payload, I/O race, etc.).
     */
    public function abortHitCandidateAsMiss( ?string $expectedCacheFilePath ): void
    {
        $this->hitCandidate = false;
        $this->commentStatus = self::STATUS_MISS;
        $this->cacheFilePath = $expectedCacheFilePath;
        $this->bypassReason = null;
        $this->debugCondition = null;
        $this->elementorDynamicNote = null;

        if ( ! $this->shouldEmitDebugHeaders() || ! $this->isFrontendRequestForDebug() ) {
            return;
        }

        $this->sendHeader( self::HEADER_NAME, self::STATUS_MISS );
        $this->emitStorageDiagnosticHeaders();
    }

    /**
     * @param mixed $html
     */
    public function appendAdminHtmlComments( $html ): string
    {
        if ( ! is_string( $html ) || '' === trim( $html ) ) {
            return (string) $html;
        }

        $suffix = '';
        if ( $this->shouldEmitDebugHeaders() && null !== $this->debugCondition && '' !== $this->debugCondition ) {
            $suffix .= "\n<!-- Beky Cache Pilot Debug Condition: " . esc_html( $this->debugCondition ) . " -->\n";
        }

        if ( $this->shouldEmitDebugHeaders() && null !== $this->elementorDynamicNote && '' !== $this->elementorDynamicNote ) {
            $suffix .= "\n<!-- Beky Cache Pilot Elementor Dynamic Widget Detected: " . esc_html( $this->elementorDynamicNote ) . " -->\n";
        }

        if ( $this->shouldEmitDebugHeaders() && null !== $this->cacheKeyMd5 && '' !== $this->cacheKeyMd5 ) {
            $suffix .= "\n<!-- Beky Cache Pilot Cache Key: " . esc_html( $this->cacheKeyMd5 ) . " -->\n";
        }

        if ( $this->shouldEmitDebugHeaders() && null !== $this->cacheLookupExists ) {
            $suffix .= '<!-- Beky Cache Pilot Cache Exists: ' . esc_html( $this->cacheLookupExists ) . " -->\n";
        }

        if ( $this->shouldEmitDebugHeaders() && null !== $this->cacheLookupFresh && 'n/a' !== $this->cacheLookupFresh ) {
            $suffix .= '<!-- Beky Cache Pilot Cache Fresh: ' . esc_html( $this->cacheLookupFresh ) . " -->\n";
        }

        if ( $this->shouldEmitDebugHeaders() && null !== $this->cacheWriteSucceeded ) {
            $suffix .= '<!-- Beky Cache Pilot Cache Saved: ' . esc_html( $this->cacheWriteSucceeded ) . " -->\n";
        }

        if ( ! $this->isFrontendRequestForDebug() || ! current_user_can( 'manage_options' ) ) {
            return $html . $suffix;
        }

        if ( '' === $this->commentStatus ) {
            return $html . $suffix;
        }

        $comments = "\n<!-- Beky Cache Pilot Cache: " . esc_html( $this->commentStatus ) . " -->\n";
        if ( null !== $this->bypassReason && '' !== $this->bypassReason ) {
            $comments .= '<!-- Beky Cache Pilot Cache Reason: ' . esc_html( $this->bypassReason ) . " -->\n";
        }
        if ( null !== $this->cacheFilePath && '' !== $this->cacheFilePath ) {
            $comments .= '<!-- Beky Cache Pilot Cache File: ' . esc_html( $this->cacheFilePath ) . " -->\n";
        }

        return $html . $comments . $suffix;
    }

    private function shouldEmitDebugHeaders(): bool
    {
        if ( defined( 'BEKY_CACHEPILOT_CACHE_DEBUG_HEADERS' ) && BEKY_CACHEPILOT_CACHE_DEBUG_HEADERS ) {
            return true;
        }

        $default = defined( 'WP_DEBUG' ) && WP_DEBUG;

        return (bool) apply_filters( 'beky_cachepilot_emit_cache_debug_headers', $default );
    }

    private function sendHeader( string $name, string $value ): void
    {
        if ( headers_sent() ) {
            return;
        }

        header( $name . ': ' . $value );
    }

    private function getRequestMethod(): string
    {
        if ( ! isset( $_SERVER['REQUEST_METHOD'] ) ) {
            return 'GET';
        }

        return strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) );
    }
}
