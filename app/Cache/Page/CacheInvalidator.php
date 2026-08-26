<?php

namespace Beky\CachePilot\Cache\Page;

class CacheInvalidator
{
    private CacheManager $cacheManager;

    private ?CacheWarmer $warmer;

    public function __construct( CacheManager $cacheManager, ?CacheWarmer $warmer = null )
    {
        $this->cacheManager = $cacheManager;
        $this->warmer = $warmer;
    }

    public function register(): void
    {
        add_action( 'save_post', [ $this, 'onSavePost' ], 10, 2 );
        add_action( 'deleted_post', [ $this, 'onDeletedPost' ], 10, 1 );
        add_action( 'transition_post_status', [ $this, 'onTransitionPostStatus' ], 10, 3 );
        add_action( 'wp_update_nav_menu', [ $this, 'purgeAllCaches' ], 10, 0 );
        add_action( 'wp_delete_nav_menu', [ $this, 'purgeAllCaches' ], 10, 0 );
        add_action( 'switch_theme', [ $this, 'purgeAllCaches' ], 10, 0 );
        add_action( 'update_option_permalink_structure', [ $this, 'purgeAllCaches' ], 10, 0 );
    }

    /**
     * @param int         $postId
     * @param \WP_Post|\WP_Post_Type|null $post
     */
    public function onSavePost( $postId, $post ): void
    {
        if ( wp_is_post_revision( $postId ) ) {
            return;
        }

        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }

        if ( ! $post instanceof \WP_Post ) {
            return;
        }

        if ( 'auto-draft' === $post->post_status ) {
            return;
        }

        $this->invalidatePost( (int) $postId );
    }

    public function onDeletedPost( $postId ): void
    {
        $this->cacheManager->purgePost( (int) $postId );
    }

    /**
     * @param string $newStatus
     * @param string $oldStatus
     * @param \WP_Post $post
     */
    public function onTransitionPostStatus( $newStatus, $oldStatus, $post ): void
    {
        if ( ! $post instanceof \WP_Post ) {
            return;
        }

        if ( $newStatus === $oldStatus ) {
            return;
        }

        if ( 'publish' === $newStatus || 'publish' === $oldStatus ) {
            $this->invalidatePost( (int) $post->ID );
        }
    }

    public function purgeAllCaches(): void
    {
        $this->cacheManager->purgeAll();
    }

    private function invalidatePost( int $postId ): void
    {
        $this->cacheManager->purgePost( $postId );

        if ( null !== $this->warmer ) {
            $this->warmer->maybeWarmPost( $postId );
        }
    }
}
