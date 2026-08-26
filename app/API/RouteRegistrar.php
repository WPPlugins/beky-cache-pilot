<?php

namespace Beky\CachePilot\API;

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

    public function __construct(
        SettingsController $settingsController,
        PageCacheController $pageCacheController,
        DashboardController $dashboardController,
        AssetUnloadController $assetUnloadController,
        ImageOptimizationController $imageOptimizationController,
        PerformanceAuditController $performanceAuditController
    ) {
        $this->settingsController = $settingsController;
        $this->pageCacheController = $pageCacheController;
        $this->dashboardController = $dashboardController;
        $this->assetUnloadController = $assetUnloadController;
        $this->imageOptimizationController = $imageOptimizationController;
        $this->performanceAuditController = $performanceAuditController;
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
                        'enum' => [ 'all', 'current' ],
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
}
