<?php

namespace Beky\CachePilot\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Which output buffers around the page capture belong to other code.
 *
 * Another plugin's buffer opened before the capture (LiteSpeed, an http-to-https
 * fixer, a minifier...) rewrites every response, cache hits served through WordPress
 * included, but never a page the early-serving drop-in sends before plugins load.
 * Pages captured inside such a buffer are left to WordPress.
 */
final class OutputBuffers
{
    /** @var array<int, true> Buffer levels this plugin opened. */
    private static array $own = [];

    public static function markOwn( int $level ): void
    {
        self::$own[ $level ] = true;
    }

    /**
     * Buffer level when the request began: recorded by the drop-in before any plugin
     * loads; otherwise the level when this plugin loaded.
     */
    public static function baseline(): int
    {
        if ( defined( 'BEKY_CACHEPILOT_OB_BASELINE' ) ) {
            return (int) constant( 'BEKY_CACHEPILOT_OB_BASELINE' );
        }

        return defined( 'BEKY_CACHEPILOT_OB_PLUGIN_LEVEL' ) ? (int) constant( 'BEKY_CACHEPILOT_OB_PLUGIN_LEVEL' ) : 0;
    }

    /**
     * Handlers of other code's buffers between the request's start and $captureLevel.
     *
     * @return string[]
     */
    public static function foreignBelow( int $captureLevel ): array
    {
        $handlers = function_exists( 'ob_list_handlers' ) ? ob_list_handlers() : [];
        $foreign = [];
        for ( $level = self::baseline() + 1; $level < $captureLevel; $level++ ) {
            if ( ! isset( self::$own[ $level ] ) ) {
                $foreign[] = isset( $handlers[ $level - 1 ] ) ? (string) $handlers[ $level - 1 ] : 'unknown';
            }
        }

        return $foreign;
    }
}
