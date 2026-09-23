<?php

namespace Beky\CachePilot\Intelligence;

defined( 'ABSPATH' ) || exit;

/**
 * Categorizes layout-shift DOM nodes from probe fingerprints.
 */
final class LayoutShiftClassifier
{
    /**
     * @param array<string, mixed> $node
     * @return array{category: string, suggested_fix: string}
     */
    public function classify( array $node ): array
    {
        $tag = strtolower( (string) ( $node['tag'] ?? '' ) );
        $id = strtolower( (string) ( $node['id'] ?? '' ) );
        $classes = strtolower( (string) ( $node['classes'] ?? '' ) );
        $selector = strtolower( (string) ( $node['selector'] ?? '' ) );
        $haystack = $tag . ' ' . $id . ' ' . $classes . ' ' . $selector;

        $category = 'injected_scripts';
        $fix = 'recommend_only';

        if ( $this->matches( $haystack, [ 'cookie', 'consent', 'gdpr', 'cc-window', 'cky-', 'cmplz', 'cookiebot', 'osano' ] ) ) {
            $category = 'cookie_banners';
            $fix = 'recommend_delay';
        } elseif ( $this->matches( $haystack, [ 'popup', 'modal', 'lightbox', 'fancybox', 'elementor-popup', 'pum-', 'sgpb-' ] ) ) {
            $category = 'popup_plugins';
            $fix = 'recommend_delay';
        } elseif ( $this->matches( $haystack, [ 'adsbygoogle', 'adsense', 'ad-', 'advert', 'doubleclick', 'gpt-ad' ] ) ) {
            $category = 'ads';
            $fix = 'recommend_delay';
        } elseif ( $this->matches( $haystack, [ 'swiper', 'slick', 'owl-carousel', 'rev_slider', 'slider', 'carousel', 'glide' ] ) ) {
            $category = 'sliders';
            $fix = 'recommend_only';
        } elseif ( $this->matches( $haystack, [ 'sticky', 'fixed-header', 'site-header', 'elementor-sticky' ] ) ) {
            $category = 'sticky_headers';
            $fix = 'recommend_only';
        } elseif ( false !== strpos( $haystack, 'elementor-widget' ) || false !== strpos( $haystack, 'elementor-element' ) ) {
            $category = 'elementor_widgets';
            if ( false !== strpos( $haystack, 'background-video' ) || false !== strpos( $haystack, 'video' ) ) {
                $fix = 'elementor_bg_video';
            } else {
                $fix = 'recommend_only';
            }
        } elseif ( in_array( $tag, [ 'img', 'picture', 'source' ], true ) || false !== strpos( $haystack, 'wp-image' ) ) {
            $category = 'images';
            $fix = 'image_dimensions';
        } elseif ( in_array( $tag, [ 'iframe', 'embed', 'object' ], true ) || false !== strpos( $haystack, 'vimeo' ) || false !== strpos( $haystack, 'youtube' ) ) {
            $category = 'iframes';
            $fix = 'media_aspect_ratio';
        } elseif ( in_array( $tag, [ 'video', 'audio' ], true ) ) {
            $category = 'videos';
            $fix = 'media_aspect_ratio';
        } elseif ( false !== strpos( $haystack, 'font' ) || in_array( $tag, [ 'span', 'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'a', 'li' ], true ) ) {
            // Text nodes often shift from late fonts.
            if ( false !== strpos( $haystack, 'font' ) || (float) ( $node['value'] ?? 0 ) < 0.05 ) {
                $category = 'fonts';
                $fix = 'font_display';
            }
        }

        $result = [
            'category' => $category,
            'suggested_fix' => $fix,
        ];

        /**
         * Filter classified layout-shift category / suggested fix.
         *
         * @param array{category: string, suggested_fix: string} $result
         * @param array<string, mixed> $node
         */
        return (array) apply_filters( 'beky_cachepilot_layout_shift_classification', $result, $node );
    }

    /**
     * @param string[] $needles
     */
    private function matches( string $haystack, array $needles ): bool
    {
        foreach ( $needles as $needle ) {
            if ( '' !== $needle && false !== strpos( $haystack, $needle ) ) {
                return true;
            }
        }

        return false;
    }
}
