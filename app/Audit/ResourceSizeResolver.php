<?php

namespace Beky\CachePilot\Audit;

use Beky\CachePilot\Assets\Images\AttachmentImageHelper;

/**
 * Resolves transfer sizes for audit resources (admin-only, bounded HEAD requests).
 */
final class ResourceSizeResolver
{
    private const MAX_REMOTE_LOOKUPS = 48;

    /** @var array<string, int> */
    private array $cache = [];

    private int $remoteLookups = 0;

    /**
     * @param string $url      Absolute or root-relative URL.
     * @param string $pageUrl  Page URL used to resolve relative paths.
     */
    public function absoluteUrl( string $url, string $pageUrl ): string
    {
        return $this->toAbsoluteUrl( $url, $pageUrl );
    }

    /**
     * @param string $url      Absolute or root-relative URL.
     * @param string $pageUrl  Page URL used to resolve relative paths.
     */
    public function resolveBytes( string $url, string $pageUrl ): int
    {
        $absolute = $this->toAbsoluteUrl( $url, $pageUrl );
        if ( '' === $absolute ) {
            return 0;
        }

        if ( isset( $this->cache[ $absolute ] ) ) {
            return $this->cache[ $absolute ];
        }

        $local = AttachmentImageHelper::fileSizeForUrl( $absolute );
        if ( $local > 0 ) {
            $this->cache[ $absolute ] = $local;

            return $local;
        }

        if ( $this->remoteLookups >= self::MAX_REMOTE_LOOKUPS ) {
            $this->cache[ $absolute ] = 0;

            return 0;
        }

        ++$this->remoteLookups;
        $bytes = $this->headContentLength( $absolute );
        $this->cache[ $absolute ] = $bytes;

        return $bytes;
    }

    private function headContentLength( string $url ): int
    {
        $response = wp_remote_head(
            $url,
            [
                'timeout' => 5,
                'redirection' => 2,
                'sslverify' => apply_filters( 'beky_cachepilot_https_local_sslverify', false, $url ),
            ]
        );

        if ( is_wp_error( $response ) ) {
            return 0;
        }

        $length = wp_remote_retrieve_header( $response, 'content-length' );
        if ( is_array( $length ) ) {
            $length = reset( $length );
        }

        return is_numeric( $length ) ? max( 0, (int) $length ) : 0;
    }

    private function toAbsoluteUrl( string $url, string $pageUrl ): string
    {
        $url = trim( html_entity_decode( $url, ENT_QUOTES, 'UTF-8' ) );
        if ( '' === $url || 0 === strpos( $url, 'data:' ) ) {
            return '';
        }

        if ( preg_match( '#^https?://#i', $url ) ) {
            return esc_url_raw( $url );
        }

        if ( 0 === strpos( $url, '//' ) ) {
            $scheme = wp_parse_url( $pageUrl, PHP_URL_SCHEME );

            return esc_url_raw( ( is_string( $scheme ) ? $scheme : 'https' ) . ':' . $url );
        }

        $base = wp_parse_url( $pageUrl );
        if ( ! is_array( $base ) || empty( $base['host'] ) ) {
            return esc_url_raw( home_url( $url ) );
        }

        $scheme = isset( $base['scheme'] ) ? (string) $base['scheme'] : 'https';
        $host = (string) $base['host'];
        $port = isset( $base['port'] ) ? ':' . (int) $base['port'] : '';
        $origin = $scheme . '://' . $host . $port;

        if ( 0 === strpos( $url, '/' ) ) {
            return esc_url_raw( $origin . $url );
        }

        $path = isset( $base['path'] ) ? (string) $base['path'] : '/';
        $dir = preg_replace( '#/[^/]*$#', '/', $path );
        if ( ! is_string( $dir ) ) {
            $dir = '/';
        }

        return esc_url_raw( $origin . $dir . $url );
    }
}
