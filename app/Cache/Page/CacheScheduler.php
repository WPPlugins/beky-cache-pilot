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
        add_action( 'init', [ $this, 'ensureSchedules' ], 20 );
    }

    public function runExpirationCleanup(): void
    {
        $this->cleaner->cleanup();
        if ( null !== $this->assetCleaner ) {
            $this->assetCleaner->cleanup();
        }
    }

    public function ensureSchedules(): void
    {
        if ( ! $this->config->isEnabled() ) {
            self::clearSchedules();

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
        }
    }

    public function runScheduledWarm(): void
    {
        if ( ! $this->config->isEnabled() || ! $this->config->isWarmingEnabled() ) {
            return;
        }

        $limit = (int) apply_filters( 'beky_cachepilot_cache_warm_scheduled_limit', 25 );
        $this->warmer->warmAll( max( 1, $limit ) );
    }

    public static function clearSchedules(): void
    {
        wp_clear_scheduled_hook( self::HOOK_EXPIRATION );
        wp_clear_scheduled_hook( self::HOOK_WARM );
    }
}
