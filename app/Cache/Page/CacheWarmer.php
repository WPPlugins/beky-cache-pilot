<?php

namespace Beky\CachePilot\Cache\Page;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Helpers\DebugLog;

/**
 * Pre-generates static HTML cache files by requesting public URLs as an anonymous visitor.
 */
final class CacheWarmer
{
    public const USER_AGENT = 'Beky-CachePilot-Cache-Warmer/1.0';

    /** Request header that marks a fetch made by the warmer. */
    public const REQUEST_HEADER = 'X-Beky-CachePilot-Warm';

    /** Option holding the cross-process lock: "<expires_at>|<token>". */
    public const LOCK_OPTION = 'beky_cachepilot_warm_lock';

    /** Option holding the unix time the last warm run finished. */
    public const LAST_RUN_OPTION = 'beky_cachepilot_warm_last_run';

    /** A crashed run releases the lock after this many seconds. */
    private const LOCK_TTL = 600;

    /** Per-page HTTP timeout, in seconds. */
    private const REQUEST_TIMEOUT = 10;

    /** Hard cap on one warm run, in seconds. */
    private const RUN_TIME_BUDGET = 120;

    /** Pause between page fetches, in microseconds. */
    private const PAUSE_BETWEEN_URLS = 250000;

    private CacheConfig $config;

    private ?string $lockToken = null;

    public function __construct( ?CacheConfig $config = null )
    {
        $this->config = $config ?? new CacheConfig();
    }

    /**
     * @return array{warmed: int, skipped: int, failed: int, urls: list<string>}
     */
    public function warmAll( int $limit = 50 ): array
    {
        if ( self::isWarmerRequest() ) {
            return self::emptyResult();
        }

        if ( ! $this->acquireLock() ) {
            DebugLog::write( 'Cache warm skipped: another warm run holds the lock.' );

            return self::emptyResult() + [ 'locked' => true ];
        }

        try {
            $limit = max( 1, min( 200, $limit ) );

            return $this->warmUrls( $this->collectUrls( $limit ) );
        } finally {
            update_option( self::LAST_RUN_OPTION, time(), false );
            $this->releaseLock();
        }
    }

    /**
     * True when a warm run finished within the last $seconds. Two cron workers that pick up the
     * same queued event would otherwise run back to back.
     */
    public static function finishedRecently( int $seconds = 30 ): bool
    {
        return ( time() - (int) get_option( self::LAST_RUN_OPTION, 0 ) ) < $seconds;
    }

    /**
     * True when the current request was made by the warmer itself. Purging or warming from
     * inside such a request is what lets one warm run start the next one.
     */
    public static function isWarmerRequest(): bool
    {
        $header = 'HTTP_' . strtoupper( str_replace( '-', '_', self::REQUEST_HEADER ) );
        if ( empty( $_SERVER[ $header ] ) ) {
            return false;
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Compared only.
        $sent = (string) wp_unslash( $_SERVER[ $header ] );

        return hash_equals( self::requestToken(), $sent );
    }

    /**
     * Secret value only this site can produce, so a visitor cannot fake a warmer request.
     */
    private static function requestToken(): string
    {
        return hash_hmac( 'sha256', 'beky-cachepilot-warm', wp_salt( 'auth' ) );
    }

    /**
     * Drop the warm lock regardless of owner (deactivation, uninstall, schedule reset).
     */
    public static function clearLock(): void
    {
        global $wpdb;

        $wpdb->delete( $wpdb->options, [ 'option_name' => self::LOCK_OPTION ] );
        wp_cache_delete( self::LOCK_OPTION, 'options' );
    }

    /**
     * @return array{warmed: int, skipped: int, failed: int, urls: list<string>}
     */
    public function warmUrls( array $urls ): array
    {
        $warmed = 0;
        $skipped = 0;
        $failed = 0;
        $processed = [];
        $deadline = microtime( true ) + self::RUN_TIME_BUDGET;
        $fetched = 0;

        foreach ( $urls as $url ) {
            if ( microtime( true ) >= $deadline ) {
                DebugLog::write( 'Cache warm stopped: run time budget of ' . self::RUN_TIME_BUDGET . 's reached.' );
                break;
            }

            $url = esc_url_raw( (string) $url );
            if ( '' === $url ) {
                ++$skipped;
                continue;
            }

            if ( $this->shouldSkipUrl( $url ) ) {
                ++$skipped;
                continue;
            }

            if ( $fetched > 0 ) {
                usleep( self::PAUSE_BETWEEN_URLS );
            }

            $result = $this->warmUrl( $url );
            $processed[] = $url;
            ++$fetched;

            if ( true === $result ) {
                ++$warmed;
            } elseif ( false === $result ) {
                ++$failed;
            } else {
                ++$skipped;
            }
        }

        return [
            'warmed' => $warmed,
            'skipped' => $skipped,
            'failed' => $failed,
            'urls' => $processed,
        ];
    }

    /**
     * Request a URL to trigger cache capture for anonymous visitors.
     *
     * @return bool|null True on success, false on HTTP failure, null when skipped.
     */
    public function warmUrl( string $url )
    {
        $url = esc_url_raw( trim( $url ) );
        if ( '' === $url || $this->shouldSkipUrl( $url ) || self::isWarmerRequest() ) {
            return null;
        }

        $response = wp_remote_get(
            $url,
            [
                'timeout' => self::REQUEST_TIMEOUT,
                'redirection' => 5,
                'sslverify' => apply_filters( 'beky_cachepilot_cache_warm_sslverify', true, $url ),
                'headers' => [
                    'User-Agent' => self::USER_AGENT,
                    self::REQUEST_HEADER => self::requestToken(),
                    'Cache-Control' => 'no-cache',
                    'Accept' => 'text/html',
                ],
                'cookies' => [],
            ]
        );

        if ( is_wp_error( $response ) ) {
            DebugLog::write( 'Cache warm failed: ' . $url . ' | ' . $response->get_error_message() );

            return false;
        }

        $code = (int) wp_remote_retrieve_response_code( $response );
        if ( 200 !== $code ) {
            DebugLog::write( 'Cache warm non-200: ' . $url . ' | code=' . $code );

            return false;
        }

        DebugLog::write( 'Cache warmed: ' . $url );

        return true;
    }

    public function maybeWarmPost( int $postId ): void
    {
        if ( ! $this->config->isEnabled() || ! $this->config->isWarmingEnabled() || ! $this->config->isWarmOnPublishEnabled() ) {
            return;
        }

        if ( $postId < 1 ) {
            return;
        }

        $post = get_post( $postId );
        if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status ) {
            return;
        }

        $permalink = get_permalink( $postId );
        if ( ! is_string( $permalink ) || '' === $permalink ) {
            return;
        }

        $this->warmUrl( $permalink );

        $frontId = (int) get_option( 'page_on_front' );
        $postsPageId = (int) get_option( 'page_for_posts' );

        if ( $postId === $frontId || $postId === $postsPageId ) {
            $this->warmUrl( home_url( '/' ) );
        }
    }

    /**
     * Take the site-wide warm lock. The INSERT IGNORE on the unique option_name is atomic, so
     * only one process can win it (add_option() is not: it upserts).
     */
    private function acquireLock(): bool
    {
        global $wpdb;

        $token = wp_generate_password( 20, false );
        $value = ( time() + self::LOCK_TTL ) . '|' . $token;

        for ( $attempt = 0; $attempt < 2; ++$attempt ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic lock; must bypass the options cache.
            $inserted = $wpdb->query(
                $wpdb->prepare(
                    "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
                    self::LOCK_OPTION,
                    $value
                )
            );

            if ( 1 === (int) $inserted ) {
                $this->lockToken = $value;
                wp_cache_delete( self::LOCK_OPTION, 'options' );

                return true;
            }

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Read the live lock row, not a cached copy.
            $current = (string) $wpdb->get_var(
                $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK_OPTION )
            );
            $expiresAt = (int) strtok( $current, '|' );

            if ( '' !== $current && $expiresAt > time() ) {
                return false;
            }

            // Expired (a run crashed): remove exactly that row, then retry once.
            $wpdb->delete( $wpdb->options, [ 'option_name' => self::LOCK_OPTION, 'option_value' => $current ] );
        }

        return false;
    }

    private function releaseLock(): void
    {
        global $wpdb;

        if ( null === $this->lockToken ) {
            return;
        }

        $wpdb->delete( $wpdb->options, [ 'option_name' => self::LOCK_OPTION, 'option_value' => $this->lockToken ] );
        wp_cache_delete( self::LOCK_OPTION, 'options' );
        $this->lockToken = null;
    }

    /**
     * @return array{warmed: int, skipped: int, failed: int, urls: list<string>}
     */
    private static function emptyResult(): array
    {
        return [
            'warmed' => 0,
            'skipped' => 0,
            'failed' => 0,
            'urls' => [],
        ];
    }

    /**
     * @return list<string>
     */
    private function collectUrls( int $limit ): array
    {
        $urls = [];
        $seen = [];

        $add = static function ( string $url ) use ( &$urls, &$seen ): void {
            $url = esc_url_raw( $url );
            if ( '' === $url || isset( $seen[ $url ] ) ) {
                return;
            }

            $seen[ $url ] = true;
            $urls[] = $url;
        };

        $add( home_url( '/' ) );

        $postTypes = apply_filters(
            'beky_cachepilot_cache_warm_post_types',
            [ 'page', 'post' ]
        );

        if ( ! is_array( $postTypes ) ) {
            $postTypes = [ 'page', 'post' ];
        }

        $remaining = max( 0, $limit - count( $urls ) );
        // Leave room for the sitemap pass when it is on (at least one slot).
        $postSlots = SitemapUrlSource::isEnabled() ? intdiv( $remaining, 2 ) : $remaining;

        if ( $postSlots > 0 ) {
            $posts = get_posts(
                [
                    'post_type' => array_map( 'sanitize_key', $postTypes ),
                    'post_status' => 'publish',
                    'posts_per_page' => $postSlots,
                    'orderby' => 'modified',
                    'order' => 'DESC',
                    'fields' => 'ids',
                    'no_found_rows' => true,
                    'update_post_meta_cache' => false,
                    'update_post_term_cache' => false,
                ]
            );

            if ( is_array( $posts ) ) {
                foreach ( $posts as $postId ) {
                    $permalink = get_permalink( (int) $postId );
                    if ( is_string( $permalink ) && '' !== $permalink ) {
                        $add( $permalink );
                    }

                    if ( count( $urls ) >= $limit ) {
                        break;
                    }
                }
            }
        }

        // Then the next slice of the sitemap, so successive runs cover the whole site.
        $remaining = $limit - count( $urls );
        if ( $remaining > 0 ) {
            foreach ( SitemapUrlSource::nextBatch( $remaining, $seen ) as $sitemapUrl ) {
                $add( $sitemapUrl );
            }
        }

        if ( function_exists( 'wc_get_page_id' ) && count( $urls ) < $limit ) {
            $shopId = (int) wc_get_page_id( 'shop' );
            if ( $shopId > 0 ) {
                $shopUrl = get_permalink( $shopId );
                if ( is_string( $shopUrl ) && '' !== $shopUrl ) {
                    $add( $shopUrl );
                }
            }
        }

        /**
         * @param list<string> $urls
         */
        return array_values(
            array_slice(
                (array) apply_filters( 'beky_cachepilot_cache_warm_urls', $urls, $limit ),
                0,
                $limit
            )
        );
    }

    private function shouldSkipUrl( string $url ): bool
    {
        $path = wp_parse_url( $url, PHP_URL_PATH );
        $path = is_string( $path ) ? strtolower( $path ) : '';

        $skipFragments = [
            '/cart',
            '/checkout',
            '/my-account',
            '/wp-admin',
            '/wp-login',
        ];

        foreach ( $skipFragments as $fragment ) {
            if ( false !== strpos( $path, $fragment ) ) {
                return true;
            }
        }

        return (bool) apply_filters( 'beky_cachepilot_cache_warm_skip_url', false, $url );
    }
}
