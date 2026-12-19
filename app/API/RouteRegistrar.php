<?php

namespace Beky\CachePilot\API;

defined( 'ABSPATH' ) || exit;

/**
 * Registers Beky CachePilot REST routes.
 */
final class RouteRegistrar
{
    private SettingsController $settingsController;
    private PageCacheController $pageCacheController;
    private DashboardController $dashboardController;

    private AssetUnloadController $assetUnloadController;

    private ImageOptimizationController $imageOptimizationController;

    private PerformanceAuditController $performanceAuditController;

    private IntelligenceController $intelligenceController;

    private ?ToolsController $toolsController = null;

    public function setToolsController( ToolsController $toolsController ): void
    {
        $this->toolsController = $toolsController;
    }

    public function __construct(
        SettingsController $settingsController,
        PageCacheController $pageCacheController,
        DashboardController $dashboardController,
        AssetUnloadController $assetUnloadController,
        ImageOptimizationController $imageOptimizationController,
        PerformanceAuditController $performanceAuditController,
        IntelligenceController $intelligenceController
    ) {
        $this->settingsController = $settingsController;
        $this->pageCacheController = $pageCacheController;
        $this->dashboardController = $dashboardController;
        $this->assetUnloadController = $assetUnloadController;
        $this->imageOptimizationController = $imageOptimizationController;
        $this->performanceAuditController = $performanceAuditController;
        $this->intelligenceController = $intelligenceController;
    }

    public function registerRoutes(): void
    {
        add_action( 'rest_api_init', [ $this, 'registerAll' ] );
    }

    public function registerAll(): void
    {
        $this->registerSettingsRoutes();
        $this->registerPageCacheRoutes();
        $this->registerDashboardRoutes();
        $this->registerAssetUnloadRoutes();
        $this->registerImageOptimizationRoutes();
        $this->registerPerformanceAuditRoutes();
        $this->registerIntelligenceRoutes();
        if ( null !== $this->toolsController ) {
            $this->toolsController->registerRoutes();
        }
    }

    public function registerSettingsRoutes(): void
    {
        register_rest_route(
            'beky-cachepilot/v1',
            '/settings',
            [
                'methods' => [ 'GET', 'POST' ],
                'callback' => [ $this->settingsController, 'handleRequest' ],
                'permission_callback' => [ $this->settingsController, 'checkPermissions' ],
            ]
        );
    }

    public function registerPageCacheRoutes(): void
    {
        register_rest_route(
            'beky-cachepilot/v1',
            '/page-cache/purge',
            [
                'methods' => 'POST',
                'callback' => [ $this->pageCacheController, 'purge' ],
                'permission_callback' => [ $this->pageCacheController, 'checkPermissions' ],
                'args' => [
                    'scope' => [
                        'type' => 'string',
                        'default' => 'all',
                        'enum' => [ 'all', 'current', 'everything' ],
                    ],
                    'request_uri' => [
                        'type' => 'string',
                        'required' => false,
                    ],
                ],
            ]
        );

        register_rest_route(
            'beky-cachepilot/v1',
            '/page-cache/exists',
            [
                'methods' => 'GET',
                'callback' => [ $this->pageCacheController, 'exists' ],
                'permission_callback' => [ $this->pageCacheController, 'checkPermissions' ],
                'args' => [
                    'request_uri' => [
                        'type' => 'string',
                        'required' => true,
                    ],
                    'mobile' => [
                        'type' => [ 'string', 'boolean' ],
                        'required' => false,
                    ],
                ],
            ]
        );

        register_rest_route(
            'beky-cachepilot/v1',
            '/external-cache/status',
            [
                'methods' => 'GET',
                'callback' => [ $this->pageCacheController, 'externalStatus' ],
                'permission_callback' => [ $this->pageCacheController, 'checkPermissions' ],
            ]
        );

        register_rest_route(
            'beky-cachepilot/v1',
            '/external-cache/cloudflare/test',
            [
                'methods' => 'POST',
                'callback' => [ $this->pageCacheController, 'testCloudflare' ],
                'permission_callback' => [ $this->pageCacheController, 'checkPermissions' ],
            ]
        );

        register_rest_route(
            'beky-cachepilot/v1',
            '/page-cache/warm',
            [
                'methods' => 'POST',
                'callback' => [ $this->pageCacheController, 'warm' ],
                'permission_callback' => [ $this->pageCacheController, 'checkPermissions' ],
                'args' => [
                    'limit' => [
                        'type' => 'integer',
                        'required' => false,
                        'default' => 50,
                    ],
                ],
            ]
        );
    }

    public function registerDashboardRoutes(): void
    {
        register_rest_route(
            'beky-cachepilot/v1',
            '/dashboard',
            [
                'methods' => 'GET',
                'callback' => [ $this->dashboardController, 'getDashboard' ],
                'permission_callback' => [ $this->dashboardController, 'checkPermissions' ],
            ]
        );
    }

    public function registerAssetUnloadRoutes(): void
    {
        register_rest_route(
            'beky-cachepilot/v1',
            '/assets/inventory',
            [
                'methods' => 'GET',
                'callback' => [ $this->assetUnloadController, 'getInventory' ],
                'permission_callback' => [ $this->assetUnloadController, 'checkPermissions' ],
            ]
        );
    }

    public function registerImageOptimizationRoutes(): void
    {
        register_rest_route(
            'beky-cachepilot/v1',
            '/images/oversized-report',
            [
                'methods' => 'GET',
                'callback' => [ $this->imageOptimizationController, 'getOversizedReport' ],
                'permission_callback' => [ $this->imageOptimizationController, 'checkPermissions' ],
                'args' => [
                    'url' => [
                        'type' => 'string',
                        'required' => false,
                    ],
                ],
            ]
        );
    }

    public function registerPerformanceAuditRoutes(): void
    {
        register_rest_route(
            'beky-cachepilot/v1',
            '/performance-audit',
            [
                'methods' => 'GET',
                'callback' => [ $this->performanceAuditController, 'runAudit' ],
                'permission_callback' => [ $this->performanceAuditController, 'checkPermissions' ],
                'args' => [
                    'url' => [
                        'type' => 'string',
                        'required' => false,
                    ],
                ],
            ]
        );
    }

    public function registerIntelligenceRoutes(): void
    {
        register_rest_route(
            'beky-cachepilot/v1',
            '/intelligence/beacon',
            [
                'methods' => 'POST',
                'callback' => [ $this->intelligenceController, 'receiveBeacon' ],
                'permission_callback' => [ $this->intelligenceController, 'checkBeaconPermissions' ],
            ]
        );

        register_rest_route(
            'beky-cachepilot/v1',
            '/intelligence/reports',
            [
                'methods' => 'GET',
                'callback' => [ $this->intelligenceController, 'getReports' ],
                'permission_callback' => [ $this->intelligenceController, 'checkPermissions' ],
                'args' => [
                    'url' => [
                        'type' => 'string',
                        'required' => false,
                    ],
                    'type' => [
                        'type' => 'string',
                        'required' => false,
                    ],
                ],
            ]
        );

        register_rest_route(
            'beky-cachepilot/v1',
            '/intelligence/fix',
            [
                'methods' => 'POST',
                'callback' => [ $this->intelligenceController, 'applyFix' ],
                'permission_callback' => [ $this->intelligenceController, 'checkPermissions' ],
                'args' => [
                    'report_id' => [
                        'type' => 'integer',
                        'required' => true,
                    ],
                    'action' => [
                        'type' => 'string',
                        'required' => false,
                        'default' => 'apply',
                    ],
                    'module_id' => [
                        'type' => 'string',
                        'required' => false,
                    ],
                ],
            ]
        );

        register_rest_route(
            'beky-cachepilot/v1',
            '/intelligence/lab/run',
            [
                'methods' => 'POST',
                'callback' => [ $this->intelligenceController, 'runLab' ],
                'permission_callback' => [ $this->intelligenceController, 'checkPermissions' ],
                'args' => [
                    'url' => [
                        'type' => 'string',
                        'required' => false,
                    ],
                ],
            ]
        );

        register_rest_route(
            'beky-cachepilot/v1',
            '/intelligence/vitals',
            [
                'methods' => 'GET',
                'callback' => [ $this->intelligenceController, 'getVitals' ],
                'permission_callback' => [ $this->intelligenceController, 'checkPermissions' ],
                'args' => [
                    'url' => [
                        'type' => 'string',
                        'required' => false,
                    ],
                ],
            ]
        );
    }
}
