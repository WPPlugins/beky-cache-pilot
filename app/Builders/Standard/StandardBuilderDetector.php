<?php

namespace Beky\CachePilot\Builders\Standard;

/**
 * Safe detection for common shortcode/page builders (WP Bakery, Beaver Builder, SiteOrigin).
 */
final class StandardBuilderDetector
{
    /**
     * @var string[]
     */
    private const WP_BAKERY_DYNAMIC_SHORTCODES = [
        'vc_basic_grid',
        'vc_masonry_grid',
        'vc_media_grid',
        'vc_posts_grid',
        'vc_gitem',
    ];

    public function isWpBakeryAvailable(): bool
    {
        return defined( 'WPB_VC_VERSION' )
            || class_exists( 'Vc_Manager', false )
            || class_exists( 'WPBakeryVisualComposerAbstract', false );
    }

    public function isBeaverBuilderAvailable(): bool
    {
        return defined( 'FL_BUILDER_VERSION' ) || class_exists( 'FLBuilderModel', false );
    }

    public function isSiteOriginAvailable(): bool
    {
        return defined( 'SITEORIGIN_PANELS_VERSION' ) || class_exists( 'SiteOrigin_Panels', false );
    }

    public function isAnyAvailable(): bool
    {
        return $this->isWpBakeryAvailable()
            || $this->isBeaverBuilderAvailable()
            || $this->isSiteOriginAvailable();
    }

    public function isBuiltWithWpBakery( int $postId ): bool
    {
        if ( $postId < 1 ) {
            return false;
        }

        $filtered = apply_filters( 'beky_cachepilot_is_built_with_wp_bakery', null, $postId );
        if ( null !== $filtered ) {
            return (bool) $filtered;
        }

        $status = strtolower( (string) get_post_meta( $postId, '_wpb_vc_js_status', true ) );
        if ( in_array( $status, [ 'true', '1', 'yes' ], true ) ) {
            return true;
        }

        foreach ( [ '_wpb_shortcodes_custom_css', '_wpb_post_js' ] as $metaKey ) {
            $value = get_post_meta( $postId, $metaKey, true );
            if ( is_string( $value ) && '' !== trim( $value ) ) {
                return true;
            }
        }

        $post = get_post( $postId );
        if ( ! $post instanceof \WP_Post || ! is_string( $post->post_content ) || '' === $post->post_content ) {
            return false;
        }

        foreach ( [ '[vc_row', '[vc_column', '[vc_' ] as $needle ) {
            if ( false !== strpos( $post->post_content, $needle ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * True when rendered HTML contains WP Bakery grid widgets that load content via AJAX.
     */
    public function htmlRequiresDynamicWpBakeryDelivery( string $html ): bool
    {
        if ( '' === $html ) {
            return false;
        }

        // data-vc-public is present on nearly every WP Bakery page (frontend editor bootstrap) and is not dynamic.
        return false !== strpos( $html, 'data-vc-grid' );
    }

    public function isBuiltWithBeaverBuilder( int $postId ): bool
    {
        if ( $postId < 1 ) {
            return false;
        }

        return '1' === (string) get_post_meta( $postId, '_fl_builder_enabled', true );
    }

    public function isBuiltWithSiteOrigin( int $postId ): bool
    {
        if ( $postId < 1 ) {
            return false;
        }

        $panels = get_post_meta( $postId, 'panels_data', true );

        return is_array( $panels ) && ! empty( $panels['widgets'] );
    }

    public function isBuiltWithStandardBuilder( int $postId ): bool
    {
        return $this->isBuiltWithWpBakery( $postId )
            || $this->isBuiltWithBeaverBuilder( $postId )
            || $this->isBuiltWithSiteOrigin( $postId );
    }

    public function isWpBakeryEditorRequest(): bool
    {
        if ( ! $this->isWpBakeryAvailable() ) {
            return false;
        }

        if ( function_exists( 'vc_is_inline' ) && vc_is_inline() ) {
            return true;
        }

        if ( function_exists( 'vc_is_frontend_editor' ) && vc_is_frontend_editor() ) {
            return true;
        }

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Builder editor detection via public query args.
        if ( isset( $_GET['vc_action'] ) ) {
            $action = sanitize_key( (string) wp_unslash( $_GET['vc_action'] ) );
            if ( in_array( $action, [ 'vc_inline', 'vc_editable', 'vc_load_shortcode', 'preload' ], true ) ) {
                return true;
            }
        }

        if ( ! empty( $_GET['vc_editable'] ) ) {
            return true;
        }

        $isAdminVcAction = is_admin() && isset( $_GET['vc_action'] );
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        return $isAdminVcAction;
    }

    public function isBeaverBuilderEditorRequest(): bool
    {
        if ( ! $this->isBeaverBuilderAvailable() ) {
            return false;
        }

        try {
            if ( class_exists( 'FLBuilderModel', false ) && method_exists( 'FLBuilderModel', 'is_builder_active' ) ) {
                if ( \FLBuilderModel::is_builder_active() ) {
                    return true;
                }
            }
        } catch ( \Throwable $e ) {
            // Fall through to query-string checks.
        }

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Builder editor detection via public query args.
        if ( ! empty( $_GET['fl_builder'] ) || ! empty( $_GET['fl_builder_preview'] ) ) {
            return true;
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        return false;
    }

    public function isBuilderEditorRequest(): bool
    {
        return $this->isWpBakeryEditorRequest() || $this->isBeaverBuilderEditorRequest();
    }

    public function pageRequiresUncachedDelivery( int $postId ): bool
    {
        if ( $postId < 1 ) {
            return false;
        }

        if ( $this->isBuiltWithWpBakery( $postId ) && $this->wpBakeryPostHasDynamicWidgets( $postId ) ) {
            return true;
        }

        return (bool) apply_filters( 'beky_cachepilot_standard_builder_requires_uncached_delivery', false, $postId, $this );
    }

    public function describeBuilderForPost( int $postId ): string
    {
        $builders = [];
        if ( $this->isBuiltWithWpBakery( $postId ) ) {
            $builders[] = 'wp_bakery';
        }
        if ( $this->isBuiltWithBeaverBuilder( $postId ) ) {
            $builders[] = 'beaver_builder';
        }
        if ( $this->isBuiltWithSiteOrigin( $postId ) ) {
            $builders[] = 'siteorigin';
        }

        return implode( ',', $builders );
    }

    /**
     * Resolves the post ID for the current front-end document (singular, static front page, or WooCommerce shop).
     */
    public function resolveFrontendContentPostId(): int
    {
        if ( is_singular() ) {
            $id = (int) get_queried_object_id();

            return $id > 0 ? $id : 0;
        }

        if ( is_front_page() && ! is_home() ) {
            $id = (int) get_option( 'page_on_front' );

            return $id > 0 ? $id : 0;
        }

        if ( function_exists( 'is_shop' ) && is_shop() ) {
            $id = (int) get_option( 'woocommerce_shop_page_id' );

            return $id > 0 ? $id : 0;
        }

        return (int) apply_filters( 'beky_cachepilot_standard_builder_resolve_frontend_post_id', 0, $this );
    }

    private function wpBakeryPostHasDynamicWidgets( int $postId ): bool
    {
        $post = get_post( $postId );
        if ( ! $post instanceof \WP_Post || ! is_string( $post->post_content ) || '' === $post->post_content ) {
            return false;
        }

        foreach ( self::WP_BAKERY_DYNAMIC_SHORTCODES as $shortcode ) {
            if ( false !== strpos( $post->post_content, '[' . $shortcode ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * True when Beaver Builder Theme Builder or similar has published layout templates.
     */
    public function hasActiveBeaverThemeLayouts(): bool
    {
        if ( ! $this->isBeaverBuilderAvailable() ) {
            return false;
        }

        static $cached = null;
        if ( null !== $cached ) {
            return $cached;
        }

        foreach ( [ 'fl-theme-layout', 'fl-builder-template', 'fl-builder-layout' ] as $postType ) {
            if ( ! post_type_exists( $postType ) ) {
                continue;
            }

            $ids = get_posts(
                [
                    'post_type' => $postType,
                    'post_status' => 'publish',
                    'posts_per_page' => 1,
                    'fields' => 'ids',
                    'no_found_rows' => true,
                    'update_post_meta_cache' => false,
                    'update_post_term_cache' => false,
                ]
            );

            if ( is_array( $ids ) && [] !== $ids ) {
                $cached = true;

                return true;
            }
        }

        $cached = (bool) apply_filters( 'beky_cachepilot_beaver_builder_has_theme_layouts', false, $this );

        return $cached;
    }

    /**
     * True when WP Bakery template library or global shortcode assets may apply site-wide.
     */
    public function hasActiveWpBakeryGlobalAssets(): bool
    {
        if ( ! $this->isWpBakeryAvailable() ) {
            return false;
        }

        static $cached = null;
        if ( null !== $cached ) {
            return $cached;
        }

        foreach ( [ 'vc4_templates', 'vc_grid_item' ] as $postType ) {
            if ( ! post_type_exists( $postType ) ) {
                continue;
            }

            $ids = get_posts(
                [
                    'post_type' => $postType,
                    'post_status' => 'publish',
                    'posts_per_page' => 1,
                    'fields' => 'ids',
                    'no_found_rows' => true,
                    'update_post_meta_cache' => false,
                    'update_post_term_cache' => false,
                ]
            );

            if ( is_array( $ids ) && [] !== $ids ) {
                $cached = true;

                return true;
            }
        }

        $cached = (bool) apply_filters( 'beky_cachepilot_wp_bakery_has_global_assets', false, $this );

        return $cached;
    }

    /**
     * True when a standard builder may render shared header/footer/archive layout outside post body.
     */
    public function usesSiteWideLayout(): bool
    {
        if ( $this->hasActiveBeaverThemeLayouts() || $this->hasActiveWpBakeryGlobalAssets() ) {
            return true;
        }

        if ( $this->isSiteOriginAvailable() ) {
            $ids = get_posts(
                [
                    'post_type' => 'page',
                    'post_status' => 'publish',
                    'posts_per_page' => 1,
                    'fields' => 'ids',
                    // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One-time layout probe; limited to one post ID.
                    'meta_key' => 'panels_data',
                    'meta_compare' => 'EXISTS',
                    'no_found_rows' => true,
                ]
            );

            if ( is_array( $ids ) && [] !== $ids ) {
                return true;
            }
        }

        return (bool) apply_filters( 'beky_cachepilot_standard_builder_uses_site_wide_layout', false, $this );
    }

    public function isBuiltWithStandardBuilderForRequest(): bool
    {
        $postId = $this->resolveFrontendContentPostId();

        return $postId > 0 && $this->isBuiltWithStandardBuilder( $postId );
    }
}
