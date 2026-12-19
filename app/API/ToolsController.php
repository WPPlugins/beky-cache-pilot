<?php

namespace Beky\CachePilot\API;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Assets\CdnRewriter;
use Beky\CachePilot\Cache\EarlyServe\EarlyServeManager;
use Beky\CachePilot\Cache\Page\SitemapUrlSource;
use Beky\CachePilot\Cache\Stats\HitStats;
use Beky\CachePilot\Contracts\RestAuthorizable;
use Beky\CachePilot\Tools\CronHealth;
use Beky\CachePilot\Tools\DatabaseCleaner;
use Beky\CachePilot\Tools\SettingsTransfer;

/**
 * REST endpoints for the newer tools: database cleanup, settings export/import, early
 * serving, plus the extra status shown on the dashboard.
 */
final class ToolsController
{
    private RestAuthorizable $auth;

    private DatabaseCleaner $cleaner;

    private SettingsTransfer $transfer;

    private ?EarlyServeManager $earlyServe;

    public function __construct( RestAuthorizable $auth, DatabaseCleaner $cleaner, SettingsTransfer $transfer, ?EarlyServeManager $earlyServe = null )
    {
        $this->auth = $auth;
        $this->cleaner = $cleaner;
        $this->transfer = $transfer;
        $this->earlyServe = $earlyServe;
    }

    /**
     * @param \WP_REST_Request|null $request
     */
    public function checkPermissions( $request = null ): bool
    {
        return $this->auth->authorize( $request instanceof \WP_REST_Request ? $request : null );
    }

    public function registerRoutes(): void
    {
        $ns = 'beky-cachepilot/v1';
        $perm = [ $this, 'checkPermissions' ];

        register_rest_route( $ns, '/database', [ 'methods' => 'GET', 'callback' => [ $this, 'databaseCounts' ], 'permission_callback' => $perm ] );
        register_rest_route(
            $ns,
            '/database/clean',
            [
                'methods' => 'POST',
                'callback' => [ $this, 'databaseClean' ],
                'permission_callback' => $perm,
                'args' => [ 'items' => [ 'type' => 'array', 'items' => [ 'type' => 'string', 'enum' => DatabaseCleaner::ITEMS ], 'required' => true ] ],
            ]
        );
        register_rest_route( $ns, '/settings/export', [ 'methods' => 'GET', 'callback' => [ $this, 'exportSettings' ], 'permission_callback' => $perm ] );
        register_rest_route(
            $ns,
            '/settings/import',
            [
                'methods' => 'POST',
                'callback' => [ $this, 'importSettings' ],
                'permission_callback' => $perm,
                'args' => [ 'include_site_specific' => [ 'type' => 'boolean', 'default' => false ] ],
            ]
        );
        register_rest_route( $ns, '/early-serve/sync', [ 'methods' => 'POST', 'callback' => [ $this, 'syncEarlyServe' ], 'permission_callback' => $perm ] );
    }

    public function databaseCounts(): \WP_REST_Response
    {
        return rest_ensure_response(
            [
                'counts' => $this->cleaner->counts(),
                'last' => get_option( 'beky_cachepilot_db_cleanup_last', null ),
            ]
        );
    }

    public function databaseClean( \WP_REST_Request $request ): \WP_REST_Response
    {
        $items = array_map( 'strval', (array) $request->get_param( 'items' ) );
        $done = $this->cleaner->clean( $items );

        return rest_ensure_response( [ 'done' => $done, 'counts' => $this->cleaner->counts() ] );
    }

    public function exportSettings(): \WP_REST_Response
    {
        return rest_ensure_response( $this->transfer->export() );
    }

    public function importSettings( \WP_REST_Request $request ): \WP_REST_Response
    {
        $payload = $request->get_json_params();
        $payload = is_array( $payload ) && isset( $payload['payload'] ) ? $payload['payload'] : $payload;
        $result = $this->transfer->import( $payload, (bool) $request->get_param( 'include_site_specific' ) );

        return new \WP_REST_Response( $result, $result['ok'] ? 200 : 400 );
    }

    public function syncEarlyServe(): \WP_REST_Response
    {
        if ( null === $this->earlyServe ) {
            return new \WP_REST_Response( [ 'state' => 'unavailable', 'message' => '' ], 500 );
        }

        return rest_ensure_response( $this->earlyServe->syncNow() );
    }

    /**
     * Extra dashboard data.
     *
     * @return array<string, mixed>
     */
    public function dashboardExtras(): array
    {
        return [
            'earlyServe' => null !== $this->earlyServe ? $this->earlyServe->status() : [],
            'hitStats' => HitStats::summary( 7 ),
            'cron' => CronHealth::check(),
            'sitemap' => SitemapUrlSource::status(),
            'cdnActive' => ( new CdnRewriter() )->isActive(),
            'database' => [ 'last' => get_option( 'beky_cachepilot_db_cleanup_last', null ) ],
        ];
    }
}
