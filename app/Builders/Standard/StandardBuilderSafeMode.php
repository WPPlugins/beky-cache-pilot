<?php

namespace Beky\CachePilot\Builders\Standard;

/**
 * Sets no-cache signals only while a standard page builder editor session is active.
 */
final class StandardBuilderSafeMode
{
    private StandardBuilderDetector $detector;

    public function __construct( StandardBuilderDetector $detector )
    {
        $this->detector = $detector;
    }

    public function register(): void
    {
        if ( ! $this->detector->isAnyAvailable() ) {
            return;
        }

        add_action( 'send_headers', [ $this, 'maybeSendNoCacheHeaders' ], 0 );
        add_action( 'template_redirect', [ $this, 'maybeDefineDoNotCachePage' ], -5 );
        add_action( 'admin_init', [ $this, 'maybeDefineDoNotCachePage' ], 0 );
    }

    public function maybeDefineDoNotCachePage(): void
    {
        if ( ! $this->detector->isBuilderEditorRequest() ) {
            return;
        }

        if ( ! defined( 'DONOTCACHEPAGE' ) ) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress-wide page-cache opt-out convention.
            define( 'DONOTCACHEPAGE', true );
        }
    }

    public function maybeSendNoCacheHeaders(): void
    {
        if ( ! $this->detector->isBuilderEditorRequest() || is_admin() || headers_sent() ) {
            return;
        }

        nocache_headers();
    }
}
