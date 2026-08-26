<?php

namespace Beky\CachePilot\Assets;

/**
 * Adds native lazy-loading for images via full HTML pass and the_content. Skips fetchpriority=high and Elementor hints.
 */
class LazyLoadManager
{
    private AssetSettings $settings;

    public function __construct( AssetSettings $settings )
    {
        $this->settings = $settings;
    }

    public function register(): void
    {
        if ( ! $this->settings->isLazyImagesEnabled() ) {
            return;
        }

        add_filter( 'the_content', [ $this, 'filterTheContent' ], 99 );
    }

    public function optimizeHtml( string $html ): string
    {
        if ( ! $this->settings->isLazyImagesEnabled() ) {
            return $html;
        }

        if ( $this->settings->isSafeMode() ) {
            $out = preg_replace_callback(
                '/<body\b[^>]*>[\s\S]*?<\/body>/i',
                function ( array $m ) {
                    return $this->addLazyToImages( $m[0] );
                },
                $html,
                1
            );

            return is_string( $out ) ? $out : $html;
        }

        return $this->addLazyToImages( $html );
    }

    /**
     * @param mixed $content
     * @return mixed
     */
    public function filterTheContent( $content )
    {
        if ( ! is_string( $content ) || '' === $content ) {
            return $content;
        }

        return $this->addLazyToImages( $content );
    }

    private function addLazyToImages( string $fragment ): string
    {
        return (string) preg_replace_callback(
            '/<img\b([^>]*?)>/i',
            function ( array $m ) {
                $attrs = trim( (string) $m[1] );
                $attrs = (string) preg_replace( '/\s+\/\s*$/', '', $attrs );
                $lower = strtolower( $attrs );
                if ( false !== strpos( $lower, 'loading=' ) ) {
                    return '<img ' . ltrim( $attrs ) . '>';
                }

                if ( false !== strpos( $lower, 'fetchpriority=high' ) || false !== strpos( $lower, 'fetchpriority="high"' ) ) {
                    return '<img ' . ltrim( $attrs ) . '>';
                }

                if ( false !== strpos( $lower, 'loading="eager"' ) || false !== strpos( $lower, "loading='eager'" ) ) {
                    return '<img ' . ltrim( $attrs ) . '>';
                }

                if ( false !== strpos( $lower, 'data-no-lazy' ) || false !== strpos( $lower, 'skip-lazy' ) ) {
                    return '<img ' . ltrim( $attrs ) . '>';
                }

                if ( false !== strpos( $lower, 'n2-ss-' ) || false !== strpos( $lower, 'n2-section-smartslider' ) ) {
                    return '<img ' . ltrim( $attrs ) . '>';
                }

                if ( false !== strpos( $lower, 'elementor' ) ) {
                    return '<img ' . ltrim( $attrs ) . '>';
                }

                if ( apply_filters( 'beky_cachepilot_assets_skip_lazy_img', false, $attrs ) ) {
                    return '<img ' . ltrim( $attrs ) . '>';
                }

                return '<img loading="lazy" decoding="async" ' . ltrim( $attrs ) . '>';
            },
            $fragment
        );
    }
}
