<?php

namespace Beky\CachePilot\Admin;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Cache\External\ExternalCachePurger;
use Beky\CachePilot\Cache\Page\CacheManager;

/**
 * Handles admin-post purge requests (the admin bar menu): the whole page cache,
 * one page, or everything including server/CDN caches and builder CSS.
 */
final class AdminClearCacheHandler
{
    public const ACTION = 'beky_cachepilot_clear_cache';

    public const SCOPES = [ 'all', 'url', 'everything' ];

    private CacheManager $pageCacheManager;

    private string $capability;

    private ?ExternalCachePurger $externalPurger;

    public function __construct(
        CacheManager $pageCacheManager,
        string $capability = 'manage_options',
        ?ExternalCachePurger $externalPurger = null
    ) {
        $this->pageCacheManager = $pageCacheManager;
        $this->capability = $capability;
        $this->externalPurger = $externalPurger;
    }

    public function register(): void
    {
        add_action( 'admin_post_' . self::ACTION, [ $this, 'handle' ] );
    }

    /**
     * Nonce-protected link that runs a purge and returns to the current page.
     */
    public static function url( string $scope = 'all', string $pageUrl = '' ): string
    {
        $args = [
            'action' => self::ACTION,
            'scope' => in_array( $scope, self::SCOPES, true ) ? $scope : 'all',
        ];
        if ( 'url' === $scope && '' !== $pageUrl ) {
            $args['url'] = rawurlencode( $pageUrl );
        }

        return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), self::ACTION );
    }

    public function handle(): void
    {
        if ( ! current_user_can( $this->capability ) ) {
            wp_die( esc_html__( 'You do not have permission to perform this action.', 'beky-cache-pilot' ) );
        }

        check_admin_referer( self::ACTION );

        if ( null !== $this->externalPurger ) {
            $this->externalPurger->setSynchronous( true );
        }

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- verified above.
        $scope = isset( $_GET['scope'] ) ? sanitize_key( wp_unslash( (string) $_GET['scope'] ) ) : 'all';
        $pageUrl = isset( $_GET['url'] ) ? esc_url_raw( wp_unslash( (string) $_GET['url'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        if ( 'url' === $scope && '' !== $pageUrl && $this->isOwnUrl( $pageUrl ) ) {
            $this->pageCacheManager->purgeUrl( $pageUrl );
            if ( null !== $this->externalPurger ) {
                $this->externalPurger->flushPendingUrls();
            }
            $ok = true;
            $message = __( 'This page’s cache was cleared.', 'beky-cache-pilot' );
        } elseif ( 'everything' === $scope ) {
            $ok = $this->pageCacheManager->purgeEverything();
            $message = __( 'Everything purged: page and asset cache, builder CSS and object cache.', 'beky-cache-pilot' );
        } else {
            $ok = $this->pageCacheManager->purgeAll();
            $message = __( 'Page and asset cache cleared.', 'beky-cache-pilot' );
        }

        if ( ! $ok ) {
            $message = __( 'Could not clear the entire cache. Check file permissions.', 'beky-cache-pilot' );
        }

        $failed = [];
        $purged = [];
        foreach ( null !== $this->externalPurger ? $this->externalPurger->getLastResults() : [] as $result ) {
            if ( ! empty( $result['skipped'] ) ) {
                continue;
            }
            if ( $result['ok'] ) {
                $purged[] = $result['label'];
            } else {
                $failed[] = $result['label'] . ': ' . $result['message'];
            }
        }
        if ( [] !== $purged ) {
            /* translators: %s: comma-separated cache names */
            $message .= ' ' . sprintf( __( 'Also purged: %s.', 'beky-cache-pilot' ), implode( ', ', $purged ) );
        }
        if ( [] !== $failed ) {
            $ok = false;
            /* translators: %s: failed caches and reasons */
            $message .= ' ' . sprintf( __( 'Failed: %s', 'beky-cache-pilot' ), implode( '; ', $failed ) );
        }

        AdminBarMenu::flash( $ok, $message );

        $redirect = wp_get_referer();
        if ( ! is_string( $redirect ) || '' === $redirect ) {
            $redirect = AdminBarMenu::dashboardUrl();
        }

        // No query flag: on the front end it would create a separate cache entry.
        wp_safe_redirect( remove_query_arg( 'beky_cachepilot_cache', $redirect ) );
        exit;
    }

    private function isOwnUrl( string $url ): bool
    {
        $host = wp_parse_url( $url, PHP_URL_HOST );
        $home = wp_parse_url( home_url( '/' ), PHP_URL_HOST );

        return is_string( $host ) && is_string( $home ) && strtolower( $host ) === strtolower( $home );
    }
}
