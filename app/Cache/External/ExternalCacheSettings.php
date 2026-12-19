<?php

namespace Beky\CachePilot\Cache\External;

defined( 'ABSPATH' ) || exit;

/**
 * Reads server/CDN purge settings. The Cloudflare API token is kept in its own
 * option (not autoloaded, never returned by the REST settings endpoint), or can be
 * set in wp-config.php with BEKY_CACHEPILOT_CLOUDFLARE_API_TOKEN.
 */
final class ExternalCacheSettings
{
    public const SETTINGS_OPTION = 'beky_cachepilot_settings';

    public const TOKEN_OPTION = 'beky_cachepilot_cloudflare_api_token';

    public const TOKEN_CONSTANT = 'BEKY_CACHEPILOT_CLOUDFLARE_API_TOKEN';

    public const ZONE_CONSTANT = 'BEKY_CACHEPILOT_CLOUDFLARE_ZONE_ID';

    /** Zone found from the site domain; reset whenever the token changes. */
    public const AUTO_ZONE_OPTION = 'beky_cachepilot_cloudflare_auto_zone';

    public const NGINX_MODES = [ 'off', 'path', 'purge_get', 'purge_method' ];

    /**
     * @return array<string, mixed>
     */
    private function all(): array
    {
        $stored = get_option( self::SETTINGS_OPTION, [] );

        return is_array( $stored ) ? $stored : [];
    }

    private function bool( string $key, bool $default ): bool
    {
        $all = $this->all();

        return array_key_exists( $key, $all ) ? (bool) $all[ $key ] : $default;
    }

    private function string( string $key, string $default = '' ): string
    {
        $all = $this->all();

        return isset( $all[ $key ] ) && is_scalar( $all[ $key ] ) ? trim( (string) $all[ $key ] ) : $default;
    }

    public function isHostPurgeEnabled(): bool
    {
        return $this->bool( 'external_purge_host_enabled', true );
    }

    public function isOpcacheResetEnabled(): bool
    {
        return $this->bool( 'external_purge_opcache', false );
    }

    public function nginxMode(): string
    {
        $mode = $this->string( 'nginx_cache_mode', 'off' );

        return in_array( $mode, self::NGINX_MODES, true ) ? $mode : 'off';
    }

    public function nginxPath(): string
    {
        return $this->string( 'nginx_cache_path' );
    }

    public function isCloudflareEnabled(): bool
    {
        return $this->bool( 'cloudflare_enabled', false );
    }

    public function cloudflareZoneId(): string
    {
        if ( defined( self::ZONE_CONSTANT ) && is_string( constant( self::ZONE_CONSTANT ) ) && '' !== constant( self::ZONE_CONSTANT ) ) {
            return (string) constant( self::ZONE_CONSTANT );
        }

        $manual = $this->string( 'cloudflare_zone_id' );
        if ( '' !== $manual ) {
            return $manual;
        }

        $auto = get_option( self::AUTO_ZONE_OPTION, '' );

        return is_string( $auto ) ? self::sanitizeZoneId( $auto ) : '';
    }

    public function isCloudflareZoneAutoDetected(): bool
    {
        return '' === $this->string( 'cloudflare_zone_id' ) && ! defined( self::ZONE_CONSTANT ) && '' !== $this->cloudflareZoneId();
    }

    public function cloudflareToken(): string
    {
        if ( $this->isCloudflareTokenFromConstant() ) {
            return (string) constant( self::TOKEN_CONSTANT );
        }

        $token = get_option( self::TOKEN_OPTION, '' );

        return is_string( $token ) ? $token : '';
    }

    public function isCloudflareTokenFromConstant(): bool
    {
        return defined( self::TOKEN_CONSTANT )
            && is_string( constant( self::TOKEN_CONSTANT ) )
            && '' !== constant( self::TOKEN_CONSTANT );
    }

    public function saveCloudflareToken( string $token ): void
    {
        // A new token may belong to another account: look the zone up again.
        delete_option( self::AUTO_ZONE_OPTION );

        $token = trim( $token );
        if ( '' === $token ) {
            delete_option( self::TOKEN_OPTION );

            return;
        }

        // Tokens are [A-Za-z0-9_-]; anything else is a paste error.
        $token = (string) preg_replace( '/[^A-Za-z0-9_\-]/', '', $token );
        if ( false === get_option( self::TOKEN_OPTION, false ) ) {
            add_option( self::TOKEN_OPTION, $token, '', false );
        } else {
            update_option( self::TOKEN_OPTION, $token, false );
        }
    }

    public function saveAutoDetectedZoneId( string $zoneId ): void
    {
        update_option( self::AUTO_ZONE_OPTION, self::sanitizeZoneId( $zoneId ), false );
    }

    public static function sanitizeZoneId( string $zoneId ): string
    {
        $zoneId = strtolower( trim( $zoneId ) );

        return 1 === preg_match( '/^[a-f0-9]{32}$/', $zoneId ) ? $zoneId : '';
    }

    public function isAssetVersioningEnabled(): bool
    {
        return $this->bool( 'asset_version_by_mtime', true );
    }

    public function isAssetChangeWatchEnabled(): bool
    {
        return $this->bool( 'asset_change_watch', true );
    }
}
