<?php

namespace Beky\CachePilot\Cache\Asset;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Helpers\DebugLog;
use Beky\CachePilot\Optimization\Cls\CLSLayoutOptimizer;
use Beky\CachePilot\Optimization\FontDisplayRewriter;

/**
 * Orchestrates static asset mirroring during full page cache storage.
 */
final class AssetCacheManager
{
    private AssetCacheConfig $config;

    private AssetCacheWriter $writer;

    private AssetUrlExtractor $extractor;

    private AssetMirror $mirror;

    private CssAssetResolver $cssResolver;

    private AssetHtmlRewriter $rewriter;

    private AssetBrowserHeaders $browserHeaders;

    private WpContentBrowserHeaders $wpContentBrowserHeaders;

    private WpIncludesBrowserHeaders $wpIncludesBrowserHeaders;

    private FontDisplayRewriter $fontDisplayRewriter;

    private CLSLayoutOptimizer $clsLayoutOptimizer;

    /**
     * @var string[]
     */
    private array $iconFontUrlsForPage = [];

    private string $pluginBasePath;

    public function __construct( string $pluginBasePath, ?AssetCacheConfig $config = null )
    {
        $this->pluginBasePath = trailingslashit( wp_normalize_path( $pluginBasePath ) );
        $this->config         = $config ?? new AssetCacheConfig();
        $location             = AssetCacheStorage::resolveAssetCacheLocation( $this->pluginBasePath );
        $this->writer         = new AssetCacheWriter( $location['root'] );
        $this->extractor      = new AssetUrlExtractor();
        $this->mirror         = new AssetMirror( $this->config, $this->writer );
        $this->cssResolver    = new CssAssetResolver( $this->mirror, $this->extractor );
        $this->rewriter       = new AssetHtmlRewriter();
        $this->browserHeaders = new AssetBrowserHeaders( $this->writer );
        $this->wpContentBrowserHeaders = new WpContentBrowserHeaders();
        $this->wpIncludesBrowserHeaders = new WpIncludesBrowserHeaders();
        $this->fontDisplayRewriter      = new FontDisplayRewriter();
        $this->clsLayoutOptimizer       = new CLSLayoutOptimizer();
    }

    public function register(): void
    {
        add_action( 'init', [ $this, 'maybeEnsureStorage' ], 21 );
        add_action( 'update_option_beky_cachepilot_settings', [ $this, 'maybeEnsureStorage' ], 10, 0 );
    }

    public function maybeEnsureStorage(): void
    {
        if ( $this->config->isEnabled() ) {
            $this->writer->ensureStorageLayout();
        }

        if ( $this->config->browserHeadersActive() ) {
            if ( $this->config->isEnabled() ) {
                $this->browserHeaders->writeHtaccess();
            }
            $this->wpContentBrowserHeaders->writeHtaccess();
            $this->wpIncludesBrowserHeaders->writeHtaccess();

            return;
        }

        $this->wpContentBrowserHeaders->removeHtaccess();
        $this->wpIncludesBrowserHeaders->removeHtaccess();
    }

    public function getWriter(): AssetCacheWriter
    {
        return $this->writer;
    }

    public function getConfig(): AssetCacheConfig
    {
        return $this->config;
    }

    public function processHtmlForStorage( string $html ): string
    {
        $this->iconFontUrlsForPage = [];

        if ( $this->config->isEnabled() && $this->writer->isStorageReady() ) {
            $pageUrl = home_url( $this->getCurrentRequestPath() );
            $urls    = $this->extractor->extractFromHtml( $html, $pageUrl );
            $urlMap  = [];

            foreach ( $urls as $url ) {
                $mirrored = $this->mirror->mirror( $url );
                if ( null === $mirrored || '' === $mirrored['public_url'] ) {
                    continue;
                }

                if ( 'css' === $mirrored['type'] ) {
                    $this->processMirroredCss( $url, $mirrored );
                }

                $urlMap[ $url ] = $mirrored['public_url'];
            }

            if ( [] !== $urlMap ) {
                $html = $this->rewriter->rewrite( $html, $urlMap );
                DebugLog::write( 'Static asset cache mirrored ' . count( $urlMap ) . ' URL(s) for page storage.' );
            }
        }

        $html = $this->fontDisplayRewriter->rewriteHtml( $html, null, $this->iconFontUrlsForPage );

        return $this->clsLayoutOptimizer->rewriteHtml( $html );
    }

    /**
     * @param array{public_url: string, type: string, extension: string, hash?: string} $mirrored
     */
    private function processMirroredCss( string $originalUrl, array $mirrored ): void
    {
        $hash = $mirrored['hash'] ?? AssetUrlNormalizer::cacheKey( AssetUrlNormalizer::normalize( $originalUrl ) );
        $css  = $this->writer->read( $hash, 'css', $mirrored['extension'] );
        if ( null === $css ) {
            return;
        }

        $result  = $this->cssResolver->process( $css, $originalUrl );
        $cssBody = $this->fontDisplayRewriter->rewriteCss( $result['css'] );
        $this->iconFontUrlsForPage = array_merge(
            $this->iconFontUrlsForPage,
            $this->fontDisplayRewriter->extractIconFontUrlsFromCss( $cssBody )
        );
        if ( $cssBody === $css ) {
            return;
        }

        $meta = [
            'original_url' => AssetUrlNormalizer::normalize( $originalUrl ),
            'type'         => 'css',
            'extension'    => $mirrored['extension'],
        ];
        $this->writer->write( $hash, $cssBody, 'css', $mirrored['extension'], $meta );
    }

    public function purgeAll(): bool
    {
        $ok = $this->writer->purgeAll();
        if ( $ok && $this->config->browserHeadersActive() ) {
            $this->writer->ensureStorageLayout();
            $this->browserHeaders->writeHtaccess();
            $this->wpContentBrowserHeaders->writeHtaccess();
            $this->wpIncludesBrowserHeaders->writeHtaccess();
        }

        return $ok;
    }

    public function removeBrowserHeaderRules(): void
    {
        $this->wpContentBrowserHeaders->removeHtaccess();
        $this->wpIncludesBrowserHeaders->removeHtaccess();
    }

    private function getCurrentRequestPath(): string
    {
        if ( isset( $_SERVER['REQUEST_URI'] ) ) {
            return sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) );
        }

        return '/';
    }
}
