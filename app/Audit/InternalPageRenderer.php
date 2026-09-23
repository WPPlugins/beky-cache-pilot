<?php

namespace Beky\CachePilot\Audit;

defined( 'ABSPATH' ) || exit;

/**
 * Deprecated internal renderer — audits use HTTP loopback only.
 */
final class InternalPageRenderer
{
    public static function render( string $url ): string
    {
        unset( $url );

        if ( ! current_user_can( 'manage_options' ) ) {
            return '';
        }

        return '';
    }
}
