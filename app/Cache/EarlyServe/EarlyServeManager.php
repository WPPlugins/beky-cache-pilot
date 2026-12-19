<?php

namespace Beky\CachePilot\Cache\EarlyServe;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Cache\Page\CacheManager;
use Beky\CachePilot\Core\HookCompat;
use Beky\CachePilot\Helpers\DebugLog;

/**
 * Keeps early serving (cached pages answered before WordPress loads) in step with the
 * settings: writes this site's config for the drop-in, installs the drop-in and
 * WP_CACHE, and removes them again when turned off or on deactivation.
 */
final class EarlyServeManager
{
    public const STATUS_OPTION = 'beky_cachepilot_early_serve_status';

    private const SIGNATURE_OPTION = 'beky_cachepilot_early_serve_sig';

    /** Hosts that run their own page cache and forbid or ignore advanced-cache.php. */
    private const MANAGED_HOST_CHECKS = [
        'WP Engine' => 'WpeCommon',
        'Kinsta' => 'Kinsta\\Cache',
        'Pantheon' => 'PANTHEON_ENVIRONMENT',
        'Flywheel' => 'FLYWHEEL_CONFIG_DIR',
        'WordPress.com' => 'IS_ATOMIC',
    ];

    private CacheManager $pageCache;

    private EarlyServeConfigWriter $configWriter;

    private EarlyServeInstaller $installer;

    private bool $syncQueued = false;

    public function __construct( CacheManager $pageCache, ?EarlyServeConfigWriter $configWriter = null, ?EarlyServeInstaller $installer = null )
    {
        $this->pageCache = $pageCache;
        $this->configWriter = $configWriter ?? new EarlyServeConfigWriter();
        $this->installer = $installer ?? new EarlyServeInstaller();
    }

    public function register(): void
    {
        add_action( 'admin_init', [ $this, 'maybeSyncFromAdmin' ], 20 );
        add_action( 'template_redirect', [ $this, 'maybeDisableFromFrontend' ], 1 );
        add_action( 'update_option_beky_cachepilot_settings', [ $this, 'queueSync' ], 20, 0 );
        add_action( 'add_option_beky_cachepilot_settings', [ $this, 'queueSync' ], 20, 0 );
    }

    public function queueSync(): void
    {
        if ( $this->syncQueued ) {
            return;
        }
        $this->syncQueued = true;
        add_action( 'shutdown', [ $this, 'syncNow' ], 1 );
    }

    /**
     * Re-sync when the config changed or the plugin was updated (cheap signature check).
     */
    public function maybeSyncFromAdmin(): void
    {
        if ( wp_doing_ajax() || ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $state = $this->status()['state'] ?? '';
        if ( get_option( self::SIGNATURE_OPTION ) === $this->signature() && 'pending' !== $state ) {
            return;
        }

        $this->syncNow();
    }

    /**
     * Code that only loads on the front end can also customise caching: when a page
     * reaches WordPress while early serving is active and such code is present, turn
     * early serving off.
     */
    public function maybeDisableFromFrontend(): void
    {
        if ( is_admin() || 'active' !== ( $this->status()['state'] ?? '' ) || [] === self::customisedHooks() ) {
            return;
        }

        $this->syncNow();
    }

    /**
     * Hooks used by code other than this plugin that change cache keys, bypass decisions
     * or the served HTML, none of which can run before WordPress loads.
     *
     * @return string[]
     */
    public static function customisedHooks(): array
    {
        $hooks = [
            'beky_cachepilot_full_page_cache_key_material',
            'beky_cachepilot_full_page_cache_request_uri_normalized',
            'beky_cachepilot_full_page_cache_bypass',
            'beky_cachepilot_output_html',
            'wp_is_mobile',
        ];

        return array_values( array_filter( $hooks, static function ( string $hook ): bool {
            return HookCompat::hasRealCallbacks( $hook, true );
        } ) );
    }

    /**
     * @return array{state: string, message: string}
     */
    public function syncNow(): array
    {
        // An update replaced the plugin's files in this request; the next request syncs.
        if ( \Beky\CachePilot\Core\SelfUpdate::isReplacing() ) {
            return $this->status();
        }

        $mayEditWpConfig = ( defined( 'WP_CLI' ) && WP_CLI ) || current_user_can( 'manage_options' );

        try {
            $status = $this->sync( $mayEditWpConfig );
        } catch ( \Throwable $e ) {
            DebugLog::write( 'Early serving sync failed: ' . $e->getMessage() );
            $status = [ 'state' => 'error', 'message' => $e->getMessage() ];
        }

        $status['checked'] = time();
        update_option( self::STATUS_OPTION, $status, false );
        update_option( self::SIGNATURE_OPTION, $this->signature(), false );

        return $status;
    }

    /**
     * @return array<string, mixed>
     */
    public function status(): array
    {
        $status = get_option( self::STATUS_OPTION, [] );

        return is_array( $status ) ? $status : [];
    }

    /**
     * Turn off for this site; remove the drop-in once no site uses it.
     */
    public function disable(): void
    {
        self::disableForSite( $this->configWriter, $this->installer );
    }

    /**
     * Used on deactivation too (no CacheManager there).
     */
    public static function disableForSite( ?EarlyServeConfigWriter $writer = null, ?EarlyServeInstaller $installer = null ): void
    {
        $writer = $writer ?? new EarlyServeConfigWriter();
        $installer = $installer ?? new EarlyServeInstaller();
        [ $host, $path ] = self::siteHostAndPath();
        $writer->remove( $host, $path );
        if ( ! $writer->anyEnabledSite() ) {
            $installer->uninstall();
        }
        delete_option( self::SIGNATURE_OPTION );
    }

    /**
     * Remove every site's config and the drop-in (network-wide deactivation).
     */
    public static function disableEverywhere(): void
    {
        $dir = EarlyServePaths::configDir();
        foreach ( is_dir( $dir ) ? (array) glob( $dir . '/site-*.php' ) : [] as $file ) {
            wp_delete_file( (string) $file );
        }
        ( new EarlyServeInstaller() )->uninstall();
        delete_option( self::SIGNATURE_OPTION );
    }

    /**
     * This site's host[:port] (as in the cache key) and home path ("/" or "/blog/").
     *
     * @return array{0: string, 1: string}
     */
    public static function siteHostAndPath(): array
    {
        require_once EarlyServePaths::runtimeFile();
        $home = wp_parse_url( home_url( '/' ) );
        $home = is_array( $home ) ? $home : [];
        $host = isset( $home['host'] ) ? strtolower( (string) $home['host'] ) : '';
        $host .= isset( $home['port'] ) ? ':' . (int) $home['port'] : '';
        $path = isset( $home['path'] ) && '' !== $home['path'] ? trailingslashit( (string) $home['path'] ) : '/';

        return [ $host, $path ];
    }

    /**
     * @return array{state: string, message: string}
     */
    private function sync( bool $mayEditWpConfig ): array
    {
        [ $host, $path ] = $this->hostAndPath();
        $blocker = $this->blocker();

        if ( null !== $blocker ) {
            $this->disable();

            return $blocker;
        }

        if ( ! EarlyServePaths::ensurePrivateDir( EarlyServePaths::statsDir() ) ) {
            DebugLog::write( 'Early serving: stats directory not writable.' );
        }

        if ( ! $this->configWriter->write( $host, $path, $this->buildSiteConfig() ) ) {
            return [ 'state' => 'not_writable', 'message' => __( 'Could not write the early-serving config in wp-content/cache.', 'beky-cache-pilot' ) ];
        }

        $result = $this->installer->install( $mayEditWpConfig );
        if ( in_array( $result['state'], [ 'conflict', 'not_writable', 'wp_cache_off' ], true ) ) {
            // The drop-in will not run; leave no config behind that could surprise later.
            $this->configWriter->remove( $host, $path );
        }

        return $result;
    }

    /**
     * Why early serving must stay off, or null when it can run.
     *
     * @return array{state: string, message: string}|null
     */
    private function blocker(): ?array
    {
        $settings = get_option( 'beky_cachepilot_settings', [] );
        $settings = is_array( $settings ) ? $settings : [];

        if ( empty( $settings['full_page_cache_enabled'] ) ) {
            return [ 'state' => 'disabled', 'message' => __( 'Full page cache is off.', 'beky-cache-pilot' ) ];
        }
        if ( array_key_exists( 'early_serve_enabled', $settings ) && empty( $settings['early_serve_enabled'] ) ) {
            return [ 'state' => 'disabled', 'message' => __( 'Early serving is turned off.', 'beky-cache-pilot' ) ];
        }

        foreach ( self::MANAGED_HOST_CHECKS as $name => $marker ) {
            if ( class_exists( $marker ) || defined( $marker ) ) {
                /* translators: %s: hosting company */
                return [ 'state' => 'managed_host', 'message' => sprintf( __( '%s runs its own page cache in front of WordPress; early serving is not needed.', 'beky-cache-pilot' ), $name ) ];
            }
        }

        // Code that changes cache keys, bypass decisions or the served HTML per request
        // cannot run before WordPress loads, so the drop-in could answer differently.
        $customised = self::customisedHooks();
        if ( [] !== $customised ) {
            /* translators: %s: filter name */
            return [ 'state' => 'unsupported', 'message' => sprintf( __( 'Code on this site customises caching with the %s filter, which needs WordPress loaded; early serving stays off.', 'beky-cache-pilot' ), $customised[0] ) ];
        }

        if ( ! $this->pageCache->getWriter()->isStorageReady() ) {
            return [ 'state' => 'not_writable', 'message' => __( 'The page cache folder is not writable.', 'beky-cache-pilot' ) ];
        }

        return null;
    }

    /**
     * Everything the drop-in needs to rebuild the plugin's cache key and file path.
     *
     * @return array<string, mixed>
     */
    public function buildSiteConfig(): array
    {
        $settings = get_option( 'beky_cachepilot_settings', [] );
        $settings = is_array( $settings ) ? $settings : [];
        $context = $this->pageCache->getKeyContext();
        $charset = get_bloginfo( 'charset' );

        return [
            'version' => \Beky_CachePilot_Early_Serve::CONFIG_VERSION,
            'enabled' => true,
            'blog_id' => (int) get_current_blog_id(),
            'host_header' => $context['host'],
            'key_host' => $context['host'],
            'https' => null,
            'root' => $context['root'],
            'lifetime' => $context['lifetime'],
            'ignored_query_keys' => $context['ignored_query_keys'],
            'excluded_query_keys' => $context['excluded_query_keys'],
            'bypass_cookies' => array_values( array_filter( array_map( 'strval', (array) apply_filters( 'beky_cachepilot_early_serve_bypass_cookies', [] ) ) ) ),
            'charset' => is_string( $charset ) && '' !== $charset ? $charset : 'UTF-8',
            'gzip' => ! array_key_exists( 'page_cache_gzip', $settings ) || ! empty( $settings['page_cache_gzip'] ),
            'status_header' => ! array_key_exists( 'cache_status_header', $settings ) || ! empty( $settings['cache_status_header'] ),
            'stats_dir' => EarlyServePaths::statsDir(),
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function hostAndPath(): array
    {
        return self::siteHostAndPath();
    }

    private function signature(): string
    {
        require_once EarlyServePaths::runtimeFile();
        $settings = get_option( 'beky_cachepilot_settings', [] );

        return md5(
            (string) wp_json_encode(
                [
                    defined( 'BEKY_CACHEPILOT_VERSION' ) ? BEKY_CACHEPILOT_VERSION : '',
                    is_array( $settings ) ? $settings : [],
                    $this->pageCache->getKeyContext(),
                    defined( 'WP_CACHE' ) && WP_CACHE,
                    // A plugin that starts customising caching must trigger a re-check.
                    self::customisedHooks(),
                    $this->installer->dropInContent(),
                ]
            )
        );
    }
}
