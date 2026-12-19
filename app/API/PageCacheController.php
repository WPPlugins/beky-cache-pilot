<?php

namespace Beky\CachePilot\API;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Cache\External\ExternalCachePurger;
use Beky\CachePilot\Cache\Page\CacheManager;
use Beky\CachePilot\Cache\Page\CacheScheduler;
use Beky\CachePilot\Cache\Page\CacheWarmer;
use Beky\CachePilot\Contracts\RestAuthorizable;

final class PageCacheController
{
    private CacheManager $cacheManager;

    private RestAuthorizable $auth;

    private ?CacheWarmer $warmer;

    private ?ExternalCachePurger $externalPurger;

    public function __construct(
        CacheManager $cacheManager,
        RestAuthorizable $auth,
        ?CacheWarmer $warmer = null,
        ?ExternalCachePurger $externalPurger = null
    ) {
        $this->cacheManager = $cacheManager;
        $this->auth = $auth;
        $this->warmer = $warmer;
        $this->externalPurger = $externalPurger;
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
        if ( null !== $this->externalPurger ) {
            $this->externalPurger->setSynchronous( true );
        }
        if ( 'current' === $scope ) {
            $uri = $this->sanitizeRequestUri( (string) $request->get_param( 'request_uri' ) );
            if ( '' === $uri ) {
                return new \WP_REST_Response( [ 'success' => false, 'message' => 'request_uri required for current scope' ], 400 );
            }
            $this->cacheManager->purgeRequestUri( $uri );
            if ( null !== $this->externalPurger ) {
                // Send this page's server/CDN purge now, so the response can report it.
                $this->externalPurger->flushPendingUrls();
            }
        } elseif ( 'everything' === $scope ) {
            $this->cacheManager->purgeEverything();
        } else {
            $this->cacheManager->purgeAll();
        }

        $external = null !== $this->externalPurger ? $this->externalPurger->getLastResults() : [];
        $failed = array_values(
            array_filter(
                $external,
                static function ( array $result ): bool {
                    return ! $result['ok'];
                }
            )
        );

        return rest_ensure_response(
            [
                'success' => true,
                'external' => $external,
                'external_ok' => [] === $failed,
            ]
        );
    }

    public function externalStatus(): \WP_REST_Response
    {
        return rest_ensure_response( null !== $this->externalPurger ? $this->externalPurger->getStatus() : [] );
    }

    public function testCloudflare(): \WP_REST_Response
    {
        $cloudflare = null !== $this->externalPurger ? $this->externalPurger->getCloudflare() : null;
        if ( null === $cloudflare ) {
            return new \WP_REST_Response( [ 'ok' => false, 'message' => 'Cloudflare support unavailable.' ], 500 );
        }

        return rest_ensure_response( $cloudflare->testConnection() );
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

        // Warming runs in WP-Cron, never inside this request: a synchronous run held a PHP
        // worker for minutes. The run is capped by the scheduled-limit filter.
        $queued = CacheScheduler::queueFullWarm( 0 );
        if ( $queued ) {
            spawn_cron();
        }

        return rest_ensure_response(
            [
                'success' => $queued,
                'queued' => $queued,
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
