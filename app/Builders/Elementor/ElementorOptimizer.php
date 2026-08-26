<?php

namespace Beky\CachePilot\Builders\Elementor;

/**
 * Light-touch compatibility: keep Elementor scripts/styles predictable (no delayed execution),
 * and signal future Optimizer passes to leave Elementor assets alone.
 */
class ElementorOptimizer
{
    private ElementorDetector $detector;

    public function __construct( ElementorDetector $detector )
    {
        $this->detector = $detector;
    }

    public function register(): void
    {
        if ( ! $this->detector->isAvailable() ) {
            return;
        }

        add_filter( 'script_loader_tag', [ $this, 'preserveCriticalScriptTags' ], 50, 3 );
        add_filter( 'beky_cachepilot_should_optimize', [ $this, 'filterShouldOptimize' ], 10, 2 );
        add_filter( 'beky_cachepilot_preserve_elementor_dynamic_css', [ $this, 'filterPreserveDynamicCss' ], 5 );
        add_filter( 'beky_cachepilot_preserve_elementor_inline_scripts', [ $this, 'filterPreserveInlineScripts' ], 5 );
    }

    /**
     * @param string $tag
     * @param string $handle
     * @param string $src
     */
    public function preserveCriticalScriptTags( $tag, $handle, $src ): string
    {
        if ( ! is_string( $tag ) || '' === $tag ) {
            return (string) $tag;
        }

        if ( ! $this->shouldTouchScripts() ) {
            return $tag;
        }

        if ( ! $this->isElementorCriticalHandle( (string) $handle ) ) {
            return $tag;
        }

        $tag = preg_replace( '/\sdefer(=[\'\"][^\'\"]*[\'\"])?/i', '', $tag );
        $tag = preg_replace( '/\sasync(=[\'\"][^\'\"]*[\'\"])?/i', '', $tag );

        return is_string( $tag ) ? $tag : (string) $tag;
    }

    /**
     * @param bool   $allowed
     * @param string $context
     */
    public function filterShouldOptimize( $allowed, $context ): bool
    {
        if ( ! $allowed ) {
            return false;
        }

        if ( ! $this->detector->isElementorRuntimeContext() ) {
            return $allowed;
        }

        return (bool) apply_filters( 'beky_cachepilot_elementor_should_run_optimizer', false, $context, $this->detector );
    }

    /**
     * @param bool $preserve
     */
    public function filterPreserveDynamicCss( $preserve ): bool
    {
        if ( $preserve ) {
            return true;
        }

        return $this->detector->isElementorRuntimeContext();
    }

    /**
     * @param bool $preserve
     */
    public function filterPreserveInlineScripts( $preserve ): bool
    {
        if ( $preserve ) {
            return true;
        }

        return $this->detector->isElementorRuntimeContext();
    }

    private function shouldTouchScripts(): bool
    {
        if ( is_admin() ) {
            // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Builder editor detection via public query args.
            $isElementorAdmin = $this->detector->isEditorOrPreviewRequest()
                || ( isset( $_GET['action'] ) && 'elementor' === sanitize_key( wp_unslash( (string) $_GET['action'] ) ) );
            // phpcs:enable WordPress.Security.NonceVerification.Recommended

            return $isElementorAdmin;
        }

        return $this->detector->isElementorRuntimeContext();
    }

    private function isElementorCriticalHandle( string $handle ): bool
    {
        $prefixes = (array) apply_filters(
            'beky_cachepilot_elementor_critical_script_prefixes',
            [ 'elementor' ]
        );

        foreach ( $prefixes as $prefix ) {
            $prefix = (string) $prefix;
            if ( '' !== $prefix && 0 === strpos( $handle, $prefix ) ) {
                return true;
            }
        }

        $extras = (array) apply_filters(
            'beky_cachepilot_elementor_extra_critical_handles',
            [ 'swiper', 'share-link', 'dialog', 'imagesloaded' ]
        );

        if ( in_array( $handle, $extras, true ) ) {
            return true;
        }

        return (bool) apply_filters( 'beky_cachepilot_elementor_is_critical_script_handle', false, $handle, $this->detector );
    }
}
