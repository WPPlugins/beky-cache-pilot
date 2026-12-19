<?php

namespace Beky\CachePilot\Cache\Page;

defined( 'ABSPATH' ) || exit;

final class PageCacheHtmlInspector
{
    public static function isLikelyCompleteHtmlDocument( string $html ): bool
    {
        if ( '' === trim( $html ) ) {
            return false;
        }

        $lower = strtolower( $html );

        return false !== strpos( $lower, '<html' )
            && false !== strpos( $lower, '</html>' )
            && false !== strpos( $lower, '<head' )
            && false !== strpos( $lower, '<body' )
            && 1 === substr_count( $lower, '<body' )
            && 1 === substr_count( $lower, '</html>' );
    }

    public static function headHasEssentialFrontendStyles( string $html ): bool
    {
        $head = self::extractHead( $html );
        if ( '' === $head ) {
            return false;
        }

        // Block themes print their CSS inline (<style id="...-inline-css">), so
        // they never have the stylesheet <link> tags checked below. The global
        // styles + block library + theme style blocks are only printed once the
        // full style pipeline has run, which is the same guarantee.
        if ( self::headHasBlockThemeStyles( $head ) ) {
            return true;
        }

        if ( ! preg_match_all( '/<link\b[^>]*\brel\s*=\s*["\']stylesheet["\'][^>]*>/i', $head, $matches ) ) {
            return false;
        }

        $lower = strtolower( $head );

        // Lightweight classic themes load only a couple of stylesheets. Outside
        // page-builder output (which keeps the stricter threshold below), the
        // active theme's own stylesheet link is enough proof that styles loaded.
        if ( count( $matches[0] ) < 5 ) {
            $stylesheetLinks = strtolower( implode( "\n", $matches[0] ) );

            return ! self::linksBuilderStylesheets( $stylesheetLinks )
                && self::linksActiveThemeStylesheet( $stylesheetLinks );
        }

        $needles = [
            'header-footer.css',
            'hello-elementor/assets/css',
            '/themes/',
            'elementor-frontend',
            'js_composer.min.css',
            'js_composer_front',
        ];

        foreach ( $needles as $needle ) {
            if ( false !== strpos( $lower, $needle ) ) {
                return true;
            }
        }

        return (bool) apply_filters( 'beky_cachepilot_full_page_cache_has_essential_styles', false, $html, $head );
    }

    /**
     * Whether the page's stylesheet links belong to page-builder output. Checked
     * on the links only: an active builder plugin adds markers such as its
     * <meta name="generator"> to every page, including ones it didn't build.
     */
    private static function linksBuilderStylesheets( string $lowerStylesheetLinks ): bool
    {
        foreach ( [ 'elementor-frontend', 'elementor-post-', 'js_composer', 'et-builder', '/divi/', 'bricks', 'fl-builder' ] as $needle ) {
            if ( false !== strpos( $lowerStylesheetLinks, $needle ) ) {
                return true;
            }
        }

        return false;
    }

    private static function linksActiveThemeStylesheet( string $stylesheetLinks ): bool
    {
        $lower = strtolower( $stylesheetLinks );

        // Stored pages have their stylesheets rewritten to the static asset
        // cache; those mirrors were validated before the page was stored.
        if ( preg_match( '#/beky-cachepilot/(?:cache/)?assets/(?:site-\d+/)?css/#', $lower ) ) {
            return true;
        }

        foreach ( array_unique( [ get_stylesheet(), get_template() ] ) as $theme ) {
            if ( '' !== $theme && false !== strpos( $lower, '/themes/' . strtolower( $theme ) . '/' ) ) {
                return true;
            }
        }

        return false;
    }

    private static function headHasBlockThemeStyles( string $head ): bool
    {
        if ( ! function_exists( 'wp_is_block_theme' ) || ! wp_is_block_theme() ) {
            return false;
        }

        $lower = strtolower( $head );
        $themeStyleId = strtolower( get_stylesheet() ) . '-style';

        return false !== strpos( $lower, 'global-styles-inline-css' )
            && false !== strpos( $lower, 'wp-block-library' )
            && false !== strpos( $lower, $themeStyleId );
    }

    public static function countStylesheetLinksInHead( string $html ): int
    {
        $head = self::extractHead( $html );
        if ( '' === $head ) {
            return 0;
        }

        if ( ! preg_match_all( '/<link\b[^>]*\brel\s*=\s*["\']stylesheet["\'][^>]*>/i', $head, $matches ) ) {
            return 0;
        }

        return count( $matches[0] );
    }

    public static function headCaptureScore( string $html ): int
    {
        $head = self::extractHead( $html );
        if ( '' === $head ) {
            return 0;
        }

        $score = self::countStylesheetLinksInHead( $html );

        if ( false !== strpos( strtolower( $head ), 'smartslider' ) ) {
            $score += 500;
        }

        if ( preg_match( '/<style\b[^>]*\bdata-related=["\']n2-ss-/i', $head ) ) {
            $score += 250;
        }

        if ( PageCacheSmartSliderHeadReplenisher::blocksCacheStorage( $html ) ) {
            $score -= 2000;
        }

        return $score;
    }

    public static function extractHead( string $html ): string
    {
        if ( false === stripos( $html, '</head>' ) ) {
            return '';
        }

        $headEnd = (int) stripos( $html, '</head>' );

        return substr( $html, 0, $headEnd );
    }
}
