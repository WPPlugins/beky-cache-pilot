<?php

namespace Beky\CachePilot\Cache\Asset;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Helpers\DebugLog;

/**
 * Mirrors local and external static assets into the asset cache store.
 */
final class AssetMirror
{
    private AssetCacheConfig $config;

    private AssetCacheWriter $writer;

    /**
     * @var array<string, array{public_url: string, type: string, extension: string, hash: string}>
     */
    private array $resolved = [];

    public function __construct( AssetCacheConfig $config, AssetCacheWriter $writer )
    {
        $this->config = $config;
        $this->writer = $writer;
    }

    /**
     * @return array{public_url: string, type: string, extension: string, hash: string}|null
     */
    public function mirror( string $url ): ?array
    {
        $normalized = AssetUrlNormalizer::normalize( $url );
        if ( '' === $normalized ) {
            return null;
        }

        if ( isset( $this->resolved[ $normalized ] ) ) {
            return $this->resolved[ $normalized ];
        }

        if ( ! $this->isEligible( $normalized ) ) {
            return null;
        }

        $hash = AssetUrlNormalizer::cacheKey( $normalized . $this->localFingerprint( $normalized ) );
        $type = $this->detectType( $normalized );
        $isSameOrigin = AssetUrlNormalizer::isSameOrigin( $normalized );

        // Other sites' scripts (forms, payments, analytics, embeds) load from their own
        // servers: a local copy goes stale, and some refuse to work from another origin.
        if ( 'js' === $type && ! $isSameOrigin ) {
            return null;
        }

        $ext = '' === $type ? '' : $this->detectExtension( $normalized, $type );

        if ( '' !== $type && $this->writer->fileExists( $hash, $type, $ext ) ) {
            $result = [
                'public_url' => $this->writer->getPublicUrl( $hash, $type, $ext ),
                'type'       => $type,
                'extension'  => $ext,
                'hash'       => $hash,
            ];
            $this->resolved[ $normalized ] = $result;

            return $result;
        }

        $bytes = $this->fetchBytes( $normalized );
        if ( null === $bytes ) {
            DebugLog::write( 'Static asset mirror failed: ' . $normalized );
            return null;
        }

        $maxBytes = $this->maxBytesForType( '' === $type ? 'images' : $type );
        if ( strlen( $bytes ) > $maxBytes ) {
            DebugLog::write( 'Static asset mirror skipped (too large): ' . $normalized );
            return null;
        }

        $mime = $this->detectMime( $bytes, $normalized );
        // finfo sniffs CSS/JS source as text/plain (there's no magic number for
        // them). Trust the .css/.js URL for that case only; anything else a
        // text sniff returns (e.g. text/html error pages) is still rejected.
        if ( 'text/plain' === strtolower( $mime ) && in_array( $type, [ 'css', 'js' ], true ) ) {
            $mime = 'css' === $type ? 'text/css' : 'application/javascript';
        }
        if ( ! $this->isAllowedMime( $mime ) ) {
            DebugLog::write( 'Static asset mirror skipped (mime): ' . $normalized . ' mime=' . $mime );
            return null;
        }

        // No file extension in the address: type it from its content, or leave it alone.
        if ( '' === $type ) {
            $type = self::typeFromMime( $mime );
            $ext = self::extensionFromMime( $mime );
            if ( '' === $type || '' === $ext || ( 'js' === $type && ! $isSameOrigin ) ) {
                DebugLog::write( 'Static asset mirror skipped (unknown type): ' . $normalized . ' mime=' . $mime );
                return null;
            }
            if ( $this->writer->fileExists( $hash, $type, $ext ) ) {
                $result = [
                    'public_url' => $this->writer->getPublicUrl( $hash, $type, $ext ),
                    'type'       => $type,
                    'extension'  => $ext,
                    'hash'       => $hash,
                ];
                $this->resolved[ $normalized ] = $result;

                return $result;
            }
        }

        $meta = [
            'original_url' => $normalized,
            'mime'         => $mime,
            'type'         => $type,
            'extension'    => $ext,
        ];

        if ( ! $this->writer->write( $hash, $bytes, $type, $ext, $meta ) ) {
            return null;
        }

        $result = [
            'public_url' => $this->writer->getPublicUrl( $hash, $type, $ext ),
            'type'       => $type,
            'extension'  => $ext,
            'hash'       => $hash,
        ];
        $this->resolved[ $normalized ] = $result;

        return $result;
    }

    public function isEligible( string $normalizedUrl ): bool
    {
        if ( AssetUrlNormalizer::isSkippableScheme( $normalizedUrl ) ) {
            return false;
        }

        if ( ! apply_filters( 'beky_cachepilot_static_asset_cache_should_mirror', true, $normalizedUrl ) ) {
            return false;
        }

        $lower = strtolower( $normalizedUrl );
        // Skip remote embed hosts (only self-hosted / CDN video files are mirrored).
        $blocked = [
            'admin-ajax.php',
            'wp-json',
            'xmlrpc.php',
            'wp-cron.php',
            'wp-login.php',
            'youtube.com',
            'youtu.be',
            'youtube-nocookie.com',
            'vimeo.com',
            'player.vimeo.com',
            'vimeocdn.com',
            'dailymotion.com',
            'facebook.com/video',
        ];
        foreach ( $blocked as $fragment ) {
            if ( false !== strpos( $lower, $fragment ) ) {
                return false;
            }
        }

        if ( preg_match( '/\.php(?:\?|$)/i', $lower ) ) {
            return false;
        }

        $host = wp_parse_url( $normalizedUrl, PHP_URL_HOST );
        if ( is_string( $host ) ) {
            $hostLower = strtolower( $host );
            if ( in_array( $hostLower, $this->config->getExcludedHosts(), true ) ) {
                return false;
            }
        }

        $isSameOrigin = AssetUrlNormalizer::isSameOrigin( $normalizedUrl );
        if ( ! $isSameOrigin && ! $this->config->mirrorsExternal() ) {
            return false;
        }

        if ( $isSameOrigin ) {
            return $this->isAllowedLocalPath( $normalizedUrl );
        }

        if ( is_ssl() && 0 !== strpos( $lower, 'https://' ) ) {
            return false;
        }

        return true;
    }

    private function isAllowedLocalPath( string $url ): bool
    {
        $path = wp_parse_url( $url, PHP_URL_PATH );
        if ( ! is_string( $path ) ) {
            return false;
        }

        $normalizedPath = wp_normalize_path( $path );
        $allowed = [
            '/wp-content/themes/',
            '/wp-content/plugins/',
            '/wp-content/uploads/',
        ];

        foreach ( $allowed as $prefix ) {
            if ( false !== strpos( $normalizedPath, $prefix ) ) {
                return true;
            }
        }

        return false;
    }

    private function fetchBytes( string $normalizedUrl ): ?string
    {
        if ( AssetUrlNormalizer::isSameOrigin( $normalizedUrl ) ) {
            return $this->readLocalFile( $normalizedUrl );
        }

        // External hosts only (same-origin assets are read from disk above), so use
        // the safe variant that refuses private/reserved IP targets.
        $response = wp_safe_remote_get(
            $normalizedUrl,
            [
                'timeout'     => 15,
                'redirection' => 3,
                'sslverify'   => apply_filters( 'beky_cachepilot_https_local_sslverify', true ),
            ]
        );

        if ( is_wp_error( $response ) ) {
            return null;
        }

        $code = (int) wp_remote_retrieve_response_code( $response );
        if ( 200 !== $code ) {
            return null;
        }

        $body = wp_remote_retrieve_body( $response );

        return is_string( $body ) && '' !== $body ? $body : null;
    }

    /**
     * Same-origin files are keyed by their size and modification time as well as the URL,
     * so a rebuilt file (a Tailwind build, a theme deploy) whose ?ver= did not change gets
     * a fresh mirrored copy instead of the stale one.
     */
    private function localFingerprint( string $normalizedUrl ): string
    {
        if ( ! AssetUrlNormalizer::isSameOrigin( $normalizedUrl ) ) {
            return '';
        }

        $path = $this->urlToLocalPath( $normalizedUrl );
        if ( null === $path || ! is_file( $path ) ) {
            return '';
        }

        $mtime = @filemtime( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
        $size = @filesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

        return false === $mtime ? '' : '|' . $mtime . '|' . (int) $size;
    }

    private function readLocalFile( string $url ): ?string
    {
        $path = $this->urlToLocalPath( $url );
        if ( null === $path || ! is_readable( $path ) ) {
            return null;
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading local static asset.
        $bytes = @file_get_contents( $path );

        return false === $bytes ? null : $bytes;
    }

    private function urlToLocalPath( string $url ): ?string
    {
        $path = wp_parse_url( $url, PHP_URL_PATH );
        if ( ! is_string( $path ) || '' === $path ) {
            return null;
        }

        $normalizedPath = wp_normalize_path( rawurldecode( $path ) );
        // Asset URLs come from rendered page HTML (which can include author content);
        // never let "../" segments walk out of the allowed asset folders.
        if ( preg_match( '#(^|/)\.\.(/|$)#', $normalizedPath ) ) {
            return null;
        }

        $contentParsed  = wp_parse_url( content_url( '/' ) );
        $contentPath    = wp_normalize_path(
            is_array( $contentParsed ) && ! empty( $contentParsed['path'] )
                ? (string) $contentParsed['path']
                : '/wp-content/'
        );

        if ( 0 === strpos( $normalizedPath, $contentPath ) ) {
            $relative = substr( $normalizedPath, strlen( $contentPath ) );

            return wp_normalize_path( WP_CONTENT_DIR . '/' . ltrim( $relative, '/' ) );
        }

        $siteParsed = wp_parse_url( home_url( '/' ) );
        $sitePath   = wp_normalize_path(
            is_array( $siteParsed ) && ! empty( $siteParsed['path'] )
                ? (string) $siteParsed['path']
                : '/'
        );
        if ( 0 === strpos( $normalizedPath, $sitePath ) ) {
            $relative = substr( $normalizedPath, strlen( $sitePath ) );

            return wp_normalize_path( ABSPATH . ltrim( $relative, '/' ) );
        }

        return null;
    }

    private function detectType( string $url ): string
    {
        $path = wp_parse_url( $url, PHP_URL_PATH );
        $ext  = is_string( $path ) ? strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ) : '';

        if ( in_array( $ext, [ 'css' ], true ) ) {
            return 'css';
        }
        if ( in_array( $ext, [ 'js', 'mjs' ], true ) ) {
            return 'js';
        }
        if ( in_array( $ext, [ 'woff', 'woff2', 'ttf', 'otf', 'eot' ], true ) ) {
            return 'fonts';
        }
        if ( in_array( $ext, [ 'jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'avif', 'ico' ], true ) ) {
            return 'images';
        }
        if ( in_array( $ext, [ 'mp4', 'webm', 'ogg', 'ogv', 'm4v', 'mov' ], true ) ) {
            return 'videos';
        }

        $lower = strtolower( $url );
        if ( false !== strpos( $lower, '.css' ) ) {
            return 'css';
        }
        if ( false !== strpos( $lower, '.js' ) ) {
            return 'js';
        }
        if ( preg_match( '/\.(mp4|webm|ogg|ogv|m4v|mov)(?:\?|$)/i', $lower ) ) {
            return 'videos';
        }

        // Unknown from the address alone: decided from the downloaded content.
        return '';
    }

    /**
     * Copy folder for a content type, or '' when it is not one this cache keeps.
     */
    public static function typeFromMime( string $mime ): string
    {
        $mime = strtolower( trim( explode( ';', $mime )[0] ) );
        if ( 'text/css' === $mime ) {
            return 'css';
        }
        if ( in_array( $mime, [ 'text/javascript', 'application/javascript', 'application/x-javascript' ], true ) ) {
            return 'js';
        }
        if ( 0 === strpos( $mime, 'image/' ) ) {
            return 'images';
        }
        if ( 0 === strpos( $mime, 'font/' ) || in_array( $mime, [ 'application/font-woff', 'application/font-woff2', 'application/x-font-woff', 'application/vnd.ms-fontobject' ], true ) ) {
            return 'fonts';
        }

        return '';
    }

    /**
     * File extension a server will send with the right Content-Type, or ''.
     */
    public static function extensionFromMime( string $mime ): string
    {
        $map = [
            'text/css' => 'css',
            'text/javascript' => 'js',
            'application/javascript' => 'js',
            'application/x-javascript' => 'js',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
            'image/avif' => 'avif',
            'image/svg+xml' => 'svg',
            'image/x-icon' => 'ico',
            'image/vnd.microsoft.icon' => 'ico',
            'font/woff2' => 'woff2',
            'font/woff' => 'woff',
            'application/font-woff' => 'woff',
            'application/font-woff2' => 'woff2',
            'application/x-font-woff' => 'woff',
            'font/ttf' => 'ttf',
            'font/sfnt' => 'ttf',
            'font/otf' => 'otf',
            'application/vnd.ms-fontobject' => 'eot',
        ];
        $mime = strtolower( trim( explode( ';', $mime )[0] ) );

        return $map[ $mime ] ?? '';
    }

    private function detectExtension( string $url, string $type ): string
    {
        $path = wp_parse_url( $url, PHP_URL_PATH );
        $ext  = is_string( $path ) ? strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ) : '';

        if ( '' !== $ext ) {
            return preg_replace( '/[^a-z0-9]/', '', $ext ) ?: $this->defaultExtension( $type );
        }

        return $this->defaultExtension( $type );
    }

    private function defaultExtension( string $type ): string
    {
        switch ( $type ) {
            case 'css':
                return 'css';
            case 'js':
                return 'js';
            case 'fonts':
                return 'woff2';
            case 'videos':
                return 'mp4';
            default:
                return 'bin';
        }
    }

    private function maxBytesForType( string $type ): int
    {
        $default = $this->config->getMaxFileBytes();
        if ( 'videos' === $type ) {
            // Hosted background/hero videos often exceed the general image/CSS limit.
            $default = max( $default, 52428800 );
        }

        return (int) apply_filters( 'beky_cachepilot_static_asset_cache_max_file_bytes_for_type', $default, $type );
    }

    private function detectMime( string $bytes, string $url ): string
    {
        if ( function_exists( 'finfo_open' ) ) {
            $finfo = finfo_open( FILEINFO_MIME_TYPE );
            if ( false !== $finfo ) {
                $detected = finfo_buffer( $finfo, $bytes );
                if ( PHP_VERSION_ID < 80100 ) {
                    // finfo objects free themselves from PHP 8.1; finfo_close() is deprecated in 8.5.
                    finfo_close( $finfo );
                }
                if ( is_string( $detected ) && '' !== $detected ) {
                    return $detected;
                }
            }
        }

        $type = wp_check_filetype( basename( wp_parse_url( $url, PHP_URL_PATH ) ?: '' ) );

        return is_string( $type['type'] ) ? $type['type'] : 'application/octet-stream';
    }

    private function isAllowedMime( string $mime ): bool
    {
        $mime = strtolower( $mime );

        if ( in_array( $mime, [ 'text/css', 'text/javascript', 'application/javascript', 'application/x-javascript' ], true ) ) {
            return true;
        }

        if ( 0 === strpos( $mime, 'image/' ) ) {
            return true;
        }

        if ( 0 === strpos( $mime, 'font/' ) ) {
            return true;
        }

        if ( 0 === strpos( $mime, 'video/' ) ) {
            return true;
        }

        $allowed = [
            'application/font-woff',
            'application/font-woff2',
            'application/vnd.ms-fontobject',
            'application/octet-stream',
            'application/ogg',
            'application/mp4',
        ];

        return in_array( $mime, $allowed, true );
    }
}
