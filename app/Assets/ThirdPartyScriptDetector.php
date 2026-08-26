<?php

namespace Beky\CachePilot\Assets;

/**
 * Detects third-party script URLs by comparing hosts to the current WordPress site.
 */
final class ThirdPartyScriptDetector
{
    /** @var string[] */
    private const LOCAL_HOST_ALIASES = [ 'localhost', '127.0.0.1', '::1' ];

    public function siteHost(): string
    {
        $site = wp_parse_url( home_url( '/' ) );
        if ( ! is_array( $site ) || empty( $site['host'] ) ) {
            return '';
        }

        return $this->normalizeHost( (string) $site['host'] );
    }

    public function normalizeHost( string $host ): string
    {
        $host = strtolower( trim( $host ) );
        if ( 0 === strpos( $host, 'www.' ) ) {
            $host = substr( $host, 4 );
        }

        return $host;
    }

    public function hostsAreEquivalent( string $host, string $siteHost ): bool
    {
        $host = $this->normalizeHost( $host );
        $siteHost = $this->normalizeHost( $siteHost );
        if ( '' === $host || '' === $siteHost ) {
            return false;
        }

        if ( $host === $siteHost ) {
            return true;
        }

        return in_array( $host, self::LOCAL_HOST_ALIASES, true )
            && in_array( $siteHost, self::LOCAL_HOST_ALIASES, true );
    }

    public function hostFromUrl( string $url, string $pageUrl ): string
    {
        $absolute = $this->toAbsoluteUrl( $url, $pageUrl );
        if ( '' === $absolute ) {
            return '';
        }

        $host = wp_parse_url( $absolute, PHP_URL_HOST );

        return is_string( $host ) ? $this->normalizeHost( $host ) : '';
    }

    public function isThirdPartyUrl( string $url, string $pageUrl ): bool
    {
        $host = $this->hostFromUrl( $url, $pageUrl );
        if ( '' === $host ) {
            return false;
        }

        return ! $this->hostsAreEquivalent( $host, $this->siteHost() );
    }

    /**
     * @return string[]
     */
    public function extractUrlsFromContent( string $content ): array
    {
        $content = html_entity_decode( $content, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        $content = str_replace( '\\/', '/', $content );

        if ( ! preg_match_all( '#(?:https?:)?//[^\s"\'<>\\\)]+#i', $content, $matches ) ) {
            return [];
        }

        $urls = [];
        foreach ( $matches[0] as $match ) {
            $url = trim( (string) $match );
            if ( '' === $url ) {
                continue;
            }

            if ( 0 === strpos( $url, '//' ) ) {
                $url = 'https:' . $url;
            }

            $urls[] = $url;
        }

        return array_values( array_unique( $urls ) );
    }

    /**
     * @return string[]
     */
    public function extractThirdPartyUrls( string $content, string $pageUrl ): array
    {
        $thirdParty = [];
        foreach ( $this->extractUrlsFromContent( $content ) as $url ) {
            if ( $this->isThirdPartyUrl( $url, $pageUrl ) ) {
                $thirdParty[] = $url;
            }
        }

        return array_values( array_unique( $thirdParty ) );
    }

    public function isThirdPartyScript( string $handle, string $srcOrBody, string $pageUrl ): string
    {
        unset( $handle );

        $srcOrBody = html_entity_decode( $srcOrBody, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        $trimmed = trim( $srcOrBody );
        if ( '' === $trimmed ) {
            return '';
        }

        if ( $this->looksLikeScriptSrc( $trimmed ) && $this->isThirdPartyUrl( $trimmed, $pageUrl ) ) {
            return $trimmed;
        }

        foreach ( $this->extractThirdPartyUrls( $srcOrBody, $pageUrl ) as $url ) {
            return $url;
        }

        return '';
    }

    public function toAbsoluteUrl( string $url, string $pageUrl ): string
    {
        $url = trim( html_entity_decode( $url, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
        if ( '' === $url || 0 === strpos( $url, 'data:' ) ) {
            return '';
        }

        if ( preg_match( '#^https?://#i', $url ) ) {
            return esc_url_raw( $url );
        }

        if ( 0 === strpos( $url, '//' ) ) {
            $scheme = wp_parse_url( $pageUrl, PHP_URL_SCHEME );

            return esc_url_raw( ( is_string( $scheme ) && '' !== $scheme ? $scheme : 'https' ) . ':' . $url );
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

    private function looksLikeScriptSrc( string $value ): bool
    {
        if ( preg_match( '#^(https?:)?//#i', $value ) ) {
            return true;
        }

        return (bool) preg_match( '#^/[^\s<>"\']+$#', $value );
    }
}
