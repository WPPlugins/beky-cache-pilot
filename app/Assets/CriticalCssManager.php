<?php

namespace Beky\CachePilot\Assets;

defined( 'ABSPATH' ) || exit;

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

        // Preload the theme stylesheet only when it is actually enqueued, and with
        // the exact URL WordPress prints for it (including ?ver=). A bare
        // get_stylesheet_uri() preload never matches the real <link>, so the
        // browser downloaded the file twice (or fetched an unused style.css on
        // themes that don't load it, such as block themes).
        $themeHref = $this->queuedHrefForSrc( get_stylesheet_uri() );
        if ( '' !== $themeHref ) {
            $links[] = [
                'href' => $themeHref,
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

            $href = $this->printedHref( $wp_styles, $handle );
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

    /**
     * URL WordPress prints for the queued style whose source is $src (query
     * string ignored), or '' when no queued style loads it.
     *
     * @param mixed $src
     */
    private function queuedHrefForSrc( $src ): string
    {
        global $wp_styles;
        if ( ! is_string( $src ) || '' === $src || ! ( $wp_styles instanceof \WP_Styles ) ) {
            return '';
        }

        $target = $this->withoutQuery( $this->normalizeStyleSrc( $src ) );
        foreach ( $wp_styles->queue as $handle ) {
            $registered = $wp_styles->registered[ $handle ] ?? null;
            if ( ! $registered || ! is_string( $registered->src ) || '' === $registered->src ) {
                continue;
            }
            if ( $this->withoutQuery( $this->normalizeStyleSrc( $registered->src ) ) === $target ) {
                return $this->printedHref( $wp_styles, $handle );
            }
        }

        return '';
    }

    /**
     * The href WP_Styles will print for $handle (base URL + ?ver=, after the
     * style_loader_src filter), so the preload matches the <link> exactly.
     */
    private function printedHref( \WP_Styles $styles, string $handle ): string
    {
        $registered = $styles->registered[ $handle ] ?? null;
        if ( ! $registered || ! is_string( $registered->src ) || '' === $registered->src ) {
            return '';
        }

        // Same version resolution as WP_Styles::do_item(). null (no ?ver=) stays
        // null: newer _css_href() adds the default version for '' but not null.
        $ver = null === $registered->ver ? null : ( $registered->ver ?: $styles->default_version );

        // Extra query args on the handle: WordPress 7.x's _css_href() appends them
        // itself, older versions expect them folded into $ver by the caller.
        $args = isset( $styles->args[ $handle ] ) ? (string) $styles->args[ $handle ] : '';
        if ( '' !== $args ) {
            $probe = html_entity_decode( (string) $styles->_css_href( 'https://example.invalid/probe.css', null, $handle ), ENT_QUOTES );
            if ( false === strpos( $probe, html_entity_decode( $args, ENT_QUOTES ) ) ) {
                $ver = $ver ? $ver . '&amp;' . $args : $args;
            }
        }

        $href = $styles->_css_href( $registered->src, $ver, $handle );

        return is_string( $href ) ? html_entity_decode( $href, ENT_QUOTES ) : '';
    }

    private function withoutQuery( string $url ): string
    {
        $pos = strpos( $url, '?' );

        return false === $pos ? $url : substr( $url, 0, $pos );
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
