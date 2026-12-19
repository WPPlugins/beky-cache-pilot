<?php

namespace Beky\CachePilot\Cache\Page;

defined( 'ABSPATH' ) || exit;

/**
 * The pages that show a post and so go stale when it changes: its own URL, the home
 * and posts pages, its category/tag/term archives, its author and date archives, its
 * post type archive, the first listing pages after them, and the feeds (which a CDN
 * caches even though the page cache does not).
 */
final class RelatedUrls
{
    /** Listing pages beyond the first that a new or removed post can shift. */
    private const EXTRA_LISTING_PAGES = 2;

    private const MAX_URLS = 60;

    /**
     * @return string[]
     */
    public static function forPost( int $postId, bool $includeRelated = true ): array
    {
        $post = get_post( $postId );
        if ( ! $post instanceof \WP_Post ) {
            return [];
        }

        $urls = [];
        $permalink = get_permalink( $post );
        if ( is_string( $permalink ) && '' !== $permalink ) {
            $urls[] = $permalink;
        }

        $frontId = (int) get_option( 'page_on_front' );
        $postsPageId = (int) get_option( 'page_for_posts' );
        if ( $postId === $frontId || $postId === $postsPageId ) {
            $urls[] = home_url( '/' );
        }

        if ( ! $includeRelated ) {
            return self::finish( $urls, $post );
        }

        $listings = [];

        if ( 'post' === $post->post_type ) {
            $listings[] = home_url( '/' );
            if ( $postsPageId > 0 ) {
                $postsPage = get_permalink( $postsPageId );
                if ( is_string( $postsPage ) ) {
                    $listings[] = $postsPage;
                }
            }

            $time = strtotime( (string) $post->post_date );
            if ( false !== $time ) {
                $urls[] = get_year_link( (int) gmdate( 'Y', $time ) );
                $urls[] = get_month_link( (int) gmdate( 'Y', $time ), (int) gmdate( 'm', $time ) );
                $urls[] = get_day_link( (int) gmdate( 'Y', $time ), (int) gmdate( 'm', $time ), (int) gmdate( 'd', $time ) );
            }
        }

        $archive = get_post_type_archive_link( $post->post_type );
        // Posts: the "archive" is the home or posts page, already listed.
        if ( is_string( $archive ) && '' !== $archive && ! in_array( $post->post_type, [ 'page', 'post' ], true ) ) {
            $listings[] = $archive;
        }

        foreach ( get_object_taxonomies( $post->post_type, 'objects' ) as $taxonomy ) {
            if ( empty( $taxonomy->public ) || empty( $taxonomy->publicly_queryable ) ) {
                continue;
            }
            $terms = get_the_terms( $post, $taxonomy->name );
            if ( ! is_array( $terms ) ) {
                continue;
            }
            foreach ( $terms as $term ) {
                $termIds = array_merge( [ (int) $term->term_id ], array_map( 'intval', get_ancestors( (int) $term->term_id, $taxonomy->name, 'taxonomy' ) ) );
                foreach ( $termIds as $termId ) {
                    $link = get_term_link( $termId, $taxonomy->name );
                    if ( is_string( $link ) ) {
                        $listings[] = $link;
                    }
                }
            }
        }

        if ( post_type_supports( $post->post_type, 'author' ) && $post->post_author ) {
            $listings[] = get_author_posts_url( (int) $post->post_author );
        }

        foreach ( array_unique( $listings ) as $listing ) {
            $urls[] = $listing;
            for ( $page = 2; $page <= 1 + self::EXTRA_LISTING_PAGES; $page++ ) {
                $urls[] = self::pagedUrl( $listing, $page );
            }
        }

        if ( 'post' === $post->post_type ) {
            $urls[] = get_feed_link();
        }
        $urls[] = get_post_comments_feed_link( $postId );

        return self::finish( $urls, $post );
    }

    /**
     * /category/news/ -> /category/news/page/2/ (or ?paged=2 without pretty permalinks).
     */
    public static function pagedUrl( string $url, int $page ): string
    {
        global $wp_rewrite;

        $hasPretty = is_object( $wp_rewrite ) && method_exists( $wp_rewrite, 'using_permalinks' ) && $wp_rewrite->using_permalinks();
        $query = (string) wp_parse_url( $url, PHP_URL_QUERY );
        if ( ! $hasPretty || '' !== $query ) {
            return add_query_arg( 'paged', $page, $url );
        }

        $base = is_object( $wp_rewrite ) && ! empty( $wp_rewrite->pagination_base ) ? (string) $wp_rewrite->pagination_base : 'page';

        return user_trailingslashit( trailingslashit( $url ) . $base . '/' . $page, 'paged' );
    }

    /**
     * @param string[] $urls
     * @return string[]
     */
    private static function finish( array $urls, \WP_Post $post ): array
    {
        $urls = array_values( array_unique( array_filter( array_map( 'strval', $urls ) ) ) );

        /**
         * Filters the URLs purged when a post changes.
         *
         * @param string[] $urls
         * @param \WP_Post $post
         */
        $urls = (array) apply_filters( 'beky_cachepilot_purge_post_urls', $urls, $post );

        return array_slice( array_values( array_unique( array_filter( array_map( 'strval', $urls ) ) ) ), 0, self::MAX_URLS );
    }
}
