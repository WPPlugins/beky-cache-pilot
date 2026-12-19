<?php

namespace Beky\CachePilot\Cache\Page;

defined( 'ABSPATH' ) || exit;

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
        // Addresses a published post has before it is changed, trashed or deleted: once it is
        // a draft, trashed or gone, WordPress no longer reports them, yet they are cached.
        add_action( 'pre_post_update', [ $this, 'rememberPublishedUrls' ], 10, 1 );
        add_action( 'wp_trash_post', [ $this, 'rememberPublishedUrls' ], 10, 1 );
        add_action( 'before_delete_post', [ $this, 'rememberPublishedUrls' ], 10, 1 );
        add_action( 'save_post', [ $this, 'onSavePost' ], 10, 2 );
        add_action( 'deleted_post', [ $this, 'onDeletedPost' ], 10, 1 );
        add_action( 'transition_post_status', [ $this, 'onTransitionPostStatus' ], 10, 3 );
        add_action( 'wp_update_nav_menu', [ $this, 'purgeAllCaches' ], 10, 0 );
        add_action( 'wp_delete_nav_menu', [ $this, 'purgeAllCaches' ], 10, 0 );
        add_action( 'switch_theme', [ $this, 'purgeAllAndWarmAfterStyleChange' ], 10, 0 );
        add_action( 'update_option_permalink_structure', [ $this, 'purgeAllCaches' ], 10, 0 );
        add_action( 'customize_save_after', [ $this, 'purgeAllAndWarmAfterStyleChange' ], 10, 0 );
        add_action( 'save_post_custom_css', [ $this, 'purgeAllAndWarmAfterStyleChange' ], 10, 0 );
        add_action( 'elementor/core/files/clear_cache', [ $this, 'purgeAllAndWarmAfterStyleChange' ], 10, 0 );
        add_action( 'fl_builder_cache_cleared', [ $this, 'purgeAllAndWarmAfterStyleChange' ], 10, 0 );
        add_action( 'vc_after_save', [ $this, 'purgeAllAndWarmAfterStyleChange' ], 10, 0 );
        add_action( 'update_option_beky_cachepilot_settings', [ $this, 'onSettingsUpdated' ], 10, 2 );
    }

    /**
     * @param int         $postId
     * @param \WP_Post|\WP_Post_Type|null $post
     */
    public function onSavePost( $postId, $post ): void
    {
        if ( CacheWarmer::isWarmerRequest() ) {
            return;
        }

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
        if ( CacheWarmer::isWarmerRequest() ) {
            return;
        }

        $this->cacheManager->purgePost( (int) $postId, $this->takePreviousUrls( (int) $postId ) );
    }

    /** @var array<int, string[]> */
    private array $previousUrls = [];

    /**
     * @param int|string $postId
     */
    public function rememberPublishedUrls( $postId ): void
    {
        $postId = (int) $postId;
        if ( $postId < 1 || isset( $this->previousUrls[ $postId ] ) || 'publish' !== get_post_status( $postId ) ) {
            return;
        }

        $this->previousUrls[ $postId ] = $this->cacheManager->postUrls( $postId );
    }

    /**
     * @return string[]
     */
    private function takePreviousUrls( int $postId ): array
    {
        $urls = $this->previousUrls[ $postId ] ?? [];
        unset( $this->previousUrls[ $postId ] );

        return $urls;
    }

    /**
     * @param string $newStatus
     * @param string $oldStatus
     * @param \WP_Post $post
     */
    public function onTransitionPostStatus( $newStatus, $oldStatus, $post ): void
    {
        if ( CacheWarmer::isWarmerRequest() ) {
            return;
        }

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
        if ( CacheWarmer::isWarmerRequest() ) {
            return;
        }

        $this->cacheManager->purgeAll();
    }

    /**
     * Purge HTML + mirrored assets, then queue a background warm so fresh CSS/JS/images/fonts
     * are re-cached. Warming never runs inside the request that triggered the purge.
     */
    public function purgeAllAndWarmAfterStyleChange(): void
    {
        if ( CacheWarmer::isWarmerRequest() ) {
            return;
        }

        $this->purgeAllCaches();

        if ( null === $this->warmer || ! $this->cacheManager->getConfig()->isEnabled() ) {
            return;
        }

        if ( ! $this->cacheManager->getConfig()->isWarmingEnabled() ) {
            return;
        }

        CacheScheduler::queueFullWarm();
    }

    /**
     * @param mixed $oldValue
     * @param mixed $newValue
     */
    public function onSettingsUpdated( $oldValue, $newValue ): void
    {
        if ( ! is_array( $oldValue ) ) {
            $oldValue = [];
        }

        if ( ! is_array( $newValue ) ) {
            return;
        }

        $oldEnabled = isset( $oldValue['font_display_swap_enabled'] )
            ? (bool) $oldValue['font_display_swap_enabled']
            : true;
        $newEnabled = isset( $newValue['font_display_swap_enabled'] )
            ? (bool) $newValue['font_display_swap_enabled']
            : true;

        if ( $oldEnabled === $newEnabled && ! $this->elementorBgVideoClsSettingsChanged( $oldValue, $newValue ) && ! $this->keysChanged( $oldValue, $newValue, [ 'cdn_enabled', 'cdn_url', 'cdn_include_dirs', 'cdn_exclude', 'instant_navigation' ] ) ) {
            return;
        }

        $this->purgeAllAndWarmAfterStyleChange();
    }

    /**
     * @param array<string, mixed> $oldValue
     * @param array<string, mixed> $newValue
     */
    private function elementorBgVideoClsSettingsChanged( array $oldValue, array $newValue ): bool
    {
        $keys = [
            'elementor_bg_video_cls_enabled',
            'elementor_bg_video_cls_min_height',
            'elementor_bg_video_cls_use_aspect_ratio',
        ];

        foreach ( $keys as $key ) {
            $old = $oldValue[ $key ] ?? null;
            $new = $newValue[ $key ] ?? null;
            if ( $old !== $new ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Stored pages contain rewritten CDN addresses, so changing them needs a purge.
     *
     * @param array<string, mixed> $oldValue
     * @param array<string, mixed> $newValue
     * @param string[]             $keys
     */
    private function keysChanged( array $oldValue, array $newValue, array $keys ): bool
    {
        foreach ( $keys as $key ) {
            if ( ( $oldValue[ $key ] ?? null ) !== ( $newValue[ $key ] ?? null ) ) {
                return true;
            }
        }

        return false;
    }

    private function invalidatePost( int $postId ): void
    {
        $this->cacheManager->purgePost( $postId, $this->takePreviousUrls( $postId ) );

        if ( null === $this->warmer ) {
            return;
        }

        $config = $this->cacheManager->getConfig();
        if ( $config->isEnabled() && $config->isWarmingEnabled() && $config->isWarmOnPublishEnabled() ) {
            CacheScheduler::queuePostWarm( $postId );
        }
    }
}
