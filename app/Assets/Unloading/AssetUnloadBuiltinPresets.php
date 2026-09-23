<?php

namespace Beky\CachePilot\Assets\Unloading;

defined( 'ABSPATH' ) || exit;

/**
 * Built-in smart unloading presets for common plugins.
 */
final class AssetUnloadBuiltinPresets
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function getRules(): array
    {
        $rules = [
            self::contactForm7Rule(),
            self::woocommerceRule(),
            self::elementorCoreRule(),
            self::wpBakeryRule(),
            self::beaverBuilderRule(),
            self::siteOriginRule(),
            self::elementorSwiperRule(),
            self::elementorGalleryRule(),
            self::elementorAnimationsRule(),
            self::elementorDialogRule(),
            self::elementorShareRule(),
            self::elementorStickyRule(),
        ];

        /**
         * @param list<array<string, mixed>> $rules
         */
        return (array) apply_filters( 'beky_cachepilot_asset_unload_builtin_presets', $rules );
    }

    /**
     * @return list<array{id: string, label: string, description: string, available: bool}>
     */
    public static function getCatalog(): array
    {
        $items = [
            [
                'id' => 'preset_contact_form_7',
                'label' => __( 'Contact Form 7', 'beky-cache-pilot' ),
                'description' => __( 'Load CF7 assets only on pages with a form.', 'beky-cache-pilot' ),
            ],
            [
                'id' => 'preset_woocommerce',
                'label' => __( 'WooCommerce', 'beky-cache-pilot' ),
                'description' => __( 'Load WooCommerce assets only on shop, product, cart, checkout, and account routes.', 'beky-cache-pilot' ),
            ],
            [
                'id' => 'preset_elementor_core',
                'label' => __( 'Elementor core', 'beky-cache-pilot' ),
                'description' => __( 'Load Elementor bundles only on Elementor-built pages or Theme Builder layouts.', 'beky-cache-pilot' ),
            ],
            [
                'id' => 'preset_wp_bakery',
                'label' => __( 'WP Bakery', 'beky-cache-pilot' ),
                'description' => __( 'Load WP Bakery assets only where builder content or global templates apply.', 'beky-cache-pilot' ),
            ],
            [
                'id' => 'preset_beaver_builder',
                'label' => __( 'Beaver Builder', 'beky-cache-pilot' ),
                'description' => __( 'Load Beaver Builder assets only where builder content or theme layouts apply.', 'beky-cache-pilot' ),
            ],
            [
                'id' => 'preset_siteorigin',
                'label' => __( 'SiteOrigin Page Builder', 'beky-cache-pilot' ),
                'description' => __( 'Load SiteOrigin assets only on pages built with Page Builder.', 'beky-cache-pilot' ),
            ],
            [
                'id' => 'preset_elementor_swiper',
                'label' => __( 'Elementor Swiper', 'beky-cache-pilot' ),
                'description' => __( 'Load Swiper assets only when a carousel/slider widget is present.', 'beky-cache-pilot' ),
            ],
            [
                'id' => 'preset_elementor_gallery',
                'label' => __( 'Elementor gallery', 'beky-cache-pilot' ),
                'description' => __( 'Load gallery widget assets only when a gallery widget is present.', 'beky-cache-pilot' ),
            ],
            [
                'id' => 'preset_elementor_animations',
                'label' => __( 'Elementor animations', 'beky-cache-pilot' ),
                'description' => __( 'Load animation CSS/JS only when motion effects are used.', 'beky-cache-pilot' ),
            ],
            [
                'id' => 'preset_elementor_dialog',
                'label' => __( 'Elementor dialog / lightbox', 'beky-cache-pilot' ),
                'description' => __( 'Load dialog assets only when lightbox or popup widgets are present.', 'beky-cache-pilot' ),
            ],
            [
                'id' => 'preset_elementor_share',
                'label' => __( 'Elementor share buttons', 'beky-cache-pilot' ),
                'description' => __( 'Load share-link assets only when a share widget is present.', 'beky-cache-pilot' ),
            ],
            [
                'id' => 'preset_elementor_sticky',
                'label' => __( 'Elementor sticky', 'beky-cache-pilot' ),
                'description' => __( 'Load sticky assets only when sticky positioning is used.', 'beky-cache-pilot' ),
            ],
        ];

        foreach ( $items as &$item ) {
            $item['available'] = self::isPresetAvailable( (string) $item['id'] );
        }
        unset( $item );

        return $items;
    }

    public static function isPresetAvailable( string $presetId ): bool
    {
        switch ( $presetId ) {
            case 'preset_contact_form_7':
                return function_exists( 'wpcf7' )
                    || defined( 'WPCF7_VERSION' )
                    || class_exists( 'WPCF7', false );
            case 'preset_woocommerce':
                return class_exists( '\\WooCommerce', false );
            case 'preset_elementor_core':
            case 'preset_elementor_swiper':
            case 'preset_elementor_gallery':
            case 'preset_elementor_animations':
            case 'preset_elementor_dialog':
            case 'preset_elementor_share':
            case 'preset_elementor_sticky':
                return defined( 'ELEMENTOR_VERSION' )
                    || class_exists( '\\Elementor\\Plugin', false );
            case 'preset_wp_bakery':
                return defined( 'WPB_VC_VERSION' )
                    || class_exists( 'Vc_Manager', false )
                    || class_exists( 'WPBakeryVisualComposerAbstract', false );
            case 'preset_beaver_builder':
                return defined( 'FL_BUILDER_VERSION' )
                    || class_exists( 'FLBuilderModel', false );
            case 'preset_siteorigin':
                return defined( 'SITEORIGIN_PANELS_VERSION' )
                    || class_exists( 'SiteOrigin_Panels', false );
            default:
                return true;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function contactForm7Rule(): array
    {
        return [
            'id' => 'preset_contact_form_7',
            'enabled' => true,
            'label' => 'Contact Form 7',
            'mode' => 'include',
            'asset_types' => [ 'style', 'script' ],
            'handles' => [],
            'handle_patterns' => [ 'contact-form-7', 'wpcf7', 'cf7' ],
            'conditions' => [ 'has_contact_form_7' ],
            'builtin' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function woocommerceRule(): array
    {
        return [
            'id' => 'preset_woocommerce',
            'enabled' => true,
            'label' => 'WooCommerce',
            'mode' => 'include',
            'asset_types' => [ 'style', 'script' ],
            'handles' => [],
            'handle_patterns' => [ 'woocommerce', 'wc-blocks', 'wc-block', 'wc-cart', 'wc-checkout', 'wc-add-to-cart' ],
            'conditions' => [ 'is_woocommerce_context', 'has_woocommerce_content' ],
            'builtin' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function elementorCoreRule(): array
    {
        return [
            'id' => 'preset_elementor_core',
            'enabled' => true,
            'label' => 'Elementor core',
            'mode' => 'include',
            'asset_types' => [ 'style', 'script' ],
            'handles' => [],
            'handle_patterns' => [ 'elementor' ],
            'conditions' => [
                'is_elementor_built_page',
                'has_elementor_site_layout',
            ],
            'builtin' => true,
        ];
    }

    /**
     * @return string[]
     */
    private static function sharedBuilderKeepConditions(): array
    {
        return [
            'is_elementor_built_page',
            'is_standard_builder_built_page',
            'has_global_site_layout',
            'is_woocommerce_context',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function wpBakeryRule(): array
    {
        return [
            'id' => 'preset_wp_bakery',
            'enabled' => true,
            'label' => 'WP Bakery',
            'mode' => 'include',
            'asset_types' => [ 'style', 'script' ],
            'handles' => [],
            'handle_patterns' => [ 'js_composer', 'js-composer', 'wpb-', 'wpb_', 'vc_', 'vc-' ],
            'conditions' => self::sharedBuilderKeepConditions(),
            'builtin' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function beaverBuilderRule(): array
    {
        return [
            'id' => 'preset_beaver_builder',
            'enabled' => true,
            'label' => 'Beaver Builder',
            'mode' => 'include',
            'asset_types' => [ 'style', 'script' ],
            'handles' => [],
            'handle_patterns' => [ 'fl-builder', 'fl-theme', 'bb-theme' ],
            'conditions' => self::sharedBuilderKeepConditions(),
            'builtin' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function siteOriginRule(): array
    {
        return [
            'id' => 'preset_siteorigin',
            'enabled' => true,
            'label' => 'SiteOrigin Page Builder',
            'mode' => 'include',
            'asset_types' => [ 'style', 'script' ],
            'handles' => [],
            'handle_patterns' => [ 'siteorigin-panels', 'so-panels', 'siteorigin-widgets' ],
            'conditions' => self::sharedBuilderKeepConditions(),
            'builtin' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function elementorSwiperRule(): array
    {
        return [
            'id' => 'preset_elementor_swiper',
            'enabled' => true,
            'widget_scoped' => true,
            'label' => 'Elementor Swiper',
            'mode' => 'include',
            'asset_types' => [ 'style', 'script' ],
            'handles' => [],
            'handle_patterns' => [ 'swiper', 'e-swiper' ],
            'conditions' => [
                'has_elementor_widget:image-carousel',
                'has_elementor_widget:media-carousel',
                'has_elementor_widget:slides',
                'has_elementor_widget:carousel',
                'has_elementor_widget:nested-carousel',
                'has_elementor_widget:loop-carousel',
                'has_elementor_widget:testimonial-carousel',
            ],
            'builtin' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function elementorGalleryRule(): array
    {
        return [
            'id' => 'preset_elementor_gallery',
            'enabled' => true,
            'widget_scoped' => true,
            'label' => 'Elementor gallery',
            'mode' => 'include',
            'asset_types' => [ 'style', 'script' ],
            'handles' => [],
            'handle_patterns' => [ 'elementor-gallery', 'photoswipe', 'e-gallery' ],
            'conditions' => [ 'has_elementor_widget:gallery', 'has_elementor_widget:image-gallery' ],
            'builtin' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function elementorAnimationsRule(): array
    {
        return [
            'id' => 'preset_elementor_animations',
            'enabled' => true,
            'widget_scoped' => true,
            'label' => 'Elementor animations',
            'mode' => 'include',
            'asset_types' => [ 'style', 'script' ],
            'handles' => [],
            'handle_patterns' => [ 'e-animations', 'elementor-animations' ],
            'conditions' => [ 'has_elementor_animations' ],
            'builtin' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function elementorDialogRule(): array
    {
        return [
            'id' => 'preset_elementor_dialog',
            'enabled' => true,
            'widget_scoped' => true,
            'label' => 'Elementor dialog',
            'mode' => 'include',
            'asset_types' => [ 'style', 'script' ],
            'handles' => [ 'elementor-dialog' ],
            'handle_patterns' => [ 'elementor-dialog' ],
            'conditions' => [
                'has_elementor_lightbox',
                'has_elementor_popup',
            ],
            'builtin' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function elementorShareRule(): array
    {
        return [
            'id' => 'preset_elementor_share',
            'enabled' => true,
            'widget_scoped' => true,
            'label' => 'Elementor share',
            'mode' => 'include',
            'asset_types' => [ 'style', 'script' ],
            'handles' => [ 'share-link' ],
            'handle_patterns' => [ 'share-link' ],
            'conditions' => [ 'has_elementor_widget:share-buttons' ],
            'builtin' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function elementorStickyRule(): array
    {
        return [
            'id' => 'preset_elementor_sticky',
            'enabled' => true,
            'widget_scoped' => true,
            'label' => 'Elementor sticky',
            'mode' => 'include',
            'asset_types' => [ 'style', 'script' ],
            'handles' => [],
            'handle_patterns' => [ 'e-sticky', 'elementor-sticky' ],
            'conditions' => [ 'has_elementor_sticky' ],
            'builtin' => true,
        ];
    }
}
