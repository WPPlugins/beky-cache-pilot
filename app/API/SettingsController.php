<?php

namespace Beky\CachePilot\API;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Cache\External\ExternalCacheSettings;
use Beky\CachePilot\Contracts\RestAuthorizable;
use Beky\CachePilot\Contracts\SettingsSanitizerInterface;

/**
 * REST handler for reading and updating Beky CachePilot settings.
 */
final class SettingsController
{
    private SettingsSanitizerInterface $sanitizer;
    private RestAuthorizable $auth;

    public function __construct( SettingsSanitizerInterface $sanitizer, RestAuthorizable $auth )
    {
        $this->sanitizer = $sanitizer;
        $this->auth = $auth;
    }

    public function handleRequest( \WP_REST_Request $request ): \WP_REST_Response
    {
        if ( 'POST' === $request->get_method() ) {
            $existing = $this->sanitizer->getStored();
            $data = $request->get_json_params();
            if ( ! is_array( $data ) ) {
                $data = [];
            }
            // The Cloudflare token is stored apart from the settings and never returned.
            if ( array_key_exists( 'cloudflare_api_token', $data ) ) {
                $token = is_string( $data['cloudflare_api_token'] ) ? $data['cloudflare_api_token'] : '';
                ( new ExternalCacheSettings() )->saveCloudflareToken( $token );
                unset( $data['cloudflare_api_token'] );
            }
            $merged = array_merge( $existing, $data );
            update_option( 'beky_cachepilot_settings', $this->sanitizer->sanitize( $merged ) );
        }

        return rest_ensure_response( $this->sanitizer->getStored() );
    }

    /**
     * @param \WP_REST_Request|null $request
     */
    public function checkPermissions( $request = null ): bool
    {
        return $this->auth->authorize( $request instanceof \WP_REST_Request ? $request : null );
    }
}
