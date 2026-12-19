<?php

namespace Beky\CachePilot\CLI;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Cache\Asset\AssetCacheStatsCollector;
use Beky\CachePilot\Cache\Asset\AssetChangeWatcher;
use Beky\CachePilot\Cache\EarlyServe\EarlyServeManager;
use Beky\CachePilot\Cache\Page\CacheStorage;
use Beky\CachePilot\Cache\Page\CacheWriter;
use Beky\CachePilot\Cache\Stats\HitStats;
use Beky\CachePilot\Tools\CronHealth;
use Beky\CachePilot\Tools\DatabaseCleaner;
use Beky\CachePilot\Tools\SettingsTransfer;
use Beky\CachePilot\Cache\External\ExternalCachePurger;
use Beky\CachePilot\Cache\Page\CacheManager;
use Beky\CachePilot\Cache\Page\CacheStatsCollector;
use Beky\CachePilot\Cache\Page\CacheWarmer;

/**
 * Purge, warm and inspect Beky Cache Pilot's cache and the server/CDN caches.
 *
 * ## EXAMPLES
 *
 *     # Clear the page cache and every server/CDN cache
 *     $ wp cache-pilot purge
 *
 *     # Also regenerate builder CSS and flush the object cache
 *     $ wp cache-pilot purge --everything
 *
 *     # Clear two pages and a post
 *     $ wp cache-pilot purge https://example.com/ https://example.com/about/ --post=42
 *
 *     # Show what is cached and which server/CDN caches are purged
 *     $ wp cache-pilot status
 */
final class CacheCommand
{
    private CacheManager $pageCache;

    private ExternalCachePurger $externalPurger;

    private CacheWarmer $warmer;

    private AssetChangeWatcher $watcher;

    private string $pluginPath;

    private ?EarlyServeManager $earlyServe;

    private ?DatabaseCleaner $databaseCleaner;

    private ?SettingsTransfer $settingsTransfer;

    public function __construct(
        CacheManager $pageCache,
        ExternalCachePurger $externalPurger,
        CacheWarmer $warmer,
        AssetChangeWatcher $watcher,
        string $pluginPath,
        ?EarlyServeManager $earlyServe = null,
        ?DatabaseCleaner $databaseCleaner = null,
        ?SettingsTransfer $settingsTransfer = null
    ) {
        $this->earlyServe = $earlyServe;
        $this->databaseCleaner = $databaseCleaner;
        $this->settingsTransfer = $settingsTransfer;
        $this->pageCache = $pageCache;
        $this->externalPurger = $externalPurger;
        $this->warmer = $warmer;
        $this->watcher = $watcher;
        $this->pluginPath = $pluginPath;
    }

    /**
     * Clear the cache: everything, or only the given URLs / posts.
     *
     * Each purge also clears the active server and CDN caches (host cache, Nginx,
     * Cloudflare). The command fails if any of them reports an error.
     *
     * ## OPTIONS
     *
     * [<url>...]
     * : Front-end URLs to clear. Without URLs or --post, the whole cache is cleared.
     *
     * [--post=<id>]
     * : Post ID to clear (its permalink, and the home page if it is the front or posts page). Comma-separate several.
     *
     * [--everything]
     * : Also regenerate Elementor/Beaver Builder CSS and flush the object cache.
     *
     * [--local-only]
     * : Clear only Cache Pilot's own files; skip server and CDN caches.
     *
     * [--network]
     * : On a multisite network, clear every site (each site's page cache and server/CDN caches).
     *
     * [--format=<format>]
     * : Output format for the server/CDN results.
     * ---
     * default: table
     * options:
     *   - table
     *   - json
     *   - csv
     *   - yaml
     * ---
     *
     * ## EXAMPLES
     *
     *     $ wp cache-pilot purge
     *     $ wp cache-pilot purge --everything
     *     $ wp cache-pilot purge https://example.com/pricing/
     *     $ wp cache-pilot purge --post=12,34
     *
     * @param string[]             $args
     * @param array<string, mixed> $assoc
     */
    public function purge( array $args, array $assoc ): void
    {
        if ( (bool) \WP_CLI\Utils\get_flag_value( $assoc, 'network', false ) ) {
            $this->purgeNetwork( (bool) \WP_CLI\Utils\get_flag_value( $assoc, 'local-only', false ) );

            return;
        }

        $everything = (bool) \WP_CLI\Utils\get_flag_value( $assoc, 'everything', false );
        $localOnly = (bool) \WP_CLI\Utils\get_flag_value( $assoc, 'local-only', false );
        $postIds = array_filter( array_map( 'absint', explode( ',', (string) ( $assoc['post'] ?? '' ) ) ) );

        $this->externalPurger->setSynchronous( true );
        if ( $localOnly ) {
            remove_action( 'beky_cachepilot_purged_all', [ $this->externalPurger, 'onPurgedAll' ], 10 );
            remove_action( 'beky_cachepilot_purged_url', [ $this->externalPurger, 'onPurgedUrl' ], 10 );
        }

        if ( [] === $args && [] === $postIds ) {
            $ok = $everything ? $this->pageCache->purgeEverything() : $this->pageCache->purgeAll();
            if ( ! $ok ) {
                \WP_CLI::warning( 'Some cache files could not be deleted. Check file permissions.' );
            }
            \WP_CLI::log( $everything ? 'Purged everything (page/asset cache, builder CSS, object cache).' : 'Purged the page and asset cache.' );
        } else {
            if ( $everything ) {
                \WP_CLI::warning( '--everything applies to a full purge only; clearing the given URLs/posts.' );
            }
            foreach ( $args as $url ) {
                if ( ! wp_http_validate_url( $url ) ) {
                    \WP_CLI::error( sprintf( 'Not a valid URL: %s', $url ) );
                }
                $this->pageCache->purgeUrl( $url );
            }
            foreach ( $postIds as $postId ) {
                if ( ! get_post( $postId ) ) {
                    \WP_CLI::warning( sprintf( 'No post with ID %d.', $postId ) );
                    continue;
                }
                $this->pageCache->purgePost( $postId );
            }
            if ( ! $localOnly ) {
                $this->externalPurger->flushPendingUrls();
            }
            \WP_CLI::log( 'Purged the requested pages.' );
        }

        $this->reportExternal( $localOnly ? [] : $this->externalPurger->getLastResults(), $assoc );
    }

    /**
     * Pre-generate cache files for the site's key URLs now.
     *
     * ## OPTIONS
     *
     * [--limit=<number>]
     * : Most URLs to warm (1-200).
     * ---
     * default: 50
     * ---
     *
     * [<url>...]
     * : Warm only these URLs.
     *
     * @param string[]             $args
     * @param array<string, mixed> $assoc
     */
    public function warm( array $args, array $assoc ): void
    {
        if ( ! $this->pageCache->getConfig()->isEnabled() ) {
            \WP_CLI::error( 'Full page cache is off; turn it on in Cache Pilot first.' );
        }

        $result = [] !== $args
            ? $this->warmer->warmUrls( $args )
            : $this->warmer->warmAll( (int) ( $assoc['limit'] ?? 50 ) );

        if ( ! empty( $result['locked'] ) ) {
            \WP_CLI::error( 'Another warm run is in progress; try again in a few minutes.' );
        }

        \WP_CLI::success(
            sprintf(
                'Warmed %d, skipped %d, failed %d.',
                (int) ( $result['warmed'] ?? 0 ),
                (int) ( $result['skipped'] ?? 0 ),
                (int) ( $result['failed'] ?? 0 )
            )
        );
    }

    /**
     * Show cache contents and the server/CDN caches that purges reach.
     *
     * ## OPTIONS
     *
     * [--format=<format>]
     * : Output format.
     * ---
     * default: table
     * options:
     *   - table
     *   - json
     *   - yaml
     * ---
     *
     * @param string[]             $args
     * @param array<string, mixed> $assoc
     */
    public function status( array $args, array $assoc ): void
    {
        $settings = $this->externalPurger->getSettings();
        $status = $this->externalPurger->getStatus();
        $pages = ( new CacheStatsCollector( $this->pluginPath ) )->collect();
        $assets = ( new AssetCacheStatsCollector( $this->pluginPath ) )->collect();

        $rows = [
            [ 'item' => 'Full page cache', 'value' => $this->pageCache->getConfig()->isEnabled() ? 'on' : 'off' ],
            [ 'item' => 'Cached HTML files', 'value' => (string) ( $pages['file_count'] ?? 0 ) ],
            [ 'item' => 'Mirrored asset files', 'value' => (string) ( $assets['file_count'] ?? 0 ) ],
            [ 'item' => 'Host caches detected', 'value' => [] !== $status['hosts'] ? implode( ', ', $status['hosts'] ) : 'none' ],
            [ 'item' => 'Host cache purge', 'value' => $settings->isHostPurgeEnabled() ? 'on' : 'off' ],
            [ 'item' => 'OPcache reset', 'value' => $settings->isOpcacheResetEnabled() ? 'on' : 'off' ],
            [ 'item' => 'Nginx / proxy cache', 'value' => $settings->nginxMode() . ( '' !== $status['nginx_path_error'] ? ' (' . $status['nginx_path_error'] . ')' : '' ) ],
            [ 'item' => 'Cloudflare', 'value' => $settings->isCloudflareEnabled() ? ( $status['cloudflare']['token_set'] ? 'on' : 'on, no token' ) : 'off' ],
            [ 'item' => 'Cloudflare zone', 'value' => '' !== $status['cloudflare']['zone_id'] ? $status['cloudflare']['zone_id'] : 'auto' ],
            [ 'item' => 'Version files by change time', 'value' => $settings->isAssetVersioningEnabled() ? 'on' : 'off' ],
            [ 'item' => 'Purge on theme file change', 'value' => $settings->isAssetChangeWatchEnabled() ? 'on' : 'off' ],
            [
                'item' => 'Purged on each clear',
                'value' => [] !== $status['active']
                    ? implode( ', ', array_column( $status['active'], 'label' ) )
                    : 'Cache Pilot only',
            ],
        ];

        $early = null !== $this->earlyServe ? $this->earlyServe->status() : [];
        $rows[] = [ 'item' => 'Early serving', 'value' => ( $early['state'] ?? 'unknown' ) . ( ! empty( $early['message'] ) ? ' - ' . $early['message'] : '' ) ];
        $stats = HitStats::summary( 7 );
        $rows[] = [ 'item' => 'Hit rate (7 days)', 'value' => null === $stats['hit_rate'] ? 'no traffic recorded' : $stats['hit_rate'] . '% (' . $stats['hits'] . ' hits, ' . $stats['misses'] . ' misses)' ];
        $cron = CronHealth::check();
        $rows[] = [ 'item' => 'Scheduled tasks', 'value' => $cron['healthy'] ? 'running' : 'NOT RUNNING - ' . $cron['message'] ];

        if ( ! empty( $status['last_purge']['time'] ) ) {
            $rows[] = [
                'item' => 'Last server/CDN purge',
                'value' => wp_date( 'Y-m-d H:i:s', (int) $status['last_purge']['time'] ) . ' ' . implode(
                    '; ',
                    array_map(
                        static function ( array $r ): string {
                            return $r['label'] . ': ' . ( $r['ok'] ? 'ok' : 'FAILED ' . $r['message'] );
                        },
                        (array) ( $status['last_purge']['results'] ?? [] )
                    )
                ),
            ];
        }

        \WP_CLI\Utils\format_items( (string) ( $assoc['format'] ?? 'table' ), $rows, [ 'item', 'value' ] );
    }

    /**
     * Check the active theme's CSS/JS for changes now and purge if they changed.
     *
     * Use after a deploy or a Tailwind build that bypassed WordPress.
     *
     * @param string[]             $args
     * @param array<string, mixed> $assoc
     *
     * @subcommand check-assets
     */
    public function check_assets( array $args, array $assoc ): void
    {
        if ( $this->watcher->check() ) {
            \WP_CLI::success( 'Theme CSS/JS changed: all caches purged.' );

            return;
        }

        \WP_CLI::success( 'No theme CSS/JS changes since the last check.' );
    }

    /**
     * Test the Cloudflare token and zone, or save a token read from STDIN.
     *
     * ## OPTIONS
     *
     * <action>
     * : test, or set-token (reads the token from STDIN so it stays out of shell history).
     * ---
     * options:
     *   - test
     *   - set-token
     * ---
     *
     * ## EXAMPLES
     *
     *     $ wp cache-pilot cloudflare test
     *     $ wp cache-pilot cloudflare set-token < token.txt
     *
     * @param string[]             $args
     * @param array<string, mixed> $assoc
     */
    public function cloudflare( array $args, array $assoc ): void
    {
        $action = $args[0] ?? 'test';
        $cloudflare = $this->externalPurger->getCloudflare();
        if ( null === $cloudflare ) {
            \WP_CLI::error( 'Cloudflare support is unavailable.' );
        }

        if ( 'set-token' === $action ) {
            if ( $this->externalPurger->getSettings()->isCloudflareTokenFromConstant() ) {
                \WP_CLI::error( 'The token is set in wp-config.php (BEKY_CACHEPILOT_CLOUDFLARE_API_TOKEN); change it there.' );
            }
            $token = trim( (string) stream_get_contents( STDIN ) );
            if ( '' === $token ) {
                \WP_CLI::error( 'No token on STDIN.' );
            }
            $this->externalPurger->getSettings()->saveCloudflareToken( $token );
            \WP_CLI::log( 'Token saved.' );
        }

        $result = $cloudflare->testConnection();
        if ( ! $result['ok'] ) {
            \WP_CLI::error( $result['message'] );
        }

        if ( ! $this->externalPurger->getSettings()->isCloudflareEnabled() ) {
            \WP_CLI::warning( 'Cloudflare purging is off; turn it on in Cache Pilot → Cache → Server & CDN cache.' );
        }

        \WP_CLI::success( $result['message'] . ( '' !== $result['zone_id'] ? ' Zone ID ' . $result['zone_id'] . '.' : '' ) );
    }

    /**
     * Clean up the database: old revisions, auto-drafts, trash, spam, expired transients.
     *
     * ## OPTIONS
     *
     * [--items=<items>]
     * : Comma-separated: revisions, auto_drafts, trashed_posts, spam_comments, trashed_comments, expired_transients, orphan_postmeta, optimize_tables. Default: all but optimize_tables.
     *
     * [--dry-run]
     * : Only show what would be removed.
     *
     * ## EXAMPLES
     *
     *     $ wp cache-pilot db --dry-run
     *     $ wp cache-pilot db --items=revisions,expired_transients
     *
     * @param string[]             $args
     * @param array<string, mixed> $assoc
     */
    public function db( array $args, array $assoc ): void
    {
        if ( null === $this->databaseCleaner ) {
            \WP_CLI::error( 'Database cleanup is unavailable.' );
        }

        $items = isset( $assoc['items'] )
            ? array_filter( array_map( 'trim', explode( ',', (string) $assoc['items'] ) ) )
            : array_diff( DatabaseCleaner::ITEMS, [ 'optimize_tables' ] );
        $unknown = array_diff( $items, DatabaseCleaner::ITEMS );
        if ( [] !== $unknown ) {
            \WP_CLI::error( 'Unknown item(s): ' . implode( ', ', $unknown ) );
        }

        $counts = $this->databaseCleaner->counts();
        if ( (bool) \WP_CLI\Utils\get_flag_value( $assoc, 'dry-run', false ) ) {
            $rows = [];
            foreach ( $items as $item ) {
                $rows[] = [ 'item' => $item, 'would_remove' => null === $counts[ $item ] ? 'n/a' : (string) $counts[ $item ] ];
            }
            \WP_CLI\Utils\format_items( 'table', $rows, [ 'item', 'would_remove' ] );

            return;
        }

        $total = [];
        // Batches of 500: repeat until nothing is left (or nothing more can be removed).
        for ( $round = 0; $round < 200; $round++ ) {
            $done = $this->databaseCleaner->clean( $items );
            foreach ( $done as $item => $n ) {
                $total[ $item ] = ( $total[ $item ] ?? 0 ) + $n;
            }
            $items = array_values( array_filter( $items, static function ( $item ) use ( $done ) {
                return 'optimize_tables' !== $item && ! empty( $done[ $item ] ) && 'expired_transients' !== $item;
            } ) );
            if ( [] === $items ) {
                break;
            }
        }

        $rows = [];
        foreach ( $total as $item => $n ) {
            $rows[] = [ 'item' => $item, 'removed' => (string) $n ];
        }
        \WP_CLI\Utils\format_items( 'table', $rows, [ 'item', 'removed' ] );
        \WP_CLI::success( 'Database cleaned.' );
    }

    /**
     * Export or import Cache Pilot settings as JSON.
     *
     * ## OPTIONS
     *
     * <action>
     * : export or import.
     * ---
     * options:
     *   - export
     *   - import
     * ---
     *
     * [<file>]
     * : File to write (export; default STDOUT) or read (import; default STDIN).
     *
     * [--include-site-specific]
     * : On import, also take site-specific values (CDN address, sitemap, Nginx path, Cloudflare zone, asset rules).
     *
     * ## EXAMPLES
     *
     *     $ wp cache-pilot settings export cache-pilot.json
     *     $ wp cache-pilot settings import cache-pilot.json
     *
     * @param string[]             $args
     * @param array<string, mixed> $assoc
     */
    public function settings( array $args, array $assoc ): void
    {
        if ( null === $this->settingsTransfer ) {
            \WP_CLI::error( 'Settings export/import is unavailable.' );
        }

        $action = $args[0] ?? 'export';
        $file = $args[1] ?? '';

        if ( 'export' === $action ) {
            $json = (string) wp_json_encode( $this->settingsTransfer->export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
            if ( '' === $file ) {
                \WP_CLI::line( $json );

                return;
            }
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
            if ( false === file_put_contents( $file, $json . "\n" ) ) {
                \WP_CLI::error( 'Could not write ' . $file );
            }
            \WP_CLI::success( 'Settings exported to ' . $file );

            return;
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        $json = '' === $file ? (string) stream_get_contents( STDIN ) : (string) @file_get_contents( $file );
        $result = $this->settingsTransfer->import( json_decode( $json, true ), (bool) \WP_CLI\Utils\get_flag_value( $assoc, 'include-site-specific', false ) );
        if ( ! $result['ok'] ) {
            \WP_CLI::error( $result['message'] );
        }
        if ( [] !== $result['changed'] ) {
            \WP_CLI::log( 'Changed: ' . implode( ', ', $result['changed'] ) );
        }
        \WP_CLI::success( $result['message'] );
    }

    private function purgeNetwork( bool $localOnly ): void
    {
        if ( ! is_multisite() ) {
            \WP_CLI::error( '--network needs a multisite install.' );
        }

        $rows = [];
        foreach ( (array) get_sites( [ 'fields' => 'ids', 'number' => 0 ] ) as $siteId ) {
            switch_to_blog( (int) $siteId );
            $root = CacheStorage::resolveHtmlCacheLocation( '' )['root'];
            $ok = ( new CacheWriter( $root ) )->purgeAll();
            $external = 'skipped';
            if ( ! $localOnly ) {
                $this->externalPurger->setSynchronous( true );
                $this->externalPurger->resetDeduplication();
                $results = $this->externalPurger->purgeAll();
                $external = [] === $results ? 'none' : implode( '; ', array_map( static function ( array $r ): string {
                    return $r['label'] . ': ' . ( ! empty( $r['skipped'] ) ? 'skipped' : ( $r['ok'] ? 'ok' : 'FAILED ' . $r['message'] ) );
                }, $results ) );
            }
            $rows[] = [ 'site' => home_url( '/' ), 'page_cache' => $ok ? 'cleared' : 'FAILED', 'server_cdn' => $external ];
            restore_current_blog();
        }

        \WP_CLI\Utils\format_items( 'table', $rows, [ 'site', 'page_cache', 'server_cdn' ] );
        \WP_CLI::success( sprintf( 'Purged %d site(s).', count( $rows ) ) );
    }

    /**
     * Serve cached pages before WordPress loads (advanced-cache.php + WP_CACHE).
     *
     * ## OPTIONS
     *
     * <action>
     * : status, enable, disable, or sync (re-write the drop-in and config).
     * ---
     * options:
     *   - status
     *   - enable
     *   - disable
     *   - sync
     * ---
     *
     * ## EXAMPLES
     *
     *     $ wp cache-pilot early-serve status
     *     $ wp cache-pilot early-serve enable
     *
     * @param string[]             $args
     * @param array<string, mixed> $assoc
     *
     * @subcommand early-serve
     */
    public function early_serve( array $args, array $assoc ): void
    {
        if ( null === $this->earlyServe ) {
            \WP_CLI::error( 'Early serving is unavailable.' );
        }

        $action = $args[0] ?? 'status';
        if ( in_array( $action, [ 'enable', 'disable' ], true ) ) {
            $settings = get_option( 'beky_cachepilot_settings', [] );
            $settings = is_array( $settings ) ? $settings : [];
            $settings['early_serve_enabled'] = 'enable' === $action;
            update_option( 'beky_cachepilot_settings', $settings );
        }

        $status = 'status' === $action ? $this->earlyServe->status() : $this->earlyServe->syncNow();
        if ( [] === $status ) {
            $status = $this->earlyServe->syncNow();
        }

        $line = sprintf( '%s: %s', $status['state'] ?? 'unknown', $status['message'] ?? '' );
        if ( 'active' === ( $status['state'] ?? '' ) || 'disabled' === ( $status['state'] ?? '' ) ) {
            \WP_CLI::success( $line );

            return;
        }
        \WP_CLI::warning( $line );
    }

    /**
     * @param array<int, array{provider: string, label: string, ok: bool, message: string, skipped: bool}> $results
     * @param array<string, mixed> $assoc
     */
    private function reportExternal( array $results, array $assoc ): void
    {
        if ( [] === $results ) {
            \WP_CLI::success( 'Done. No server or CDN cache to purge.' );

            return;
        }

        $rows = array_map(
            static function ( array $r ): array {
                return [
                    'cache' => $r['label'],
                    'status' => ! empty( $r['skipped'] ) ? 'skipped' : ( $r['ok'] ? 'ok' : 'failed' ),
                    'message' => $r['message'],
                ];
            },
            $results
        );
        \WP_CLI\Utils\format_items( (string) ( $assoc['format'] ?? 'table' ), $rows, [ 'cache', 'status', 'message' ] );

        $failed = array_filter(
            $results,
            static function ( array $r ): bool {
                return ! $r['ok'];
            }
        );
        if ( [] !== $failed ) {
            \WP_CLI::error( sprintf( '%d server/CDN cache purge(s) failed.', count( $failed ) ) );
        }

        \WP_CLI::success( 'Done.' );
    }
}
