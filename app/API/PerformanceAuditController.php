<?php

namespace Beky\CachePilot\API;

use Beky\CachePilot\Audit\PageHtmlFetcher;
use Beky\CachePilot\Audit\PerformanceAuditScanner;
use Beky\CachePilot\Contracts\RestAuthorizable;

/**
 * Admin-only performance audit REST endpoint.
 */
final class PerformanceAuditController
{
    private RestAuthorizable $auth;

    private PageHtmlFetcher $fetcher;

    private PerformanceAuditScanner $scanner;

    public function __construct( RestAuthorizable $auth, ?PageHtmlFetcher $fetcher = null, ?PerformanceAuditScanner $scanner = null )
    {
        $this->auth = $auth;
        $this->fetcher = $fetcher ?? new PageHtmlFetcher();
        $this->scanner = $scanner ?? new PerformanceAuditScanner();
    }

    /**
     * @param \WP_REST_Request|null $request
     */
    public function checkPermissions( $request = null ): bool
    {
        return $this->auth->authorize( $request instanceof \WP_REST_Request ? $request : null );
    }

    public function runAudit( \WP_REST_Request $request ): \WP_REST_Response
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

        $fetch = $this->fetcher->fetchWithDiagnostics( $url );
        $html = (string) $fetch['html'];
        if ( '' === $html ) {
            return rest_ensure_response(
                [
                    'message' => '' !== (string) $fetch['error']
                        ? (string) $fetch['error']
                        : __( 'Could not fetch page HTML for analysis.', 'beky-cache-pilot' ),
                    'fetchError' => (string) ( $fetch['error'] ?? '' ),
                    'scannedUrl' => $url,
                    'scannedAt' => gmdate( 'c' ),
                    'summary' => [
                        'totalRequests' => 0,
                        'totalWeightBytes' => 0,
                        'htmlBytes' => 0,
                        'transferBytes' => 0,
                        'stylesheetCount' => 0,
                        'scriptCount' => 0,
                        'imageCount' => 0,
                        'potentialSavingsBytes' => 0,
                    ],
                    'largestImages' => [],
                    'oversizedImages' => [],
                    'oversizedCount' => 0,
                    'renderBlocking' => [],
                    'thirdPartyScripts' => [],
                    'unusedCss' => [ 'estimateBytes' => 0, 'items' => [] ],
                    'recommendations' => [],
                ]
            );
        }

        $report = $this->scanner->scan( $html, $url );

        return rest_ensure_response( $report );
    }
}
