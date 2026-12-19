<?php

namespace Beky\CachePilot\Cache\External;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Helpers\DebugLog;

/**
 * Purges an Nginx FastCGI/proxy cache (or a Varnish-style proxy) on self-managed servers.
 *
 * Modes:
 * - path:         delete cache files under fastcgi_cache_path (PHP must be able to write there).
 * - purge_get:    request /purge/<path> (ngx_cache_purge module).
 * - purge_method: send an HTTP PURGE request for each URL (ngx_cache_purge "purge" method, Varnish).
 */
final class NginxCacheProvider implements ExternalCacheProviderInterface
{
    /** Never delete more than this many files in one purge. */
    private const MAX_FILES = 200000;

    private ExternalCacheSettings $settings;

    public function __construct( ExternalCacheSettings $settings )
    {
        $this->settings = $settings;
    }

    public function id(): string
    {
        return 'nginx';
    }

    public function label(): string
    {
        return __( 'Nginx / proxy cache', 'beky-cache-pilot' );
    }

    public function isActive(): bool
    {
        return 'off' !== $this->settings->nginxMode();
    }

    public function purgeAll( bool $deep = false ): ExternalPurgeResult
    {
        switch ( $this->settings->nginxMode() ) {
            case 'path':
                return $this->purgeAllFiles();
            case 'purge_get':
                // ngx_cache_purge builds with wildcard support accept "/purge/*".
                return $this->sendRequests( [ home_url( '/*' ) ], 'GET' );
            case 'purge_method':
                return $this->sendRequests( [ home_url( '/*' ), home_url( '/' ) ], 'PURGE' );
        }

        return new ExternalPurgeResult( $this->id(), $this->label(), true, __( 'Off.', 'beky-cache-pilot' ) );
    }

    public function purgeUrls( array $urls ): ExternalPurgeResult
    {
        switch ( $this->settings->nginxMode() ) {
            case 'path':
                return $this->purgeUrlFiles( $urls );
            case 'purge_get':
                return $this->sendRequests( $urls, 'GET' );
            case 'purge_method':
                return $this->sendRequests( $urls, 'PURGE' );
        }

        return new ExternalPurgeResult( $this->id(), $this->label(), true, __( 'Off.', 'beky-cache-pilot' ) );
    }

    /**
     * Resolve and check the configured cache directory.
     *
     * @return string|\WP_Error
     */
    public function resolveCachePath()
    {
        $raw = $this->settings->nginxPath();
        if ( '' === $raw ) {
            return new \WP_Error( 'nginx_path_missing', __( 'Set the Nginx cache path (fastcgi_cache_path).', 'beky-cache-pilot' ) );
        }

        $real = realpath( $raw );
        if ( false === $real || ! is_dir( $real ) ) {
            return new \WP_Error( 'nginx_path_missing', __( 'The Nginx cache path does not exist or PHP cannot read it.', 'beky-cache-pilot' ) );
        }

        $real = untrailingslashit( wp_normalize_path( $real ) );
        if ( ! self::isSafeCacheDirectory( $real ) ) {
            return new \WP_Error( 'nginx_path_unsafe', __( 'Refusing to purge this path: it is a system directory or contains the WordPress install.', 'beky-cache-pilot' ) );
        }

        if ( ! wp_is_writable( $real ) ) {
            return new \WP_Error( 'nginx_path_readonly', __( 'PHP cannot write to the Nginx cache path; ask the host to give the PHP user access, or use a purge URL mode.', 'beky-cache-pilot' ) );
        }

        return $real;
    }

    /**
     * A cache directory must be at least two levels deep, must not be a well-known
     * system directory, and must not contain (or sit inside) the WordPress install.
     */
    public static function isSafeCacheDirectory( string $path ): bool
    {
        $path = untrailingslashit( wp_normalize_path( $path ) );
        if ( '' === $path || '/' === $path || 1 === preg_match( '#^[a-zA-Z]:$#', $path ) ) {
            return false;
        }

        $segments = array_values( array_filter( explode( '/', $path ), 'strlen' ) );
        if ( count( $segments ) < 2 ) {
            return false;
        }

        $blocked = [ '/bin', '/boot', '/dev', '/etc', '/home', '/lib', '/lib64', '/opt', '/proc', '/root', '/run', '/sbin', '/srv', '/sys', '/tmp', '/usr', '/var', '/var/www', '/var/lib', '/var/log', '/var/cache', '/var/run', '/var/tmp' ];
        if ( in_array( strtolower( $path ), $blocked, true ) ) {
            return false;
        }

        $protected = [ ABSPATH, WP_CONTENT_DIR ];
        if ( defined( 'WP_PLUGIN_DIR' ) ) {
            $protected[] = WP_PLUGIN_DIR;
        }
        foreach ( $protected as $dir ) {
            $dir = untrailingslashit( wp_normalize_path( (string) $dir ) );
            if ( '' === $dir ) {
                continue;
            }
            // The cache path must not be the install, an ancestor of it, or inside it.
            if ( $path === $dir || 0 === strpos( $dir . '/', $path . '/' ) || 0 === strpos( $path . '/', $dir . '/' ) ) {
                return false;
            }
        }

        return true;
    }

    private function purgeAllFiles(): ExternalPurgeResult
    {
        $root = $this->resolveCachePath();
        if ( is_wp_error( $root ) ) {
            return new ExternalPurgeResult( $this->id(), $this->label(), false, $root->get_error_message() );
        }

        $deleted = 0;
        $failed = 0;

        try {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator( $root, \FilesystemIterator::SKIP_DOTS ),
                \RecursiveIteratorIterator::CHILD_FIRST
            );

            foreach ( $iterator as $item ) {
                /** @var \SplFileInfo $item */
                if ( $item->isLink() ) {
                    continue;
                }

                $name = $item->getFilename();
                if ( $item->isDir() ) {
                    // Nginx "levels" directories are 1-2 hex characters; remove them when empty.
                    if ( 1 === preg_match( '/^[a-f0-9]{1,2}$/', $name ) ) {
                        @rmdir( $item->getPathname() ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- non-empty dirs stay.
                    }
                    continue;
                }

                // Only Nginx cache entries: md5 file names (temp files carry a numeric suffix).
                if ( 1 !== preg_match( '/^[a-f0-9]{32}(\.\d+)?$/', $name ) ) {
                    continue;
                }

                if ( @unlink( $item->getPathname() ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
                    ++$deleted;
                } else {
                    ++$failed;
                }

                if ( $deleted + $failed >= self::MAX_FILES ) {
                    break;
                }
            }
        } catch ( \Throwable $e ) {
            DebugLog::write( 'Nginx cache purge failed: ' . $e->getMessage() );

            return new ExternalPurgeResult( $this->id(), $this->label(), false, $e->getMessage() );
        }

        if ( $failed > 0 ) {
            return new ExternalPurgeResult(
                $this->id(),
                $this->label(),
                false,
                /* translators: 1: number of deleted files, 2: number of files that could not be deleted */
                sprintf( __( 'Deleted %1$d cache files; %2$d could not be deleted (file permissions).', 'beky-cache-pilot' ), $deleted, $failed )
            );
        }

        return new ExternalPurgeResult(
            $this->id(),
            $this->label(),
            true,
            /* translators: %d: number of deleted files */
            sprintf( __( 'Deleted %d cache files.', 'beky-cache-pilot' ), $deleted )
        );
    }

    /**
     * @param string[] $urls
     */
    private function purgeUrlFiles( array $urls ): ExternalPurgeResult
    {
        $root = $this->resolveCachePath();
        if ( is_wp_error( $root ) ) {
            return new ExternalPurgeResult( $this->id(), $this->label(), false, $root->get_error_message() );
        }

        $deleted = 0;
        foreach ( $urls as $url ) {
            foreach ( $this->cacheKeysForUrl( $url ) as $key ) {
                $hash = md5( $key );
                foreach ( $this->candidatePaths( $root, $hash ) as $file ) {
                    if ( is_file( $file ) && ! is_link( $file ) && @unlink( $file ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
                        ++$deleted;
                    }
                }
            }
        }

        return new ExternalPurgeResult(
            $this->id(),
            $this->label(),
            true,
            /* translators: %d: number of deleted files */
            sprintf( __( 'Deleted %d cache files.', 'beky-cache-pilot' ), $deleted )
        );
    }

    /**
     * Cache keys Nginx would use for a URL. The default matches the common
     * fastcgi_cache_key "$scheme$request_method$host$request_uri"; override it with the
     * beky_cachepilot_nginx_cache_keys filter if the server uses another key.
     *
     * @return string[]
     */
    private function cacheKeysForUrl( string $url ): array
    {
        $parts = wp_parse_url( $url );
        if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
            return [];
        }

        $scheme = $parts['scheme'] ?? 'https';
        $uri = ( $parts['path'] ?? '/' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
        $keys = [];
        foreach ( [ 'GET', 'HEAD' ] as $method ) {
            $keys[] = $scheme . $method . $parts['host'] . $uri;
        }

        return (array) apply_filters( 'beky_cachepilot_nginx_cache_keys', $keys, $url );
    }

    /**
     * File locations for a cache hash under the common "levels" layouts.
     *
     * @return string[]
     */
    private function candidatePaths( string $root, string $hash ): array
    {
        $levels = (array) apply_filters( 'beky_cachepilot_nginx_cache_levels', [ [ 1, 2 ], [], [ 1 ], [ 2 ], [ 2, 2 ], [ 1, 1 ] ] );
        $paths = [];

        foreach ( $levels as $layout ) {
            $dirs = [];
            $offset = strlen( $hash );
            foreach ( (array) $layout as $width ) {
                $width = (int) $width;
                $offset -= $width;
                if ( $width < 1 || $offset < 0 ) {
                    continue 2;
                }
                $dirs[] = substr( $hash, $offset, $width );
            }
            $paths[] = $root . '/' . ( [] === $dirs ? '' : implode( '/', $dirs ) . '/' ) . $hash;
        }

        return array_values( array_unique( $paths ) );
    }

    /**
     * @param string[] $urls
     */
    private function sendRequests( array $urls, string $method ): ExternalPurgeResult
    {
        $sent = 0;
        $errors = [];

        foreach ( array_values( array_unique( $urls ) ) as $url ) {
            $target = 'GET' === $method ? $this->purgePathUrl( $url ) : $url;
            /**
             * Filters the URL a purge request is sent to, e.g. to send it to
             * http://127.0.0.1 with a Host header when the site is behind a CDN.
             */
            $target = (string) apply_filters( 'beky_cachepilot_nginx_purge_request_url', $target, $url, $method );
            if ( '' === $target ) {
                continue;
            }

            $response = wp_remote_request(
                $target,
                (array) apply_filters(
                    'beky_cachepilot_nginx_purge_request_args',
                    [
                        'method' => $method,
                        'timeout' => 5,
                        'redirection' => 0,
                        // Filter this to false for a loopback purge to a self-signed certificate.
                        'sslverify' => true,
                        'headers' => [ 'X-Beky-CachePilot-Purge' => '1' ],
                    ],
                    $url
                )
            );

            if ( is_wp_error( $response ) ) {
                $errors[] = $response->get_error_message();
                continue;
            }

            $code = (int) wp_remote_retrieve_response_code( $response );
            $body = (string) wp_remote_retrieve_body( $response );
            if ( self::looksLikeSitePage( $body ) ) {
                // No purge handler answered: the request fell through to WordPress.
                $errors[] = __( 'The server has no purge handler (the request reached WordPress). Install ngx_cache_purge or use another method; on cPanel, leave this off: the cPanel NGINX cache is cleared automatically.', 'beky-cache-pilot' );
                break;
            }
            // 404/412 from the purge module = nothing was cached for that URL, which is fine.
            if ( ( $code >= 200 && $code < 300 ) || 404 === $code || 412 === $code ) {
                ++$sent;
            } else {
                /* translators: 1: HTTP status code, 2: URL */
                $errors[] = sprintf( __( 'HTTP %1$d for %2$s', 'beky-cache-pilot' ), $code, $target );
            }
        }

        if ( [] !== $errors ) {
            return new ExternalPurgeResult( $this->id(), $this->label(), false, implode( '; ', array_slice( $errors, 0, 3 ) ) );
        }

        return new ExternalPurgeResult(
            $this->id(),
            $this->label(),
            true,
            /* translators: %d: number of purge requests */
            sprintf( __( 'Sent %d purge requests.', 'beky-cache-pilot' ), $sent )
        );
    }

    /**
     * A purge module answers with a short status page; a full WordPress page means the
     * purge URL was simply served by the site.
     */
    private static function looksLikeSitePage( string $body ): bool
    {
        if ( strlen( $body ) < 2048 ) {
            return false;
        }

        return false !== stripos( $body, '/wp-content/' ) || false !== stripos( $body, '/wp-includes/' ) || false !== stripos( $body, 'wp-json' );
    }

    private function purgePathUrl( string $url ): string
    {
        $parts = wp_parse_url( $url );
        if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
            return '';
        }

        $scheme = $parts['scheme'] ?? 'https';
        $port = isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '';
        $path = $parts['path'] ?? '/';
        $query = isset( $parts['query'] ) ? '?' . $parts['query'] : '';

        return $scheme . '://' . $parts['host'] . $port . '/purge' . $path . $query;
    }
}
