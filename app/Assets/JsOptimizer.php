<?php

namespace Beky\CachePilot\Assets;

/**
 * Defers eligible registered scripts (never jQuery or its dependents). Inline scripts are never modified.
 * With {@see AssetSettings::isJsDelayedEnabled()}, only handles listed in {@see beky_cachepilot_assets_delayed_script_handles} receive defer.
 */
class JsOptimizer
{
    private AssetSettings $settings;

    private ?ThirdPartyScriptMatcher $thirdPartyMatcher;

    public function __construct( AssetSettings $settings, ?ThirdPartyScriptMatcher $thirdPartyMatcher = null )
    {
        $this->settings = $settings;
        $this->thirdPartyMatcher = $thirdPartyMatcher;
    }

    public function register(): void
    {
        add_action( 'wp_enqueue_scripts', [ $this, 'applyDeferStrategies' ], 1001 );
        add_filter( 'script_loader_tag', [ $this, 'fallbackDeferTag' ], 20, 3 );
    }

    public function applyDeferStrategies(): void
    {
        if ( ! $this->settings->isJsDeferEnabled() ) {
            return;
        }

        if ( ! function_exists( 'wp_script_add_data' ) ) {
            return;
        }

        global $wp_scripts;
        if ( ! ( $wp_scripts instanceof \WP_Scripts ) ) {
            return;
        }

        $delayedOnly = $this->settings->isJsDelayedEnabled();
        $delayedList = $this->getDelayedScriptHandles();
        $exclusiveDelayed = $delayedOnly && [] !== $delayedList;

        foreach ( $wp_scripts->queue as $handle ) {
            if ( $exclusiveDelayed && ! in_array( $handle, $delayedList, true ) ) {
                continue;
            }

            if ( ! $this->canDeferHandle( $handle, $wp_scripts ) ) {
                continue;
            }

            if ( $this->isInteractionDelayedHandle( $handle, $wp_scripts ) ) {
                continue;
            }

            if ( version_compare( get_bloginfo( 'version' ), '6.3', '>=' ) ) {
                $strategy = $wp_scripts->get_data( $handle, 'strategy' );
                if ( is_string( $strategy ) && '' !== $strategy ) {
                    continue;
                }
                wp_script_add_data( $handle, 'strategy', 'defer' );
            }
        }
    }

    /**
     * @param string $tag
     * @param string $handle
     * @param string $src
     */
    public function fallbackDeferTag( $tag, $handle, $src ): string
    {
        if ( ! is_string( $tag ) || '' === $tag || ! is_string( $handle ) ) {
            return (string) $tag;
        }

        if ( ! $this->settings->isJsDeferEnabled() ) {
            return $tag;
        }

        if ( version_compare( get_bloginfo( 'version' ), '6.3', '>=' ) ) {
            return $tag;
        }

        global $wp_scripts;
        if ( ! ( $wp_scripts instanceof \WP_Scripts ) ) {
            return $tag;
        }

        if ( ! in_array( $handle, $wp_scripts->queue, true ) ) {
            return $tag;
        }

        $delayedList = $this->getDelayedScriptHandles();
        $exclusiveDelayed = $this->settings->isJsDelayedEnabled() && [] !== $delayedList;

        if ( $exclusiveDelayed && ! in_array( $handle, $delayedList, true ) ) {
            return $tag;
        }

        if ( ! $this->canDeferHandle( $handle, $wp_scripts ) ) {
            return $tag;
        }

        if ( $this->isInteractionDelayedHandle( $handle, $wp_scripts ) ) {
            return $tag;
        }

        if ( false !== strpos( $tag, ' defer' ) || preg_match( '/\sdefer\s*=/i', $tag ) ) {
            return $tag;
        }

        $out = preg_replace( '/<script\b/i', '<script defer ', $tag, 1 );

        return is_string( $out ) ? $out : $tag;
    }

    /**
     * @return string[]
     */
    private function getDelayedScriptHandles(): array
    {
        return array_values(
            array_filter(
                (array) apply_filters( 'beky_cachepilot_assets_delayed_script_handles', [] )
            )
        );
    }

    private function canDeferHandle( string $handle, \WP_Scripts $scripts ): bool
    {
        if ( $this->isProtectedHandle( $handle ) ) {
            return false;
        }

        if ( ! isset( $scripts->registered[ $handle ] ) ) {
            return false;
        }

        if ( $this->dependsOnProtectedScript( $handle, $scripts, [] ) ) {
            return false;
        }

        if ( false !== strpos( $handle, 'elementor' ) ) {
            return (bool) apply_filters( 'beky_cachepilot_assets_allow_defer_elementor_script', false, $handle );
        }

        return (bool) apply_filters( 'beky_cachepilot_assets_can_defer_script', true, $handle, $scripts );
    }

    private function isProtectedHandle( string $handle ): bool
    {
        $protected = (array) apply_filters(
            'beky_cachepilot_assets_protected_script_handles',
            [
                'jquery',
                'jquery-core',
                'jquery-migrate',
                'wp-polyfill',
                'wp-hooks',
                'wp-i18n',
                'wp-embed',
                'lodash',
                'underscore',
                'backbone',
            ]
        );

        if ( in_array( $handle, $protected, true ) ) {
            return true;
        }

        if ( 0 === strpos( $handle, 'jquery' ) ) {
            return true;
        }

        if ( $this->settings->isSafeMode() ) {
            if ( 0 === strpos( $handle, 'wp-' ) && ! in_array( $handle, [ 'wp-emoji-release' ], true ) ) {
                return (bool) apply_filters( 'beky_cachepilot_assets_safe_mode_protect_wp_script', true, $handle );
            }
        }

        return false;
    }

    /**
     * @param string[] $chain
     */
    private function dependsOnProtectedScript( string $handle, \WP_Scripts $scripts, array $chain ): bool
    {
        if ( in_array( $handle, $chain, true ) ) {
            return false;
        }

        $chain[] = $handle;

        if ( ! isset( $scripts->registered[ $handle ] ) ) {
            return false;
        }

        $obj = $scripts->registered[ $handle ];
        $deps = isset( $obj->deps ) && is_array( $obj->deps ) ? $obj->deps : [];

        foreach ( $deps as $dep ) {
            if ( $this->isProtectedHandle( (string) $dep ) ) {
                return true;
            }

            if ( $this->dependsOnProtectedScript( (string) $dep, $scripts, $chain ) ) {
                return true;
            }
        }

        return false;
    }

    private function isInteractionDelayedHandle( string $handle, \WP_Scripts $scripts ): bool
    {
        if ( null === $this->thirdPartyMatcher || ! $this->settings->isDelayThirdPartyScriptsEnabled() ) {
            return false;
        }

        if ( is_user_logged_in() && current_user_can( 'manage_options' ) ) {
            return false;
        }

        if ( ! isset( $scripts->registered[ $handle ] ) ) {
            return false;
        }

        $src = isset( $scripts->registered[ $handle ]->src ) ? (string) $scripts->registered[ $handle ]->src : '';

        return $this->thirdPartyMatcher->matches( $handle, $src );
    }
}
