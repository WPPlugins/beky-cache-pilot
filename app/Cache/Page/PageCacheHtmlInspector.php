<?php

namespace Beky\CachePilot\Cache\Page;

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

        if ( ! preg_match_all( '/<link\b[^>]*\brel\s*=\s*["\']stylesheet["\'][^>]*>/i', $head, $matches ) ) {
            return false;
        }

        if ( count( $matches[0] ) < 5 ) {
            return false;
        }

        $lower = strtolower( $head );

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
