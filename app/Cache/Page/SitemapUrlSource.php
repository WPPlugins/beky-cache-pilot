<?php

namespace Beky\CachePilot\Cache\Page;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Helpers\DebugLog;

/**
 * Page URLs from the site's XML sitemap (WordPress core, Yoast, Rank Math, or a custom
 * address), handed to the cache warmer in batches so the whole site gets preloaded
 * over successive runs rather than only the most recent posts.
 */
final class SitemapUrlSource
{
    private const URLS_TRANSIENT = 'beky_cachepilot_sitemap_urls';

    private const CURSOR_OPTION = 'beky_cachepilot_sitemap_cursor';

    private const MAX_URLS = 5000;

    private const MAX_SITEMAPS = 100;

    public static function isEnabled(): bool
    {
        $settings = get_option( 'beky_cachepilot_settings', [] );

        return ! is_array( $settings ) || ! array_key_exists( 'preload_sitemap_enabled', $settings ) || ! empty( $settings['preload_sitemap_enabled'] );
    }

    /**
     * The next $count URLs after the cursor, skipping $exclude; advances the cursor.
     *
     * @param array<string, bool> $exclude URLs already chosen (keys).
     * @return string[]
     */
    public static function nextBatch( int $count, array $exclude = [] ): array
    {
        if ( $count < 1 || ! self::isEnabled() ) {
            return [];
        }

        $urls = self::urls();
        $total = count( $urls );
        if ( 0 === $total ) {
            return [];
        }

        $cursor = (int) get_option( self::CURSOR_OPTION, 0 );
        if ( $cursor >= $total ) {
            $cursor = 0;
        }

        $batch = [];
        $i = $cursor;
        while ( $i < $total && count( $batch ) < $count ) {
            if ( ! isset( $exclude[ $urls[ $i ] ] ) ) {
                $batch[] = $urls[ $i ];
            }
            ++$i;
        }

        update_option( self::CURSOR_OPTION, $i, false );

        return $batch;
    }

    /**
     * Whether a pass through the sitemap is under way (more batches to warm).
     */
    public static function hasRemaining(): bool
    {
        if ( ! self::isEnabled() ) {
            return false;
        }
        $cursor = (int) get_option( self::CURSOR_OPTION, 0 );

        return $cursor > 0 && $cursor < count( self::urls() );
    }

    /**
     * Start a fresh pass (after a full purge) and re-read the sitemap.
     */
    public static function reset(): void
    {
        update_option( self::CURSOR_OPTION, 0, false );
        delete_transient( self::URLS_TRANSIENT );
    }

    /**
     * @return array{total: int, cursor: int, source: string}
     */
    public static function status(): array
    {
        $cached = get_transient( self::URLS_TRANSIENT );

        return [
            'total' => is_array( $cached ) ? count( $cached['urls'] ?? [] ) : 0,
            'cursor' => (int) get_option( self::CURSOR_OPTION, 0 ),
            'source' => is_array( $cached ) ? (string) ( $cached['source'] ?? '' ) : '',
        ];
    }

    /**
     * All page URLs, cached for six hours.
     *
     * @return string[]
     */
    public static function urls(): array
    {
        $cached = get_transient( self::URLS_TRANSIENT );
        if ( is_array( $cached ) && isset( $cached['urls'] ) && is_array( $cached['urls'] ) ) {
            return $cached['urls'];
        }

        $source = '';
        $urls = [];
        foreach ( self::candidates() as $sitemap ) {
            $urls = self::collect( $sitemap );
            if ( [] !== $urls ) {
                $source = $sitemap;
                break;
            }
        }

        set_transient( self::URLS_TRANSIENT, [ 'urls' => $urls, 'source' => $source ], 6 * HOUR_IN_SECONDS );

        return $urls;
    }

    /**
     * @return string[]
     */
    private static function candidates(): array
    {
        $settings = get_option( 'beky_cachepilot_settings', [] );
        $custom = is_array( $settings ) && ! empty( $settings['preload_sitemap_url'] ) ? (string) $settings['preload_sitemap_url'] : '';

        $list = array_filter(
            [
                $custom,
                home_url( '/wp-sitemap.xml' ),
                home_url( '/sitemap_index.xml' ),
                home_url( '/sitemaps.xml' ),
                home_url( '/sitemap.xml' ),
            ]
        );

        return array_values( array_unique( (array) apply_filters( 'beky_cachepilot_preload_sitemaps', $list ) ) );
    }

    /**
     * Walk a sitemap (or sitemap index) breadth-first.
     *
     * @return string[]
     */
    private static function collect( string $root ): array
    {
        $queue = [ $root ];
        $seenSitemaps = [];
        $urls = [];

        while ( [] !== $queue && count( $seenSitemaps ) < self::MAX_SITEMAPS && count( $urls ) < self::MAX_URLS ) {
            $sitemap = array_shift( $queue );
            if ( isset( $seenSitemaps[ $sitemap ] ) || ! self::isSameSite( $sitemap ) ) {
                continue;
            }
            $seenSitemaps[ $sitemap ] = true;

            $xml = self::fetch( $sitemap );
            if ( null === $xml ) {
                continue;
            }

            $parsed = self::parse( $xml );
            foreach ( $parsed['sitemaps'] as $child ) {
                $queue[] = $child;
            }
            foreach ( $parsed['urls'] as $url ) {
                if ( self::isSameSite( $url ) ) {
                    $urls[ $url ] = true;
                }
            }
        }

        return array_slice( array_keys( $urls ), 0, self::MAX_URLS );
    }

    /**
     * Pull <loc> values out of a sitemap, telling index entries from page entries.
     *
     * @return array{sitemaps: string[], urls: string[]}
     */
    public static function parse( string $xml ): array
    {
        $out = [ 'sitemaps' => [], 'urls' => [] ];
        $isIndex = (bool) preg_match( '/<(?:[a-z0-9]+:)?sitemapindex[\s>]/i', $xml );

        // A page's own <loc> (optionally namespaced, e.g. <sm:loc>), never the <image:loc> or
        // <video:loc> of media listed with it (SEOPress, Yoast and others add those).
        if ( ! preg_match_all( '#<(?!image:|video:|news:|xhtml:)(?:[a-z0-9]+:)?loc>\s*(?:<!\[CDATA\[)?\s*(.*?)\s*(?:\]\]>)?\s*</(?:[a-z0-9]+:)?loc>#is', $xml, $matches ) ) {
            return $out;
        }

        foreach ( $matches[1] as $loc ) {
            $loc = trim( html_entity_decode( (string) $loc, ENT_QUOTES | ENT_XML1, 'UTF-8' ) );
            if ( ! preg_match( '#^https?://#i', $loc ) ) {
                continue;
            }
            // Files are not pages: nothing to cache or warm.
            if ( ! $isIndex && preg_match( '~\.(?:jpe?g|png|gif|webp|avif|svg|ico|bmp|tiff?|pdf|docx?|xlsx?|pptx?|zip|mp[34]|m4a|webm|mov|ogg|wav|woff2?|ttf|css|js)(?:[?#].*)?$~i', $loc ) ) {
                continue;
            }
            $out[ $isIndex ? 'sitemaps' : 'urls' ][] = $loc;
        }

        return $out;
    }

    private static function fetch( string $url ): ?string
    {
        $response = wp_remote_get(
            $url,
            [
                'timeout' => 10,
                'redirection' => 3,
                'sslverify' => apply_filters( 'beky_cachepilot_cache_warm_sslverify', true, $url ),
                'headers' => [ 'Accept' => 'application/xml,text/xml' ],
            ]
        );
        if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
            return null;
        }

        $body = (string) wp_remote_retrieve_body( $response );
        if ( false === stripos( $body, '<loc' ) ) {
            return null;
        }
        if ( strlen( $body ) > 20 * MB_IN_BYTES ) {
            DebugLog::write( 'Sitemap too large to preload: ' . $url );

            return null;
        }

        return $body;
    }

    private static function isSameSite( string $url ): bool
    {
        $host = wp_parse_url( $url, PHP_URL_HOST );
        $home = wp_parse_url( home_url( '/' ), PHP_URL_HOST );

        return is_string( $host ) && is_string( $home ) && strtolower( $host ) === strtolower( $home );
    }
}
