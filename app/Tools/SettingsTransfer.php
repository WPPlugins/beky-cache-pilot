<?php

namespace Beky\CachePilot\Tools;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Contracts\SettingsSanitizerInterface;

/**
 * Settings export/import as JSON, to copy a configuration between sites or roll out a
 * standard setup. Secrets (the Cloudflare token) are never exported.
 */
final class SettingsTransfer
{
    public const FORMAT = 'beky-cache-pilot-settings';

    /** Values that only make sense on the site they came from. */
    public const SITE_SPECIFIC = [ 'cloudflare_zone_id', 'nginx_cache_path', 'preload_sitemap_url', 'cdn_url', 'cdn_enabled', 'asset_unload_rules' ];

    private SettingsSanitizerInterface $sanitizer;

    public function __construct( SettingsSanitizerInterface $sanitizer )
    {
        $this->sanitizer = $sanitizer;
    }

    /**
     * @return array<string, mixed>
     */
    public function export(): array
    {
        $settings = $this->sanitizer->getStored();
        unset( $settings['cloudflare_api_token'] );

        return [
            'format' => self::FORMAT,
            'format_version' => 1,
            'plugin_version' => defined( 'BEKY_CACHEPILOT_VERSION' ) ? BEKY_CACHEPILOT_VERSION : '',
            'exported_at' => gmdate( 'c' ),
            'site' => home_url( '/' ),
            'settings' => $settings,
        ];
    }

    /**
     * @param mixed $payload Decoded JSON.
     * @return array{ok: bool, message: string, changed: string[]}
     */
    public function import( $payload, bool $includeSiteSpecific = false ): array
    {
        if ( ! is_array( $payload ) || ( $payload['format'] ?? '' ) !== self::FORMAT || ! isset( $payload['settings'] ) || ! is_array( $payload['settings'] ) ) {
            return [ 'ok' => false, 'message' => __( 'This is not a Cache Pilot settings file.', 'beky-cache-pilot' ), 'changed' => [] ];
        }

        $incoming = $payload['settings'];
        unset( $incoming['cloudflare_api_token'] );
        if ( ! $includeSiteSpecific ) {
            foreach ( self::SITE_SPECIFIC as $key ) {
                unset( $incoming[ $key ] );
            }
        }

        $current = $this->sanitizer->getStored();
        $known = array_intersect_key( $incoming, $this->sanitizer->defaults() );
        $next = $this->sanitizer->sanitize( array_merge( $current, $known ) );

        $changed = [];
        foreach ( $next as $key => $value ) {
            if ( ( $current[ $key ] ?? null ) !== $value ) {
                $changed[] = (string) $key;
            }
        }

        update_option( 'beky_cachepilot_settings', $next );

        return [
            'ok' => true,
            /* translators: %d: number of settings */
            'message' => sprintf( _n( 'Imported: %d setting changed.', 'Imported: %d settings changed.', count( $changed ), 'beky-cache-pilot' ), count( $changed ) ),
            'changed' => $changed,
        ];
    }
}
