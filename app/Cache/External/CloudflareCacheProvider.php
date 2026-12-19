<?php

namespace Beky\CachePilot\Cache\External;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Helpers\DebugLog;

/**
 * Purges the Cloudflare edge cache with an API token (Zone > Cache Purge permission;
 * Zone > Zone > Read as well to look the zone up from the site's domain).
 */
final class CloudflareCacheProvider implements ExternalCacheProviderInterface
{
    private const API = 'https://api.cloudflare.com/client/v4';

    /** Cloudflare accepts at most 30 URLs per purge request on most plans. */
    private const FILES_PER_REQUEST = 30;

    private ExternalCacheSettings $settings;

    public function __construct( ExternalCacheSettings $settings )
    {
        $this->settings = $settings;
    }

    public function id(): string
    {
        return 'cloudflare';
    }

    public function label(): string
    {
        return __( 'Cloudflare', 'beky-cache-pilot' );
    }

    public function isActive(): bool
    {
        return $this->settings->isCloudflareEnabled() && '' !== $this->settings->cloudflareToken();
    }

    public function purgeAll( bool $deep = false ): ExternalPurgeResult
    {
        $zone = $this->zoneId();
        if ( is_wp_error( $zone ) ) {
            return $this->fail( $zone->get_error_message() );
        }

        $response = $this->request( 'POST', '/zones/' . rawurlencode( $zone ) . '/purge_cache', [ 'purge_everything' => true ] );
        if ( is_wp_error( $response ) ) {
            return $this->fail( $response->get_error_message() );
        }

        return new ExternalPurgeResult( $this->id(), $this->label(), true, __( 'Purged everything.', 'beky-cache-pilot' ) );
    }

    public function purgeUrls( array $urls ): ExternalPurgeResult
    {
        $zone = $this->zoneId();
        if ( is_wp_error( $zone ) ) {
            return $this->fail( $zone->get_error_message() );
        }

        $urls = array_values( array_unique( array_filter( array_map( 'esc_url_raw', $urls ) ) ) );
        if ( [] === $urls ) {
            return new ExternalPurgeResult( $this->id(), $this->label(), true, __( 'Nothing to purge.', 'beky-cache-pilot' ) );
        }

        foreach ( array_chunk( $urls, self::FILES_PER_REQUEST ) as $chunk ) {
            $response = $this->request( 'POST', '/zones/' . rawurlencode( $zone ) . '/purge_cache', [ 'files' => $chunk ] );
            if ( is_wp_error( $response ) ) {
                return $this->fail( $response->get_error_message() );
            }
        }

        return new ExternalPurgeResult(
            $this->id(),
            $this->label(),
            true,
            /* translators: %d: number of URLs */
            sprintf( _n( 'Purged %d URL.', 'Purged %d URLs.', count( $urls ), 'beky-cache-pilot' ), count( $urls ) )
        );
    }

    /**
     * Check the token and find the zone; saves a looked-up zone ID.
     *
     * @return array{ok: bool, message: string, zone_id: string, zone_name: string}
     */
    public function testConnection(): array
    {
        if ( '' === $this->settings->cloudflareToken() ) {
            return [ 'ok' => false, 'message' => __( 'Add a Cloudflare API token first.', 'beky-cache-pilot' ), 'zone_id' => '', 'zone_name' => '' ];
        }

        $verify = $this->request( 'GET', '/user/tokens/verify' );
        if ( is_wp_error( $verify ) ) {
            return [ 'ok' => false, 'message' => $verify->get_error_message(), 'zone_id' => '', 'zone_name' => '' ];
        }

        $zone = $this->zoneId();
        if ( is_wp_error( $zone ) ) {
            return [ 'ok' => false, 'message' => $zone->get_error_message(), 'zone_id' => '', 'zone_name' => '' ];
        }

        $name = '';
        $details = $this->request( 'GET', '/zones/' . rawurlencode( $zone ) );
        if ( ! is_wp_error( $details ) && isset( $details['result']['name'] ) ) {
            $name = (string) $details['result']['name'];
        }

        return [
            'ok' => true,
            /* translators: %s: Cloudflare zone (domain) name */
            'message' => '' !== $name ? sprintf( __( 'Connected to zone %s.', 'beky-cache-pilot' ), $name ) : __( 'Connected.', 'beky-cache-pilot' ),
            'zone_id' => $zone,
            'zone_name' => $name,
        ];
    }

    /**
     * The configured zone ID, or one looked up from the site's domain (and saved).
     *
     * @return string|\WP_Error
     */
    private function zoneId()
    {
        $zone = $this->settings->cloudflareZoneId();
        if ( '' !== $zone ) {
            return $zone;
        }

        $host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
        if ( ! is_string( $host ) || '' === $host ) {
            return new \WP_Error( 'cloudflare_zone', __( 'Could not read the site domain.', 'beky-cache-pilot' ) );
        }

        // Try the host, then each parent domain (www.example.co.uk -> example.co.uk -> co.uk).
        $labels = explode( '.', strtolower( $host ) );
        while ( count( $labels ) >= 2 ) {
            $candidate = implode( '.', $labels );
            $response = $this->request( 'GET', '/zones?name=' . rawurlencode( $candidate ) . '&status=active' );
            if ( is_wp_error( $response ) ) {
                return $response;
            }
            if ( ! empty( $response['result'][0]['id'] ) ) {
                $found = ExternalCacheSettings::sanitizeZoneId( (string) $response['result'][0]['id'] );
                if ( '' !== $found ) {
                    $this->settings->saveAutoDetectedZoneId( $found );

                    return $found;
                }
            }
            array_shift( $labels );
        }

        return new \WP_Error(
            'cloudflare_zone',
            __( 'No Cloudflare zone for this domain is visible to the token. Enter the Zone ID, or give the token Zone:Read access.', 'beky-cache-pilot' )
        );
    }

    /**
     * @param array<string, mixed>|null $body
     * @return array<string, mixed>|\WP_Error
     */
    private function request( string $method, string $path, ?array $body = null )
    {
        $args = [
            'method' => $method,
            'timeout' => 15,
            'headers' => [
                'Authorization' => 'Bearer ' . $this->settings->cloudflareToken(),
                'Content-Type' => 'application/json',
            ],
        ];
        if ( null !== $body ) {
            $args['body'] = wp_json_encode( $body );
        }

        $response = wp_remote_request( self::API . $path, $args );
        if ( is_wp_error( $response ) ) {
            DebugLog::write( 'Cloudflare request failed: ' . $response->get_error_message() );

            return $response;
        }

        $decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );
        $code = (int) wp_remote_retrieve_response_code( $response );
        if ( ! is_array( $decoded ) || empty( $decoded['success'] ) ) {
            $message = '';
            if ( is_array( $decoded ) && ! empty( $decoded['errors'][0]['message'] ) ) {
                $message = (string) $decoded['errors'][0]['message'];
            }
            if ( '' === $message ) {
                /* translators: %d: HTTP status code */
                $message = sprintf( __( 'Cloudflare returned HTTP %d.', 'beky-cache-pilot' ), $code );
            }

            return new \WP_Error( 'cloudflare_api', $message );
        }

        return $decoded;
    }

    private function fail( string $message ): ExternalPurgeResult
    {
        return new ExternalPurgeResult( $this->id(), $this->label(), false, $message );
    }
}
