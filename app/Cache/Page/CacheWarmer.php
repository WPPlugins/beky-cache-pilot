<?php

namespace Beky\CachePilot\Cache\Page;

use Beky\CachePilot\Helpers\DebugLog;

/**
 * Pre-generates static HTML cache files by requesting public URLs as an anonymous visitor.
 */
final class CacheWarmer
{
    private CacheConfig $config;

    public function __construct( ?CacheConfig $config = null )
    {
        $this->config = $config ?? new CacheConfig();
    }

    /**
     * @return array{warmed: int, skipped: int, failed: int, urls: list<string>}
     */
    public function warmAll( int $limit = 50 ): array
    {
        $limit = max( 1, min( 200, $limit ) );
        $urls = $this->collectUrls( $limit );

        return $this->warmUrls( $urls );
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

        foreach ( $urls as $url ) {
            $url = esc_url_raw( (string) $url );
            if ( '' === $url ) {
                ++$skipped;
                continue;
            }

            if ( $this->shouldSkipUrl( $url ) ) {
                ++$skipped;
                continue;
            }

            $result = $this->warmUrl( $url );
            $processed[] = $url;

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
        if ( '' === $url || $this->shouldSkipUrl( $url ) ) {
            return null;
        }

        $response = wp_remote_get(
            $url,
            [
                'timeout' => 45,
                'redirection' => 5,
                'sslverify' => apply_filters( 'beky_cachepilot_cache_warm_sslverify', true, $url ),
                'headers' => [
                    'User-Agent' => 'Beky-CachePilot-Cache-Warmer/1.0',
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

        if ( $remaining > 0 ) {
            $posts = get_posts(
                [
                    'post_type' => array_map( 'sanitize_key', $postTypes ),
                    'post_status' => 'publish',
                    'posts_per_page' => $remaining,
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
