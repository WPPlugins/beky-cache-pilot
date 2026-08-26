<?php

namespace Beky\CachePilot\Cache\Page;

/**
 * Restores Smart Slider 3 head assets when page-cache capture runs before SS3 injects n2 placeholders.
 */
final class PageCacheSmartSliderHeadReplenisher
{
    private const CSS_MARKER = '<!--n2css-->';

    private const JS_MARKER = '<!--n2js-->';

    public static function replenish( string $html ): string
    {
        if ( ! self::pageRequiresSmartSliderHeadAssets( $html ) || ! self::headHasUnfilledPlaceholders( $html ) ) {
            return self::stripOrphanedPlaceholders( $html );
        }

        $html = self::injectFromSmartSliderRuntime( $html );
        if ( ! self::headHasUnfilledPlaceholders( $html ) ) {
            return $html;
        }

        $bundle = self::extractHeadAssetBundle( $html );
        if ( null !== $bundle ) {
            $html = self::injectBundle( $html, $bundle );
        }

        return $html;
    }

    /**
     * True when cached HTML must not be stored or served (slider present, head assets missing).
     */
    public static function blocksCacheStorage( string $html ): bool
    {
        return self::pageRequiresSmartSliderHeadAssets( $html )
            && self::headHasUnfilledPlaceholders( $html );
    }

    /**
     * SS3 prints empty n2 markers on every front-end page; only slider pages need filled assets.
     */
    public static function pageRequiresSmartSliderHeadAssets( string $html ): bool
    {
        return self::bodyContainsSmartSlider( $html );
    }

    public static function stripOrphanedPlaceholders( string $html ): string
    {
        if ( self::pageRequiresSmartSliderHeadAssets( $html ) || ! self::headHasUnfilledPlaceholders( $html ) ) {
            return $html;
        }

        $replaced = preg_replace( '/<!--n2css-->\s*<!--n2js-->/i', '', $html, 1 );

        return is_string( $replaced ) ? $replaced : $html;
    }

    public static function mergeFromAlternateCapture( string $html, string $alternate ): string
    {
        if ( '' === trim( $alternate ) || ! self::headHasUnfilledPlaceholders( $html ) ) {
            return $html;
        }

        $bundle = self::extractHeadAssetBundle( $alternate );
        if ( null === $bundle ) {
            return $html;
        }

        return self::injectBundle( $html, $bundle );
    }

    public static function injectFromSmartSliderRuntime( string $html ): string
    {
        if ( ! self::headHasUnfilledPlaceholders( $html ) ) {
            return $html;
        }

        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Smart Slider 3 output filter.
        if ( has_filter( 'wordpress_prepare_output' ) ) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Smart Slider 3 output filter.
            $prepared = apply_filters( 'wordpress_prepare_output', $html );
            if ( is_string( $prepared ) && '' !== $prepared && ! self::headHasUnfilledPlaceholders( $prepared ) ) {
                return $prepared;
            }
        }

        return self::injectFromAssetManager( $html );
    }

    private static function injectFromAssetManager( string $html ): string
    {
        if ( ! class_exists( '\Nextend\Framework\Asset\AssetManager' ) ) {
            return $html;
        }

        try {
            $css = \Nextend\Framework\Asset\AssetManager::getCSS();
            $js  = \Nextend\Framework\Asset\AssetManager::getJs();
        } catch ( \Throwable $e ) {
            return $html;
        }

        $css = is_string( $css ) ? trim( $css ) : '';
        $js  = is_string( $js ) ? trim( $js ) : '';

        if ( '' === $css && '' === $js ) {
            return $html;
        }

        return self::injectBundle( $html, [
            'css' => $css,
            'js'  => $js,
        ] );
    }

    /**
     * @return array{css: string, js: string}|null
     */
    private static function extractHeadAssetBundle( string $html ): ?array
    {
        $head = PageCacheHtmlInspector::extractHead( $html );
        if ( '' !== $head ) {
            $bundle = self::extractBundleFromFragment( $head );
            if ( null !== $bundle ) {
                return $bundle;
            }
        }

        return self::extractBundleFromFragment( $html );
    }

    /**
     * @return array{css: string, js: string}|null
     */
    private static function extractBundleFromFragment( string $fragment ): ?array
    {
        if ( preg_match( '/<!--n2css-->(.*?)<!--n2js-->(.*?)(?=<script\b[^>]*\bid=[\'"]jquery-core-js[\'"]|<\/head>|$)/is', $fragment, $match ) ) {
            $css = trim( (string) $match[1] );
            $js  = trim( (string) $match[2] );

            if ( '' !== $css || '' !== $js ) {
                return [
                    'css' => $css,
                    'js'  => $js,
                ];
            }
        }

        if ( false === strpos( strtolower( $fragment ), 'smartslider' ) ) {
            return null;
        }

        $css = self::extractCssBlock( $fragment );
        $js  = self::extractJsBlock( $fragment );

        if ( '' === $css && '' === $js ) {
            return null;
        }

        return [
            'css' => $css,
            'js'  => $js,
        ];
    }

    private static function extractCssBlock( string $head ): string
    {
        $parts = [];

        if ( preg_match_all( '/<link\b[^>]*smartslider[^>]*>/i', $head, $links ) ) {
            foreach ( $links[0] as $link ) {
                $parts[] = (string) $link;
            }
        }

        if ( preg_match_all( '/<style\b[^>]*\bdata-related=["\']n2-ss-[^"\']+["\'][^>]*>.*?<\/style>/is', $head, $styles ) ) {
            foreach ( $styles[0] as $style ) {
                $parts[] = (string) $style;
            }
        }

        if ( preg_match_all( '/<link\b[^>]*href=["\'][^"\']*fonts\.googleapis\.com[^"\']*["\'][^>]*>/i', $head, $fontLinks ) ) {
            foreach ( $fontLinks[0] as $link ) {
                $tag = (string) $link;
                if ( false !== strpos( strtolower( $tag ), 'poppins' ) || false !== strpos( strtolower( $tag ), 'rubik' ) ) {
                    $parts[] = $tag;
                }
            }
        }

        return implode( "\n", array_values( array_unique( $parts ) ) );
    }

    private static function extractJsBlock( string $head ): string
    {
        $parts = [];

        if ( preg_match( '/<script\b(?![^>]*\bsrc=)[^>]*>\s*\(function\(\)\{this\._N2/is', $head, $bootstrap ) ) {
            $parts[] = (string) $bootstrap[0];
        }

        if ( preg_match_all( '/<script\b[^>]*\bsrc=["\'][^"\']*(?:n2\.min|smartslider-frontend|ss-simple)[^"\']*["\'][^>]*>\s*<\/script>/i', $head, $scripts ) ) {
            foreach ( $scripts[0] as $script ) {
                $parts[] = (string) $script;
            }
        }

        if ( preg_match( '/<script\b(?![^>]*\bsrc=)[^>]*>[\s\S]*?_N2\.r\([\'"]documentReady[\'"][\s\S]*?<\/script>/i', $head, $init ) ) {
            $parts[] = (string) $init[0];
        }

        return implode( "\n", $parts );
    }

    /**
     * @param array{css: string, js: string} $bundle
     */
    private static function injectBundle( string $html, array $bundle ): string
    {
        $css = trim( $bundle['css'] );
        $js  = trim( $bundle['js'] );

        if ( '' !== $css && false !== strpos( $html, self::CSS_MARKER ) ) {
            $replaced = preg_replace( '/' . preg_quote( self::CSS_MARKER, '/' ) . '/', self::CSS_MARKER . $css, $html, 1 );
            if ( is_string( $replaced ) ) {
                $html = $replaced;
            }
        }

        if ( '' !== $js && false !== strpos( $html, self::JS_MARKER ) ) {
            $replaced = preg_replace( '/' . preg_quote( self::JS_MARKER, '/' ) . '/', self::JS_MARKER . $js, $html, 1 );
            if ( is_string( $replaced ) ) {
                $html = $replaced;
            }
        }

        return $html;
    }

    public static function headHasUnfilledPlaceholders( string $html ): bool
    {
        $head = PageCacheHtmlInspector::extractHead( $html );
        if ( '' === $head ) {
            return false;
        }

        if ( false === strpos( $head, self::CSS_MARKER ) && false === strpos( $head, self::JS_MARKER ) ) {
            return false;
        }

        if ( preg_match( '/<!--n2css-->\s*(?:<!--n2js-->)?/i', $head ) && false === strpos( strtolower( $head ), 'smartslider' ) ) {
            return true;
        }

        if ( false !== strpos( $head, self::JS_MARKER ) && ! preg_match( '/<!--n2js-->[\s\S]*?(?:n2\.min|smartslider-frontend|_N2\.r)/i', $head ) ) {
            return true;
        }

        return false;
    }

    private static function bodyContainsSmartSlider( string $html ): bool
    {
        $bodyStart = stripos( $html, '<body' );
        $fragment  = false === $bodyStart ? $html : substr( $html, $bodyStart );
        $lower     = strtolower( $fragment );

        if ( false !== strpos( $lower, 'n2-section-smartslider' ) || false !== strpos( $lower, 'n2-ss-slider' ) ) {
            return true;
        }

        if ( preg_match( '/\bid=["\']n2-ss-\d+["\']/i', $fragment ) ) {
            return true;
        }

        return false !== strpos( $lower, 'n2-ss-' ) && preg_match( '/\bdata-ssid=["\']?\d+["\']?/i', $fragment );
    }
}
