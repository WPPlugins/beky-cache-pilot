<?php

namespace Beky\CachePilot\Cache;

use Beky\CachePilot\Core\LegacyBridge;

class TransientCacheManager implements CacheManagerInterface
{
    private const PREFIX = 'beky_cachepilot_';

    public function get( string $key )
    {
        $value = get_transient( $this->normalizeKey( $key ) );
        if ( false !== $value ) {
            return $value;
        }

        return get_transient( $this->legacyKey( $key ) );
    }

    public function set( string $key, $value, int $ttl = 0 ): bool
    {
        delete_transient( $this->legacyKey( $key ) );

        return set_transient( $this->normalizeKey( $key ), $value, $ttl );
    }

    public function delete( string $key ): bool
    {
        $ok = delete_transient( $this->normalizeKey( $key ) );
        $legacy = delete_transient( $this->legacyKey( $key ) );

        return $ok || $legacy;
    }

    public function clear(): bool
    {
        global $wpdb;

        $success = true;
        foreach ( [ self::PREFIX, LegacyBridge::optionPrefix() ] as $prefix ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bulk delete plugin transients by prefix.
            $transientNames = $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
                    $wpdb->esc_like( '_transient_' . $prefix ) . '%'
                )
            );

            foreach ( $transientNames as $name ) {
                if ( ! delete_option( $name ) ) {
                    $success = false;
                }
            }
        }

        return $success;
    }

    private function normalizeKey( string $key ): string
    {
        return self::PREFIX . md5( $key );
    }

    private function legacyKey( string $key ): string
    {
        return LegacyBridge::optionPrefix() . md5( $key );
    }
}
