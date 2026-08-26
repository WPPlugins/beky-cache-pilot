<?php

namespace Beky\CachePilot\API;

use Beky\CachePilot\Assets\Unloading\AssetInventory;
use Beky\CachePilot\Assets\Unloading\AssetUnloadBuiltinPresets;
use Beky\CachePilot\Assets\Unloading\AssetUnloadConditionEvaluator;
use Beky\CachePilot\Contracts\RestAuthorizable;

/**
 * REST endpoints for smart asset unloading admin UI.
 */
final class AssetUnloadController
{
    private RestAuthorizable $auth;

    public function __construct( RestAuthorizable $auth )
    {
        $this->auth = $auth;
    }

    /**
     * @param \WP_REST_Request|null $request
     */
    public function checkPermissions( $request = null ): bool
    {
        return $this->auth->authorize( $request instanceof \WP_REST_Request ? $request : null );
    }

    public function getInventory( \WP_REST_Request $request ): \WP_REST_Response
    {
        $inventory = AssetInventory::collect();

        return rest_ensure_response(
            [
                'scripts' => $inventory['scripts'],
                'styles' => $inventory['styles'],
                'conditions' => AssetUnloadConditionEvaluator::getCatalog(),
                'presets' => AssetUnloadBuiltinPresets::getCatalog(),
            ]
        );
    }
}
