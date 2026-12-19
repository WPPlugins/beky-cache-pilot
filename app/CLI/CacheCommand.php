<?php

namespace Beky\CachePilot\CLI;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Cache\Asset\AssetCacheStatsCollector;
use Beky\CachePilot\Cache\Asset\AssetChangeWatcher;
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

    public function __construct(
        CacheManager $pageCache,
        ExternalCachePurger $externalPurger,
        CacheWarmer $warmer,
        AssetChangeWatcher $watcher,
        string $pluginPath
    ) {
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
