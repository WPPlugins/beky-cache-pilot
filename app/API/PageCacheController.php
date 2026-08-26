<?php

namespace Beky\CachePilot\API;

use Beky\CachePilot\Cache\Page\CacheManager;
use Beky\CachePilot\Cache\Page\CacheWarmer;
use Beky\CachePilot\Contracts\RestAuthorizable;

final class PageCacheController
{
    private CacheManager $cacheManager;

    private RestAuthorizable $auth;

    private ?CacheWarmer $warmer;

    public function __construct( CacheManager $cacheManager, RestAuthorizable $auth, ?CacheWarmer $warmer = null )
    {
        $this->cacheManager = $cacheManager;
        $this->auth = $auth;
        $this->warmer = $warmer;
    }

    /**
     * @param \WP_REST_Request|null $request
     */
    public function checkPermissions( $request = null ): bool
    {
        return $this->auth->authorize( $request instanceof \WP_REST_Request ? $request : null );
    }

    public function purge( \WP_REST_Request $request ): \WP_REST_Response
    {
        $scope = $request->get_param( 'scope' );
        if ( 'current' === $scope ) {
            $uri = $this->sanitizeRequestUri( (string) $request->get_param( 'request_uri' ) );
            if ( '' === $uri ) {
                return new \WP_REST_Response( [ 'success' => false, 'message' => 'request_uri required for current scope' ], 400 );
            }
            $this->cacheManager->purgeRequestUri( $uri );
        } else {
            $this->cacheManager->purgeAll();
        }

        return rest_ensure_response( [ 'success' => true ] );
    }

    public function exists( \WP_REST_Request $request ): \WP_REST_Response
    {
        $uri = $this->sanitizeRequestUri( (string) $request->get_param( 'request_uri' ) );
        if ( '' === $uri ) {
            return new \WP_REST_Response( [ 'exists' => false, 'message' => 'request_uri required' ], 400 );
        }

        $mobile = $request->get_param( 'mobile' );
        $mobileFlag = null;
        if ( null !== $mobile && '' !== $mobile ) {
            $mobileFlag = filter_var( $mobile, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
        }

        return rest_ensure_response(
            [
                'exists' => $this->cacheManager->exists( $uri, $mobileFlag ),
            ]
        );
    }

    public function warm( \WP_REST_Request $request ): \WP_REST_Response
    {
        if ( null === $this->warmer ) {
            return new \WP_REST_Response( [ 'success' => false, 'message' => 'Cache warmer unavailable.' ], 500 );
        }

        $limit = (int) $request->get_param( 'limit' );
        if ( $limit < 1 ) {
            $limit = 50;
        }

        $result = $this->warmer->warmAll( $limit );

        return rest_ensure_response(
            [
                'success' => true,
                'warmed' => (int) ( $result['warmed'] ?? 0 ),
                'skipped' => (int) ( $result['skipped'] ?? 0 ),
                'failed' => (int) ( $result['failed'] ?? 0 ),
                'urls' => $result['urls'] ?? [],
            ]
        );
    }

    private function sanitizeRequestUri( string $uri ): string
    {
        $uri = wp_unslash( $uri );
        $uri = str_replace( [ "\r", "\n", "\0" ], '', $uri );

        if ( '' === $uri || 0 !== strpos( $uri, '/' ) ) {
            return '';
        }

        if ( false !== strpos( $uri, '..' ) || false !== strpos( $uri, '://' ) ) {
            return '';
        }

        return $uri;
    }
}
