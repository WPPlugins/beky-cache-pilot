<?php

namespace Beky\CachePilot\Cache\Page;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Cache\Asset\AssetCacheManager;
use Beky\CachePilot\Cache\Page\Capture\PageCaptureState;
use Beky\CachePilot\Cache\Page\Capture\PageCaptureStrategyInterface;
use Beky\CachePilot\Cache\Page\Capture\PageCaptureStrategyResolver;
use Beky\CachePilot\Contracts\PageBuilderCachePolicyInterface;
use Beky\CachePilot\Cache\Stats\HitStats;
use Beky\CachePilot\Helpers\DebugLog;
use Beky\CachePilot\Helpers\Filesystem;

class CacheManager
{
    /**
     * Run after Smart Slider closes its buffer (shutdown -1000) and before
     * WordPress {@see wp_ob_end_flush_all()} (priority 1).
     */
    private const SHUTDOWN_CAPTURE_PRIORITY = 0;

    /** Classify bypass / MISS / HIT before any output buffer starts. */
    private const CACHE_DEBUG_EARLY_PRIORITY = -999999;

    /** Serve a stored page before any capture output buffer is opened. */
    private const CACHE_SERVE_PRIORITY = -999997;

    /** Start before theme/builder buffers so WP Bakery output stays inside our stack. */
    private const CAPTURE_BUFFER_EARLY_PRIORITY = -999998;

    private const CAPTURE_BUFFER_DEFAULT_PRIORITY = 0;

    private CacheConfig $config;

    private CacheBypass $bypass;

    private CacheWriter $writer;

    private PageCacheDebug $pageCacheDebug;

    private PageCaptureStrategyResolver $captureStrategyResolver;

    private PageCaptureState $captureState;

    private ?PageCaptureStrategyInterface $activeCaptureStrategy = null;

    private string $pluginBasePath;

    private ?AssetCacheManager $assetCacheManager;

    private bool $purging = false;

    private bool $statusHeaderSent = false;

    private bool $purgingDeep = false;

    public function __construct(
        string $pluginBasePath,
        ?CacheConfig $config = null,
        ?PageBuilderCachePolicyInterface $builderCachePolicy = null,
        ?AssetCacheManager $assetCacheManager = null
    ) {
        $this->pluginBasePath = trailingslashit( wp_normalize_path( $pluginBasePath ) );
        $this->config = $config ?? new CacheConfig();
        $this->bypass = new CacheBypass( $this->config, $builderCachePolicy );
        $location = CacheStorage::resolveHtmlCacheLocation( $this->pluginBasePath );
        $this->writer = new CacheWriter( $location['root'] );
        $settings = $this->config->getSettings();
        $this->writer->setPrecompress( ! array_key_exists( 'page_cache_gzip', $settings ) || ! empty( $settings['page_cache_gzip'] ) );
        $this->pageCacheDebug = new PageCacheDebug();
        $this->captureStrategyResolver = new PageCaptureStrategyResolver();
        $this->captureState = new PageCaptureState();
        $this->assetCacheManager = $assetCacheManager;
    }

    public function getConfig(): CacheConfig
    {
        return $this->config;
    }

    public function getWriter(): CacheWriter
    {
        return $this->writer;
    }

    public function register(): void
    {
        add_action( 'template_redirect', [ $this, 'resolvePageCacheDebugEarly' ], self::CACHE_DEBUG_EARLY_PRIORITY );
        add_action( 'template_redirect', [ $this, 'maybeServeCachedPage' ], self::CACHE_SERVE_PRIORITY );
        add_action( 'template_redirect', [ $this, 'startOutputBufferEarly' ], self::CAPTURE_BUFFER_EARLY_PRIORITY );
        add_action( 'template_redirect', [ $this, 'startOutputBuffer' ], self::CAPTURE_BUFFER_DEFAULT_PRIORITY );
        add_action( 'shutdown', [ $this, 'finalizeOutputBuffer' ], self::SHUTDOWN_CAPTURE_PRIORITY );
        $this->pageCacheDebug->register();
    }

    public function resolvePageCacheDebugEarly(): void
    {
        $this->pageCacheDebug->resetForRequest();

        if ( ! $this->pageCacheDebug->isFrontendRequestForDebug() ) {
            return;
        }

        $enabled = $this->config->isEnabled();
        $storageReady = $this->writer->isStorageReady();
        $bypass = $this->bypass->shouldBypass();
        $this->pageCacheDebug->setElementorDynamicNote( $this->bypass->getElementorDynamicHtmlNote() );

        $isMobile = wp_is_mobile();
        $probe = $this->getCacheStorageProbe( $isMobile );

        if ( ! $enabled || ! $storageReady || $bypass || ! $this->shouldServeCachedPageToCurrentVisitor() ) {
            $reason = 'unknown';
            $debugDetail = '';
            if ( ! $enabled ) {
                $reason = $this->bypass->getBypassReason() ?? CacheBypass::REASON_CACHE_DISABLED;
                $debugDetail = $this->bypass->getBypassDebugDetail();
            } elseif ( ! $this->shouldServeCachedPageToCurrentVisitor() ) {
                $reason = 'logged_in_live_render';
                $debugDetail = 'logged_in_live_render | filter beky_cachepilot_full_page_cache_skip_hit_when_logged_in is true';
            } elseif ( ! $storageReady ) {
                $reason = 'storage_not_ready';
                $root = $this->writer->getCacheRoot();
                $writable = ( is_dir( $root ) && Filesystem::isWritable( $root ) ) ? 'yes' : 'no';
                $debugDetail = 'storage_not_ready | cache_root=' . $root . ' | writable=' . $writable;
                DebugLog::write( 'Bypass triggered by: ' . $debugDetail );
            } elseif ( $bypass ) {
                $reason = $this->bypass->getBypassReason() ?? CacheBypass::REASON_UNKNOWN;
                $debugDetail = $this->bypass->getBypassDebugDetail();
            }

            $this->pageCacheDebug->setStorageLookupDiagnostics( $probe['key'], $probe['path'], $probe['exists'], $probe['fresh'] );
            $this->pageCacheDebug->applyEarlyState( PageCacheDebug::STATUS_BYPASS, $probe['path'], false, $reason, $debugDetail );
            $this->pageCacheDebug->emitStorageDiagnosticHeaders();

            return;
        }

        if ( ! $this->exists( null, $isMobile ) ) {
            $this->notePlannedCaptureStrategyForDebug();
            $this->pageCacheDebug->setStorageLookupDiagnostics( $probe['key'], $probe['path'], $probe['exists'], $probe['fresh'] );
            $this->pageCacheDebug->applyEarlyState( PageCacheDebug::STATUS_MISS, $probe['path'], false, null, null );
            $this->pageCacheDebug->emitStorageDiagnosticHeaders();
            $this->logCacheLookupDiagnostics( 'MISS', $probe );

            return;
        }

        $this->pageCacheDebug->setStorageLookupDiagnostics( $probe['key'], $probe['path'], 'yes', 'yes' );
        $this->pageCacheDebug->applyEarlyState( '', $probe['path'], true, null, null );
        $this->pageCacheDebug->emitStorageDiagnosticHeaders();
    }

    public function maybeServeCachedPage(): void
    {
        if ( ! $this->config->isEnabled() ) {
            return;
        }

        if ( $this->bypass->shouldBypass() ) {
            $this->sendStatusHeader( 'BYPASS' );

            return;
        }

        if ( ! $this->writer->isStorageReady() ) {
            return;
        }

        if ( ! $this->shouldServeCachedPageToCurrentVisitor() ) {
            $this->sendStatusHeader( 'BYPASS' );

            return;
        }

        $isMobile = wp_is_mobile();
        $served = $this->resolveServeCacheFile( $isMobile );
        if ( null === $served ) {
            if ( $this->pageCacheDebug->isHitCandidate() ) {
                $probe = $this->getCacheStorageProbe( $isMobile );
                $this->pageCacheDebug->setStorageLookupDiagnostics( $probe['key'], $probe['path'], $probe['exists'], $probe['fresh'] );
                $fallbackPath = $probe['path'];
                $this->pageCacheDebug->abortHitCandidateAsMiss( $fallbackPath );
                $this->logCacheLookupDiagnostics( 'abort_hit_candidate', $probe );
            }

            return;
        }

        $key = $served['key'];
        $path = $served['path'];
        $html = $served['html'];

        if ( ! headers_sent() ) {
            status_header( 200 );
            $charset = get_bloginfo( 'charset' );
            if ( ! is_string( $charset ) || '' === $charset ) {
                $charset = 'UTF-8';
            }
            header( 'Content-Type: text/html; charset=' . $charset );
        }
        $this->sendStatusHeader( 'HIT' );
        HitStats::record( 'hit' );

        $this->pageCacheDebug->setStorageLookupDiagnostics( $key, $path, 'yes', 'yes' );
        DebugLog::write( 'Cache HIT: key=' . $key . ' file=' . $path );
        $this->pageCacheDebug->confirmServedHit( $path );

        if ( ! defined( 'BEKY_CACHEPILOT_SERVING_PAGE_CACHE' ) ) {
            define( 'BEKY_CACHEPILOT_SERVING_PAGE_CACHE', true );
        }

        $this->maybeSendTtfbLinkPreloadHeader( $html );

        $html = CachedHtmlPersonalization::enrichForLoggedInResponse( $html );
        $html = (string) apply_filters( 'beky_cachepilot_output_html', $html );

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Full HTML document served from cache.
        echo $html;
        exit;
    }

    public function startOutputBufferEarly(): void
    {
        if ( $this->captureState->bufferStarted || ! $this->shouldCaptureResponse() ) {
            return;
        }

        $strategy = $this->captureStrategyResolver->resolveForCurrentRequest();
        if ( ! $strategy->usesEarlyBufferHook() ) {
            return;
        }

        $this->beginCaptureWithStrategy( $strategy );
    }

    public function startOutputBuffer(): void
    {
        if ( $this->captureState->bufferStarted || ! $this->shouldCaptureResponse() ) {
            return;
        }

        $strategy = $this->captureStrategyResolver->resolveForCurrentRequest();
        if ( $strategy->usesEarlyBufferHook() ) {
            return;
        }

        $this->beginCaptureWithStrategy( $strategy );
    }

    private function beginCaptureWithStrategy( PageCaptureStrategyInterface $strategy ): void
    {
        $this->sendStatusHeader( 'MISS' );
        HitStats::record( 'miss' );
        $this->activeCaptureStrategy = $strategy;
        $this->pageCacheDebug->setCaptureStrategy( $strategy->getId() );
        $strategy->startCapture( $this->captureState );
        $this->captureStartedAt = microtime( true );
        $this->foreignOuterBuffers = \Beky\CachePilot\Helpers\OutputBuffers::foreignBelow( $this->captureState->captureBufferFloor );
    }

    private float $captureStartedAt = 0.0;

    /** @var string[] Other code's output buffers wrapped around this capture. */
    private array $foreignOuterBuffers = [];

    private function notePlannedCaptureStrategyForDebug(): void
    {
        if ( ! $this->pageCacheDebug->isFrontendRequestForDebug() ) {
            return;
        }

        $strategy = $this->captureStrategyResolver->resolveForCurrentRequest();
        $this->pageCacheDebug->setCaptureStrategy( $strategy->getId() );
    }

    public function finalizeOutputBuffer(): void
    {
        if ( ! $this->captureState->bufferStarted || null === $this->activeCaptureStrategy ) {
            return;
        }

        $strategy = $this->activeCaptureStrategy;
        $result   = $strategy->finalizeCapture( $this->captureState );

        $this->captureState->bufferStarted      = false;
        $this->captureState->captureBufferFloor = 0;
        $this->captureState->accumulator        = '';
        $this->activeCaptureStrategy            = null;

        if ( '' === trim( $result->html ) ) {
            if ( null !== $result->emptyReason ) {
                $this->logCacheSaveSkip( $result->emptyReason, (string) $result->emptyDetail );
            }

            return;
        }

        if ( ! defined( 'BEKY_CACHEPILOT_PAGE_CACHE_CAPTURE' ) ) {
            define( 'BEKY_CACHEPILOT_PAGE_CACHE_CAPTURE', true );
        }

        $html = (string) apply_filters( 'beky_cachepilot_output_html', $result->html );
        $html = PageCacheSmartSliderHeadReplenisher::injectFromSmartSliderRuntime( $html );
        $html = PageCacheHeadStyleReplenisher::replenish( $html );
        $html = PageCacheSmartSliderHeadReplenisher::replenish( $html );
        $html = PageCacheSmartSliderHeadReplenisher::stripOrphanedPlaceholders( $html );

        if ( $result->shouldEcho && ! headers_sent() ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Captured HTML document echoed after optimization.
            echo $html;
        }

        if ( ! $this->shouldCaptureResponse() ) {
            $this->logCacheSaveSkip( 'should_capture_false_after_render', '' );

            return;
        }

        $code = $this->normalizeHttpResponseCodeForCacheStore( http_response_code() );

        if ( 200 !== $code ) {
            $this->logCacheSaveSkip( 'non_200_response', 'http_response_code=' . wp_json_encode( $code ) );

            return;
        }

        if ( ! PageCacheHtmlInspector::isLikelyCompleteHtmlDocument( $html ) ) {
            $this->logCacheSaveSkip(
                'incomplete_html_document',
                'len=' . strlen( $html ) . ' | strategy=' . $strategy->getId()
            );

            return;
        }

        if ( ! PageCacheHtmlInspector::headHasEssentialFrontendStyles( $html ) ) {
            $this->logCacheSaveSkip(
                'missing_frontend_stylesheets',
                'len=' . strlen( $html ) . ' | strategy=' . $strategy->getId()
            );

            return;
        }

        if ( PageCacheSmartSliderHeadReplenisher::blocksCacheStorage( $html ) ) {
            $this->logCacheSaveSkip(
                'missing_smart_slider_head_assets',
                'len=' . strlen( $html ) . ' | strategy=' . $strategy->getId()
            );

            return;
        }

        if ( ! apply_filters( 'beky_cachepilot_full_page_cache_should_store', true, $html ) ) {
            $this->logCacheSaveSkip( 'beky_cachepilot_full_page_cache_should_store_false', '' );

            return;
        }

        if ( ! $this->writer->isStorageReady() ) {
            $key = $this->cacheKeyFromRequestUri( null );
            $path = $this->writer->getFilePath( $key, wp_is_mobile() );
            DebugLog::write( 'Cache save skipped: storage not writable | key=' . $key . ' | file=' . ( is_string( $path ) ? $path : '(none)' ) );
            $this->pageCacheDebug->setStorageWriteResult( is_string( $path ) ? $path : null, false );

            return;
        }

        $key = $this->cacheKeyFromRequestUri( null );
        $isMobile = wp_is_mobile();
        $path = $this->writer->getFilePath( $key, $isMobile );
        if ( $this->captureStartedAt > 0 && $this->writer->lastPurge() >= $this->captureStartedAt ) {
            DebugLog::write( 'Cache save skipped: purged while this page rendered | key=' . $key );

            return;
        }
        $htmlForStorage = CachedHtmlPersonalization::prepareForStorage( $html );
        if ( null !== $this->assetCacheManager ) {
            $htmlForStorage = $this->assetCacheManager->processHtmlForStorage( $htmlForStorage );
        }
        $ok = $this->writer->write( $key, $htmlForStorage, $isMobile );
        if ( $ok ) {
            // Headers this response carries (from WordPress and plugins), stored so the
            // early-serving drop-in sends the same ones.
            $sent = function_exists( 'headers_list' ) ? headers_list() : [];
            $setCookies = false;
            foreach ( $sent as $line ) {
                if ( 0 === stripos( ltrim( (string) $line ), 'set-cookie:' ) ) {
                    $setCookies = true;
                }
            }
            $link = $this->buildTtfbLinkPreloadHeader( $htmlForStorage );
            if ( null !== $link ) {
                $sent[] = 'Link: ' . $link;
            }
            $this->writer->writeHeaders( $key, $isMobile, $this->replayableHeaders( $sent ), $setCookies, $this->foreignOuterBuffers );
        }
        $this->pageCacheDebug->setStorageWriteResult( is_string( $path ) ? $path : null, $ok );

        if ( $ok ) {
            DebugLog::write(
                'Cache file saved: key=' . $key
                . ' file=' . ( is_string( $path ) ? $path : '(unknown)' )
                . ' strategy=' . $strategy->getId()
            );
        } else {
            DebugLog::write( 'Cache file save FAILED: key=' . $key . ' file=' . ( is_string( $path ) ? $path : '(unknown)' ) );
        }
    }

    public function exists( ?string $requestUri = null, ?bool $isMobile = null ): bool
    {
        return null !== $this->resolveServeCacheFile( $isMobile, $requestUri );
    }

    public function purgeAll(): bool
    {
        // This request is replacing the plugin's files: purge on the next one, with the new code.
        if ( \Beky\CachePilot\Core\SelfUpdate::isReplacing() ) {
            \Beky\CachePilot\Core\SelfUpdate::deferPurge();

            return true;
        }

        // Builder cache clears (Elementor, Beaver Builder) fire hooks that purge again.
        if ( $this->purging ) {
            return true;
        }
        $this->purging = true;

        try {
            $this->writer->markPurged();
            $htmlOk = $this->writer->purgeAll();
            $assetOk = true;
            if ( null !== $this->assetCacheManager ) {
                $assetOk = $this->assetCacheManager->purgeAll();
            }
            // Again once done: renders that began while files were being deleted are not stored.
            $this->writer->markPurged();

            /**
             * Fires after the page and asset cache are purged; server and CDN caches
             * (host, Nginx, Cloudflare) are purged on this hook.
             *
             * @param bool $deep Whether this is the manual "purge everything" action.
             */
            do_action( 'beky_cachepilot_purged_all', $this->purgingDeep );
        } finally {
            $this->purging = false;
        }

        return $htmlOk && $assetOk;
    }

    /**
     * The manual "purge everything" action: regenerate page-builder CSS, flush the
     * object cache, then purge CachePilot's cache and every server/CDN cache.
     */
    public function purgeEverything(): bool
    {
        if ( \Beky\CachePilot\Core\SelfUpdate::isReplacing() ) {
            \Beky\CachePilot\Core\SelfUpdate::deferPurge();

            return true;
        }

        $this->purging = true;
        try {
            $this->clearBuilderGeneratedCss();
            if ( function_exists( 'wp_cache_flush' ) ) {
                wp_cache_flush();
            }
        } finally {
            $this->purging = false;
        }

        $this->purgingDeep = true;
        try {
            return $this->purgeAll();
        } finally {
            $this->purgingDeep = false;
        }
    }

    /**
     * Ask page builders to regenerate their compiled CSS files, so a stale build
     * (e.g. after a Tailwind or theme change) is not copied back into the cache.
     */
    private function clearBuilderGeneratedCss(): void
    {
        try {
            if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager )
                && is_object( \Elementor\Plugin::$instance->files_manager )
                && method_exists( \Elementor\Plugin::$instance->files_manager, 'clear_cache' ) ) {
                \Elementor\Plugin::$instance->files_manager->clear_cache();
            }
        } catch ( \Throwable $e ) {
            DebugLog::write( 'Elementor CSS clear failed: ' . $e->getMessage() );
        }

        try {
            if ( class_exists( 'FLBuilderModel' ) && method_exists( 'FLBuilderModel', 'delete_asset_cache_for_all_posts' ) ) {
                \FLBuilderModel::delete_asset_cache_for_all_posts();
            }
            if ( class_exists( 'FLCustomizer' ) && method_exists( 'FLCustomizer', 'refresh_css' ) ) {
                \FLCustomizer::refresh_css();
            }
        } catch ( \Throwable $e ) {
            DebugLog::write( 'Beaver Builder CSS clear failed: ' . $e->getMessage() );
        }

        do_action( 'beky_cachepilot_clear_builder_css' );
    }

    public function purgeUrl( string $url ): void
    {
        $core = $this->keyMaterialCoreFromUrl( $url );
        if ( '' === $core ) {
            return;
        }

        $this->deleteKeysForCoreMaterial( $core );

        /**
         * Fires after one URL's cached page is purged (server/CDN caches follow).
         *
         * @param string $url
         */
        do_action( 'beky_cachepilot_purged_url', $url );
    }

    /**
     * @param string[] $previousUrls Addresses the post had before this change (see CacheInvalidator).
     */
    public function purgePost( int $postId, array $previousUrls = [] ): void
    {
        foreach ( array_unique( array_merge( $previousUrls, $this->postUrls( $postId ) ) ) as $url ) {
            $this->purgeUrl( $url );
        }
    }

    /**
     * Public addresses showing this post now: its page and, if enabled, its listings.
     *
     * @return string[]
     */
    public function postUrls( int $postId ): array
    {
        if ( $postId < 1 ) {
            return [];
        }

        // Orders, menu items, revisions etc. have no public page to purge.
        $postType = get_post_type( $postId );
        if ( false === $postType || ! is_post_type_viewable( $postType ) ) {
            return [];
        }

        $settings = $this->config->getSettings();
        $related = ! array_key_exists( 'purge_related_urls', $settings ) || ! empty( $settings['purge_related_urls'] );

        return RelatedUrls::forPost( $postId, $related );
    }

    public function purgeCurrentRequest(): void
    {
        $this->purgeRequestUri( $this->getRawRequestUri() );
    }

    public function purgeRequestUri( string $requestUri ): void
    {
        $normalized = $this->normalizeRequestUriForKey( $requestUri );
        $host = $this->canonicalHostPort();
        $core = $this->keyMaterialCore( $normalized, $host );
        if ( '' === $core ) {
            return;
        }

        $this->deleteKeysForCoreMaterial( $core );

        // Server/CDN caches key on the real URL: the site's scheme and host, and the
        // request URI as visitors sent it (not the normalized cache key).
        $rawUri = '/' . ltrim( (string) strtok( wp_unslash( $requestUri ), '#' ), '/' );
        $scheme = (string) wp_parse_url( home_url( '/' ), PHP_URL_SCHEME );
        do_action( 'beky_cachepilot_purged_url', ( '' !== $scheme ? $scheme : 'https' ) . '://' . $host . $rawUri );
    }

    private function shouldCaptureResponse(): bool
    {
        if ( ! $this->config->isEnabled() ) {
            return false;
        }

        if ( $this->bypass->shouldBypass() ) {
            return false;
        }

        // A page rendered for a logged-in user is never stored, even when logged-in users
        // may be served cached pages: it can hold content only they may see (members-only
        // blocks, "Logged in as", edit links, builder conditions), which stripping the admin
        // bar does not remove. Logged-in users get pages stored from visitors' views.
        if ( is_user_logged_in() ) {
            return false;
        }

        return $this->writer->isStorageReady();
    }

    /**
     * @param string[] $lines
     * @return array<int, array{0: string, 1: string}>
     */
    private function replayableHeaders( array $lines ): array
    {
        if ( ! class_exists( 'Beky_CachePilot_Early_Serve', false ) ) {
            $runtime = \Beky\CachePilot\Cache\EarlyServe\EarlyServePaths::runtimeFile();
            if ( ! is_readable( $runtime ) ) {
                return [];
            }
            require_once $runtime;
        }

        return \Beky_CachePilot_Early_Serve::filter_headers( array_unique( $lines ) );
    }

    private function buildTtfbLinkPreloadHeader( string $html ): ?string
    {
        if ( ! class_exists( \Beky\CachePilot\Assets\AssetSettings::class ) ) {
            return null;
        }

        $settings = new \Beky\CachePilot\Assets\AssetSettings();
        $lcp = new \Beky\CachePilot\Assets\LcpOptimizer( $settings );

        return ( new \Beky\CachePilot\Assets\TtfbOptimizer( $settings, $lcp ) )->buildLinkPreloadHeader( $html );
    }

    private function maybeSendTtfbLinkPreloadHeader( string $html ): void
    {
        if ( ! class_exists( \Beky\CachePilot\Assets\AssetSettings::class ) ) {
            return;
        }

        $settings = new \Beky\CachePilot\Assets\AssetSettings();
        $lcp = new \Beky\CachePilot\Assets\LcpOptimizer( $settings );
        $ttfb = new \Beky\CachePilot\Assets\TtfbOptimizer( $settings, $lcp );
        $ttfb->maybeSendLinkPreloadHeader( $html );
    }

    private function shouldServeCachedPageToCurrentVisitor(): bool
    {
        if ( ! is_user_logged_in() ) {
            return true;
        }

        if ( ! $this->config->servesLoggedInVisitors() ) {
            return false;
        }

        return ! (bool) apply_filters( 'beky_cachepilot_full_page_cache_skip_hit_when_logged_in', false );
    }

    public function shouldAttemptCapture(): bool
    {
        return $this->shouldCaptureResponse();
    }

    private function isFileFresh( string $path ): bool
    {
        $mtime = @filemtime( $path );
        if ( false === $mtime ) {
            return false;
        }

        return ( time() - (int) $mtime ) <= $this->config->getLifetime();
    }

    private function cacheKeyFromRequestUri( ?string $requestUri, ?string $audience = null ): string
    {
        $raw = null !== $requestUri ? $requestUri : $this->getRawRequestUri();

        return $this->hashKeyMaterial( $this->keyMaterialFromRequestUriString( $raw, $audience ) );
    }

    private function hashKeyMaterial( string $material ): string
    {
        $filtered = (string) apply_filters( 'beky_cachepilot_full_page_cache_key_material', $material );

        return md5( $filtered );
    }

    private function keyMaterialFromRequestUriString( string $requestUri, ?string $audience = null ): string
    {
        $normalized = $this->normalizeRequestUriForKey( $requestUri );
        $host = $this->canonicalHostPort();
        $segment = null !== $audience ? $audience : CachedHtmlPersonalization::cacheAudienceSegment();

        return $this->keyMaterialCore( $normalized, $host ) . '|' . $segment;
    }

    /**
     * Always-on cache status header (X-Beky-Cache: HIT / MISS / BYPASS), unless turned off.
     */
    private function sendStatusHeader( string $status ): void
    {
        if ( $this->statusHeaderSent || headers_sent() ) {
            return;
        }
        $settings = $this->config->getSettings();
        if ( array_key_exists( 'cache_status_header', $settings ) && empty( $settings['cache_status_header'] ) ) {
            return;
        }
        $this->statusHeaderSent = true;
        header( 'X-Beky-Cache: ' . $status );
    }

    /**
     * What the early-serving drop-in needs to rebuild this plugin's cache keys.
     *
     * @return array{host: string, root: string, lifetime: int, ignored_query_keys: string[], excluded_query_keys: string[]}
     */
    public function getKeyContext(): array
    {
        return [
            'host' => $this->canonicalHostPort(),
            'root' => $this->writer->getCacheRoot(),
            'lifetime' => $this->config->getLifetime(),
            'ignored_query_keys' => $this->getIgnoredQueryKeysForCacheKey(),
            'excluded_query_keys' => array_values( array_map( 'strval', $this->config->getExcludedQueryParameters() ) ),
        ];
    }

    private function keyMaterialCoreFromUrl( string $url ): string
    {
        $parts = wp_parse_url( $url );
        if ( ! is_array( $parts ) ) {
            return '';
        }

        $path = isset( $parts['path'] ) ? (string) $parts['path'] : '/';
        if ( '' === $path ) {
            $path = '/';
        }

        $queryString = isset( $parts['query'] ) ? (string) $parts['query'] : '';
        $rel = $path . ( '' !== $queryString ? '?' . $queryString : '' );
        $normalized = $this->normalizeRequestUriForKey( $rel );
        $host = $this->canonicalHostPort();

        return $this->keyMaterialCore( $normalized, $host );
    }

    private function keyMaterialCore( string $normalizedPath, string $host ): string
    {
        return '' === $host ? $normalizedPath : $host . '|' . $normalizedPath;
    }

    private function deleteKeysForCoreMaterial( string $core ): void
    {
        foreach ( [ 'guest', 'auth' ] as $audience ) {
            $key = $this->hashKeyMaterial( $core . '|' . $audience );
            $this->writer->delete( $key, null );
        }
        $this->writer->markPurged();
    }

    private function canonicalHostPort(): string
    {
        $home = wp_parse_url( home_url( '/' ) );
        if ( ! is_array( $home ) ) {
            return '';
        }

        $host = isset( $home['host'] ) ? strtolower( (string) $home['host'] ) : '';
        $port = isset( $home['port'] ) ? ':' . (int) $home['port'] : '';

        return $host . $port;
    }

    /**
     * @return array<string, mixed>
     */
    private function getCacheStorageProbe( bool $isMobile ): array
    {
        $key = $this->cacheKeyFromRequestUri( null );
        $path = $this->writer->getFilePath( $key, $isMobile );
        $pathOk = is_string( $path ) && '' !== $path;
        $readable = $pathOk && is_readable( $path );
        $fresh = $readable && $this->isFileFresh( $path );

        return [
            'key' => $key,
            'path' => $pathOk ? $path : null,
            'exists' => $readable ? 'yes' : 'no',
            'fresh' => ! $readable ? 'n/a' : ( $fresh ? 'yes' : 'no' ),
        ];
    }

    /**
     * @param array<string, mixed> $probe
     */
    private function logCacheLookupDiagnostics( string $context, array $probe ): void
    {
        if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
            return;
        }

        $path = $probe['path'] ?? null;
        DebugLog::write(
            sprintf(
                'Cache lookup (%s): key=%s file=%s exists=%s fresh=%s',
                $context,
                $probe['key'],
                is_string( $path ) ? $path : '(none)',
                $probe['exists'],
                $probe['fresh']
            )
        );
    }

    private function logCacheSaveSkip( string $reason, string $detail ): void
    {
        DebugLog::write(
            'Cache save skipped: ' . $reason . ( '' !== $detail ? ' | ' . $detail : '' )
        );
    }

    private function isLikelyCompleteHtmlDocument( string $html ): bool
    {
        return PageCacheHtmlInspector::isLikelyCompleteHtmlDocument( $html );
    }

    /**
     * @return array{key: string, path: string, html: string, audience: string}|null
     */
    private function resolveServeCacheFile( ?bool $isMobile = null, ?string $requestUri = null ): ?array
    {
        $mobile = null !== $isMobile ? $isMobile : wp_is_mobile();
        $audiences = [ 'guest' ];

        foreach ( $audiences as $audience ) {
            $key = $this->cacheKeyFromRequestUri( $requestUri, $audience );
            if ( ! $this->writer->fileExists( $key, $mobile ) ) {
                continue;
            }

            $path = $this->writer->getFilePath( $key, $mobile );
            if ( null === $path || ! is_readable( $path ) || ! $this->isFileFresh( $path ) ) {
                continue;
            }

            $html = file_get_contents( $path );
            if ( ! is_string( $html ) || '' === trim( $html ) ) {
                continue;
            }

            if ( ! PageCacheHtmlInspector::isLikelyCompleteHtmlDocument( $html ) || ! PageCacheHtmlInspector::headHasEssentialFrontendStyles( $html ) ) {
                $this->writer->delete( $key, $mobile );
                DebugLog::write( 'Removed unusable cache file: ' . $path );

                continue;
            }

            if ( PageCacheSmartSliderHeadReplenisher::blocksCacheStorage( $html ) ) {
                $this->writer->delete( $key, $mobile );
                DebugLog::write( 'Removed Smart Slider-incomplete cache file: ' . $path );

                continue;
            }

            return [
                'key' => $key,
                'path' => $path,
                'html' => $html,
                'audience' => $audience,
            ];
        }

        return null;
    }

    /**
     * @param mixed $code
     */
    private function normalizeHttpResponseCodeForCacheStore( $code ): int
    {
        if ( ! is_int( $code ) || $code < 100 ) {
            return 200;
        }

        return $code;
    }

    private function normalizeRequestUriForKey( string $requestUri ): string
    {
        $requestUri = is_string( $requestUri ) ? wp_unslash( $requestUri ) : '/';
        if ( '' === $requestUri ) {
            $requestUri = '/';
        }

        $parts = wp_parse_url( $requestUri );
        if ( ! is_array( $parts ) ) {
            return '/';
        }

        $path = isset( $parts['path'] ) ? (string) $parts['path'] : '/';
        if ( '' === $path ) {
            $path = '/';
        }

        $queryString = isset( $parts['query'] ) ? (string) $parts['query'] : '';
        $filteredQuery = $this->filterAndSortQueryForCacheKey( $queryString );
        $out = $path . ( '' !== $filteredQuery ? '?' . $filteredQuery : '' );

        return (string) apply_filters( 'beky_cachepilot_full_page_cache_request_uri_normalized', $out, $requestUri );
    }

    private function filterAndSortQueryForCacheKey( string $queryString ): string
    {
        if ( '' === $queryString ) {
            return '';
        }

        $args = [];
        parse_str( $queryString, $args );
        if ( ! is_array( $args ) ) {
            return '';
        }

        $ignore = $this->getIgnoredQueryKeysForCacheKey();
        foreach ( $ignore as $key ) {
            unset( $args[ $key ] );
        }

        foreach ( array_keys( $args ) as $key ) {
            if ( 0 === stripos( (string) $key, 'utm_' ) ) {
                unset( $args[ $key ] );
            }
        }

        ksort( $args, SORT_STRING );

        return http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
    }

    /**
     * @return string[]
     */
    private function getIgnoredQueryKeysForCacheKey(): array
    {
        $defaults = [
            'gclid',
            'fbclid',
            'msclkid',
            '_wpnonce',
            'nonce',
            'ref',
            'mc_cid',
            'mc_eid',
            'utm_source',
            'utm_medium',
            'utm_campaign',
            'utm_term',
            'utm_content',
        ];

        $extra = apply_filters( 'beky_cachepilot_full_page_cache_ignored_query_keys', [] );
        if ( ! is_array( $extra ) ) {
            return $defaults;
        }

        $merged = array_merge( $defaults, array_map( 'strval', $extra ) );

        return array_values( array_unique( $merged ) );
    }

    private function getRawRequestUri(): string
    {
        if ( isset( $_SERVER['REQUEST_URI'] ) ) {
            return sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) );
        }

        return '/';
    }
}
