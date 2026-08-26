<?php

namespace Beky\CachePilot\Builders\Elementor;

/**
 * Conservative defaults: no-cache headers and DONOTCACHEPAGE for Elementor editor / preview only.
 * Full-page cache bypass for dynamic widgets is handled by {@see ElementorSafeCachePolicy} and {@see \Beky\CachePilot\Cache\Page\CacheBypass}.
 */
class ElementorSafeMode
{
    private ElementorDetector $detector;

    private ElementorDynamicContentScanner $scanner;

    public function __construct( ElementorDetector $detector, ElementorDynamicContentScanner $scanner )
    {
        $this->detector = $detector;
        $this->scanner = $scanner;
    }

    public function register(): void
    {
        if ( ! $this->detector->isAvailable() ) {
            return;
        }

        add_action( 'send_headers', [ $this, 'maybeSendNoCacheHeaders' ], 0 );
        add_action( 'template_redirect', [ $this, 'maybeDefineDoNotCachePage' ], -5 );
        add_action( 'admin_init', [ $this, 'maybeDefineDoNotCachePage' ], 0 );

        do_action( 'beky_cachepilot_elementor_fragment_cache_init', $this->detector, $this->scanner );
    }

    public function maybeDefineDoNotCachePage(): void
    {
        if ( ! $this->detector->isAvailable() ) {
            return;
        }

        if ( ! $this->detector->isEditorOrPreviewRequest() && ! $this->detector->isEditMode() && ! $this->detector->isPreviewMode() ) {
            return;
        }

        if ( ! defined( 'DONOTCACHEPAGE' ) ) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress-wide page-cache opt-out convention.
            define( 'DONOTCACHEPAGE', true );
        }
    }

    public function maybeSendNoCacheHeaders(): void
    {
        if ( ! $this->detector->isAvailable() ) {
            return;
        }

        if ( ! $this->detector->isEditorOrPreviewRequest() && ! $this->detector->isEditMode() && ! $this->detector->isPreviewMode() ) {
            return;
        }

        if ( is_admin() ) {
            return;
        }

        if ( headers_sent() ) {
            return;
        }

        nocache_headers();
    }
}
