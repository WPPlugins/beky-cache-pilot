<?php

namespace Beky\CachePilot\Cache\Page;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Cache\Asset\AssetCacheExpirationCleaner;

/**
 * Registers WP-Cron jobs for cache expiration cleanup and warming.
 */
final class CacheScheduler
{
    public const HOOK_EXPIRATION = 'beky_cachepilot_page_cache_expiration_cleanup';

    public const HOOK_WARM = 'beky_cachepilot_page_cache_warm';

    /** One-off full warm queued after a purge-all. */
    public const HOOK_WARM_QUEUED = 'beky_cachepilot_page_cache_warm_queued';

    /** One-off warm of a single saved post; the post ID is the event argument. */
    public const HOOK_WARM_POST = 'beky_cachepilot_page_cache_warm_post';

    /** Queued warms wait this long, so a burst of saves collapses into one run. */
    private const QUEUE_DELAY = 2 * MINUTE_IN_SECONDS;

    private CacheConfig $config;

    private CacheExpirationCleaner $cleaner;

    private CacheWarmer $warmer;

    private ?AssetCacheExpirationCleaner $assetCleaner;

    public function __construct(
        CacheExpirationCleaner $cleaner,
        CacheWarmer $warmer,
        ?CacheConfig $config = null,
        ?AssetCacheExpirationCleaner $assetCleaner = null
    ) {
        $this->cleaner = $cleaner;
        $this->warmer = $warmer;
        $this->config = $config ?? new CacheConfig();
        $this->assetCleaner = $assetCleaner;
    }

    public function register(): void
    {
        add_action( self::HOOK_EXPIRATION, [ $this, 'runExpirationCleanup' ] );
        add_action( self::HOOK_WARM, [ $this, 'runScheduledWarm' ] );
        add_action( self::HOOK_WARM_QUEUED, [ $this, 'runScheduledWarm' ] );
        add_action( self::HOOK_WARM_POST, [ $this, 'runPostWarm' ], 10, 1 );
        add_action( 'init', [ $this, 'ensureSchedules' ], 20 );
    }

    public function runExpirationCleanup(): void
    {
        \Beky\CachePilot\Cache\Stats\HitStats::cleanup();
        $this->cleaner->cleanup();
        if ( null !== $this->assetCleaner ) {
            $this->assetCleaner->cleanup();
        }
    }

    public function ensureSchedules(): void
    {
        if ( ! $this->config->isEnabled() ) {
            // Runs on every init while the cache is off, so leave the lock row alone here.
            self::clearSchedules( false );

            return;
        }

        if ( ! wp_next_scheduled( self::HOOK_EXPIRATION ) ) {
            wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::HOOK_EXPIRATION );
        }

        if ( $this->config->isWarmingEnabled() && ! wp_next_scheduled( self::HOOK_WARM ) ) {
            wp_schedule_event( time() + ( 5 * MINUTE_IN_SECONDS ), 'twicedaily', self::HOOK_WARM );
        }

        if ( ! $this->config->isWarmingEnabled() ) {
            wp_clear_scheduled_hook( self::HOOK_WARM );
            wp_clear_scheduled_hook( self::HOOK_WARM_QUEUED );
            wp_unschedule_hook( self::HOOK_WARM_POST );
        }
    }

    public function runScheduledWarm(): void
    {
        if ( ! $this->config->isEnabled() || ! $this->config->isWarmingEnabled() ) {
            return;
        }

        if ( CacheWarmer::finishedRecently() ) {
            return;
        }

        $limit = (int) apply_filters( 'beky_cachepilot_cache_warm_scheduled_limit', 25 );
        $cursorBefore = SitemapUrlSource::status()['cursor'];
        $result = $this->warmer->warmAll( max( 1, $limit ) );
        $advanced = SitemapUrlSource::status()['cursor'] !== $cursorBefore;

        // Another run held the lock, or this run moved through the sitemap and more is
        // left: run again soon. A run that made no sitemap progress never re-queues.
        if ( ! empty( $result['locked'] ) || ( $advanced && SitemapUrlSource::hasRemaining() ) ) {
            self::queueFullWarm();
        }
    }

    /**
     * @param mixed $postId Cron passes the event argument through unchanged.
     */
    public function runPostWarm( $postId = 0 ): void
    {
        $this->warmer->maybeWarmPost( (int) $postId );
    }

    /**
     * Queue one full warm in the background. Repeated calls while one is pending are no-ops.
     *
     * @param int $delay Seconds from now; 0 runs on the next cron tick.
     */
    public static function queueFullWarm( int $delay = self::QUEUE_DELAY ): bool
    {
        $next = wp_next_scheduled( self::HOOK_WARM_QUEUED );
        $runAt = time() + max( 0, $delay );

        if ( false !== $next ) {
            if ( $next <= $runAt ) {
                return true;
            }

            // A sooner run was asked for (the "Warm cache now" button): move the pending one up.
            wp_clear_scheduled_hook( self::HOOK_WARM_QUEUED );
        }

        $scheduled = true === wp_schedule_single_event( $runAt, self::HOOK_WARM_QUEUED, [], true );

        // Moving a pending run up failed: put the old one back instead of losing the warm.
        if ( ! $scheduled && false !== $next ) {
            wp_schedule_single_event( $next, self::HOOK_WARM_QUEUED, [], true );
        }

        return $scheduled;
    }

    /**
     * Queue a background warm of one saved post. Skipped when a full warm is already pending,
     * since that run starts with the most recently modified posts.
     */
    public static function queuePostWarm( int $postId ): bool
    {
        if ( $postId < 1 ) {
            return false;
        }

        if ( false !== wp_next_scheduled( self::HOOK_WARM_QUEUED ) || false !== wp_next_scheduled( self::HOOK_WARM_POST, [ $postId ] ) ) {
            return true;
        }

        return true === wp_schedule_single_event( time() + self::QUEUE_DELAY, self::HOOK_WARM_POST, [ $postId ], true );
    }

    public static function clearSchedules( bool $clearLock = true ): void
    {
        wp_clear_scheduled_hook( self::HOOK_EXPIRATION );
        wp_clear_scheduled_hook( self::HOOK_WARM );
        wp_clear_scheduled_hook( self::HOOK_WARM_QUEUED );
        wp_unschedule_hook( self::HOOK_WARM_POST );

        if ( $clearLock ) {
            CacheWarmer::clearLock();
        }
    }
}
