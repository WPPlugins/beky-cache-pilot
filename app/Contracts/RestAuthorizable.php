<?php

namespace Beky\CachePilot\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * Authorization gate for REST routes (capability + optional request checks).
 */
interface RestAuthorizable
{
    /**
     * @param \WP_REST_Request|null $request Current request when invoked by REST server.
     */
    public function authorize( ?\WP_REST_Request $request = null ): bool;
}
