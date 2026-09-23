<?php

namespace Beky\CachePilot\API;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Assets\AssetSettings;
use Beky\CachePilot\Cache\Page\CacheManager as PageCacheManager;
use Beky\CachePilot\Contracts\RestAuthorizable;
use Beky\CachePilot\Intelligence\BeaconIngestor;
use Beky\CachePilot\Intelligence\OptimizationContext;
use Beky\CachePilot\Intelligence\OptimizationRegistry;
use Beky\CachePilot\Intelligence\ReportRepository;
use Beky\CachePilot\Intelligence\UrlNormalizer;
use Beky\CachePilot\Intelligence\VitalsRepository;

/**
 * REST endpoints for Optimization Intelligence (beacon, reports, lab, vitals).
 */
final class IntelligenceController
{
    private RestAuthorizable $auth;

    private BeaconIngestor $ingestor;

    private ReportRepository $reports;

    private VitalsRepository $vitals;

    private OptimizationRegistry $registry;

    private AssetSettings $settings;

    private ?PageCacheManager $pageCache;

    public function __construct(
        RestAuthorizable $auth,
        OptimizationRegistry $registry,
        ?BeaconIngestor $ingestor = null,
        ?ReportRepository $reports = null,
        ?VitalsRepository $vitals = null,
        ?AssetSettings $settings = null,
        ?PageCacheManager $pageCache = null
    ) {
        $this->auth = $auth;
        $this->registry = $registry;
        $this->ingestor = $ingestor ?? new BeaconIngestor();
        $this->reports = $reports ?? new ReportRepository();
        $this->vitals = $vitals ?? new VitalsRepository();
        $this->settings = $settings ?? new AssetSettings();
        $this->pageCache = $pageCache;
    }

    /**
     * @param \WP_REST_Request|null $request
     */
    public function checkPermissions( $request = null ): bool
    {
        return $this->auth->authorize( $request instanceof \WP_REST_Request ? $request : null );
    }

    /**
     * Public beacon — rate limited, origin checked.
     */
    public function checkBeaconPermissions( \WP_REST_Request $request ): bool
    {
        if ( ! $this->settings->isIntelligenceEnabled() ) {
            return false;
        }

        if ( ! $this->originLooksSafe( $request ) ) {
            return false;
        }

        $ip = $this->clientIpHash();
        $key = 'beky_cp_intel_rl_' . $ip;
        $hits = (int) get_transient( $key );
        if ( $hits > 60 ) {
            return false;
        }
        set_transient( $key, $hits + 1, MINUTE_IN_SECONDS );

        return true;
    }

    public function receiveBeacon( \WP_REST_Request $request ): \WP_REST_Response
    {
        $payload = $request->get_json_params();
        if ( ! is_array( $payload ) ) {
            $payload = $request->get_params();
        }
        if ( ! is_array( $payload ) ) {
            return new \WP_REST_Response( [ 'message' => 'Invalid payload' ], 400 );
        }

        $source = sanitize_key( (string) ( $payload['source'] ?? 'rum' ) );
        if ( ! in_array( $source, [ 'lab', 'rum' ], true ) ) {
            $source = 'rum';
        }

        if ( 'lab' === $source ) {
            $nonce = (string) ( $payload['labNonce'] ?? '' );
            if ( ( '' === $nonce || ! wp_verify_nonce( $nonce, 'beky_intel_lab' ) ) && ! current_user_can( 'manage_options' ) ) {
                $source = 'rum';
            }
        }

        if ( 'rum' === $source && ! $this->settings->isRumEnabled() ) {
            return new \WP_REST_Response( [ 'ok' => true, 'ignored' => true ], 200 );
        }

        $payload['source'] = $source;
        $result = $this->ingestor->ingest( $payload );

        return rest_ensure_response( [ 'ok' => true ] + $result );
    }

    public function getReports( \WP_REST_Request $request ): \WP_REST_Response
    {
        $url = (string) $request->get_param( 'url' );
        if ( '' === $url ) {
            $url = home_url( '/' );
        }
        $path = UrlNormalizer::pathFromUrl( $url );
        $type = sanitize_key( (string) $request->get_param( 'type' ) );

        $rows = $this->reports->listByUrl( $path, $type );
        $vitals = $this->vitals->get( $path );

        $clsScore = 0.0;
        foreach ( $rows as $row ) {
            if ( 'cls' === ( $row['report_type'] ?? '' ) ) {
                $clsScore += (float) ( $row['score'] ?? 0 );
            }
        }

        $lcp = null;
        foreach ( $rows as $row ) {
            if ( 'lcp' === ( $row['report_type'] ?? '' ) ) {
                $lcp = $row;
                break;
            }
        }

        return rest_ensure_response(
            [
                'url' => UrlNormalizer::toAbsolute( $url ),
                'urlPath' => $path,
                'clsScore' => round( $clsScore, 4 ),
                'clsReports' => array_values(
                    array_filter(
                        $rows,
                        static function ( $r ): bool {
                            return 'cls' === ( $r['report_type'] ?? '' );
                        }
                    )
                ),
                'lcpReport' => $lcp,
                'vitals' => $vitals,
                'modules' => $this->registry->ids(),
            ]
        );
    }

    public function applyFix( \WP_REST_Request $request ): \WP_REST_Response
    {
        $reportId = (int) $request->get_param( 'report_id' );
        $action = sanitize_key( (string) $request->get_param( 'action' ) );
        if ( ! in_array( $action, [ 'apply', 'rollback' ], true ) ) {
            $action = 'apply';
        }

        $report = $this->reports->find( $reportId );
        if ( ! is_array( $report ) ) {
            return new \WP_REST_Response( [ 'message' => __( 'Report not found.', 'beky-cache-pilot' ) ], 404 );
        }

        $moduleId = 'cls' === ( $report['report_type'] ?? '' ) ? 'measured_cls_fix' : 'measured_lcp_target';
        $override = sanitize_key( (string) $request->get_param( 'module_id' ) );
        if ( '' !== $override ) {
            $moduleId = $override;
        }

        $ctx = new OptimizationContext(
            (string) $report['url_path'],
            UrlNormalizer::toAbsolute( (string) $report['url_path'] ),
            $report,
            $this->vitals->snapshot( (string) $report['url_path'] ),
            [ 'action' => $action ]
        );

        $result = 'rollback' === $action
            ? $this->registry->rollback( $moduleId, $ctx )
            : $this->registry->apply( $moduleId, $ctx );

        if ( $result->success() ) {
            /**
             * Fires after an intelligence fix is applied or rolled back.
             *
             * @param string              $moduleId
             * @param OptimizationContext $ctx
             */
            do_action( 'beky_cachepilot_intelligence_fix_' . $action, $moduleId, $ctx, $result );
            if ( null !== $this->pageCache ) {
                $this->pageCache->purgeAll();
            }
        }

        $status = $result->success() ? 200 : 400;

        return new \WP_REST_Response(
            [
                'result' => $result->toArray(),
                'report' => $this->reports->find( $reportId ),
            ],
            $status
        );
    }

    public function runLab( \WP_REST_Request $request ): \WP_REST_Response
    {
        $url = (string) $request->get_param( 'url' );
        if ( '' === $url ) {
            $url = home_url( '/' );
        }
        $url = esc_url_raw( $url );
        if ( '' === $url ) {
            return new \WP_REST_Response( [ 'message' => __( 'Invalid URL.', 'beky-cache-pilot' ) ], 400 );
        }

        // Only probe this site: the request carries a lab nonce and must not be
        // usable to reach arbitrary hosts.
        $homeHost = (string) wp_parse_url( home_url(), PHP_URL_HOST );
        $urlHost  = (string) wp_parse_url( $url, PHP_URL_HOST );
        if ( '' === $urlHost || 0 !== strcasecmp( $urlHost, $homeHost ) ) {
            return new \WP_REST_Response( [ 'message' => __( 'The lab probe can only run on this site\'s own URLs.', 'beky-cache-pilot' ) ], 400 );
        }

        $nonce = wp_create_nonce( 'beky_intel_lab' );
        $probeUrl = add_query_arg(
            [
                'beky_intel_lab' => '1',
                'beky_intel_nonce' => $nonce,
            ],
            $url
        );

        // Fire-and-forget warm request so the probe can run in a real browser-like request
        // when remote get executes; primary measurement still expects admin to open URL or
        // rely on subsequent RUM. We also instruct the client to open the probe URL.
        wp_remote_get(
            $probeUrl,
            [
                'timeout' => 8,
                'redirection' => 2,
                'user-agent' => 'BekyCachePilot-IntelLab/1.0',
                'sslverify' => apply_filters( 'beky_cachepilot_sslverify', true ),
            ]
        );

        return rest_ensure_response(
            [
                'ok' => true,
                'probeUrl' => $probeUrl,
                'urlPath' => UrlNormalizer::pathFromUrl( $url ),
                'message' => __( 'Lab probe URL ready. Open it in a browser (or wait for RUM) then refresh reports.', 'beky-cache-pilot' ),
            ]
        );
    }

    public function getVitals( \WP_REST_Request $request ): \WP_REST_Response
    {
        $url = (string) $request->get_param( 'url' );
        if ( '' !== $url ) {
            $path = UrlNormalizer::pathFromUrl( $url );
            return rest_ensure_response(
                [
                    'urlPath' => $path,
                    'vitals' => $this->vitals->get( $path ),
                ]
            );
        }

        return rest_ensure_response(
            [
                'items' => $this->vitals->listRecent( 50 ),
            ]
        );
    }

    private function originLooksSafe( \WP_REST_Request $request ): bool
    {
        $homeHost = (string) wp_parse_url( home_url(), PHP_URL_HOST );
        $origin = (string) $request->get_header( 'origin' );
        $referer = (string) $request->get_header( 'referer' );

        foreach ( [ $origin, $referer ] as $candidate ) {
            if ( '' === $candidate ) {
                continue;
            }
            $host = (string) wp_parse_url( $candidate, PHP_URL_HOST );
            if ( '' !== $host && 0 === strcasecmp( $host, $homeHost ) ) {
                return true;
            }
        }

        // Same-site navigations may omit Origin on sendBeacon; allow empty with rate limit.
        return '' === $origin && '' === $referer;
    }

    private function clientIpHash(): string
    {
        $ip = '';
        if ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
            $ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
        }

        return substr( hash( 'sha256', $ip . wp_salt( 'nonce' ) ), 0, 16 );
    }
}
