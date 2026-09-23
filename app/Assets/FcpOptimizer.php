<?php

namespace Beky\CachePilot\Assets;

defined( 'ABSPATH' ) || exit;

/**
 * Improves FCP and Speed Index by preloading critical CSS, deferring non-critical stylesheets,
 * optimizing font requests, and deferring non-essential head scripts.
 *
 * Rewrites stored HTML at capture/serve time; wp_enqueue is not available on static cache HIT.
 */
final class FcpOptimizer
{
    private const MAX_STYLE_PRELOADS = 3;

    private AssetSettings $settings;

    private ?ThirdPartyScriptMatcher $thirdPartyMatcher;

    public function __construct( AssetSettings $settings, ?ThirdPartyScriptMatcher $thirdPartyMatcher = null )
    {
        $this->settings = $settings;
        $this->thirdPartyMatcher = $thirdPartyMatcher;
    }

    public function isEnabled(): bool
    {
        return $this->settings->isFcpOptimizationEnabled();
    }

    public function optimizeHtml( string $html ): string
    {
        if ( ! $this->isEnabled() || '' === trim( $html ) ) {
            return $html;
        }

        if ( $this->isHtmlAlreadyOptimized( $html ) ) {
            return $html;
        }

        if ( apply_filters( 'beky_cachepilot_preserve_elementor_dynamic_css', false ) ) {
            $html = $this->optimizeGoogleFonts( $html );
            $html = $this->injectStylePreloads( $html );
            // Still move non-critical allowlisted sheets off the critical path (dashicons, blocks, …).
            $html = $this->deferNonCriticalStylesheets( $html );
            $html = $this->deferNonCriticalHeadScripts( $html );

            return (string) apply_filters( 'beky_cachepilot_fcp_optimized_html', $html );
        }

        $html = $this->optimizeGoogleFonts( $html );
        $html = $this->injectStylePreloads( $html );
        // Allowlisted non-critical CSS is safe to defer even in safe mode (never touches Elementor/theme CSS).
        $html = $this->deferNonCriticalStylesheets( $html );
        $html = $this->deferNonCriticalHeadScripts( $html );

        return (string) apply_filters( 'beky_cachepilot_fcp_optimized_html', $html );
    }

    private function isHtmlAlreadyOptimized( string $html ): bool
    {
        return false !== stripos( $html, 'data-beky-cachepilot-fcp' );
    }

    private function optimizeGoogleFonts( string $html ): string
    {
        return (string) preg_replace_callback(
            // Stylesheet links only: a preconnect/dns-prefetch hint to
            // https://fonts.googleapis.com must not be turned into a font request.
            '/<link\b(?=[^>]*\brel\s*=\s*["\']stylesheet["\'])([^>]*href=["\']([^"\']*fonts\.googleapis\.com[^"\']*)["\'][^>]*)>/i',
            function ( array $m ) {
                $attrs = $m[1];
                $href = $m[2];

                if ( false !== stripos( $href, 'display=' ) ) {
                    return '<link' . $attrs . '>';
                }

                $sep = false !== strpos( $href, '?' ) ? '&' : '?';
                $href = $href . $sep . 'display=swap';

                $attrs = preg_replace( '/\shref=["\'][^"\']*["\']/i', ' href="' . esc_url( $href ) . '"', $attrs, 1 );
                if ( ! is_string( $attrs ) ) {
                    return $m[0];
                }

                // phpcs:disable WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- HTML string optimization for cached output.
                $preload = sprintf(
                    '<link rel="preload" href="%s" as="style" data-beky-cachepilot-fcp="font" onload="this.onload=null;this.rel=\'stylesheet\'" />' . "\n",
                    esc_url( $href )
                );
                $noscript = sprintf(
                    '<noscript><link rel="stylesheet" href="%s" data-beky-cachepilot-fcp="font-fallback" /></noscript>' . "\n",
                    esc_url( $href )
                );
                // phpcs:enable WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet

                return $preload . $noscript;
            },
            $html
        );
    }

    private function injectStylePreloads( string $html ): string
    {
        if ( false === stripos( $html, '</head>' ) ) {
            return $html;
        }

        $headEnd = (int) stripos( $html, '</head>' );
        $head = substr( $html, 0, $headEnd );

        $preloads = [];
        $index = 0;

        if ( ! preg_match_all( '/<link\b(?=[^>]*\brel\s*=\s*["\']stylesheet["\'])[^>]*>/i', $head, $links, PREG_SET_ORDER ) ) {
            return $html;
        }

        foreach ( $links as $link ) {
            $tag = (string) $link[0];
            if ( ! preg_match( '/\bhref=["\']([^"\']+)["\']/i', $tag, $hrefMatch ) ) {
                continue;
            }

            $href = esc_url( (string) $hrefMatch[1] );
            if ( '' === $href || ! $this->shouldPreloadStylesheet( $href, $index ) ) {
                ++$index;
                continue;
            }

            if ( $this->stylesheetPreloadExists( $head, $href ) ) {
                ++$index;
                continue;
            }

            // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- HTML string optimization for cached output.
            $preloads[] = sprintf(
                '<link rel="preload" href="%s" as="style" data-beky-cachepilot-fcp="style" />' . "\n",
                esc_url( (string) $hrefMatch[1] )
            );
            ++$index;

            if ( count( $preloads ) >= self::MAX_STYLE_PRELOADS ) {
                break;
            }
        }

        if ( [] === $preloads ) {
            return $html;
        }

        $injection = implode( '', $preloads );
        $replaced = preg_replace( '/<\/head>/i', $injection . '</head>', $html, 1 );

        return is_string( $replaced ) ? $replaced : $html;
    }

    private function deferNonCriticalStylesheets( string $html ): string
    {
        return (string) preg_replace_callback(
            '/<link\b(?=[^>]*\brel\s*=\s*["\']stylesheet["\'])([^>]+)>/i',
            function ( array $m ) {
                $attrs = $m[1];
                if ( false !== stripos( $attrs, 'data-beky-cachepilot-fcp' ) ) {
                    return $m[0];
                }

                if ( ! preg_match( '/\bhref\s*=\s*["\']([^"\']+)["\']/i', $attrs, $hrefMatch ) ) {
                    return $m[0];
                }

                $href = (string) $hrefMatch[1];
                if ( ! $this->shouldDeferStylesheet( $href ) ) {
                    return $m[0];
                }

                // phpcs:disable WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- HTML string optimization for cached output.
                $deferred = sprintf(
                    '<link rel="stylesheet" href="%s" media="print" onload="this.media=\'all\';this.onload=null" data-beky-cachepilot-fcp="defer" />',
                    esc_url( $href )
                );
                $fallback = sprintf(
                    '<noscript><link rel="stylesheet" href="%s" data-beky-cachepilot-fcp="defer-fallback" /></noscript>',
                    esc_url( $href )
                );
                // phpcs:enable WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet

                return $deferred . $fallback;
            },
            $html
        );
    }

    private function deferNonCriticalHeadScripts( string $html ): string
    {
        if ( false === stripos( $html, '</head>' ) ) {
            return $html;
        }

        $headEnd = (int) stripos( $html, '</head>' );
        $head = substr( $html, 0, $headEnd );
        $rest = substr( $html, $headEnd );

        $optimizedHead = (string) preg_replace_callback(
            '/<script\b([^>]*)\bsrc=["\']([^"\']+)["\']([^>]*)>\s*<\/script>/i',
            function ( array $m ) {
                $attrs = $m[1] . $m[3];
                $src = (string) $m[2];

                if ( false !== stripos( $attrs, 'data-beky-cachepilot-fcp' ) ) {
                    return $m[0];
                }

                if ( false !== stripos( $attrs, 'defer' ) || false !== stripos( $attrs, 'async' ) ) {
                    return $m[0];
                }

                if ( ! $this->shouldDeferHeadScript( $src ) ) {
                    return $m[0];
                }

                // phpcs:disable WordPress.WP.EnqueuedResources.NonEnqueuedScript -- HTML string optimization for cached output.
                $deferredScript = sprintf(
                    '<script%s src="%s" defer data-beky-cachepilot-fcp="script"></script>',
                    $attrs,
                    esc_url( $src )
                );
                // phpcs:enable WordPress.WP.EnqueuedResources.NonEnqueuedScript

                return $deferredScript;
            },
            $head
        );

        return $optimizedHead . $rest;
    }

    private function shouldPreloadStylesheet( string $href, int $index ): bool
    {
        if ( $index > 10 ) {
            return false;
        }

        $lower = strtolower( $href );

        if ( preg_match( '/elementor-post-\d+/', $lower ) ) {
            return true;
        }

        if ( false !== strpos( $lower, '/themes/' ) && false !== strpos( $lower, 'style.css' ) ) {
            return true;
        }

        if ( false !== strpos( $lower, 'elementor-frontend' ) ) {
            return true;
        }

        return (bool) apply_filters( 'beky_cachepilot_fcp_preload_stylesheet', false, $href, $index );
    }

    private function shouldDeferStylesheet( string $href ): bool
    {
        $lower = strtolower( $href );

        $never = [
            'elementor-post-',
            'elementor-frontend',
            'elementor-global',
            'elementor-icons',
            'elementor-common',
            '/themes/',
            'style.css',
            'woocommerce-layout',
            'woocommerce-smallscreen',
            'js_composer',
            'js-composer',
            'smartslider',
            'radiantthemes',
            'vc_animate',
        ];

        foreach ( $never as $needle ) {
            if ( false !== strpos( $lower, $needle ) ) {
                return false;
            }
        }

        $defer = [
            'dashicons',
            'wc-blocks',
            'blocks/',
            'animate',
            'animation',
            'font-awesome',
            'fontawesome',
            'gform',
            'contact-form-7',
            'mailchimp',
            'cookie',
            'wp-block-library',
            'classic-theme-styles',
            'global-styles',
            'wp-emoji',
            'mediaelement',
            'wp-mediaelement',
            'duplicate-post',
            'admin-bar',
            'photoswipe',
            'e-animations',
            'elementor-animations',
            'swiper',
            'e-swiper',
            'share-buttons',
            'flatpickr',
            'select2',
            'jquery-ui',
        ];

        foreach ( $defer as $needle ) {
            if ( false !== strpos( $lower, $needle ) ) {
                // Core Elementor frontend/post CSS must stay render-blocking; optional widget CSS may defer.
                if ( false !== strpos( $lower, 'elementor' )
                    && false === strpos( $lower, 'animation' )
                    && false === strpos( $lower, 'swiper' )
                    && false === strpos( $lower, 'gallery' )
                    && false === strpos( $lower, 'photoswipe' ) ) {
                    continue;
                }
                return true;
            }
        }

        // Common plugin UI CSS that is rarely needed for LCP paint.
        if ( preg_match( '/(?:popup|modal|lightbox|fancybox|swiper|slick|owl-carousel|instagram|social[-_]?share)/i', $lower ) ) {
            return true;
        }

        return (bool) apply_filters( 'beky_cachepilot_fcp_defer_stylesheet', false, $href );
    }

    private function shouldDeferHeadScript( string $src ): bool
    {
        $lower = strtolower( $src );

        if ( $this->isInteractionDelayedSrc( $src ) ) {
            return false;
        }

        if ( false !== strpos( $lower, 'elementor' ) ) {
            return false;
        }

        if ( false !== strpos( $lower, 'jquery' ) ) {
            return false;
        }

        $defer = [
            'wp-emoji-release',
            'comment-reply',
            'recaptcha',
            'google-analytics',
            'googletagmanager',
            'facebook.net',
            'connect.facebook',
            'hotjar',
            'clarity.ms',
            'sharethis',
            'addtoany',
            'platform.twitter',
            'connect.facebook.net',
            'instagram.com/embed',
            'linkedin.com/embed',
        ];

        foreach ( $defer as $needle ) {
            if ( false !== strpos( $lower, $needle ) ) {
                return true;
            }
        }

        return (bool) apply_filters( 'beky_cachepilot_fcp_defer_head_script', false, $src );
    }

    private function isInteractionDelayedSrc( string $src ): bool
    {
        if ( null === $this->thirdPartyMatcher || ! $this->settings->isDelayThirdPartyScriptsEnabled() ) {
            return false;
        }

        if ( is_user_logged_in() && current_user_can( 'manage_options' ) ) {
            return false;
        }

        return $this->thirdPartyMatcher->matches( '', $src );
    }

    private function stylesheetPreloadExists( string $head, string $href ): bool
    {
        $quoted = preg_quote( $href, '/' );

        return (bool) preg_match(
            '/<link[^>]+rel=["\']preload["\'][^>]+href=["\']' . $quoted . '["\']/i',
            $head
        );
    }
}
