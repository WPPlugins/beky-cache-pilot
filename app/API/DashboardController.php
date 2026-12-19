<?php

namespace Beky\CachePilot\API;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Assets\Unloading\AssetUnloadBuiltinPresets;
use Beky\CachePilot\Builders\BuilderRegistry;
use Beky\CachePilot\Cache\Asset\AssetCacheStatsCollector;
use Beky\CachePilot\Cache\External\ExternalCachePurger;
use Beky\CachePilot\Cache\Page\CacheStatsCollector;
use Beky\CachePilot\Contracts\RestAuthorizable;
use Beky\CachePilot\Contracts\SettingsSanitizerInterface;

/**
 * Aggregated read-only dashboard payload for the React admin UI.
 */
final class DashboardController
{
    private RestAuthorizable $auth;
    private SettingsSanitizerInterface $settingsSanitizer;
    private CacheStatsCollector $cacheStats;

    private ?AssetCacheStatsCollector $assetCacheStats;

    private BuilderRegistry $builderRegistry;

    private ?ExternalCachePurger $externalPurger;

    private ?ToolsController $tools = null;

    public function setToolsController( ToolsController $tools ): void
    {
        $this->tools = $tools;
    }

    public function __construct(
        RestAuthorizable $auth,
        SettingsSanitizerInterface $settingsSanitizer,
        CacheStatsCollector $cacheStats,
        BuilderRegistry $builderRegistry,
        ?AssetCacheStatsCollector $assetCacheStats = null,
        ?ExternalCachePurger $externalPurger = null
    ) {
        $this->externalPurger = $externalPurger;
        $this->auth = $auth;
        $this->settingsSanitizer = $settingsSanitizer;
        $this->cacheStats = $cacheStats;
        $this->builderRegistry = $builderRegistry;
        $this->assetCacheStats = $assetCacheStats;
    }

    /**
     * @param \WP_REST_Request|null $request
     */
    public function checkPermissions( $request = null ): bool
    {
        return $this->auth->authorize( $request instanceof \WP_REST_Request ? $request : null );
    }

    public function getDashboard( \WP_REST_Request $request ): \WP_REST_Response
    {
        $stored = $this->settingsSanitizer->getStored();

        $payload = [
            'settings' => $stored,
            'system' => $this->buildSystemStatus(),
            'cache' => $this->cacheStats->collect(),
            'assetCache' => null !== $this->assetCacheStats ? $this->assetCacheStats->collect() : [
                'path' => '',
                'writable' => false,
                'file_count' => 0,
                'total_bytes' => 0,
                'by_type' => [],
                'storage_source' => '',
            ],
            'builders' => $this->builderRegistry->getSnapshot(),
            'externalCache' => null !== $this->externalPurger ? $this->externalPurger->getStatus() : null,
            'tools' => null !== $this->tools ? $this->tools->dashboardExtras() : null,
            'preload' => [
                'enabled' => (bool) ( $stored['preload_enabled'] ?? false ),
                'message' => __( 'Preload rules are applied on the front end when enabled.', 'beky-cache-pilot' ),
            ],
            'assetUnloading' => [
                'enabled' => (bool) ( $stored['asset_unload_enabled'] ?? false ),
                'presetCount' => count( AssetUnloadBuiltinPresets::getCatalog() ),
                'customRuleCount' => count( is_array( $stored['asset_unload_rules'] ?? null ) ? $stored['asset_unload_rules'] : [] ),
            ],
        ];

        return rest_ensure_response( apply_filters( 'beky_cachepilot_dashboard_payload', $payload, $request ) );
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSystemStatus(): array
    {
        $upload = wp_upload_dir();

        return [
            'phpVersion' => PHP_VERSION,
            'wordpressVersion' => get_bloginfo( 'version' ),
            'pluginVersion' => defined( 'BEKY_CACHEPILOT_VERSION' ) ? BEKY_CACHEPILOT_VERSION : '0',
            'memoryLimit' => ini_get( 'memory_limit' ) ?: '',
            'maxExecutionTime' => (int) ini_get( 'max_execution_time' ),
            'timezone' => wp_timezone_string(),
            'homeUrl' => home_url( '/' ),
            'uploadsWritable' => empty( $upload['error'] ) && wp_is_writable( $upload['basedir'] ),
            'ssl' => is_ssl(),
        ];
    }
}
