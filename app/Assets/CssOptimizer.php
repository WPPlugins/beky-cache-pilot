<?php

namespace Beky\CachePilot\Assets;

/**
 * Minifies inline &lt;style&gt; blocks only. Never merges or concatenates stylesheets.
 */
class CssOptimizer
{
    private AssetSettings $settings;

    public function __construct( AssetSettings $settings )
    {
        $this->settings = $settings;
    }

    public function optimizeHtml( string $html ): string
    {
        if ( apply_filters( 'beky_cachepilot_preserve_elementor_dynamic_css', false ) ) {
            return $html;
        }

        if ( $this->settings->isSafeMode() && ! apply_filters( 'beky_cachepilot_assets_css_minify_in_safe_mode', false ) ) {
            return $html;
        }

        if ( ! $this->settings->isCssMinifyEnabled() ) {
            return $html;
        }

        if ( apply_filters( 'beky_cachepilot_preserve_elementor_dynamic_css', false ) ) {
            return $html;
        }

        return (string) preg_replace_callback(
            '/<style\b([^>]*)>(.*?)<\/style>/is',
            function ( array $m ) {
                $attrs = $m[1];
                $body = $m[2];

                if ( $this->shouldSkipStyleBlock( $attrs, $body ) ) {
                    return '<style' . $attrs . '>' . $body . '</style>';
                }

                $min = $this->minifyCss( $body );

                return '<style' . $attrs . '>' . $min . '</style>';
            },
            $html
        );
    }

    private function shouldSkipStyleBlock( string $attrs, string $body ): bool
    {
        $lower = strtolower( $attrs . substr( $body, 0, 200 ) );

        if ( false !== strpos( $lower, 'elementor' ) ) {
            return true;
        }

        return (bool) apply_filters( 'beky_cachepilot_assets_skip_css_minify_block', false, $attrs, $body );
    }

    private function minifyCss( string $css ): string
    {
        if ( '' === trim( $css ) ) {
            return $css;
        }

        $css = preg_replace( '!/\*[^*]*\*+([^/][^*]*\*+)*/!', '', $css );
        if ( null === $css ) {
            return '';
        }

        $css = preg_replace( '/\s+/', ' ', $css );
        if ( null === $css ) {
            return '';
        }

        $css = preg_replace( '/\s*([{}:;,>+~])\s*/', '$1', $css );
        if ( null === $css ) {
            return '';
        }

        return trim( $css );
    }
}
