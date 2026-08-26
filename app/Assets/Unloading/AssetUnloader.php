<?php

namespace Beky\CachePilot\Assets\Unloading;

use Beky\CachePilot\Assets\AssetSettings;

/**
 * Dequeues unused CSS/JS on the front end according to configured unload rules.
 */
final class AssetUnloader
{
    private AssetSettings $settings;

    private AssetUnloadRulesEngine $engine;

    public function __construct( AssetSettings $settings, ?AssetUnloadRulesEngine $engine = null )
    {
        $this->settings = $settings;
        $this->engine = $engine ?? new AssetUnloadRulesEngine( $settings );
    }

    public function register(): void
    {
        add_action( 'wp_enqueue_scripts', [ $this, 'applyRules' ], 99999 );
        add_action( 'wp_print_styles', [ $this, 'applyRules' ], 99999 );
        add_action( 'wp_print_scripts', [ $this, 'applyRules' ], 99999 );
    }

    public function applyRules(): void
    {
        if ( ! $this->shouldRun() ) {
            return;
        }

        $handles = $this->engine->getHandlesToUnload();

        foreach ( $handles['styles'] as $handle ) {
            wp_dequeue_style( $handle );
        }

        foreach ( $handles['scripts'] as $handle ) {
            wp_dequeue_script( $handle );
        }

        do_action( 'beky_cachepilot_asset_unload_applied', $handles, $this->engine );
    }

    private function shouldRun(): bool
    {
        if ( ! $this->settings->isAssetUnloadEnabled() ) {
            return false;
        }

        if ( defined( 'WP_CLI' ) && WP_CLI ) {
            return false;
        }

        if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
            return false;
        }

        if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
            return false;
        }

        if ( is_feed() || is_embed() || is_trackback() || is_preview() || is_customize_preview() ) {
            return false;
        }

        if ( is_user_logged_in() && current_user_can( 'manage_options' ) ) {
            return (bool) apply_filters( 'beky_cachepilot_asset_unload_for_administrator', false );
        }

        return (bool) apply_filters( 'beky_cachepilot_should_unload_assets', true );
    }
}
