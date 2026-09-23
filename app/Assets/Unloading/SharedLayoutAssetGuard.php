<?php

namespace Beky\CachePilot\Assets\Unloading;

defined( 'ABSPATH' ) || exit;

/**
 * Prevents unloading theme and active page-builder assets on routes that share global layout.
 */
final class SharedLayoutAssetGuard
{
    private AssetUnloadConditionEvaluator $evaluator;

    public function __construct( AssetUnloadConditionEvaluator $evaluator )
    {
        $this->evaluator = $evaluator;
    }

    /**
     * Archives, WooCommerce routes, search, and system pages that often lack local builder body content.
     */
    public function isSharedLayoutRoute(): bool
    {
        if ( $this->evaluator->isWooCommerceContext() ) {
            return true;
        }

        if ( is_archive() || is_search() || is_404() ) {
            return true;
        }

        return (bool) apply_filters( 'beky_cachepilot_asset_unload_shared_layout_route', false, $this->evaluator );
    }

    /**
     * Theme stylesheet or any registered active builder bundle handle.
     */
    public function isThemeOrBuilderHandle( string $handle ): bool
    {
        return $this->isThemeHandle( $handle ) || $this->isBuilderHandle( $handle );
    }

    public function shouldKeepThemeOrBuilderHandle( string $handle ): bool
    {
        if ( ! $this->isThemeOrBuilderHandle( $handle ) ) {
            return false;
        }

        // Optional widget/feature bundles must stay unloadable via widget-scoped presets.
        if ( $this->isOptionalBuilderHandle( $handle ) ) {
            return false;
        }

        if ( $this->isSharedLayoutRoute() ) {
            return true;
        }

        if ( $this->evaluator->hasGlobalSiteLayout() ) {
            return true;
        }

        if ( $this->evaluator->isAnyBuilderBuiltPage() ) {
            return true;
        }

        return (bool) apply_filters( 'beky_cachepilot_asset_unload_keep_theme_builder_handle', false, $handle, $this->evaluator );
    }

    /**
     * Elementor (and similar) feature handles that are safe to unload when unused,
     * even on builder pages / shared layouts.
     */
    public function isOptionalBuilderHandle( string $handle ): bool
    {
        $handleLower = strtolower( $handle );

        foreach ( $this->optionalBuilderHandleNeedles() as $needle ) {
            if ( '' !== $needle && false !== strpos( $handleLower, $needle ) ) {
                return (bool) apply_filters( 'beky_cachepilot_asset_unload_optional_builder_handle', true, $handle );
            }
        }

        return (bool) apply_filters( 'beky_cachepilot_asset_unload_optional_builder_handle', false, $handle );
    }

    public function isThemeHandle( string $handle ): bool
    {
        $handleLower = strtolower( $handle );
        $stylesheet = strtolower( (string) get_stylesheet() );
        $template = strtolower( (string) get_template() );

        if ( '' !== $stylesheet && $handleLower === $stylesheet ) {
            return true;
        }

        if ( '' !== $template && $handleLower === $template ) {
            return true;
        }

        if ( '' !== $stylesheet && 0 === strpos( $handleLower, $stylesheet . '-' ) ) {
            return true;
        }

        if ( '' !== $template && 0 === strpos( $handleLower, $template . '-' ) ) {
            return true;
        }

        $themeNeedles = [
            'theme-style',
            'theme-styles',
            'child-theme',
            'parent-style',
            'style-css',
            'main-style',
            'theme-css',
        ];

        foreach ( $themeNeedles as $needle ) {
            if ( false !== strpos( $handleLower, $needle ) ) {
                return true;
            }
        }

        return (bool) apply_filters( 'beky_cachepilot_asset_unload_theme_handle', false, $handle );
    }

    public function isBuilderHandle( string $handle ): bool
    {
        $handleLower = strtolower( $handle );

        foreach ( $this->builderHandleNeedles() as $needle ) {
            if ( '' !== $needle && false !== strpos( $handleLower, $needle ) ) {
                return true;
            }
        }

        return (bool) apply_filters( 'beky_cachepilot_asset_unload_builder_handle', false, $handle );
    }

    /**
     * @return string[]
     */
    private function builderHandleNeedles(): array
    {
        $needles = [
            // Elementor core layout (optional feature needles listed separately)
            'elementor',
            'e-shapes',
            // WP Bakery
            'js_composer',
            'js-composer',
            'wpb-js',
            'wpb-',
            'wpb_',
            'vc_',
            'vc-',
            // Beaver Builder
            'fl-builder',
            'fl-builder-',
            'fl-theme',
            'bb-theme',
            // SiteOrigin
            'siteorigin-panels',
            'so-panels',
            'siteorigin-widgets',
            // Divi / Bricks (common stacks)
            'divi',
            'et-',
            'et_',
            'bricks',
            'bricks-',
        ];

        /**
         * @param string[] $needles
         */
        return (array) apply_filters( 'beky_cachepilot_asset_unload_builder_handle_needles', $needles );
    }

    /**
     * @return string[]
     */
    private function optionalBuilderHandleNeedles(): array
    {
        $needles = [
            'e-swiper',
            'swiper',
            'e-gallery',
            'elementor-gallery',
            'photoswipe',
            'e-animations',
            'elementor-animations',
            'e-sticky',
            'elementor-sticky',
            'elementor-dialog',
            'share-link',
            'elementor-waypoints',
            'flatpickr',
        ];

        /**
         * @param string[] $needles
         */
        return (array) apply_filters( 'beky_cachepilot_asset_unload_optional_builder_handle_needles', $needles );
    }
}
