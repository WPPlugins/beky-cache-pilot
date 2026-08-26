<?php

namespace Beky\CachePilot\API;

use Beky\CachePilot\Audit\PageHtmlFetcher;
use Beky\CachePilot\Assets\Images\OversizedImageScanner;
use Beky\CachePilot\Contracts\RestAuthorizable;

/**
 * REST endpoints for responsive image analysis in the admin dashboard.
 */
final class ImageOptimizationController
{
    private RestAuthorizable $auth;

    private PageHtmlFetcher $fetcher;

    public function __construct( RestAuthorizable $auth, ?PageHtmlFetcher $fetcher = null )
    {
        $this->auth = $auth;
        $this->fetcher = $fetcher ?? new PageHtmlFetcher();
    }

    /**
     * @param \WP_REST_Request|null $request
     */
    public function checkPermissions( $request = null ): bool
    {
        return $this->auth->authorize( $request instanceof \WP_REST_Request ? $request : null );
    }

    public function getOversizedReport( \WP_REST_Request $request ): \WP_REST_Response
    {
        $url = (string) $request->get_param( 'url' );
        if ( '' === $url ) {
            $url = home_url( '/' );
        }

        $url = esc_url_raw( $url );
        if ( '' === $url ) {
            return new \WP_REST_Response(
                [ 'message' => __( 'Invalid URL.', 'beky-cache-pilot' ) ],
                400
            );
        }

        $html = $this->fetcher->fetch( $url );
        if ( '' === $html ) {
            return new \WP_REST_Response(
                [
                    'message' => __( 'Could not fetch page HTML for analysis.', 'beky-cache-pilot' ),
                    'scannedUrl' => $url,
                    'items' => [],
                    'totalPotentialSavingsBytes' => 0,
                    'oversizedCount' => 0,
                ],
                200
            );
        }

        $scanner = new OversizedImageScanner();
        $report = $scanner->scanHtml( $html, $url );

        return rest_ensure_response( $report );
    }
}
