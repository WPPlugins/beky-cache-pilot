<?php

namespace Beky\CachePilot\Assets;

/**
 * Emits conservative preload hints for critical styles (no merging, no inlining of Elementor bundles).
 */
class CriticalCssManager
{
    private AssetSettings $settings;

    public function __construct( AssetSettings $settings )
    {
        $this->settings = $settings;
    }

    public function register(): void
    {
        if ( ! $this->settings->isPreloadCriticalEnabled() ) {
            return;
        }

        add_action( 'wp_head', [ $this, 'printPreloadHints' ], 2 );
    }

    public function printPreloadHints(): void
    {
        $links = [];

        $stylesheet = get_stylesheet_uri();
        if ( is_string( $stylesheet ) && '' !== $stylesheet ) {
            $links[] = [
                'href' => $stylesheet,
                'as' => 'style',
            ];
        }

        $links = array_merge( $links, $this->discoverQueuedStylesheetUrls() );

        $links = (array) apply_filters( 'beky_cachepilot_critical_preload_links', $links );

        foreach ( $links as $item ) {
            if ( ! is_array( $item ) || empty( $item['href'] ) ) {
                continue;
            }

            $href = esc_url( (string) $item['href'] );
            if ( '' === $href ) {
                continue;
            }

            $as = isset( $item['as'] ) ? preg_replace( '/[^a-z0-9\-]/', '', (string) $item['as'] ) : 'style';
            if ( '' === $as ) {
                $as = 'style';
            }

            if ( false !== strpos( $href, 'elementor' ) && ! apply_filters( 'beky_cachepilot_critical_preload_allow_elementor', false, $item ) ) {
                continue;
            }

            printf(
                "<link rel=\"preload\" href=\"%s\" as=\"%s\" />\n",
                esc_url( (string) $item['href'] ),
                esc_attr( $as )
            );
        }

        do_action( 'beky_cachepilot_critical_preload_printed', $links );
    }

    /**
     * @return array<int, array{href: string, as: string}>
     */
    private function discoverQueuedStylesheetUrls(): array
    {
        global $wp_styles;
        if ( ! ( $wp_styles instanceof \WP_Styles ) ) {
            return [];
        }

        $links = [];
        $count = 0;

        foreach ( $wp_styles->queue as $handle ) {
            if ( $count >= 3 ) {
                break;
            }

            if ( ! isset( $wp_styles->registered[ $handle ] ) ) {
                continue;
            }

            $src = $wp_styles->registered[ $handle ]->src ?? '';
            if ( ! is_string( $src ) || '' === $src ) {
                continue;
            }

            $href = $this->normalizeStyleSrc( $src );
            if ( '' === $href ) {
                continue;
            }

            $lower = strtolower( $href );
            if ( ! preg_match( '/elementor-post-\d+/', $lower ) && false === strpos( $lower, 'elementor-frontend' ) ) {
                continue;
            }

            $links[] = [
                'href' => $href,
                'as' => 'style',
            ];
            ++$count;
        }

        return $links;
    }

    private function normalizeStyleSrc( string $src ): string
    {
        if ( preg_match( '#^https?://#i', $src ) ) {
            return $src;
        }

        if ( 0 === strpos( $src, '//' ) ) {
            return ( is_ssl() ? 'https:' : 'http:' ) . $src;
        }

        return (string) home_url( $src );
    }
}
