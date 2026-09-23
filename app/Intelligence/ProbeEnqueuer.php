<?php

namespace Beky\CachePilot\Intelligence;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Assets\AssetSettings;

/**
 * Enqueues the shared intelligence probe for lab and opt-in RUM.
 */
final class ProbeEnqueuer
{
    private AssetSettings $settings;

    private string $pluginFile;

    public function __construct( string $pluginFile, ?AssetSettings $settings = null )
    {
        $this->pluginFile = $pluginFile;
        $this->settings = $settings ?? new AssetSettings();
    }

    public function register(): void
    {
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue' ], 50 );
    }

    public function enqueue(): void
    {
        if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
            return;
        }

        if ( ! $this->settings->isIntelligenceEnabled() ) {
            return;
        }

        if ( $this->shouldBypass() ) {
            return;
        }

        $lab = $this->isLabRequest();
        $rum = $this->settings->isRumEnabled() && $this->passesSample();

        if ( ! $lab && ! $rum ) {
            return;
        }

        // Prefer explicit lab when both could apply.
        $source = $lab ? 'lab' : 'rum';

        $rel = 'assets/js/intelligence-probe.js';
        $path = plugin_dir_path( $this->pluginFile ) . $rel;
        if ( ! is_readable( $path ) ) {
            return;
        }

        $version = defined( 'BEKY_CACHEPILOT_VERSION' ) ? BEKY_CACHEPILOT_VERSION : '1.0.0';
        $handle = 'beky-cachepilot-intelligence-probe';

        wp_enqueue_script(
            $handle,
            plugin_dir_url( $this->pluginFile ) . $rel,
            [],
            $version . '.' . (string) filemtime( $path ),
            true
        );

        wp_localize_script(
            $handle,
            'bekyCachepilotIntel',
            [
                'beaconUrl' => esc_url_raw( rest_url( 'beky-cachepilot/v1/intelligence/beacon' ) ),
                'source' => $source,
                'labNonce' => $lab ? wp_create_nonce( 'beky_intel_lab' ) : '',
            ]
        );
    }

    private function isLabRequest(): bool
    {
        if ( ! $this->settings->isLabProbeEnabled() ) {
            return false;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Lab flag; nonce validated when present.
        $flag = isset( $_GET['beky_intel_lab'] )
            ? sanitize_text_field( wp_unslash( $_GET['beky_intel_lab'] ) )
            : '';
        if ( '1' !== $flag ) {
            return false;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $nonce = isset( $_GET['beky_intel_nonce'] )
            ? sanitize_text_field( wp_unslash( $_GET['beky_intel_nonce'] ) )
            : '';
        if ( '' !== $nonce && wp_verify_nonce( $nonce, 'beky_intel_lab' ) ) {
            return true;
        }

        return current_user_can( 'manage_options' );
    }

    private function passesSample(): bool
    {
        $rate = $this->settings->getRumSampleRate();
        if ( $rate >= 100 ) {
            return true;
        }
        if ( $rate <= 0 ) {
            return false;
        }

        try {
            return random_int( 1, 100 ) <= $rate;
        } catch ( \Exception $e ) {
            return ( wp_rand( 1, 100 ) <= $rate );
        }
    }

    private function shouldBypass(): bool
    {
        if ( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE ) {
            // Still allow lab for admins measuring optimized vs unoptimized; only hard-bypass editors.
        }

        if ( function_exists( 'is_customize_preview' ) && is_customize_preview() ) {
            return true;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( isset( $_GET['elementor-preview'] ) || isset( $_GET['elementor_library'] ) ) {
            return true;
        }

        if ( function_exists( 'is_checkout' ) && is_checkout() ) {
            return true;
        }
        if ( function_exists( 'is_cart' ) && is_cart() ) {
            return true;
        }
        if ( function_exists( 'is_account_page' ) && is_account_page() ) {
            return true;
        }

        return (bool) apply_filters( 'beky_cachepilot_intelligence_probe_bypass', false );
    }
}
