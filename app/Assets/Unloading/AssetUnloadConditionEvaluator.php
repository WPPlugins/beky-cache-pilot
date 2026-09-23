<?php

namespace Beky\CachePilot\Assets\Unloading;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Builders\Elementor\ElementorDetector;
use Beky\CachePilot\Builders\Standard\StandardBuilderDetector;

/**
 * Evaluates WordPress conditional tags and plugin-specific content signals for unload rules.
 */
final class AssetUnloadConditionEvaluator
{
    private ElementorDetector $elementorDetector;

    private StandardBuilderDetector $standardBuilderDetector;

    public function __construct( ?ElementorDetector $elementorDetector = null, ?StandardBuilderDetector $standardBuilderDetector = null )
    {
        $this->elementorDetector = $elementorDetector ?? new ElementorDetector();
        $this->standardBuilderDetector = $standardBuilderDetector ?? new StandardBuilderDetector();
    }

    /**
     * @return list<array{id: string, label: string, group: string}>
     */
    public static function getCatalog(): array
    {
        $items = [
            [ 'id' => 'is_front_page', 'label' => __( 'Front page', 'beky-cache-pilot' ), 'group' => 'wordpress' ],
            [ 'id' => 'is_home', 'label' => __( 'Blog index', 'beky-cache-pilot' ), 'group' => 'wordpress' ],
            [ 'id' => 'is_singular', 'label' => __( 'Singular content', 'beky-cache-pilot' ), 'group' => 'wordpress' ],
            [ 'id' => 'is_page', 'label' => __( 'Page', 'beky-cache-pilot' ), 'group' => 'wordpress' ],
            [ 'id' => 'is_single', 'label' => __( 'Single post', 'beky-cache-pilot' ), 'group' => 'wordpress' ],
            [ 'id' => 'is_archive', 'label' => __( 'Archive', 'beky-cache-pilot' ), 'group' => 'wordpress' ],
            [ 'id' => 'is_search', 'label' => __( 'Search results', 'beky-cache-pilot' ), 'group' => 'wordpress' ],
            [ 'id' => 'is_404', 'label' => __( '404 page', 'beky-cache-pilot' ), 'group' => 'wordpress' ],
            [ 'id' => 'has_contact_form_7', 'label' => __( 'Page contains Contact Form 7', 'beky-cache-pilot' ), 'group' => 'plugins' ],
            [ 'id' => 'is_woocommerce_context', 'label' => __( 'WooCommerce shop/cart/checkout/account/product', 'beky-cache-pilot' ), 'group' => 'plugins' ],
            [ 'id' => 'has_woocommerce_content', 'label' => __( 'Page uses WooCommerce widgets or shortcodes', 'beky-cache-pilot' ), 'group' => 'plugins' ],
            [ 'id' => 'is_elementor_built_page', 'label' => __( 'Elementor-built page', 'beky-cache-pilot' ), 'group' => 'plugins' ],
            [ 'id' => 'has_elementor_site_layout', 'label' => __( 'Elementor header/footer or theme template', 'beky-cache-pilot' ), 'group' => 'plugins' ],
            [ 'id' => 'is_standard_builder_built_page', 'label' => __( 'WP Bakery / Beaver / SiteOrigin page', 'beky-cache-pilot' ), 'group' => 'plugins' ],
            [ 'id' => 'has_global_site_layout', 'label' => __( 'Global header/footer template (any builder)', 'beky-cache-pilot' ), 'group' => 'plugins' ],
            [ 'id' => 'has_elementor_animations', 'label' => __( 'Elementor motion / entrance animations', 'beky-cache-pilot' ), 'group' => 'plugins' ],
            [ 'id' => 'has_elementor_sticky', 'label' => __( 'Elementor sticky elements', 'beky-cache-pilot' ), 'group' => 'plugins' ],
            [ 'id' => 'has_elementor_lightbox', 'label' => __( 'Elementor lightbox / media lightbox', 'beky-cache-pilot' ), 'group' => 'plugins' ],
            [ 'id' => 'has_elementor_popup', 'label' => __( 'Elementor popup template', 'beky-cache-pilot' ), 'group' => 'plugins' ],
        ];

        /**
         * @param list<array{id: string, label: string, group: string}> $items
         */
        return (array) apply_filters( 'beky_cachepilot_asset_unload_condition_catalog', $items );
    }

    /**
     * True when any listed condition matches the current request (OR logic).
     *
     * @param string[] $conditions
     */
    public function anyConditionMet( array $conditions ): bool
    {
        if ( [] === $conditions ) {
            return true;
        }

        foreach ( $conditions as $condition ) {
            if ( $this->evaluate( (string) $condition ) ) {
                return true;
            }
        }

        return false;
    }

    public function evaluate( string $condition ): bool
    {
        if ( '' === $condition ) {
            return false;
        }

        if ( 0 === strpos( $condition, 'has_elementor_widget:' ) ) {
            $widget = substr( $condition, strlen( 'has_elementor_widget:' ) );

            return $this->hasElementorWidget( $widget );
        }

        switch ( $condition ) {
            case 'is_front_page':
                return is_front_page();
            case 'is_home':
                return is_home();
            case 'is_singular':
                return is_singular();
            case 'is_page':
                return is_page();
            case 'is_single':
                return is_single();
            case 'is_archive':
                return is_archive();
            case 'is_search':
                return is_search();
            case 'is_404':
                return is_404();
            case 'has_contact_form_7':
                return $this->hasContactForm7();
            case 'is_woocommerce_context':
                return $this->isWooCommerceContext();
            case 'has_woocommerce_content':
                return $this->hasWooCommerceContent();
            case 'is_elementor_built_page':
                return $this->isElementorBuiltPage();
            case 'has_elementor_site_layout':
                return $this->hasElementorSiteLayout();
            case 'is_standard_builder_built_page':
                return $this->isStandardBuilderBuiltPage();
            case 'has_global_site_layout':
                return $this->hasGlobalSiteLayout();
            case 'has_elementor_animations':
                return $this->hasElementorAnimations();
            case 'has_elementor_sticky':
                return $this->hasElementorSticky();
            case 'has_elementor_lightbox':
                return $this->hasElementorLightbox();
            case 'has_elementor_popup':
                return $this->hasElementorPopup();
            default:
                return (bool) apply_filters( 'beky_cachepilot_asset_unload_evaluate_condition', false, $condition, $this );
        }
    }

    public function hasContactForm7(): bool
    {
        $postId = $this->resolveContentPostId();
        if ( $postId < 1 ) {
            return false;
        }

        $post = get_post( $postId );
        if ( ! $post instanceof \WP_Post || ! is_string( $post->post_content ) ) {
            return false;
        }

        if ( function_exists( 'has_shortcode' ) && has_shortcode( $post->post_content, 'contact-form-7' ) ) {
            return true;
        }

        if ( function_exists( 'has_block' ) && has_block( 'contact-form-7/contact-form-selector', $post ) ) {
            return true;
        }

        return false !== strpos( $post->post_content, 'wp:contact-form-7/' );
    }

    public function isWooCommerceContext(): bool
    {
        if ( ! function_exists( 'is_woocommerce' ) ) {
            return false;
        }

        if ( is_woocommerce() || is_cart() || is_checkout() || is_account_page() ) {
            return true;
        }

        if ( function_exists( 'is_product' ) && is_product() ) {
            return true;
        }

        return function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url();
    }

    public function hasWooCommerceContent(): bool
    {
        if ( $this->isWooCommerceContext() ) {
            return true;
        }

        $postId = $this->resolveContentPostId();
        if ( $postId < 1 ) {
            return false;
        }

        $raw = get_post_meta( $postId, '_elementor_data', true );
        if ( is_string( $raw ) && '' !== $raw ) {
            $widgetNeedles = [
                'woocommerce-',
                'product-categories',
                '"widgetType":"products"',
                '"widgetType": "products"',
                '"widgetType":"wc-',
                '"widgetType": "wc-',
                'add-to-cart',
            ];
            foreach ( $widgetNeedles as $needle ) {
                if ( false !== strpos( $raw, $needle ) ) {
                    return true;
                }
            }
        }

        $post = get_post( $postId );
        if ( ! $post instanceof \WP_Post || ! is_string( $post->post_content ) || '' === $post->post_content ) {
            return false;
        }

        if ( ! function_exists( 'has_shortcode' ) ) {
            return false;
        }

        $shortcodes = [ 'products', 'product_page', 'product_category', 'add_to_cart', 'woocommerce_cart' ];
        foreach ( $shortcodes as $shortcode ) {
            if ( has_shortcode( $post->post_content, $shortcode ) ) {
                return true;
            }
        }

        return false;
    }

    public function isElementorBuiltPage(): bool
    {
        $postId = $this->resolveContentPostId();
        if ( $postId < 1 ) {
            return false;
        }

        return $this->elementorDetector->isBuiltWithElementor( $postId )
            || $this->elementorDetector->isElementorFrontendPage( $postId );
    }

    public function hasElementorSiteLayout(): bool
    {
        return $this->elementorDetector->usesSiteWideLayout();
    }

    public function isStandardBuilderBuiltPage(): bool
    {
        return $this->standardBuilderDetector->isBuiltWithStandardBuilderForRequest();
    }

    public function hasStandardBuilderSiteLayout(): bool
    {
        if ( $this->standardBuilderDetector->usesSiteWideLayout() ) {
            return true;
        }

        return $this->isStandardBuilderBuiltPage();
    }

    public function hasGlobalSiteLayout(): bool
    {
        return $this->hasElementorSiteLayout() || $this->hasStandardBuilderSiteLayout();
    }

    public function isAnyBuilderBuiltPage(): bool
    {
        return $this->isElementorBuiltPage()
            || $this->isStandardBuilderBuiltPage();
    }

    public function hasElementorWidget( string $widgetType ): bool
    {
        if ( '' === $widgetType ) {
            return false;
        }

        $carouselWidgets = [ 'image-carousel', 'media-carousel', 'slides', 'carousel', 'nested-carousel', 'loop-carousel', 'testimonial-carousel' ];

        foreach ( $this->collectElementorDataBlobs() as $raw ) {
            if ( false !== strpos( $raw, '"widgetType":"' . $widgetType . '"' )
                || false !== strpos( $raw, '"widgetType": "' . $widgetType . '"' ) ) {
                return true;
            }

            if ( in_array( $widgetType, $carouselWidgets, true ) && $this->elementorDataHasCarouselWidgets( $raw ) ) {
                return true;
            }
        }

        return false;
    }

    public function hasElementorAnimations(): bool
    {
        foreach ( $this->collectElementorDataBlobs() as $raw ) {
            $needles = [
                '"_animation"',
                '"animation"',
                '"motion_fx_',
                '"background_motion_fx_',
                '"entrance_animation"',
                '"hover_animation"',
            ];
            foreach ( $needles as $needle ) {
                if ( false !== strpos( $raw, $needle ) ) {
                    // Empty / none values still appear; require a non-empty animation token when possible.
                    if ( preg_match( '/"(?:_animation|animation|entrance_animation|hover_animation)"\s*:\s*"(?!none|")[^"]+"/i', $raw )
                        || preg_match( '/"motion_fx_[^"]*"\s*:\s*"(?!none|")[^"]+"/i', $raw )
                        || preg_match( '/"background_motion_fx_[^"]*"\s*:\s*"(?!none|")[^"]+"/i', $raw )
                        || false !== strpos( $raw, '"motion_fx_motion_fx_scrolling":"yes"' )
                        || false !== strpos( $raw, '"motion_fx_motion_fx_mouse":"yes"' ) ) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    public function hasElementorSticky(): bool
    {
        foreach ( $this->collectElementorDataBlobs() as $raw ) {
            if ( preg_match( '/"sticky"\s*:\s*"(?!none|")[^"]+"/i', $raw )
                || false !== strpos( $raw, '"sticky":"top"' )
                || false !== strpos( $raw, '"sticky":"bottom"' )
                || false !== strpos( $raw, '"sticky_on"' ) ) {
                return true;
            }
        }

        return false;
    }

    public function hasElementorLightbox(): bool
    {
        if ( $this->hasElementorWidget( 'gallery' ) || $this->hasElementorWidget( 'image-gallery' ) ) {
            return true;
        }

        foreach ( $this->collectElementorDataBlobs() as $raw ) {
            if ( false !== strpos( $raw, '"open_lightbox":"yes"' )
                || false !== strpos( $raw, '"lightbox":"yes"' )
                || false !== strpos( $raw, '"image_lightbox":"yes"' )
                || preg_match( '/"link_to"\s*:\s*"file"/i', $raw ) ) {
                return true;
            }
        }

        return false;
    }

    public function hasElementorPopup(): bool
    {
        static $cached = null;
        if ( null !== $cached ) {
            return $cached;
        }

        if ( ! taxonomy_exists( 'elementor_library_type' ) ) {
            $cached = false;

            return false;
        }

        $term = get_term_by( 'slug', 'popup', 'elementor_library_type' );
        if ( ! $term instanceof \WP_Term || (int) $term->term_id < 1 ) {
            $cached = false;

            return false;
        }

        $objectIds = get_objects_in_term( (int) $term->term_id, 'elementor_library_type' );
        if ( is_wp_error( $objectIds ) || ! is_array( $objectIds ) || [] === $objectIds ) {
            $cached = false;

            return false;
        }

        foreach ( $objectIds as $objectId ) {
            $postId = (int) $objectId;
            if ( $postId < 1 ) {
                continue;
            }
            if ( 'publish' === get_post_status( $postId ) && 'elementor_library' === get_post_type( $postId ) ) {
                $cached = true;

                return true;
            }
        }

        $cached = false;

        return false;
    }

    /**
     * Content post + Theme Builder location documents (header/footer may contain carousels).
     *
     * @return string[]
     */
    private function collectElementorDataBlobs(): array
    {
        static $blobs = null;
        if ( null !== $blobs ) {
            return $blobs;
        }

        $ids = [];
        $postId = $this->resolveContentPostId();
        if ( $postId > 0 ) {
            $ids[] = $postId;
        }

        foreach ( $this->elementorDetector->getThemeBuilderLocationDocumentIds() as $templateId ) {
            $ids[] = (int) $templateId;
        }

        $ids = array_values( array_unique( array_filter( $ids ) ) );
        $blobs = [];

        foreach ( $ids as $id ) {
            $raw = get_post_meta( $id, '_elementor_data', true );
            if ( is_string( $raw ) && '' !== $raw ) {
                $blobs[] = $raw;
            }
        }

        return $blobs;
    }

    /**
     * Broad carousel/slider detection for Elementor widget-specific unload rules.
     */
    private function elementorDataHasCarouselWidgets( string $raw ): bool
    {
        $carouselWidgets = [
            'image-carousel',
            'media-carousel',
            'slides',
            'carousel',
            'nested-carousel',
            'loop-carousel',
            'testimonial-carousel',
            'reviews',
        ];

        foreach ( $carouselWidgets as $type ) {
            if ( false !== strpos( $raw, '"widgetType":"' . $type . '"' )
                || false !== strpos( $raw, '"widgetType": "' . $type . '"' ) ) {
                return true;
            }
        }

        return false;
    }

    private function resolveContentPostId(): int
    {
        $postId = $this->standardBuilderDetector->resolveFrontendContentPostId();
        if ( $postId > 0 ) {
            return $postId;
        }

        return (int) apply_filters( 'beky_cachepilot_asset_unload_content_post_id', 0 );
    }
}
