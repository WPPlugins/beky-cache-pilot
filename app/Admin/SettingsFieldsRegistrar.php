<?php

namespace Beky\CachePilot\Admin;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Contracts\SettingsSanitizerInterface;

/**
 * Registers settings sections and fields for the WordPress Settings API.
 */
final class SettingsFieldsRegistrar
{
    private SettingsSanitizerInterface $sanitizer;

    public function __construct( SettingsSanitizerInterface $sanitizer )
    {
        $this->sanitizer = $sanitizer;
    }

    public function register(): void
    {
        $this->registerCache();
        $this->registerOptimization();
        $this->registerPreload();
        $this->registerCompatibility();
    }

    private function registerCache(): void
    {
        $page = AdminMenu::SLUG_CACHE;

        add_settings_section(
            'beky_cachepilot_section_cache',
            __( 'Full page cache', 'beky-cache-pilot' ),
            [ $this, 'renderSectionIntroCache' ],
            $page
        );

        add_settings_field(
            'beky_cachepilot_full_page_cache_enabled',
            __( 'Enable cache', 'beky-cache-pilot' ),
            [ $this, 'fieldCheckbox' ],
            $page,
            'beky_cachepilot_section_cache',
            [
                'key' => 'full_page_cache_enabled',
                'label' => __( 'Serve static HTML for eligible front-end requests.', 'beky-cache-pilot' ),
            ]
        );

        add_settings_field(
            'beky_cachepilot_full_page_cache_lifetime',
            __( 'Cache lifespan (seconds)', 'beky-cache-pilot' ),
            [ $this, 'fieldNumber' ],
            $page,
            'beky_cachepilot_section_cache',
            [
                'key' => 'full_page_cache_lifetime',
                'min' => 60,
                'step' => 60,
            ]
        );
    }

    private function registerOptimization(): void
    {
        $page = AdminMenu::SLUG_OPTIMIZATION;

        add_settings_section(
            'beky_cachepilot_section_optimization',
            __( 'Asset optimization', 'beky-cache-pilot' ),
            [ $this, 'renderSectionIntroOptimization' ],
            $page
        );

        add_settings_field(
            'beky_cachepilot_assets_enabled',
            __( 'Enable optimizations', 'beky-cache-pilot' ),
            [ $this, 'fieldCheckbox' ],
            $page,
            'beky_cachepilot_section_optimization',
            [
                'key' => 'assets_enabled',
                'label' => __( 'Master switch for Beky Cache Pilot asset pipeline.', 'beky-cache-pilot' ),
            ]
        );

        add_settings_field(
            'beky_cachepilot_assets_js_delayed',
            __( 'Enable JS delay', 'beky-cache-pilot' ),
            [ $this, 'fieldCheckbox' ],
            $page,
            'beky_cachepilot_section_optimization',
            [
                'key' => 'assets_js_delayed',
                'label' => __( 'Delay non-critical scripts until after first paint where supported.', 'beky-cache-pilot' ),
            ]
        );

        add_settings_field(
            'beky_cachepilot_assets_delay_third_party_scripts',
            __( 'Delay third-party scripts', 'beky-cache-pilot' ),
            [ $this, 'fieldCheckbox' ],
            $page,
            'beky_cachepilot_section_optimization',
            [
                'key' => 'assets_delay_third_party_scripts',
                'label' => __( 'Delay matching scripts until the first user interaction.', 'beky-cache-pilot' ),
            ]
        );

        add_settings_field(
            'beky_cachepilot_assets_delay_third_party_patterns',
            __( 'Third-party script patterns', 'beky-cache-pilot' ),
            [ $this, 'fieldTextarea' ],
            $page,
            'beky_cachepilot_section_optimization',
            [
                'key' => 'assets_delay_third_party_patterns',
                'label' => __( 'Additional script handles or URL substrings (optional). All other-domain scripts are delayed automatically.', 'beky-cache-pilot' ),
            ]
        );

        add_settings_field(
            'beky_cachepilot_assets_css_minify',
            __( 'Enable CSS minify', 'beky-cache-pilot' ),
            [ $this, 'fieldCheckbox' ],
            $page,
            'beky_cachepilot_section_optimization',
            [
                'key' => 'assets_css_minify',
                'label' => __( 'Minify stylesheets handled by Beky Cache Pilot.', 'beky-cache-pilot' ),
            ]
        );

        add_settings_field(
            'beky_cachepilot_assets_lazy_images',
            __( 'Enable lazy load', 'beky-cache-pilot' ),
            [ $this, 'fieldCheckbox' ],
            $page,
            'beky_cachepilot_section_optimization',
            [
                'key' => 'assets_lazy_images',
                'label' => __( 'Lazy-load images added or rewritten by Beky Cache Pilot.', 'beky-cache-pilot' ),
            ]
        );

        add_settings_field(
            'beky_cachepilot_assets_responsive_images',
            __( 'Responsive images', 'beky-cache-pilot' ),
            [ $this, 'fieldCheckbox' ],
            $page,
            'beky_cachepilot_section_optimization',
            [
                'key' => 'assets_responsive_images',
                'label' => __( 'Add srcset/sizes and right-sized src values for media library images (also applies to cached HTML).', 'beky-cache-pilot' ),
            ]
        );

        add_settings_field(
            'beky_cachepilot_assets_fcp_optimization',
            __( 'FCP / Speed Index optimization', 'beky-cache-pilot' ),
            [ $this, 'fieldCheckbox' ],
            $page,
            'beky_cachepilot_section_optimization',
            [
                'key' => 'assets_fcp_optimization',
                'label' => __( 'Preload critical CSS, defer non-critical stylesheets, and optimize font loading (also applies to cached HTML).', 'beky-cache-pilot' ),
            ]
        );

        add_settings_field(
            'beky_cachepilot_font_display_swap_enabled',
            __( 'Font display (swap)', 'beky-cache-pilot' ),
            [ $this, 'fieldCheckbox' ],
            $page,
            'beky_cachepilot_section_optimization',
            [
                'key' => 'font_display_swap_enabled',
                'label' => __( 'Add font-display: swap to web fonts and preload above-the-fold icon fonts (also applies to cached HTML).', 'beky-cache-pilot' ),
            ]
        );

        add_settings_field(
            'beky_cachepilot_elementor_bg_video_cls_enabled',
            __( 'Layout stability (CLS reduction)', 'beky-cache-pilot' ),
            [ $this, 'fieldCheckbox' ],
            $page,
            'beky_cachepilot_section_optimization',
            [
                'key' => 'elementor_bg_video_cls_enabled',
                'label' => __( 'Reduces layout shifts by reserving space for background media and other dynamic layout elements. Currently supports Elementor background video sections (also applies to cached HTML).', 'beky-cache-pilot' ),
            ]
        );

        add_settings_field(
            'beky_cachepilot_assets_lcp_optimization',
            __( 'LCP image optimization', 'beky-cache-pilot' ),
            [ $this, 'fieldCheckbox' ],
            $page,
            'beky_cachepilot_section_optimization',
            [
                'key' => 'assets_lcp_optimization',
                'label' => __( 'Preload the hero image and set fetchpriority=high (also applies to cached HTML).', 'beky-cache-pilot' ),
            ]
        );

        add_settings_field(
            'beky_cachepilot_assets_resource_hints',
            __( 'Resource hints', 'beky-cache-pilot' ),
            [ $this, 'fieldCheckbox' ],
            $page,
            'beky_cachepilot_section_optimization',
            [
                'key' => 'assets_resource_hints',
                'label' => __( 'Emit preconnect hints for fonts and your site origin.', 'beky-cache-pilot' ),
            ]
        );

        add_settings_field(
            'beky_cachepilot_assets_ttfb_link_preload',
            __( 'TTFB Link preload header', 'beky-cache-pilot' ),
            [ $this, 'fieldCheckbox' ],
            $page,
            'beky_cachepilot_section_optimization',
            [
                'key' => 'assets_ttfb_link_preload',
                'label' => __( 'On cache HIT, send an HTTP Link header so the browser discovers the LCP image earlier.', 'beky-cache-pilot' ),
            ]
        );
    }

    private function registerPreload(): void
    {
        $page = AdminMenu::SLUG_PRELOAD;

        add_settings_section(
            'beky_cachepilot_section_preload',
            __( 'Preload', 'beky-cache-pilot' ),
            [ $this, 'renderSectionIntroPreload' ],
            $page
        );

        add_settings_field(
            'beky_cachepilot_preload_enabled',
            __( 'Enable preload features', 'beky-cache-pilot' ),
            [ $this, 'fieldCheckbox' ],
            $page,
            'beky_cachepilot_section_preload',
            [
                'key' => 'preload_enabled',
                'label' => __( 'Allow Beky Cache Pilot to emit preload hints where configured.', 'beky-cache-pilot' ),
            ]
        );
    }

    private function registerCompatibility(): void
    {
        $page = AdminMenu::SLUG_COMPATIBILITY;

        add_settings_section(
            'beky_cachepilot_section_compatibility',
            __( 'Safe mode', 'beky-cache-pilot' ),
            [ $this, 'renderSectionIntroCompatibility' ],
            $page
        );

        add_settings_field(
            'beky_cachepilot_safe_mode',
            __( 'Safe mode', 'beky-cache-pilot' ),
            [ $this, 'fieldCheckbox' ],
            $page,
            'beky_cachepilot_section_compatibility',
            [
                'key' => 'safe_mode',
                'label' => __( 'Prefer conservative defaults and guardrails.', 'beky-cache-pilot' ),
            ]
        );
    }

    public function renderSectionIntroCache(): void
    {
        echo '<p class="description">' . esc_html__( 'Control how HTML responses are cached for visitors.', 'beky-cache-pilot' ) . '</p>';
    }

    public function renderSectionIntroOptimization(): void
    {
        echo '<p class="description">' . esc_html__( 'Adjust script, style, and media loading behavior.', 'beky-cache-pilot' ) . '</p>';
    }

    public function renderSectionIntroPreload(): void
    {
        echo '<p class="description">' . esc_html__( 'Preload complements caching and asset optimization.', 'beky-cache-pilot' ) . '</p>';
    }

    public function renderSectionIntroCompatibility(): void
    {
        echo '<p class="description">' . esc_html__( 'Reduce risk on sites with complex builders or third-party scripts.', 'beky-cache-pilot' ) . '</p>';
    }

    /**
     * @param array<string, mixed> $args
     */
    public function fieldCheckbox( array $args ): void
    {
        $key = isset( $args['key'] ) ? (string) $args['key'] : '';
        if ( '' === $key ) {
            return;
        }

        $settings = $this->sanitizer->getStored();
        $checked = ! empty( $settings[ $key ] );
        $name = SettingsRegistration::OPTION_NAME . '[' . $key . ']';
        $id = 'beky-cachepilot-field-' . $key;

        echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="0" />';
        printf(
            '<label for="%1$s"><input type="checkbox" id="%1$s" name="%2$s" value="1" %3$s /> %4$s</label>',
            esc_attr( $id ),
            esc_attr( $name ),
            checked( $checked, true, false ),
            isset( $args['label'] ) ? esc_html( (string) $args['label'] ) : ''
        );
    }

    /**
     * @param array<string, mixed> $args
     */
    public function fieldNumber( array $args ): void
    {
        $key = isset( $args['key'] ) ? (string) $args['key'] : '';
        if ( '' === $key ) {
            return;
        }

        $settings = $this->sanitizer->getStored();
        $value = isset( $settings[ $key ] ) ? (int) $settings[ $key ] : 0;
        $name = SettingsRegistration::OPTION_NAME . '[' . $key . ']';
        $id = 'beky-cachepilot-field-' . $key;
        $min = isset( $args['min'] ) ? (int) $args['min'] : 0;
        $step = isset( $args['step'] ) ? (int) $args['step'] : 1;

        printf(
            '<input type="number" class="small-text" id="%1$s" name="%2$s" min="%3$d" step="%4$d" value="%5$d" />',
            esc_attr( $id ),
            esc_attr( $name ),
            (int) $min,
            (int) $step,
            (int) $value
        );
    }

    /**
     * @param array<string, mixed> $args
     */
    public function fieldTextarea( array $args ): void
    {
        $key = isset( $args['key'] ) ? (string) $args['key'] : '';
        if ( '' === $key ) {
            return;
        }

        $settings = $this->sanitizer->getStored();
        $value = isset( $settings[ $key ] ) ? (string) $settings[ $key ] : '';
        $name = SettingsRegistration::OPTION_NAME . '[' . $key . ']';
        $id = 'beky-cachepilot-field-' . $key;

        if ( isset( $args['label'] ) && '' !== (string) $args['label'] ) {
            printf( '<p class="description">%s</p>', esc_html( (string) $args['label'] ) );
        }

        printf(
            '<textarea class="large-text code" rows="8" id="%1$s" name="%2$s">%3$s</textarea>',
            esc_attr( $id ),
            esc_attr( $name ),
            esc_textarea( $value )
        );
    }
}
