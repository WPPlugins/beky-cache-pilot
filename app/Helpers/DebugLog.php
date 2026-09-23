<?php

namespace Beky\CachePilot\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * WP_DEBUG-gated diagnostic logging via WordPress debug.log.
 */
final class DebugLog
{
    public static function write( string $message ): void
    {
        if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
            return;
        }

        if ( ! defined( 'WP_DEBUG_LOG' ) || ! WP_DEBUG_LOG ) {
            return;
        }

        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- WP_DEBUG-only diagnostic logging.
        error_log( '[Beky Cache Pilot] ' . $message );
    }
}
