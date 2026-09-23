<?php

namespace Beky\CachePilot\Intelligence;

defined( 'ABSPATH' ) || exit;

/**
 * Guesses which plugin/theme/vendor owns a shifting or LCP element.
 */
final class PluginAttributor
{
    /**
     * @param array<string, mixed> $node
     */
    public function attribute( array $node ): string
    {
        $haystack = strtolower(
            implode(
                ' ',
                [
                    (string) ( $node['tag'] ?? '' ),
                    (string) ( $node['id'] ?? '' ),
                    (string) ( $node['classes'] ?? '' ),
                    (string) ( $node['selector'] ?? '' ),
                    (string) ( $node['mediaUrl'] ?? $node['media_url'] ?? '' ),
                    (string) ( $node['snippet'] ?? '' ),
                ]
            )
        );

        $map = [
            'elementor' => [ 'elementor', 'e-con', 'eicons' ],
            'woocommerce' => [ 'woocommerce', 'wc-', 'product' ],
            'slider-revolution' => [ 'rev_slider', 'revslider', 'rs-' ],
            'wpforms' => [ 'wpforms' ],
            'contact-form-7' => [ 'wpcf7', 'contact-form-7' ],
            'fluent-forms' => [ 'fluentform', 'ff-' ],
            'yoast' => [ 'yoast' ],
            'rank-math' => [ 'rank-math', 'rankmath' ],
            'learndash' => [ 'learndash', 'ld-' ],
            'cookie-banner' => [ 'cookie', 'consent', 'cmplz', 'cky-', 'cookiebot' ],
            'popup-maker' => [ 'pum-', 'popmake' ],
            'vimeo' => [ 'vimeo' ],
            'youtube' => [ 'youtube', 'youtu.be', 'ytimg' ],
            'google-ads' => [ 'adsense', 'adsbygoogle', 'doubleclick' ],
            'google-fonts' => [ 'fonts.googleapis', 'fonts.gstatic' ],
            'theme' => [ 'site-header', 'main-header', 'theme-' ],
        ];

        $guess = '';
        foreach ( $map as $plugin => $needles ) {
            foreach ( $needles as $needle ) {
                if ( false !== strpos( $haystack, $needle ) ) {
                    $guess = $plugin;
                    break 2;
                }
            }
        }

        /**
         * Filter guessed plugin slug for an intelligence node.
         *
         * @param string $guess
         * @param array<string, mixed> $node
         */
        return (string) apply_filters( 'beky_cachepilot_plugin_attribution', $guess, $node );
    }
}
