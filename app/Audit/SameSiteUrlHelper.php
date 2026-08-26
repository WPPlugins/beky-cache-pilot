<?php

namespace Beky\CachePilot\Audit;

/**
 * Determines whether a URL belongs to the current WordPress site.
 */
final class SameSiteUrlHelper
{
    public static function isSameSite( string $url ): bool
    {
        $target = wp_parse_url( $url );
        $site = wp_parse_url( home_url( '/' ) );

        if ( ! is_array( $target ) || ! is_array( $site ) || empty( $site['host'] ) ) {
            return false;
        }

        $targetHost = self::normalizeHost( (string) ( $target['host'] ?? '' ) );
        $siteHost = self::normalizeHost( (string) $site['host'] );

        if ( $targetHost === $siteHost ) {
            return true;
        }

        $aliases = [ 'localhost', '127.0.0.1', '::1' ];
        if ( in_array( $targetHost, $aliases, true ) && in_array( $siteHost, $aliases, true ) ) {
            return true;
        }

        if ( in_array( $targetHost, $aliases, true ) || in_array( $siteHost, $aliases, true ) ) {
            $targetPath = self::normalizePath( (string) ( $target['path'] ?? '/' ) );
            $sitePath = self::normalizePath( (string) ( $site['path'] ?? '/' ) );

            return $targetPath === $sitePath || '' === $sitePath || '/' === $sitePath;
        }

        return false;
    }

    public static function requestPath( string $url ): string
    {
        $parts = wp_parse_url( $url );
        if ( ! is_array( $parts ) ) {
            return '/';
        }

        $path = self::normalizePath( (string) ( $parts['path'] ?? '/' ) );
        if ( ! empty( $parts['query'] ) ) {
            $path .= '?' . (string) $parts['query'];
        }

        return $path;
    }

    public static function siteHostHeader(): string
    {
        $site = wp_parse_url( home_url( '/' ) );
        if ( ! is_array( $site ) || empty( $site['host'] ) ) {
            return '';
        }

        $host = (string) $site['host'];
        if ( ! empty( $site['port'] ) ) {
            $host .= ':' . (int) $site['port'];
        }

        return $host;
    }

    private static function normalizeHost( string $host ): string
    {
        return strtolower( trim( $host ) );
    }

    private static function normalizePath( string $path ): string
    {
        if ( '' === $path ) {
            return '/';
        }

        return '/' . ltrim( $path, '/' );
    }
}
