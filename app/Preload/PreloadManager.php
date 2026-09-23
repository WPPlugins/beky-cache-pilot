<?php

namespace Beky\CachePilot\Preload;

defined( 'ABSPATH' ) || exit;

class PreloadManager
{
    public function registerPreloadLink( string $href, string $as ): void
    {
        add_action( 'wp_head', function () use ( $href, $as ) {
            echo sprintf( '<link rel="preload" href="%s" as="%s" crossorigin>', esc_url( $href ), esc_attr( $as ) );
        } );
    }

    public function shouldPreload(): bool
    {
        return true;
    }
}
