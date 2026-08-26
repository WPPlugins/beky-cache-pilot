<?php

namespace Beky\CachePilot\Admin;

use Beky\CachePilot\Cache\Page\CacheManager;

/**
 * Handles admin-post requests to purge the HTML page cache.
 */
final class AdminClearCacheHandler
{
    public const ACTION = 'beky_cachepilot_clear_cache';

    private CacheManager $pageCacheManager;

    private string $capability;

    public function __construct( CacheManager $pageCacheManager, string $capability = 'manage_options' )
    {
        $this->pageCacheManager = $pageCacheManager;
        $this->capability = $capability;
    }

    public function register(): void
    {
        add_action( 'admin_post_' . self::ACTION, [ $this, 'handle' ] );
    }

    public function handle(): void
    {
        if ( ! current_user_can( $this->capability ) ) {
            wp_die( esc_html__( 'You do not have permission to perform this action.', 'beky-cache-pilot' ) );
        }

        check_admin_referer( self::ACTION );

        $ok = $this->pageCacheManager->purgeAll();

        $redirect = wp_get_referer();
        if ( ! is_string( $redirect ) || '' === $redirect ) {
            $redirect = admin_url( 'admin.php?page=' . AdminMenu::SLUG_TOOLS );
        }

        $redirect = add_query_arg(
            'beky_cachepilot_cache',
            $ok ? 'cleared' : 'failed',
            $redirect
        );

        wp_safe_redirect( $redirect );
        exit;
    }
}
