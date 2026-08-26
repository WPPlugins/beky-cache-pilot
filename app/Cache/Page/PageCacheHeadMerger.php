<?php

namespace Beky\CachePilot\Cache\Page;

/**
 * Merges richer head assets into a primary HTML capture without replacing its body.
 */
final class PageCacheHeadMerger
{
    public static function mergeIntoPrimary( string $primary, string $donor ): string
    {
        if ( '' === trim( $donor ) || $primary === $donor ) {
            return $primary;
        }

        if ( false === stripos( $primary, '</head>' ) ) {
            return $primary;
        }

        $donorHead = PageCacheHtmlInspector::extractHead( $donor );
        if ( '' === $donorHead ) {
            return $primary;
        }

        $injection = self::collectMissingHeadTags( $primary, $donorHead );
        if ( '' === trim( $injection ) ) {
            return $primary;
        }

        $replaced = preg_replace( '/<\/head>/i', $injection . '</head>', $primary, 1 );

        return is_string( $replaced ) ? $replaced : $primary;
    }

    private static function collectMissingHeadTags( string $primary, string $donorHead ): string
    {
        $tags = '';

        if ( preg_match_all( '/<link\b[^>]*>/i', $donorHead, $links ) ) {
            foreach ( $links[0] as $link ) {
                $tag = (string) $link;
                if ( self::tagMissingFromHtml( $primary, $tag ) ) {
                    $tags .= $tag . "\n";
                }
            }
        }

        if ( preg_match_all( '/<style\b[^>]*>.*?<\/style>/is', $donorHead, $styles ) ) {
            foreach ( $styles[0] as $style ) {
                $tag = (string) $style;
                if ( self::tagMissingFromHtml( $primary, $tag ) ) {
                    $tags .= $tag . "\n";
                }
            }
        }

        return $tags;
    }

    private static function tagMissingFromHtml( string $html, string $tag ): bool
    {
        if ( preg_match( '/\bhref=(["\'])([^"\']+)\1/i', $tag, $hrefMatch ) ) {
            return false === strpos( $html, (string) $hrefMatch[2] );
        }

        if ( preg_match( '/\bdata-related=(["\'])([^"\']+)\1/i', $tag, $relatedMatch ) ) {
            return false === strpos( $html, (string) $relatedMatch[2] );
        }

        if ( preg_match( '/\bid=(["\'])([^"\']+)\1/i', $tag, $idMatch ) ) {
            return false === strpos( $html, (string) $idMatch[2] );
        }

        $normalized = preg_replace( '/\s+/', ' ', trim( $tag ) );

        return is_string( $normalized ) && false === strpos( $html, $normalized );
    }
}
