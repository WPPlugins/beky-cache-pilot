<?php

namespace Beky\CachePilot\Cache\EarlyServe;

defined( 'ABSPATH' ) || exit;

/**
 * Where early serving keeps its files.
 */
final class EarlyServePaths
{
    public static function cacheBase(): string
    {
        return wp_normalize_path( WP_CONTENT_DIR . '/cache/beky-cachepilot' );
    }

    /** Site configs read by the drop-in (shared by every site of a network). */
    public static function configDir(): string
    {
        return self::cacheBase() . '/early';
    }

    /** Per-site hit/miss counters. */
    public static function statsDir(): string
    {
        $dir = self::cacheBase() . '/stats';
        if ( is_multisite() ) {
            $dir .= '/site-' . (int) get_current_blog_id();
        }

        return $dir;
    }

    public static function dropInPath(): string
    {
        return wp_normalize_path( WP_CONTENT_DIR . '/advanced-cache.php' );
    }

    public static function runtimeFile(): string
    {
        $base = defined( 'BEKY_CACHEPILOT_DIR' ) ? (string) BEKY_CACHEPILOT_DIR : dirname( __DIR__, 3 ) . '/';

        return wp_normalize_path( $base . 'includes/early-serve/class-beky-cachepilot-early-serve.php' );
    }

    /**
     * Make a private directory: not listable, and denied to the web on Apache.
     */
    public static function ensurePrivateDir( string $dir ): bool
    {
        if ( ! wp_mkdir_p( $dir ) ) {
            return false;
        }

        $guards = [
            $dir . '/index.php' => "<?php\n// Silence is golden.\n",
            $dir . '/.htaccess' => "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n",
        ];
        foreach ( $guards as $file => $content ) {
            if ( ! file_exists( $file ) ) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
                @file_put_contents( $file, $content, LOCK_EX );
            }
        }

        return is_dir( $dir ) && wp_is_writable( $dir );
    }
}
