<?php

namespace Beky\CachePilot\Intelligence;

defined( 'ABSPATH' ) || exit;

/**
 * Normalize URLs to path keys for report / vitals storage.
 */
final class UrlNormalizer
{
    public static function pathFromUrl( string $url ): string
    {
        $url = trim( $url );
        if ( '' === $url ) {
            return '/';
        }

        $parts = wp_parse_url( $url );
        if ( ! is_array( $parts ) ) {
            return '/';
        }

        $path = isset( $parts['path'] ) ? (string) $parts['path'] : '/';
        if ( '' === $path ) {
            $path = '/';
        }

        $path = '/' . ltrim( $path, '/' );
        if ( '/' !== $path ) {
            $path = untrailingslashit( $path );
        }

        $homePath = (string) ( wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ?: '/' );
        $homePath = '/' === $homePath ? '' : untrailingslashit( $homePath );
        if ( '' !== $homePath && 0 === strpos( $path, $homePath ) ) {
            $path = substr( $path, strlen( $homePath ) ) ?: '/';
            $path = '/' . ltrim( $path, '/' );
            if ( '/' !== $path ) {
                $path = untrailingslashit( $path );
            }
        }

        return $path;
    }

    public static function currentPath(): string
    {
        $uri = '/';
        if ( isset( $_SERVER['REQUEST_URI'] ) ) {
            $uri = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) );
        }
        $parts = wp_parse_url( $uri );
        $path = is_array( $parts ) && isset( $parts['path'] ) ? (string) $parts['path'] : '/';

        return self::pathFromUrl( home_url( $path ) );
    }

    public static function toAbsolute( string $pathOrUrl ): string
    {
        if ( 0 === stripos( $pathOrUrl, 'http://' ) || 0 === stripos( $pathOrUrl, 'https://' ) ) {
            return esc_url_raw( $pathOrUrl );
        }

        return esc_url_raw( home_url( $pathOrUrl ) );
    }
}
