<?php

namespace Beky\CachePilot\Assets\Lcp;

/**
 * Normalized LCP target (img tag and/or background URL).
 *
 * @phpstan-type LcpCandidate array{
 *   url: string,
 *   tag: string,
 *   srcset: string,
 *   type: 'img'|'background',
 *   source: string,
 *   priority: int
 * }
 */
final class LcpImageCandidate
{
    /**
     * @return LcpCandidate
     */
    public static function img( string $url, string $tag, string $srcset, string $source, int $priority ): array
    {
        return [
            'url' => $url,
            'tag' => $tag,
            'srcset' => $srcset,
            'type' => 'img',
            'source' => $source,
            'priority' => $priority,
        ];
    }

    /**
     * @return LcpCandidate
     */
    public static function background( string $url, string $source, int $priority ): array
    {
        return [
            'url' => $url,
            'tag' => '',
            'srcset' => '',
            'type' => 'background',
            'source' => $source,
            'priority' => $priority,
        ];
    }

    /**
     * @param LcpCandidate $a
     * @param LcpCandidate $b
     */
    public static function compare( array $a, array $b ): int
    {
        return $b['priority'] <=> $a['priority'];
    }

    public static function normalizeUrl( string $src ): string
    {
        $src = trim( html_entity_decode( $src, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
        if ( '' === $src || 0 === strpos( $src, 'data:' ) ) {
            return '';
        }

        if ( preg_match( '#^https?://#i', $src ) ) {
            return $src;
        }

        if ( 0 === strpos( $src, '//' ) ) {
            $scheme = is_ssl() ? 'https:' : 'http:';

            return $scheme . $src;
        }

        return (string) home_url( $src );
    }

    public static function isSkippableUrl( string $url, string $context = '' ): bool
    {
        $haystack = strtolower( $url . ' ' . $context );
        $skip = [ 'logo', 'icon', 'avatar', 'gravatar', 'spinner', 'placeholder', '1x1', 'pixel', 'tracking', 'svg' ];

        foreach ( $skip as $needle ) {
            if ( false !== strpos( $haystack, $needle ) ) {
                return true;
            }
        }

        return (bool) apply_filters( 'beky_cachepilot_lcp_skip_image', false, $context, $url );
    }
}
