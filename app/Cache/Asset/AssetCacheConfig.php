<?php

namespace Beky\CachePilot\Cache\Asset;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Cache\Page\CacheConfig;

class AssetCacheConfig
{
    /** Browser cache duration for CSS, JS, images, and fonts (1 year). */
    public const BROWSER_CACHE_MAX_AGE = 31536000;

    private const OPTION_KEY = 'beky_cachepilot_settings';

    private CacheConfig $pageCacheConfig;

    public function __construct( ?CacheConfig $pageCacheConfig = null )
    {
        $this->pageCacheConfig = $pageCacheConfig ?? new CacheConfig();
    }

    /**
     * @return array<string, mixed>
     */
    public function defaults(): array
    {
        return [
            'static_asset_cache_enabled' => false,
            'static_asset_cache_mirror_external' => true,
            'static_asset_cache_browser_headers' => true,
            'static_asset_cache_lifetime' => self::BROWSER_CACHE_MAX_AGE,
            'static_asset_cache_max_file_bytes' => 2097152,
            'static_asset_cache_exclude_hosts' => '',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getSettings(): array
    {
        $stored = get_option( self::OPTION_KEY, [] );
        if ( ! is_array( $stored ) ) {
            $stored = [];
        }

        $merged = array_merge( $this->defaults(), $stored );

        if ( empty( $merged['static_asset_cache_lifetime'] ) ) {
            $merged['static_asset_cache_lifetime'] = $this->pageCacheConfig->getLifetime();
        }

        return $merged;
    }

    public function isEnabled(): bool
    {
        $settings = $this->getSettings();

        return $this->pageCacheConfig->isEnabled() && ! empty( $settings['static_asset_cache_enabled'] );
    }

    public function mirrorsExternal(): bool
    {
        $settings = $this->getSettings();

        return ! empty( $settings['static_asset_cache_mirror_external'] );
    }

    public function browserHeadersEnabled(): bool
    {
        $settings = $this->getSettings();

        return ! empty( $settings['static_asset_cache_browser_headers'] );
    }

    public function browserHeadersActive(): bool
    {
        $settings = $this->getSettings();

        return ! empty( $settings['static_asset_cache_enabled'] )
            && ! empty( $settings['static_asset_cache_browser_headers'] );
    }

    public function getBrowserCacheMaxAge(): int
    {
        return self::BROWSER_CACHE_MAX_AGE;
    }

    public function getLifetime(): int
    {
        $settings = $this->getSettings();
        $lifetime = isset( $settings['static_asset_cache_lifetime'] )
            ? (int) $settings['static_asset_cache_lifetime']
            : $this->pageCacheConfig->getLifetime();

        return max( 60, $lifetime );
    }

    public function getMaxFileBytes(): int
    {
        $settings = $this->getSettings();
        $max = isset( $settings['static_asset_cache_max_file_bytes'] )
            ? (int) $settings['static_asset_cache_max_file_bytes']
            : 2097152;

        return max( 1024, $max );
    }

    /**
     * @return string[]
     */
    public function getExcludedHosts(): array
    {
        $settings = $this->getSettings();
        $raw = isset( $settings['static_asset_cache_exclude_hosts'] )
            ? (string) $settings['static_asset_cache_exclude_hosts']
            : '';

        $parts = array_map( 'trim', explode( ',', $raw ) );
        $parts = array_filter( $parts, 'strlen' );
        $parts = array_map( 'strtolower', $parts );

        return array_values( array_unique( $parts ) );
    }
}
