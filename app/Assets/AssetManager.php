<?php

namespace Beky\CachePilot\Assets;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Assets\Images\ResponsiveImageOptimizer;
use Beky\CachePilot\Assets\Unloading\AssetUnloader;
use Beky\CachePilot\Cache\Page\CacheManager;
use Beky\CachePilot\Optimization\Cls\CLSLayoutOptimizer;
use Beky\CachePilot\Optimization\FontDisplayRewriter;

/**
 * Coordinates safe asset optimization (CSS/JS/lazy/preload) and the HTML output pipeline.
 */
class AssetManager
{
    private AssetSettings $settings;
    private CssOptimizer $css;
    private JsOptimizer $js;
    private LazyLoadManager $lazy;
    private ResponsiveImageOptimizer $responsiveImages;
    private CriticalCssManager $critical;
    private LcpOptimizer $lcp;
    private FcpOptimizer $fcp;
    private ThirdPartyScriptDelayer $thirdPartyScriptDelayer;
    private ResourceHintsManager $resourceHints;
    private AssetUnloader $assetUnloader;
    private FontDisplayRewriter $fontDisplayRewriter;
    private CLSLayoutOptimizer $clsLayoutOptimizer;
    private ?CacheManager $pageCache;

    private bool $outerStarted = false;

    private int $outerBufferLevel = 0;

    public function __construct( ?CacheManager $pageCache = null )
    {
        $this->pageCache = $pageCache;
        $this->settings = new AssetSettings();
        $matcher = new ThirdPartyScriptMatcher( $this->settings );
        $this->thirdPartyScriptDelayer = new ThirdPartyScriptDelayer( $this->settings, $matcher );
        $this->css = new CssOptimizer( $this->settings );
        $this->js = new JsOptimizer( $this->settings, $matcher );
        $this->lazy = new LazyLoadManager( $this->settings );
        $this->responsiveImages = new ResponsiveImageOptimizer( $this->settings );
        $this->critical = new CriticalCssManager( $this->settings );
        $this->lcp = new LcpOptimizer( $this->settings );
        $this->fcp = new FcpOptimizer( $this->settings, $matcher );
        $this->resourceHints = new ResourceHintsManager( $this->settings );
        $this->assetUnloader = new AssetUnloader( $this->settings );
        $this->fontDisplayRewriter = new FontDisplayRewriter( $this->settings );
        $this->clsLayoutOptimizer = new CLSLayoutOptimizer( $this->settings );
    }

    public function register(): void
    {
        $this->assetUnloader->register();
        $this->responsiveImages->register();
        add_action( 'init', [ $this, 'bootstrapHeadOptimizations' ], 1 );
        add_action( 'template_redirect', [ $this, 'maybeStartOuterHtmlBuffer' ], -999999 );
        add_action( 'shutdown', [ $this, 'finalizeOuterHtmlBuffer' ], 1000000 );
        add_filter( 'beky_cachepilot_output_html', [ $this, 'filterOutputHtml' ], 10, 1 );
        add_filter( 'beky_cachepilot_output_html', [ $this, 'filterFontDisplayHtml' ], 12, 1 );
        add_filter( 'beky_cachepilot_output_html', [ $this, 'filterClsLayoutHtml' ], 13, 1 );
        add_filter( 'beky_cachepilot_optimize_html_for_web_vitals', [ $this, 'filterWebVitalsHtml' ], 10, 1 );
        add_filter( 'beky_cachepilot_lcp_preload_url', [ $this, 'filterLcpPreloadUrl' ], 10, 2 );
    }

    public function bootstrapHeadOptimizations(): void
    {
        if ( ! $this->shouldOptimizeContext() ) {
            return;
        }

        $this->lazy->register();
        $this->critical->register();
        $this->resourceHints->register();
        $this->js->register();
        $this->thirdPartyScriptDelayer->register();
    }

    /**
     * @param mixed $html
     */
    public function filterWebVitalsHtml( $html ): string
    {
        if ( ! is_string( $html ) || '' === $html ) {
            return (string) $html;
        }

        if ( defined( 'BEKY_CACHEPILOT_SERVING_PAGE_CACHE' ) && BEKY_CACHEPILOT_SERVING_PAGE_CACHE ) {
            return $html;
        }

        $html = $this->fcp->optimizeHtml( $html );

        $html = $this->thirdPartyScriptDelayer->optimizeHtml( $html );

        $html = $this->lcp->optimizeHtml( $html );

        return $this->responsiveImages->optimizeHtml( $html );
    }

    /**
     * @param mixed $url
     * @param mixed $html
     * @return mixed
     */
    public function filterLcpPreloadUrl( $url, $html )
    {
        if ( ! is_string( $html ) || '' === $html ) {
            return $url;
        }

        $discovered = $this->lcp->getPreloadUrl( $html );

        return is_string( $discovered ) && '' !== $discovered ? $discovered : $url;
    }

    public function getTtfbOptimizer(): TtfbOptimizer
    {
        return new TtfbOptimizer( $this->settings, $this->lcp );
    }

    public function maybeStartOuterHtmlBuffer(): void
    {
        if ( ! $this->shouldOptimizeContext() ) {
            return;
        }

        if ( $this->pageCache && $this->pageCache->shouldAttemptCapture() ) {
            return;
        }

        $this->outerBufferLevel = ob_get_level();
        ob_start();
        \Beky\CachePilot\Helpers\OutputBuffers::markOwn( ob_get_level() );
        $this->outerStarted = true;
    }

    public function finalizeOuterHtmlBuffer(): void
    {
        if ( ! $this->outerStarted ) {
            return;
        }

        $this->outerStarted = false;

        if ( ob_get_level() <= $this->outerBufferLevel ) {
            return;
        }

        $html = ob_get_clean();
        if ( false === $html || null === $html ) {
            return;
        }

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Optimized HTML document from output buffer.
        echo (string) apply_filters( 'beky_cachepilot_output_html', $html );
    }

    /**
     * @param mixed $html
     */
    public function filterOutputHtml( $html ): string
    {
        if ( ! is_string( $html ) || '' === $html ) {
            return (string) $html;
        }

        if ( defined( 'BEKY_CACHEPILOT_SERVING_PAGE_CACHE' ) && BEKY_CACHEPILOT_SERVING_PAGE_CACHE ) {
            return $html;
        }

        if ( ! $this->shouldOptimizeContext() ) {
            return $html;
        }

        $html = $this->css->optimizeHtml( $html );
        $html = $this->fcp->optimizeHtml( $html );
        $html = $this->thirdPartyScriptDelayer->optimizeHtml( $html );
        $html = $this->lcp->optimizeHtml( $html );
        $html = $this->lazy->optimizeHtml( $html );
        $html = $this->responsiveImages->optimizeHtml( $html );

        return (string) apply_filters( 'beky_cachepilot_asset_pipeline_html', $html, $this->settings );
    }

    /**
     * @param mixed $html
     */
    public function filterFontDisplayHtml( $html ): string
    {
        if ( ! is_string( $html ) || '' === $html ) {
            return (string) $html;
        }

        if ( defined( 'BEKY_CACHEPILOT_SERVING_PAGE_CACHE' ) && BEKY_CACHEPILOT_SERVING_PAGE_CACHE ) {
            return $html;
        }

        if ( ! $this->shouldRunFontDisplayPipeline() ) {
            return $html;
        }

        return $this->fontDisplayRewriter->rewriteHtml( $html );
    }

    /**
     * @param mixed $html
     */
    public function filterClsLayoutHtml( $html ): string
    {
        if ( ! is_string( $html ) || '' === $html ) {
            return (string) $html;
        }

        if ( defined( 'BEKY_CACHEPILOT_SERVING_PAGE_CACHE' ) && BEKY_CACHEPILOT_SERVING_PAGE_CACHE ) {
            return $html;
        }

        if ( ! $this->shouldRunClsLayoutPipeline() ) {
            return $html;
        }

        return $this->clsLayoutOptimizer->rewriteHtml( $html );
    }

    private function shouldRunClsLayoutPipeline(): bool
    {
        if ( defined( 'WP_CLI' ) && WP_CLI ) {
            return false;
        }

        if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
            return false;
        }

        if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
            return false;
        }

        if ( is_feed() || is_embed() || is_trackback() || is_preview() ) {
            return false;
        }

        if ( ! $this->clsLayoutOptimizer->isEnabled() ) {
            return false;
        }

        if ( ! apply_filters( 'beky_cachepilot_should_optimize', true, 'cls_layout' ) ) {
            return false;
        }

        $stability = apply_filters( 'beky_cachepilot_should_optimize', true, 'cls_layout_stability' );
        $legacy = apply_filters( 'beky_cachepilot_should_optimize', true, 'elementor_bg_video_cls' );

        return $stability && $legacy;
    }

    private function shouldRunFontDisplayPipeline(): bool
    {
        if ( defined( 'WP_CLI' ) && WP_CLI ) {
            return false;
        }

        if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
            return false;
        }

        if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
            return false;
        }

        if ( is_feed() || is_embed() || is_trackback() || is_preview() ) {
            return false;
        }

        if ( ! $this->fontDisplayRewriter->isEnabled() ) {
            return false;
        }

        return (bool) apply_filters( 'beky_cachepilot_should_optimize', true, 'font_display' );
    }

    private function shouldOptimizeContext(): bool
    {
        if ( defined( 'WP_CLI' ) && WP_CLI ) {
            return false;
        }

        if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
            return false;
        }

        if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
            return false;
        }

        if ( is_feed() || is_embed() || is_trackback() || is_preview() ) {
            return false;
        }

        if ( ! $this->settings->isHtmlPipelineEnabled() ) {
            return false;
        }

        return (bool) apply_filters( 'beky_cachepilot_should_optimize', true, 'assets' );
    }
}
