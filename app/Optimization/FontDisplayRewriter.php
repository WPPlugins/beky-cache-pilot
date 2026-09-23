<?php

namespace Beky\CachePilot\Optimization;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Assets\AssetSettings;

/**
 * Injects font-display: swap into @font-face rules and preloads above-the-fold icon fonts.
 *
 * Runs during page-cache storage (mirrored CSS) and the live HTML output pipeline.
 */
final class FontDisplayRewriter
{
    private const MARKER = 'data-beky-cachepilot-font-display';

    /**
     * @var string[]
     */
    private const PRELOAD_FONT_NEEDLES = [
        'fa-solid-900.woff2',
        'fa-regular-400.woff2',
        'fa-brands-400.woff2',
        'eicons.woff2',
    ];

    private AssetSettings $settings;

    public function __construct( ?AssetSettings $settings = null )
    {
        $this->settings = $settings ?? new AssetSettings();
    }

    public function isEnabled(): bool
    {
        return $this->settings->isFontDisplaySwapEnabled();
    }

    public function rewriteCss( string $css ): string
    {
        if ( ! $this->isEnabled() || '' === trim( $css ) || false === stripos( $css, '@font-face' ) ) {
            return $css;
        }

        return (string) preg_replace_callback(
            '/@font-face\s*\{([^}]*)\}/is',
            static function ( array $match ): string {
                $body = (string) $match[1];
                if ( preg_match( '/font-display\s*:/i', $body ) ) {
                    return $match[0];
                }

                $trimmed = trim( $body );
                $injected = 'font-display: swap;';
                if ( '' !== $trimmed ) {
                    $injected .= ' ' . $trimmed;
                }

                return '@font-face{' . $injected . '}';
            },
            $css
        );
    }

    /**
     * @param string[] $extraFontUrls
     */
    public function rewriteHtml( string $html, ?bool $allowPreload = null, array $extraFontUrls = [] ): string
    {
        if ( ! $this->isEnabled() || '' === trim( $html ) ) {
            return $html;
        }

        if ( false !== stripos( $html, self::MARKER ) ) {
            return $html;
        }

        $html = $this->rewriteInlineFontFaces( $html );

        if ( null === $allowPreload ) {
            $allowPreload = ! $this->settings->isSafeMode();
        }

        if ( ! $allowPreload ) {
            return $html;
        }

        return $this->injectIconFontPreloads( $html, $extraFontUrls );
    }

    /**
     * @return string[]
     */
    public function extractIconFontUrlsFromCss( string $css ): array
    {
        if ( '' === trim( $css ) ) {
            return [];
        }

        $found = [];
        foreach ( self::PRELOAD_FONT_NEEDLES as $needle ) {
            $pattern = '/url\s*\(\s*["\']?([^"\')\s]*' . preg_quote( $needle, '/' ) . '[^"\')\s]*)["\']?\s*\)/i';
            if ( ! preg_match_all( $pattern, $css, $matches ) ) {
                continue;
            }

            foreach ( $matches[1] as $rawUrl ) {
                $url = $this->normalizeFontUrl( (string) $rawUrl );
                if ( '' !== $url ) {
                    $found[ $url ] = $url;
                }
            }
        }

        return array_values( $found );
    }

    private function rewriteInlineFontFaces( string $html ): string
    {
        if ( false === stripos( $html, '@font-face' ) ) {
            return $html;
        }

        return (string) preg_replace_callback(
            '/<style\b([^>]*)>(.*?)<\/style>/is',
            function ( array $match ): string {
                $attrs = (string) $match[1];
                $body  = (string) $match[2];
                $css   = $this->rewriteCss( $body );
                if ( $css === $body ) {
                    return $match[0];
                }

                return '<style' . $attrs . '>' . $css . '</style>';
            },
            $html
        );
    }

    /**
     * @param string[] $extraFontUrls
     */
    private function injectIconFontPreloads( string $html, array $extraFontUrls = [] ): string
    {
        if ( false === stripos( $html, '</head>' ) ) {
            return $html;
        }

        $urls = array_values(
            array_unique(
                array_filter(
                    array_merge( $this->discoverIconFontUrls( $html ), $extraFontUrls )
                )
            )
        );
        if ( [] === $urls ) {
            return $html;
        }

        $headEnd = (int) stripos( $html, '</head>' );
        $head    = substr( $html, 0, $headEnd );
        $preloads = [];

        foreach ( $urls as $url ) {
            if ( $this->fontPreloadExists( $head, $url ) ) {
                continue;
            }

            $mime = $this->resolveFontMimeType( $url );
            // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- HTML string optimization for cached output.
            $preloads[] = sprintf(
                '<link rel="preload" href="%s" as="font" type="%s" crossorigin %s="preload" />' . "\n",
                esc_url( $url ),
                esc_attr( $mime ),
                self::MARKER
            );
        }

        if ( [] === $preloads ) {
            return $html;
        }

        $injection = implode( '', $preloads );
        $replaced  = preg_replace( '/<\/head>/i', $injection . '</head>', $html, 1 );

        return is_string( $replaced ) ? $replaced : $html;
    }

    /**
     * @return string[]
     */
    private function discoverIconFontUrls( string $html ): array
    {
        $found = [];

        foreach ( self::PRELOAD_FONT_NEEDLES as $needle ) {
            $pattern = '/((?:https?:\/\/|\/)[^\s"\'<>]*' . preg_quote( $needle, '/' ) . '(?:\?[^\s"\'<>]*)?)/i';
            if ( ! preg_match_all( $pattern, $html, $matches ) ) {
                continue;
            }

            foreach ( $matches[1] as $rawUrl ) {
                $url = $this->normalizeFontUrl( (string) $rawUrl );
                if ( '' !== $url ) {
                    $found[ $url ] = $url;
                }
            }
        }

        return array_values( $found );
    }

    private function normalizeFontUrl( string $url ): string
    {
        $url = html_entity_decode( trim( $url ), ENT_QUOTES | ENT_HTML5 );
        if ( '' === $url ) {
            return '';
        }

        if ( 0 === strpos( $url, '//' ) ) {
            $url = ( is_ssl() ? 'https:' : 'http:' ) . $url;
        }

        if ( '/' === $url[0] ) {
            $url = home_url( $url );
        }

        return esc_url_raw( $url );
    }

    private function fontPreloadExists( string $head, string $url ): bool
    {
        $quoted = preg_quote( $url, '/' );

        return (bool) preg_match(
            '/<link[^>]+rel=["\']preload["\'][^>]+href=["\']' . $quoted . '["\']/i',
            $head
        );
    }

    private function resolveFontMimeType( string $url ): string
    {
        $lower = strtolower( $url );

        if ( false !== strpos( $lower, '.woff2' ) ) {
            return 'font/woff2';
        }

        if ( false !== strpos( $lower, '.woff' ) ) {
            return 'font/woff';
        }

        if ( false !== strpos( $lower, '.ttf' ) ) {
            return 'font/ttf';
        }

        if ( false !== strpos( $lower, '.otf' ) ) {
            return 'font/otf';
        }

        return 'font/woff2';
    }
}
