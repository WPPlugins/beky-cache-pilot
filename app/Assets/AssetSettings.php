<?php

namespace Beky\CachePilot\Assets;

defined( 'ABSPATH' ) || exit;

/**
 * Reads beky_cachepilot_settings for asset optimization toggles.
 */
class AssetSettings
{
    private const OPTION = 'beky_cachepilot_settings';

    public function get(): array
    {
        $raw = get_option( self::OPTION, [] );
        if ( ! is_array( $raw ) ) {
            $raw = [];
        }

        return array_merge( $this->defaults(), $raw );
    }

    public function defaults(): array
    {
        return [
            'safe_mode' => true,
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
            'disable_lazy_load' => false,
            'asset_unload_enabled' => true,
            'asset_unload_disabled_presets' => [],
            'asset_unload_rules' => [],
            'intelligence_enabled' => true,
            'rum_enabled' => false,
            'rum_sample_rate' => 10,
            'lab_probe_enabled' => true,
        ];
    }

    public function isSafeMode(): bool
    {
        $s = $this->get();

        return ! empty( $s['safe_mode'] );
    }

    public function isAssetsEnabled(): bool
    {
        $s = $this->get();

        return ! empty( $s['assets_enabled'] );
    }

    public function isHtmlPipelineEnabled(): bool
    {
        return $this->isAssetsEnabled() || $this->isPageCacheEnabled();
    }

    public function isCssMinifyEnabled(): bool
    {
        $s = $this->get();

        return ! empty( $s['assets_css_minify'] );
    }

    public function isJsDeferEnabled(): bool
    {
        $s = $this->get();

        return ! empty( $s['assets_js_defer'] );
    }

    public function isJsDelayedEnabled(): bool
    {
        $s = $this->get();

        return ! empty( $s['assets_js_delayed'] );
    }

    public function isDelayThirdPartyScriptsEnabled(): bool
    {
        $s = $this->get();

        if ( empty( $s['assets_delay_third_party_scripts'] ) ) {
            return false;
        }

        return $this->isAssetsEnabled() || $this->isPageCacheEnabled();
    }

    /**
     * @return string[]
     */
    public function getDelayThirdPartyPatterns(): array
    {
        $matcher = new ThirdPartyScriptMatcher( $this );

        return $matcher->getPatterns();
    }

    public function isLazyImagesEnabled(): bool
    {
        $s = $this->get();

        if ( ! empty( $s['disable_lazy_load'] ) ) {
            return false;
        }

        return ! empty( $s['assets_lazy_images'] );
    }

    public function isResponsiveImagesEnabled(): bool
    {
        $s = $this->get();

        if ( empty( $s['assets_responsive_images'] ) ) {
            return false;
        }

        return $this->isAssetsEnabled() || $this->isPageCacheEnabled();
    }

    public function isPreloadCriticalEnabled(): bool
    {
        $s = $this->get();

        return ! empty( $s['assets_preload_critical'] );
    }

    public function isLcpOptimizationEnabled(): bool
    {
        $s = $this->get();

        if ( empty( $s['assets_lcp_optimization'] ) ) {
            return false;
        }

        return $this->isAssetsEnabled() || $this->isPageCacheEnabled();
    }

    public function isFcpOptimizationEnabled(): bool
    {
        $s = $this->get();

        if ( empty( $s['assets_fcp_optimization'] ) ) {
            return false;
        }

        return $this->isAssetsEnabled() || $this->isPageCacheEnabled();
    }

    public function isFontDisplaySwapEnabled(): bool
    {
        $s = $this->get();

        if ( empty( $s['font_display_swap_enabled'] ) ) {
            return false;
        }

        return $this->isAssetsEnabled() || $this->isPageCacheEnabled();
    }

    public function isBgMediaClsReserveSpaceEnabled(): bool
    {
        $s = $this->get();

        if ( empty( $s['elementor_bg_video_cls_enabled'] ) ) {
            return false;
        }

        return $this->isAssetsEnabled() || $this->isPageCacheEnabled();
    }

    public function getBgMediaClsMinHeight(): int
    {
        $s = $this->get();
        $value = isset( $s['elementor_bg_video_cls_min_height'] )
            ? (int) $s['elementor_bg_video_cls_min_height']
            : 480;

        return max( 120, min( 2000, $value ) );
    }

    public function usesBgMediaClsAspectRatio(): bool
    {
        $s = $this->get();

        return ! isset( $s['elementor_bg_video_cls_use_aspect_ratio'] )
            || ! empty( $s['elementor_bg_video_cls_use_aspect_ratio'] );
    }

    public function getBgMediaClsAspectRatio(): string
    {
        return '16 / 9';
    }

    /** @deprecated Use isBgMediaClsReserveSpaceEnabled() */
    public function isElementorBgVideoClsEnabled(): bool
    {
        return $this->isBgMediaClsReserveSpaceEnabled();
    }

    /** @deprecated Use getBgMediaClsMinHeight() */
    public function getElementorBgVideoClsMinHeight(): int
    {
        return $this->getBgMediaClsMinHeight();
    }

    /** @deprecated Use usesBgMediaClsAspectRatio() */
    public function usesElementorBgVideoClsAspectRatio(): bool
    {
        return $this->usesBgMediaClsAspectRatio();
    }

    /** @deprecated Use getBgMediaClsAspectRatio() */
    public function getElementorBgVideoClsAspectRatio(): string
    {
        return $this->getBgMediaClsAspectRatio();
    }

    public function isResourceHintsEnabled(): bool
    {
        $s = $this->get();

        if ( empty( $s['assets_resource_hints'] ) ) {
            return false;
        }

        return $this->isAssetsEnabled() || $this->isPageCacheEnabled();
    }

    public function isTtfbLinkPreloadEnabled(): bool
    {
        $s = $this->get();

        if ( empty( $s['assets_ttfb_link_preload'] ) ) {
            return false;
        }

        return $this->isLcpOptimizationEnabled();
    }

    public function isAssetUnloadEnabled(): bool
    {
        $s = $this->get();

        return ! empty( $s['asset_unload_enabled'] );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getAssetUnloadRules(): array
    {
        $s = $this->get();
        $rules = isset( $s['asset_unload_rules'] ) && is_array( $s['asset_unload_rules'] ) ? $s['asset_unload_rules'] : [];

        return array_values( array_filter( $rules, 'is_array' ) );
    }

    /**
     * @return string[]
     */
    public function getDisabledAssetUnloadPresets(): array
    {
        $s = $this->get();
        $disabled = isset( $s['asset_unload_disabled_presets'] ) && is_array( $s['asset_unload_disabled_presets'] )
            ? $s['asset_unload_disabled_presets']
            : [];

        return array_values( array_unique( array_map( 'strval', $disabled ) ) );
    }

    public function isIntelligenceEnabled(): bool
    {
        $s = $this->get();

        return ! isset( $s['intelligence_enabled'] ) || ! empty( $s['intelligence_enabled'] );
    }

    public function isRumEnabled(): bool
    {
        $s = $this->get();

        return ! empty( $s['rum_enabled'] ) && $this->isIntelligenceEnabled();
    }

    public function getRumSampleRate(): int
    {
        $s = $this->get();
        $rate = isset( $s['rum_sample_rate'] ) ? (int) $s['rum_sample_rate'] : 10;

        return max( 1, min( 100, $rate ) );
    }

    public function isLabProbeEnabled(): bool
    {
        $s = $this->get();

        if ( isset( $s['lab_probe_enabled'] ) && empty( $s['lab_probe_enabled'] ) ) {
            return false;
        }

        return $this->isIntelligenceEnabled();
    }

    private function isPageCacheEnabled(): bool
    {
        $s = get_option( self::OPTION, [] );

        return is_array( $s ) && ! empty( $s['full_page_cache_enabled'] );
    }
}
