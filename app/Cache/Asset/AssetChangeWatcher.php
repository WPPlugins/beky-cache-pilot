<?php

namespace Beky\CachePilot\Cache\Asset;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Cache\External\ExternalCacheSettings;
use Beky\CachePilot\Cache\Page\CacheInvalidator;
use Beky\CachePilot\Helpers\DebugLog;

/**
 * Notices when the active theme's CSS/JS changes on disk outside WordPress (a Tailwind
 * rebuild, a git/SFTP deploy) and when plugins or themes are updated, and then purges
 * every cache so stale CSS is not served against new markup.
 */
final class AssetChangeWatcher
{
    public const HOOK = 'beky_cachepilot_asset_change_check';

    /** One-off check queued from wp-admin. */
    public const HOOK_NOW = 'beky_cachepilot_asset_change_check_now';

    private const FINGERPRINT_OPTION = 'beky_cachepilot_theme_asset_fingerprint';

    private const THROTTLE_TRANSIENT = 'beky_cachepilot_asset_check_throttle';

    /** Stop scanning a theme after this many files. */
    private const MAX_FILES = 5000;

    private const SKIP_DIRS = [ 'node_modules', '.git', 'vendor', '.cache', 'tests' ];

    private ExternalCacheSettings $settings;

    private CacheInvalidator $invalidator;

    public function __construct( ExternalCacheSettings $settings, CacheInvalidator $invalidator )
    {
        $this->settings = $settings;
        $this->invalidator = $invalidator;
    }

    public function register(): void
    {
        add_action( 'upgrader_process_complete', [ $this, 'onUpgraderComplete' ], 20, 2 );
        add_action( self::HOOK, [ $this, 'check' ] );
        add_action( self::HOOK_NOW, [ $this, 'check' ] );
        add_action( 'admin_init', [ $this, 'maybeCheckFromAdmin' ] );
        add_action( 'init', [ $this, 'ensureSchedule' ], 21 );
    }

    public function ensureSchedule(): void
    {
        if ( ! $this->settings->isAssetChangeWatchEnabled() ) {
            if ( wp_next_scheduled( self::HOOK ) ) {
                wp_clear_scheduled_hook( self::HOOK );
            }

            return;
        }

        if ( ! wp_next_scheduled( self::HOOK ) ) {
            wp_schedule_event( time() + 10 * MINUTE_IN_SECONDS, 'hourly', self::HOOK );
        }
    }

    public static function clearSchedule(): void
    {
        wp_clear_scheduled_hook( self::HOOK );
        wp_clear_scheduled_hook( self::HOOK_NOW );
    }

    /**
     * Check at most once a minute while someone is working in wp-admin.
     */
    public function maybeCheckFromAdmin(): void
    {
        if ( wp_doing_ajax() || ! current_user_can( 'manage_options' ) || false !== get_transient( self::THROTTLE_TRANSIENT ) ) {
            return;
        }

        set_transient( self::THROTTLE_TRANSIENT, 1, MINUTE_IN_SECONDS );

        // Scan in a background cron request, not in this admin page load.
        if ( ! wp_next_scheduled( self::HOOK_NOW ) ) {
            wp_schedule_single_event( time(), self::HOOK_NOW );
        }
    }

    public function check(): bool
    {
        if ( ! $this->settings->isAssetChangeWatchEnabled() ) {
            return false;
        }

        $current = $this->fingerprint();
        $stored = get_option( self::FINGERPRINT_OPTION, '' );

        if ( $current === $stored ) {
            return false;
        }

        update_option( self::FINGERPRINT_OPTION, $current, false );

        // First run only records the baseline.
        if ( '' === $stored ) {
            return false;
        }

        DebugLog::write( 'Theme CSS/JS changed on disk; purging all caches.' );
        $this->invalidator->purgeAllAndWarmAfterStyleChange();

        return true;
    }

    /**
     * @param mixed $upgrader
     * @param mixed $options
     */
    public function onUpgraderComplete( $upgrader, $options ): void
    {
        if ( ! is_array( $options ) || ! isset( $options['type'] ) ) {
            return;
        }

        if ( ! in_array( $options['type'], [ 'plugin', 'theme', 'core' ], true ) ) {
            return;
        }

        $this->invalidator->purgeAllAndWarmAfterStyleChange();
        update_option( self::FINGERPRINT_OPTION, $this->fingerprint(), false );
    }

    /**
     * Hash of every CSS/JS file's path, size and modification time in the active
     * (child and parent) theme.
     */
    public function fingerprint(): string
    {
        $dirs = array_unique( array_filter( [ get_stylesheet_directory(), get_template_directory() ] ) );
        $dirs = (array) apply_filters( 'beky_cachepilot_asset_watch_directories', $dirs );

        $parts = [];
        $count = 0;
        foreach ( $dirs as $dir ) {
            if ( ! is_string( $dir ) || ! is_dir( $dir ) ) {
                continue;
            }

            try {
                $iterator = new \RecursiveIteratorIterator(
                    new \RecursiveCallbackFilterIterator(
                        new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ),
                        static function ( \SplFileInfo $file ): bool {
                            if ( $file->isDir() ) {
                                return ! in_array( $file->getFilename(), self::SKIP_DIRS, true );
                            }

                            return 1 === preg_match( '/\.(css|js)$/i', $file->getFilename() );
                        }
                    )
                );

                foreach ( $iterator as $file ) {
                    /** @var \SplFileInfo $file */
                    $parts[] = $file->getPathname() . ':' . $file->getSize() . ':' . $file->getMTime();
                    if ( ++$count >= self::MAX_FILES ) {
                        break 2;
                    }
                }
            } catch ( \Throwable $e ) {
                DebugLog::write( 'Asset change scan failed: ' . $e->getMessage() );
            }
        }

        sort( $parts );

        return md5( implode( "\n", $parts ) );
    }

    public static function deleteOptions(): void
    {
        delete_option( self::FINGERPRINT_OPTION );
        delete_transient( self::THROTTLE_TRANSIENT );
        // A half-expired transient can leave its timeout row behind.
        delete_option( '_transient_timeout_' . self::THROTTLE_TRANSIENT );
    }
}
