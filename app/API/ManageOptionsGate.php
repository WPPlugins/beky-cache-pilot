<?php

namespace Beky\CachePilot\API;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Contracts\RestAuthorizable;

/**
 * REST authorization: requires {@see manage_options}.
 */
final class ManageOptionsGate implements RestAuthorizable
{
    /**
     * @inheritdoc
     */
    public function authorize( ?\WP_REST_Request $request = null ): bool
    {
        return current_user_can( 'manage_options' );
    }
}
