<?php

namespace Beky\CachePilot\Admin;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Cache\External\ExternalCacheSettings;
use Beky\CachePilot\Contracts\SettingsSanitizerInterface;

/**
 * Single source of truth for settings shape and sanitization.
 */
final class SettingsSanitizer implements SettingsSanitizerInterface
{
    private const OPTION_KEY = 'beky_cachepilot_settings';

    /**
     * @return array<string, mixed>
     */
    public function defaults(): array
    {
        return [
            'safe_mode' => true,
            'disable_lazy_load' => false,
            'full_page_cache_enabled' => false,
            'full_page_cache_lifetime' => HOUR_IN_SECONDS,
            'full_page_cache_warming_enabled' => true,
            'full_page_cache_warm_on_publish' => true,
            'full_page_cache_serve_logged_in' => false,
            'full_page_cache_excluded_query_vars' => 'replytocom,preview,rest_route,_wpnonce,s,orderby,add-to-cart,vc_action,vc_editable,vc_inline,vc_post_id,fl_builder,fl_builder_id,fl_builder_preview',
            'static_asset_cache_enabled' => false,
            'static_asset_cache_mirror_external' => true,
            'static_asset_cache_browser_headers' => true,
            'static_asset_cache_lifetime' => 31536000,
            'static_asset_cache_max_file_bytes' => 2097152,
            'static_asset_cache_exclude_hosts' => '',
            'external_purge_host_enabled' => true,
            'external_purge_opcache' => false,
            'nginx_cache_mode' => 'off',
            'nginx_cache_path' => '',
            'cloudflare_enabled' => false,
            'cloudflare_zone_id' => '',
            'asset_version_by_mtime' => true,
            'asset_change_watch' => true,
            'early_serve_enabled' => true,
            'page_cache_gzip' => true,
            'cache_status_header' => true,
            'purge_related_urls' => true,
            'preload_sitemap_enabled' => true,
            'preload_sitemap_url' => '',
            'instant_navigation' => 'prefetch',
            'db_cleanup_schedule' => 'off',
            'db_cleanup_keep_revisions' => 5,
            'cdn_enabled' => false,
            'cdn_url' => '',
            'cdn_include_dirs' => 'wp-content,wp-includes',
            'cdn_exclude' => '',
            'assets_enabled' => false,
            'assets_css_minify' => true,
            'assets_js_defer' => true,
            'assets_js_delayed' => false,
            'assets_delay_third_party_scripts' => false,
            'assets_delay_third_party_patterns' => "google-analytics\ngoogletagmanager\ngoogle-analytics.com\ngoogletagmanager.com\nfacebook.net\nconnect.facebook.net\nhotjar\nstatic.hotjar.com\nhubspot\njs.hs-scripts.com\nclarity.ms",
            'assets_lazy_images' => true,
            'assets_responsive_images' => false,
            'assets_preload_critical' => true,
            'assets_lcp_optimization' => true,
            'assets_fcp_optimization' => true,
            'font_display_swap_enabled' => true,
            'elementor_bg_video_cls_enabled' => false,
            'elementor_bg_video_cls_min_height' => 480,
            'elementor_bg_video_cls_use_aspect_ratio' => true,
            'assets_resource_hints' => true,
            'assets_ttfb_link_preload' => true,
            'preload_enabled' => false,
            'asset_unload_enabled' => true,
            'asset_unload_disabled_presets' => [],
            'asset_unload_rules' => [],
            'intelligence_enabled' => true,
            'rum_enabled' => false,
            'rum_sample_rate' => 10,
            'lab_probe_enabled' => true,
        ];
    }

    /**
     * @inheritdoc
     */
    public function sanitize( array $settings ): array
    {
        $defaults = $this->defaults();

        return [
            'safe_mode' => isset( $settings['safe_mode'] ) ? (bool) $settings['safe_mode'] : $defaults['safe_mode'],
            'disable_lazy_load' => isset( $settings['disable_lazy_load'] ) ? (bool) $settings['disable_lazy_load'] : $defaults['disable_lazy_load'],
            'full_page_cache_enabled' => isset( $settings['full_page_cache_enabled'] ) ? (bool) $settings['full_page_cache_enabled'] : $defaults['full_page_cache_enabled'],
            'full_page_cache_lifetime' => isset( $settings['full_page_cache_lifetime'] ) ? max( 60, absint( $settings['full_page_cache_lifetime'] ) ) : $defaults['full_page_cache_lifetime'],
            'full_page_cache_warming_enabled' => isset( $settings['full_page_cache_warming_enabled'] )
                ? (bool) $settings['full_page_cache_warming_enabled']
                : $defaults['full_page_cache_warming_enabled'],
            'full_page_cache_warm_on_publish' => isset( $settings['full_page_cache_warm_on_publish'] )
                ? (bool) $settings['full_page_cache_warm_on_publish']
                : $defaults['full_page_cache_warm_on_publish'],
            'full_page_cache_serve_logged_in' => isset( $settings['full_page_cache_serve_logged_in'] )
                ? (bool) $settings['full_page_cache_serve_logged_in']
                : $defaults['full_page_cache_serve_logged_in'],
            'full_page_cache_excluded_query_vars' => isset( $settings['full_page_cache_excluded_query_vars'] )
                ? sanitize_text_field( (string) $settings['full_page_cache_excluded_query_vars'] )
                : (string) $defaults['full_page_cache_excluded_query_vars'],
            'static_asset_cache_enabled' => isset( $settings['static_asset_cache_enabled'] )
                ? (bool) $settings['static_asset_cache_enabled']
                : $defaults['static_asset_cache_enabled'],
            'static_asset_cache_mirror_external' => isset( $settings['static_asset_cache_mirror_external'] )
                ? (bool) $settings['static_asset_cache_mirror_external']
                : $defaults['static_asset_cache_mirror_external'],
            'static_asset_cache_browser_headers' => isset( $settings['static_asset_cache_browser_headers'] )
                ? (bool) $settings['static_asset_cache_browser_headers']
                : $defaults['static_asset_cache_browser_headers'],
            'static_asset_cache_lifetime' => isset( $settings['static_asset_cache_lifetime'] )
                ? max( 60, absint( $settings['static_asset_cache_lifetime'] ) )
                : $defaults['static_asset_cache_lifetime'],
            'static_asset_cache_max_file_bytes' => isset( $settings['static_asset_cache_max_file_bytes'] )
                ? max( 1024, absint( $settings['static_asset_cache_max_file_bytes'] ) )
                : $defaults['static_asset_cache_max_file_bytes'],
            'static_asset_cache_exclude_hosts' => isset( $settings['static_asset_cache_exclude_hosts'] )
                ? sanitize_text_field( (string) $settings['static_asset_cache_exclude_hosts'] )
                : (string) $defaults['static_asset_cache_exclude_hosts'],
            'external_purge_host_enabled' => isset( $settings['external_purge_host_enabled'] )
                ? (bool) $settings['external_purge_host_enabled']
                : $defaults['external_purge_host_enabled'],
            'external_purge_opcache' => isset( $settings['external_purge_opcache'] )
                ? (bool) $settings['external_purge_opcache']
                : $defaults['external_purge_opcache'],
            'nginx_cache_mode' => isset( $settings['nginx_cache_mode'] ) && in_array( $settings['nginx_cache_mode'], ExternalCacheSettings::NGINX_MODES, true )
                ? (string) $settings['nginx_cache_mode']
                : $defaults['nginx_cache_mode'],
            'nginx_cache_path' => isset( $settings['nginx_cache_path'] )
                ? $this->sanitizeAbsolutePath( (string) $settings['nginx_cache_path'] )
                : $defaults['nginx_cache_path'],
            'cloudflare_enabled' => isset( $settings['cloudflare_enabled'] )
                ? (bool) $settings['cloudflare_enabled']
                : $defaults['cloudflare_enabled'],
            'cloudflare_zone_id' => isset( $settings['cloudflare_zone_id'] )
                ? ExternalCacheSettings::sanitizeZoneId( (string) $settings['cloudflare_zone_id'] )
                : $defaults['cloudflare_zone_id'],
            'asset_version_by_mtime' => isset( $settings['asset_version_by_mtime'] )
                ? (bool) $settings['asset_version_by_mtime']
                : $defaults['asset_version_by_mtime'],
            'asset_change_watch' => isset( $settings['asset_change_watch'] )
                ? (bool) $settings['asset_change_watch']
                : $defaults['asset_change_watch'],
            'early_serve_enabled' => $this->bool( $settings, 'early_serve_enabled', $defaults ),
            'page_cache_gzip' => $this->bool( $settings, 'page_cache_gzip', $defaults ),
            'cache_status_header' => $this->bool( $settings, 'cache_status_header', $defaults ),
            'purge_related_urls' => $this->bool( $settings, 'purge_related_urls', $defaults ),
            'preload_sitemap_enabled' => $this->bool( $settings, 'preload_sitemap_enabled', $defaults ),
            'preload_sitemap_url' => isset( $settings['preload_sitemap_url'] ) ? esc_url_raw( trim( (string) $settings['preload_sitemap_url'] ) ) : $defaults['preload_sitemap_url'],
            'instant_navigation' => isset( $settings['instant_navigation'] ) && in_array( $settings['instant_navigation'], self::INSTANT_NAVIGATION_MODES, true )
                ? (string) $settings['instant_navigation']
                : $defaults['instant_navigation'],
            'db_cleanup_schedule' => isset( $settings['db_cleanup_schedule'] ) && in_array( $settings['db_cleanup_schedule'], [ 'off', 'weekly', 'monthly' ], true )
                ? (string) $settings['db_cleanup_schedule']
                : $defaults['db_cleanup_schedule'],
            'db_cleanup_keep_revisions' => isset( $settings['db_cleanup_keep_revisions'] )
                ? max( 0, min( 100, absint( $settings['db_cleanup_keep_revisions'] ) ) )
                : $defaults['db_cleanup_keep_revisions'],
            'cdn_enabled' => $this->bool( $settings, 'cdn_enabled', $defaults ),
            'cdn_url' => isset( $settings['cdn_url'] ) ? $this->sanitizeCdnUrl( (string) $settings['cdn_url'] ) : $defaults['cdn_url'],
            'cdn_include_dirs' => isset( $settings['cdn_include_dirs'] ) ? $this->sanitizeCsv( (string) $settings['cdn_include_dirs'] ) : $defaults['cdn_include_dirs'],
            'cdn_exclude' => isset( $settings['cdn_exclude'] ) ? sanitize_textarea_field( (string) $settings['cdn_exclude'] ) : $defaults['cdn_exclude'],
            'assets_enabled' => isset( $settings['assets_enabled'] ) ? (bool) $settings['assets_enabled'] : $defaults['assets_enabled'],
            'assets_css_minify' => isset( $settings['assets_css_minify'] ) ? (bool) $settings['assets_css_minify'] : $defaults['assets_css_minify'],
            'assets_js_defer' => isset( $settings['assets_js_defer'] ) ? (bool) $settings['assets_js_defer'] : $defaults['assets_js_defer'],
            'assets_js_delayed' => isset( $settings['assets_js_delayed'] ) ? (bool) $settings['assets_js_delayed'] : $defaults['assets_js_delayed'],
            'assets_delay_third_party_scripts' => isset( $settings['assets_delay_third_party_scripts'] ) ? (bool) $settings['assets_delay_third_party_scripts'] : $defaults['assets_delay_third_party_scripts'],
            'assets_delay_third_party_patterns' => isset( $settings['assets_delay_third_party_patterns'] )
                ? sanitize_textarea_field( (string) $settings['assets_delay_third_party_patterns'] )
                : (string) $defaults['assets_delay_third_party_patterns'],
            'assets_lazy_images' => isset( $settings['assets_lazy_images'] ) ? (bool) $settings['assets_lazy_images'] : $defaults['assets_lazy_images'],
            'assets_responsive_images' => isset( $settings['assets_responsive_images'] ) ? (bool) $settings['assets_responsive_images'] : $defaults['assets_responsive_images'],
            'assets_preload_critical' => isset( $settings['assets_preload_critical'] ) ? (bool) $settings['assets_preload_critical'] : $defaults['assets_preload_critical'],
            'assets_lcp_optimization' => isset( $settings['assets_lcp_optimization'] ) ? (bool) $settings['assets_lcp_optimization'] : $defaults['assets_lcp_optimization'],
            'assets_fcp_optimization' => isset( $settings['assets_fcp_optimization'] ) ? (bool) $settings['assets_fcp_optimization'] : $defaults['assets_fcp_optimization'],
            'font_display_swap_enabled' => isset( $settings['font_display_swap_enabled'] )
                ? (bool) $settings['font_display_swap_enabled']
                : $defaults['font_display_swap_enabled'],
            'elementor_bg_video_cls_enabled' => isset( $settings['elementor_bg_video_cls_enabled'] )
                ? (bool) $settings['elementor_bg_video_cls_enabled']
                : $defaults['elementor_bg_video_cls_enabled'],
            'elementor_bg_video_cls_min_height' => isset( $settings['elementor_bg_video_cls_min_height'] )
                ? max( 120, min( 2000, absint( $settings['elementor_bg_video_cls_min_height'] ) ) )
                : $defaults['elementor_bg_video_cls_min_height'],
            'elementor_bg_video_cls_use_aspect_ratio' => isset( $settings['elementor_bg_video_cls_use_aspect_ratio'] )
                ? (bool) $settings['elementor_bg_video_cls_use_aspect_ratio']
                : $defaults['elementor_bg_video_cls_use_aspect_ratio'],
            'assets_resource_hints' => isset( $settings['assets_resource_hints'] ) ? (bool) $settings['assets_resource_hints'] : $defaults['assets_resource_hints'],
            'assets_ttfb_link_preload' => isset( $settings['assets_ttfb_link_preload'] ) ? (bool) $settings['assets_ttfb_link_preload'] : $defaults['assets_ttfb_link_preload'],
            'preload_enabled' => isset( $settings['preload_enabled'] ) ? (bool) $settings['preload_enabled'] : $defaults['preload_enabled'],
            'asset_unload_enabled' => isset( $settings['asset_unload_enabled'] ) ? (bool) $settings['asset_unload_enabled'] : $defaults['asset_unload_enabled'],
            'asset_unload_disabled_presets' => $this->sanitizeStringList( $settings['asset_unload_disabled_presets'] ?? [], $defaults['asset_unload_disabled_presets'] ),
            'asset_unload_rules' => $this->sanitizeAssetUnloadRules( $settings['asset_unload_rules'] ?? [] ),
            'intelligence_enabled' => isset( $settings['intelligence_enabled'] )
                ? (bool) $settings['intelligence_enabled']
                : $defaults['intelligence_enabled'],
            'rum_enabled' => isset( $settings['rum_enabled'] ) ? (bool) $settings['rum_enabled'] : $defaults['rum_enabled'],
            'rum_sample_rate' => isset( $settings['rum_sample_rate'] )
                ? max( 1, min( 100, absint( $settings['rum_sample_rate'] ) ) )
                : $defaults['rum_sample_rate'],
            'lab_probe_enabled' => isset( $settings['lab_probe_enabled'] )
                ? (bool) $settings['lab_probe_enabled']
                : $defaults['lab_probe_enabled'],
        ];
    }

    public const INSTANT_NAVIGATION_MODES = [ 'off', 'default', 'prefetch', 'prerender' ];

    /**
     * @param array<string, mixed> $settings
     * @param array<string, mixed> $defaults
     */
    private function bool( array $settings, string $key, array $defaults ): bool
    {
        return isset( $settings[ $key ] ) ? (bool) $settings[ $key ] : (bool) $defaults[ $key ];
    }

    /**
     * A CDN origin: https://cdn.example.com or //cdn.example.com/path, no query.
     */
    private function sanitizeCdnUrl( string $url ): string
    {
        $url = trim( $url );
        if ( '' === $url ) {
            return '';
        }
        if ( 0 === strpos( $url, '//' ) ) {
            $url = 'https:' . $url;
        } elseif ( ! preg_match( '#^https?://#i', $url ) ) {
            $url = 'https://' . $url;
        }
        $parts = wp_parse_url( $url );
        if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
            return '';
        }

        $clean = strtolower( (string) $parts['scheme'] ) . '://' . strtolower( (string) $parts['host'] )
            . ( isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '' )
            . ( isset( $parts['path'] ) ? untrailingslashit( (string) $parts['path'] ) : '' );

        return esc_url_raw( $clean );
    }

    private function sanitizeCsv( string $value ): string
    {
        $items = array_filter( array_map( static function ( $item ) {
            return trim( preg_replace( '#[^A-Za-z0-9_\-./]#', '', (string) $item ), '/' );
        }, explode( ',', $value ) ) );

        return implode( ',', array_unique( $items ) );
    }

    private function sanitizeAbsolutePath( string $path ): string
    {
        $path = trim( sanitize_text_field( $path ) );
        if ( '' === $path || false !== strpos( $path, '..' ) || false !== strpos( $path, '://' ) ) {
            return '';
        }

        // Absolute POSIX path, or a Windows drive path.
        if ( '/' !== $path[0] && 1 !== preg_match( '#^[a-zA-Z]:[\\/]#', $path ) ) {
            return '';
        }

        return untrailingslashit( wp_normalize_path( $path ) );
    }

    /**
     * @param mixed $raw
     * @param mixed $default
     * @return string[]
     */
    private function sanitizeStringList( $raw, $default ): array
    {
        if ( ! is_array( $raw ) ) {
            $raw = is_array( $default ) ? $default : [];
        }

        return array_values( array_unique( array_filter( array_map( 'sanitize_key', $raw ) ) ) );
    }

    /**
     * @param mixed $raw
     * @return list<array<string, mixed>>
     */
    private function sanitizeAssetUnloadRules( $raw ): array
    {
        if ( ! is_array( $raw ) ) {
            return [];
        }

        $out = [];
        foreach ( $raw as $rule ) {
            if ( ! is_array( $rule ) ) {
                continue;
            }

            $mode = isset( $rule['mode'] ) && 'include' === $rule['mode'] ? 'include' : 'exclude';
            $assetTypes = isset( $rule['asset_types'] ) && is_array( $rule['asset_types'] ) ? $rule['asset_types'] : [ 'style', 'script' ];
            $assetTypes = array_values(
                array_intersect(
                    array_map( 'strval', $assetTypes ),
                    [ 'style', 'script', 'both' ]
                )
            );
            if ( [] === $assetTypes ) {
                $assetTypes = [ 'style', 'script' ];
            }

            $out[] = [
                'id' => sanitize_key( (string) ( $rule['id'] ?? uniqid( 'rule_', true ) ) ),
                'enabled' => ! empty( $rule['enabled'] ),
                'label' => sanitize_text_field( (string) ( $rule['label'] ?? '' ) ),
                'mode' => $mode,
                'asset_types' => $assetTypes,
                'handles' => array_values( array_filter( array_map( 'sanitize_key', (array) ( $rule['handles'] ?? [] ) ) ) ),
                'handle_patterns' => array_values(
                    array_filter(
                        array_map(
                            static function ( $pattern ) {
                                return sanitize_text_field( (string) $pattern );
                            },
                            (array) ( $rule['handle_patterns'] ?? [] )
                        )
                    )
                ),
                'conditions' => array_values( array_filter( array_map( 'sanitize_key', (array) ( $rule['conditions'] ?? [] ) ) ) ),
            ];
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    public function getStored(): array
    {
        $stored = get_option( self::OPTION_KEY, [] );

        return $this->sanitize( is_array( $stored ) ? $stored : [] );
    }
}
