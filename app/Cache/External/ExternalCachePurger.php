<?php

namespace Beky\CachePilot\Cache\External;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Helpers\DebugLog;

/**
 * Runs every active server/CDN purge after CachePilot purges its own cache, so one
 * click (or one post save) clears the host cache, Nginx and Cloudflare too.
 */
final class ExternalCachePurger
{
    private const LAST_PURGE_OPTION = 'beky_cachepilot_external_last_purge';

    /** WP-Cron hooks that run automatic purges in the background. */
    public const HOOK_PURGE_ALL = 'beky_cachepilot_cron_external_purge_all';

    public const HOOK_PURGE_URLS = 'beky_cachepilot_cron_external_purge_urls';

    /** A second full purge this soon after the last one is the same change firing several hooks. */
    private const DEDUP_SECONDS = 3.0;

    /** @var ExternalCacheProviderInterface[] */
    private array $providers;

    private ExternalCacheSettings $settings;

    /** @var array<int, array{provider: string, label: string, ok: bool, message: string, skipped: bool}> */
    private array $lastResults = [];

    private float $lastFullPurgeAt = 0.0;

    /** @var array<string, true> */
    private array $pendingUrls = [];

    private bool $shutdownHooked = false;

    /** Set by explicit actions (dashboard, admin bar, WP-CLI) that wait for and report the results. */
    private bool $synchronous = false;

    /**
     * @param ExternalCacheProviderInterface[]|null $providers
     */
    public function __construct( ExternalCacheSettings $settings, ?array $providers = null )
    {
        $this->settings = $settings;
        $this->providers = $providers ?? [
            new HostCacheProvider( $settings ),
            new NginxCacheProvider( $settings ),
            new CloudflareCacheProvider( $settings ),
        ];
    }

    public function register(): void
    {
        add_action( 'beky_cachepilot_purged_all', [ $this, 'onPurgedAll' ], 10, 1 );
        add_action( 'beky_cachepilot_purged_url', [ $this, 'onPurgedUrl' ], 10, 1 );
        add_action( self::HOOK_PURGE_ALL, [ $this, 'runScheduledPurgeAll' ], 10, 1 );
        add_action( self::HOOK_PURGE_URLS, [ $this, 'runScheduledPurgeUrls' ], 10, 1 );
    }

    public function getSettings(): ExternalCacheSettings
    {
        return $this->settings;
    }

    /**
     * Run server/CDN purges inside this request so the caller can report them.
     * Automatic purges (post saves, menu changes) otherwise run in WP-Cron, so a
     * slow Cloudflare or Nginx never holds up the request that triggered them.
     */
    public function setSynchronous( bool $synchronous ): void
    {
        $this->synchronous = $synchronous;
    }

    private function runsInline(): bool
    {
        return $this->synchronous
            || ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() )
            || ( defined( 'WP_CLI' ) && WP_CLI );
    }

    /**
     * @param bool $deep
     */
    public function onPurgedAll( $deep = false ): void
    {
        $deep = (bool) $deep;
        if ( $deep || $this->runsInline() ) {
            $this->purgeAll( $deep );

            return;
        }

        if ( [] === $this->activeProviders() ) {
            return;
        }

        $this->pendingUrls = [];
        $this->lastFullPurgeAt = microtime( true );
        if ( ! wp_next_scheduled( self::HOOK_PURGE_ALL, [ false ] ) ) {
            wp_schedule_single_event( time(), self::HOOK_PURGE_ALL, [ false ] );
        }
        $this->spawnCronAtShutdown();
    }

    /**
     * Per-URL purges are batched and sent once at the end of the request.
     *
     * @param string $url
     */
    public function onPurgedUrl( $url ): void
    {
        if ( ! is_string( $url ) || '' === $url ) {
            return;
        }

        // A full purge was just sent for this change; the URL is already covered.
        if ( $this->lastFullPurgeAt > 0 && microtime( true ) - $this->lastFullPurgeAt < self::DEDUP_SECONDS ) {
            return;
        }

        $this->pendingUrls[ $url ] = true;
        if ( ! $this->shutdownHooked ) {
            $this->shutdownHooked = true;
            add_action( 'shutdown', [ $this, 'flushPendingUrls' ], 5 );
        }
    }

    /**
     * @return array<int, array{provider: string, label: string, ok: bool, message: string, skipped: bool}>
     */
    public function purgeAll( bool $deep = false ): array
    {
        $now = microtime( true );
        if ( ! $deep && $this->lastFullPurgeAt > 0 && $now - $this->lastFullPurgeAt < self::DEDUP_SECONDS && [] !== $this->lastResults ) {
            return $this->lastResults;
        }
        $this->lastFullPurgeAt = $now;
        $this->pendingUrls = [];

        $results = [];
        foreach ( $this->activeProviders() as $provider ) {
            $results[] = $this->safely( $provider, static function ( ExternalCacheProviderInterface $p ) use ( $deep ): ExternalPurgeResult {
                return $p->purgeAll( $deep );
            } );
        }

        return $this->remember( $results, 'all' );
    }

    public function flushPendingUrls(): void
    {
        // Files replaced by an update in this request; the deferred full purge covers these.
        if ( [] === $this->pendingUrls || \Beky\CachePilot\Core\SelfUpdate::isReplacing() ) {
            return;
        }

        $urls = array_keys( $this->pendingUrls );
        $this->pendingUrls = [];

        if ( $this->runsInline() ) {
            $this->purgeUrls( $urls );

            return;
        }

        if ( [] === $this->activeProviders() ) {
            return;
        }

        wp_schedule_single_event( time(), self::HOOK_PURGE_URLS, [ $urls ] );
        $this->spawnCronAtShutdown();
    }

    /**
     * @param mixed $deep
     */
    public function runScheduledPurgeAll( $deep = false ): void
    {
        $this->purgeAll( (bool) $deep );
    }

    /**
     * @param mixed $urls
     */
    public function runScheduledPurgeUrls( $urls = [] ): void
    {
        $urls = array_values( array_filter( (array) $urls, 'is_string' ) );
        if ( [] !== $urls ) {
            $this->purgeUrls( $urls );
        }
    }

    private function spawnCronAtShutdown(): void
    {
        static $hooked = false;
        if ( $hooked ) {
            return;
        }
        $hooked = true;

        // Start the background run right away instead of waiting for the next visitor.
        add_action(
            'shutdown',
            static function (): void {
                if ( function_exists( 'spawn_cron' ) && ! ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) ) {
                    spawn_cron();
                }
            },
            20
        );
    }

    /**
     * Let the next full purge run even if one just happened (e.g. per site on a network).
     */
    public function resetDeduplication(): void
    {
        $this->lastFullPurgeAt = 0.0;
        $this->lastResults = [];
    }

    public static function clearSchedules(): void
    {
        wp_unschedule_hook( self::HOOK_PURGE_ALL );
        wp_unschedule_hook( self::HOOK_PURGE_URLS );
    }

    /**
     * @param string[] $urls
     * @return array<int, array{provider: string, label: string, ok: bool, message: string, skipped: bool}>
     */
    public function purgeUrls( array $urls ): array
    {
        $urls = (array) apply_filters( 'beky_cachepilot_external_purge_urls', $urls );
        $results = [];
        foreach ( $this->activeProviders() as $provider ) {
            $results[] = $this->safely( $provider, static function ( ExternalCacheProviderInterface $p ) use ( $urls ): ExternalPurgeResult {
                return $p->purgeUrls( $urls );
            } );
        }

        return $this->remember( $results, 'urls' );
    }

    /**
     * @return array<int, array{provider: string, label: string, ok: bool, message: string, skipped: bool}>
     */
    public function getLastResults(): array
    {
        return $this->lastResults;
    }

    public function getCloudflare(): ?CloudflareCacheProvider
    {
        foreach ( $this->providers as $provider ) {
            if ( $provider instanceof CloudflareCacheProvider ) {
                return $provider;
            }
        }

        return null;
    }

    /**
     * Dashboard snapshot: what is detected and configured (never the token itself).
     *
     * @return array<string, mixed>
     */
    public function getStatus(): array
    {
        $host = null;
        $nginx = null;
        foreach ( $this->providers as $provider ) {
            if ( $provider instanceof HostCacheProvider ) {
                $host = $provider;
            } elseif ( $provider instanceof NginxCacheProvider ) {
                $nginx = $provider;
            }
        }

        $nginxPathError = '';
        if ( null !== $nginx && 'path' === $this->settings->nginxMode() ) {
            $check = $nginx->resolveCachePath();
            $nginxPathError = is_wp_error( $check ) ? $check->get_error_message() : '';
        }

        $last = get_option( self::LAST_PURGE_OPTION, [] );

        return [
            'hosts' => null !== $host ? $host->detectedHosts() : [],
            'server_software' => isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['SERVER_SOFTWARE'] ) ) : '',
            'behind_cloudflare' => isset( $_SERVER['HTTP_CF_RAY'] ),
            'opcache_available' => function_exists( 'opcache_reset' ),
            'nginx_path_error' => $nginxPathError,
            'cloudflare' => [
                'token_set' => '' !== $this->settings->cloudflareToken(),
                'token_from_constant' => $this->settings->isCloudflareTokenFromConstant(),
                'zone_id' => $this->settings->cloudflareZoneId(),
                'zone_from_constant' => defined( ExternalCacheSettings::ZONE_CONSTANT ),
                'zone_auto' => $this->settings->isCloudflareZoneAutoDetected(),
            ],
            'active' => array_map(
                static function ( ExternalCacheProviderInterface $p ): array {
                    return [ 'id' => $p->id(), 'label' => $p->label() ];
                },
                $this->activeProviders()
            ),
            'last_purge' => is_array( $last ) ? $last : [],
        ];
    }

    /**
     * @return ExternalCacheProviderInterface[]
     */
    private function activeProviders(): array
    {
        $active = [];
        foreach ( $this->providers as $provider ) {
            try {
                if ( $provider->isActive() ) {
                    $active[] = $provider;
                }
            } catch ( \Throwable $e ) {
                DebugLog::write( 'External cache provider check failed (' . $provider->id() . '): ' . $e->getMessage() );
            }
        }

        return $active;
    }

    private function safely( ExternalCacheProviderInterface $provider, callable $run ): array
    {
        try {
            $result = $run( $provider );
        } catch ( \Throwable $e ) {
            DebugLog::write( 'External cache purge failed (' . $provider->id() . '): ' . $e->getMessage() );
            $result = new ExternalPurgeResult( $provider->id(), $provider->label(), false, $e->getMessage() );
        }

        if ( ! $result->ok ) {
            DebugLog::write( 'External cache purge error (' . $provider->id() . '): ' . $result->message );
        }

        return $result->toArray();
    }

    /**
     * @param array<int, array{provider: string, label: string, ok: bool, message: string, skipped: bool}> $results
     * @return array<int, array{provider: string, label: string, ok: bool, message: string, skipped: bool}>
     */
    private function remember( array $results, string $scope ): array
    {
        $this->lastResults = $results;
        if ( [] !== $results ) {
            update_option(
                self::LAST_PURGE_OPTION,
                [
                    'time' => time(),
                    'scope' => $scope,
                    'results' => $results,
                ],
                false
            );
        }

        return $results;
    }

    public static function deleteOptions(): void
    {
        delete_option( self::LAST_PURGE_OPTION );
        delete_option( ExternalCacheSettings::TOKEN_OPTION );
        delete_option( ExternalCacheSettings::AUTO_ZONE_OPTION );
    }
}
