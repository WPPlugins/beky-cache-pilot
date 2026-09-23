<?php

namespace Beky\CachePilot\Cache\Asset;

defined( 'ABSPATH' ) || exit;

/**
 * Normalizes asset URLs for cache keys and eligibility checks.
 */
final class AssetUrlNormalizer
{
    public static function normalize( string $url, ?string $baseUrl = null ): string
    {
        $url = trim( $url );
        if ( '' === $url ) {
            return '';
        }

        if ( 0 === strpos( $url, '//' ) ) {
            $url = ( is_ssl() ? 'https:' : 'http:' ) . $url;
        }

        if ( 0 === strpos( $url, '/' ) && null !== $baseUrl ) {
            $parsed = wp_parse_url( $baseUrl );
            if ( is_array( $parsed ) && ! empty( $parsed['scheme'] ) && ! empty( $parsed['host'] ) ) {
                $url = $parsed['scheme'] . '://' . $parsed['host']
                    . ( ! empty( $parsed['port'] ) ? ':' . $parsed['port'] : '' )
                    . $url;
            }
        }

        $url = esc_url_raw( $url, [ 'http', 'https' ] );
        if ( '' === $url ) {
            return '';
        }

        return $url;
    }

    public static function cacheKey( string $normalizedUrl ): string
    {
        return md5( strtolower( $normalizedUrl ) );
    }

    public static function isSameOrigin( string $url ): bool
    {
        $siteHost = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
        $urlHost  = wp_parse_url( $url, PHP_URL_HOST );

        if ( ! is_string( $siteHost ) || ! is_string( $urlHost ) ) {
            return false;
        }

        return strtolower( $siteHost ) === strtolower( $urlHost );
    }

    public static function isSkippableScheme( string $url ): bool
    {
        $lower = strtolower( $url );

        return 0 === strpos( $lower, 'data:' )
            || 0 === strpos( $lower, 'blob:' )
            || 0 === strpos( $lower, 'javascript:' )
            || 0 === strpos( $lower, 'mailto:' );
    }
}
