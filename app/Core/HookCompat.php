<?php

namespace Beky\CachePilot\Core;

defined( 'ABSPATH' ) || exit;
final class HookCompat
{
    /** @var array<int, true> spl_object_id of the alias closures registered here. */
    private static array $aliasIds = [];

    /**
     * Whether code other than these legacy aliases is attached to a plugin hook
     * (directly, or through its legacy renderpress_* name).
     */
    public static function hasRealCallbacks( string $hook, bool $ignorePluginOwn = false ): bool
    {
        global $wp_filter;

        $legacy = LegacyBridge::hookPrefix() . substr( $hook, strlen( 'beky_cachepilot_' ) );
        if ( 0 === strpos( $hook, 'beky_cachepilot_' ) && has_filter( $legacy ) ) {
            return true;
        }

        if ( ! isset( $wp_filter[ $hook ] ) || ! is_object( $wp_filter[ $hook ] ) ) {
            return false;
        }

        foreach ( (array) $wp_filter[ $hook ]->callbacks as $callbacks ) {
            foreach ( (array) $callbacks as $callback ) {
                $fn = $callback['function'] ?? null;
                if ( $fn instanceof \Closure && isset( self::$aliasIds[ spl_object_id( $fn ) ] ) ) {
                    continue;
                }
                if ( $ignorePluginOwn && self::isPluginCallback( $fn ) ) {
                    continue;
                }

                return true;
            }
        }

        return false;
    }

    /**
     * Whether a callback belongs to this plugin (a Beky\\CachePilot class or a closure
     * defined in one).
     *
     * @param mixed $fn
     */
    private static function isPluginCallback( $fn ): bool
    {
        $class = null;
        if ( is_array( $fn ) && isset( $fn[0] ) ) {
            $class = is_object( $fn[0] ) ? get_class( $fn[0] ) : (string) $fn[0];
        } elseif ( is_string( $fn ) && false !== strpos( $fn, '::' ) ) {
            $class = strstr( $fn, '::', true );
        } elseif ( $fn instanceof \Closure ) {
            $scope = ( new \ReflectionFunction( $fn ) )->getClosureScopeClass();
            $class = null !== $scope ? $scope->getName() : null;
        }

        return is_string( $class ) && 0 === strpos( ltrim( $class, '\\' ), 'Beky\\CachePilot\\' );
    }

    public static function register(): void
    {
        foreach ( self::hook_suffixes() as $suffix ) {
            self::alias_hook( 'beky_cachepilot_' . $suffix );
        }
    }

    private static function alias_hook( string $current ): void
    {
        $legacy = LegacyBridge::hookPrefix() . substr( $current, strlen( 'beky_cachepilot_' ) );

        $filter = /*
             * $value defaults to null: WP-Cron fires scheduled hooks via
             * do_action_ref_array( $hook, [] ), which passes zero arguments.
             */
            static function ( $value = null, ...$args ) use ( $legacy ) {
                if ( ! has_filter( $legacy ) ) {
                    return $value;
                }

                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Legacy renderpress_* hook alias.
                return apply_filters( $legacy, $value, ...$args );
            };
        self::$aliasIds[ spl_object_id( $filter ) ] = true;
        add_filter( $current, $filter, 10, 99 );

        $action = static function ( $value = null, ...$args ) use ( $legacy ) {
                /**
                 * This hook is also invoked during {@see apply_filters()} passes.
                 * Always return the incoming value so filter chains keep their result.
                 */
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Legacy renderpress_* hook alias.
                do_action( $legacy, $value, ...$args );

                return $value;
            };
        self::$aliasIds[ spl_object_id( $action ) ] = true;
        add_action( $current, $action, 10, 99 );
    }

    /**
     * @return string[]
     */
    private static function hook_suffixes(): array
    {
        return [
            'asset_inventory_bootstrapped',
            'asset_pipeline_html',
            'asset_unload_active_rules',
            'asset_unload_applied',
            'asset_unload_builder_handle',
            'asset_unload_builder_handle_needles',
            'asset_unload_builtin_presets',
            'asset_unload_condition_catalog',
            'asset_unload_content_post_id',
            'asset_unload_evaluate_condition',
            'asset_unload_for_administrator',
            'asset_unload_handle_matches_rule',
            'asset_unload_is_critical_builder_handle',
            'asset_unload_keep_theme_builder_handle',
            'asset_unload_protected_handles',
            'asset_unload_safe_mode_protect_wp_handle',
            'asset_unload_shared_layout_route',
            'asset_unload_theme_handle',
            'assets_allow_defer_elementor_script',
            'assets_can_defer_script',
            'assets_css_minify',
            'assets_css_minify_in_safe_mode',
            'assets_delay_third_party_patterns',
            'assets_delay_third_party_scripts',
            'assets_delayed_script_handles',
            'assets_enabled',
            'assets_fcp_optimization',
            'assets_js_delayed',
            'assets_lazy_images',
            'assets_lcp_optimization',
            'assets_protected_script_handles',
            'assets_resource_hints',
            'assets_responsive_images',
            'assets_safe_mode_protect_wp_script',
            'assets_skip_css_minify_block',
            'assets_skip_lazy_img',
            'assets_ttfb_link_preload',
            'audit_fetch_candidates',
            'audit_loopback_origins',
            'beaver_builder_has_theme_layouts',
            'builder_registry_snapshot',
            'cache',
            'cache_warm_post_types',
            'cache_warm_scheduled_limit',
            'cache_warm_skip_url',
            'cache_warm_sslverify',
            'cache_warm_urls',
            'clear_cache',
            'critical_preload_allow_elementor',
            'critical_preload_links',
            'critical_preload_printed',
            'dashboard_payload',
            'delay_third_party_matches',
            'delay_third_party_patterns',
            'delay_third_party_protected_handles',
            'elementor_after_dynamic_scan',
            'elementor_critical_script_prefixes',
            'cls_layout_css',
            'cls_layout_detectors',
            'cls_layout_generators',
            'cls_layout_handlers',
            'cls_layout_stability_enabled',
            'elementor_bg_video_cls_css',
            'elementor_bg_video_cls_enabled',
            'elementor_bg_video_cls_min_height',
            'intelligence_enabled',
            'intelligence_probe_bypass',
            'layout_shift_classification',
            'plugin_attribution',
            'register_optimization_modules',
            'elementor_bg_video_cls_use_aspect_ratio',
            'elementor_dynamic_scan_result',
            'elementor_dynamic_widget_map',
            'elementor_extra_critical_handles',
            'elementor_fragment_cache_init',
            'elementor_fragment_zones',
            'elementor_has_theme_builder_templates',
            'elementor_is_critical_script_handle',
            'elementor_is_runtime_context',
            'elementor_layer_registered',
            'elementor_page_requires_uncached_delivery',
            'elementor_register_fragment_candidates',
            'elementor_resolve_frontend_post_id',
            'elementor_should_fragment_cache',
            'elementor_should_run_optimizer',
            'emit_cache_debug_headers',
            'fcp_defer_css_in_safe_mode',
            'fcp_defer_head_script',
            'fcp_defer_stylesheet',
            'fcp_optimized_html',
            'fcp_preload_stylesheet',
            'font_display_swap_enabled',
            'full_page_cache_allow_logged_in',
            'full_page_cache_bypass',
            'full_page_cache_enabled',
            'full_page_cache_has_essential_styles',
            'full_page_cache_honor_donotcachepage',
            'full_page_cache_html_before_store',
            'full_page_cache_html_for_logged_in_viewer',
            'full_page_cache_ignored_query_keys',
            'full_page_cache_key_material',
            'full_page_cache_lifetime',
            'full_page_cache_request_uri_normalized',
            'full_page_cache_should_store',
            'full_page_cache_skip_hit_when_logged_in',
            'https_local_sslverify',
            'inject_admin_bar_on_cache_hit',
            'is_built_with_wp_bakery',
            'lcp_detection_context',
            'lcp_hero_candidate',
            'lcp_hero_candidates',
            'lcp_img_candidates',
            'lcp_optimized_html',
            'lcp_preload_url',
            'lcp_skip_image',
            'optimize_html_for_web_vitals',
            'output_html',
            'page_cache_debug_is_frontend_request',
            'page_cache_expiration_cleanup',
            'page_cache_storage_root',
            'page_cache_warm',
            'page_capture_strategy',
            'performance_audit_recommendations',
            'performance_audit_report',
            'preload_enabled',
            'preserve_elementor_dynamic_css',
            'preserve_elementor_inline_scripts',
            'resolve_cache_context_post_id',
            'resource_hints',
            'responsive_images_default_rendered_width',
            'responsive_images_device_pixel_ratio',
            'responsive_images_full_width_estimate',
            'responsive_images_skip_data_no_lazy',
            'responsive_images_skip_tag',
            'safe_mode',
            'section_cache',
            'section_compatibility',
            'section_optimization',
            'section_preload',
            'send_link_preload_header',
            'static_asset_cache_should_mirror',
            'static_asset_cache_skip_htaccess',
            'static_asset_cache_storage_root',
            'settings',
            'settings_group',
            'should_delay_third_party_scripts',
            'should_optimize',
            'should_unload_assets',
            'standard_builder_layer_registered',
            'standard_builder_requires_uncached_delivery',
            'standard_builder_resolve_frontend_post_id',
            'standard_builder_uses_site_wide_layout',
            'wp_bakery_has_global_assets',
        ];
    }
}
