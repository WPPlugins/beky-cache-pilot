<?php

namespace Beky\CachePilot\Cache\Asset;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Cache\External\ExternalCacheSettings;

/**
 * Adds each local theme/plugin stylesheet's and script's modification time to its
 * ?ver= query, so a rebuilt file (a Tailwind build, a theme deploy) gets a new URL
 * and browsers, the host CDN and Cloudflare fetch it instead of serving the old copy.
 */
final class AssetVersionBuster
{
    private ExternalCacheSettings $settings;

    /** @var array<string, string> */
    private array $memo = [];

    private string $contentUrlPath = '';

    public function __construct( ExternalCacheSettings $settings )
    {
        $this->settings = $settings;
    }

    public function register(): void
    {
        if ( is_admin() || ! $this->settings->isAssetVersioningEnabled() ) {
            return;
        }

        add_filter( 'style_loader_src', [ $this, 'filterSrc' ], 20, 1 );
        add_filter( 'script_loader_src', [ $this, 'filterSrc' ], 20, 1 );
    }

    /**
     * @param mixed $src
     * @return mixed
     */
    public function filterSrc( $src )
    {
        if ( ! is_string( $src ) || '' === $src ) {
            return $src;
        }

        if ( isset( $this->memo[ $src ] ) ) {
            return $this->memo[ $src ];
        }

        $out = $src;
        $path = $this->localPath( $src );
        if ( null !== $path ) {
            $mtime = @filemtime( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
            if ( false !== $mtime ) {
                $query = (string) wp_parse_url( $src, PHP_URL_QUERY );
                parse_str( $query, $args );
                $ver = isset( $args['ver'] ) && is_scalar( $args['ver'] ) ? (string) $args['ver'] : '';
                $stamp = base_convert( (string) $mtime, 10, 36 );
                if ( '' === $ver || false === strpos( $ver, $stamp ) ) {
                    $out = add_query_arg( 'ver', rawurlencode( ( '' !== $ver ? $ver . '.' : '' ) . $stamp ), $src );
                }
            }
        }

        $this->memo[ $src ] = $out;

        return $out;
    }

    private function localPath( string $src ): ?string
    {
        if ( 0 === strpos( $src, '//' ) ) {
            $src = ( is_ssl() ? 'https:' : 'http:' ) . $src;
        }

        $host = wp_parse_url( $src, PHP_URL_HOST );
        if ( is_string( $host ) && ! AssetUrlNormalizer::isSameOrigin( $src ) ) {
            return null;
        }

        $path = wp_parse_url( $src, PHP_URL_PATH );
        if ( ! is_string( $path ) || '' === $path ) {
            return null;
        }

        $path = wp_normalize_path( rawurldecode( $path ) );
        if ( 1 === preg_match( '#(^|/)\.\.(/|$)#', $path ) || 1 !== preg_match( '#\.(css|js)$#i', $path ) ) {
            return null;
        }

        $contentPath = $this->contentUrlPath();
        if ( 0 !== strpos( $path, $contentPath ) ) {
            return null;
        }

        $relative = ltrim( substr( $path, strlen( $contentPath ) ), '/' );
        // Themes and plugins only: uploads (Elementor CSS etc.) already carry their own versions.
        if ( 0 !== strpos( $relative, 'themes/' ) && 0 !== strpos( $relative, 'plugins/' ) ) {
            return null;
        }

        if ( ! (bool) apply_filters( 'beky_cachepilot_version_asset_by_mtime', true, $src ) ) {
            return null;
        }

        $file = wp_normalize_path( WP_CONTENT_DIR . '/' . $relative );

        return is_file( $file ) ? $file : null;
    }

    private function contentUrlPath(): string
    {
        if ( '' === $this->contentUrlPath ) {
            $parsed = wp_parse_url( content_url( '/' ), PHP_URL_PATH );
            $this->contentUrlPath = trailingslashit( wp_normalize_path( is_string( $parsed ) && '' !== $parsed ? $parsed : '/wp-content/' ) );
        }

        return $this->contentUrlPath;
    }
}
