<?php

namespace Beky\CachePilot\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Knows when this request is replacing the plugin's own files (an update, a rollback, an
 * uploaded zip). From then on the code already in memory no longer matches the files on
 * disk, so loading another class could fail: the plugin stops doing work in this request
 * and any full purge it was asked for runs on the next request instead.
 */
final class SelfUpdate
{
    public const DEFERRED_PURGE_OPTION = 'beky_cachepilot_deferred_purge';

    private static bool $replacing = false;

    private static string $folder = '';

    public static function register( string $pluginFile ): void
    {
        self::$folder = basename( dirname( $pluginFile ) );
        add_filter( 'upgrader_pre_install', [ self::class, 'onPreInstall' ], 1, 2 );
        add_filter( 'upgrader_clear_destination', [ self::class, 'onClearDestination' ], 1, 4 );
    }

    /**
     * @param mixed $response
     * @param mixed $hookExtra
     * @return mixed
     */
    public static function onPreInstall( $response, $hookExtra )
    {
        if ( is_array( $hookExtra ) ) {
            $plugins = array_merge( isset( $hookExtra['plugin'] ) ? [ (string) $hookExtra['plugin'] ] : [], isset( $hookExtra['plugins'] ) ? (array) $hookExtra['plugins'] : [] );
            foreach ( $plugins as $plugin ) {
                if ( self::$folder === dirname( (string) $plugin ) ) {
                    self::$replacing = true;
                }
            }
        }

        return $response;
    }

    /**
     * Covers installs over the existing folder (uploaded zip, wp plugin install --force).
     *
     * @param mixed $removed
     * @param mixed $localDestination
     * @param mixed $remoteDestination
     * @param mixed $hookExtra
     * @return mixed
     */
    public static function onClearDestination( $removed, $localDestination, $remoteDestination, $hookExtra )
    {
        if ( '' !== self::$folder && is_string( $remoteDestination ) && self::$folder === basename( untrailingslashit( $remoteDestination ) ) ) {
            self::$replacing = true;
        }

        return $removed;
    }

    public static function isReplacing(): bool
    {
        return self::$replacing;
    }

    public static function deferPurge(): void
    {
        update_option( self::DEFERRED_PURGE_OPTION, time(), false );
    }

    /**
     * Run a full purge left over from a request that replaced the plugin's files.
     */
    public static function runDeferredPurge( callable $purge ): void
    {
        if ( self::$replacing || ! get_option( self::DEFERRED_PURGE_OPTION ) ) {
            return;
        }
        delete_option( self::DEFERRED_PURGE_OPTION );
        $purge();
    }
}
