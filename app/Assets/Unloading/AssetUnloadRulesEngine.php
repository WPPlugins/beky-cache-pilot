<?php

namespace Beky\CachePilot\Assets\Unloading;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Assets\AssetSettings;

/**
 * Resolves which script/style handles should be unloaded for the current request.
 */
final class AssetUnloadRulesEngine
{
    private AssetSettings $settings;

    private AssetUnloadConditionEvaluator $evaluator;

    private SharedLayoutAssetGuard $layoutGuard;

    public function __construct( AssetSettings $settings, ?AssetUnloadConditionEvaluator $evaluator = null )
    {
        $this->settings = $settings;
        $this->evaluator = $evaluator ?? new AssetUnloadConditionEvaluator();
        $this->layoutGuard = new SharedLayoutAssetGuard( $this->evaluator );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getActiveRules(): array
    {
        if ( ! $this->settings->isAssetUnloadEnabled() ) {
            return [];
        }

        $custom = $this->settings->getAssetUnloadRules();
        $builtin = AssetUnloadBuiltinPresets::getRules();
        $disabledPresets = $this->settings->getDisabledAssetUnloadPresets();

        $rules = [];
        foreach ( $builtin as $rule ) {
            if ( ! is_array( $rule ) ) {
                continue;
            }
            $id = isset( $rule['id'] ) ? (string) $rule['id'] : '';
            if ( '' !== $id && ! AssetUnloadBuiltinPresets::isPresetAvailable( $id ) ) {
                continue;
            }
            if ( '' !== $id && in_array( $id, $disabledPresets, true ) ) {
                continue;
            }
            $rules[] = $rule;
        }

        foreach ( $custom as $rule ) {
            if ( is_array( $rule ) && ! empty( $rule['enabled'] ) ) {
                $rules[] = $rule;
            }
        }

        /**
         * @param list<array<string, mixed>> $rules
         */
        return (array) apply_filters( 'beky_cachepilot_asset_unload_active_rules', $rules );
    }

    /**
     * @return array{scripts: string[], styles: string[]}
     */
    public function getHandlesToUnload(): array
    {
        $rules = $this->getActiveRules();
        if ( [] === $rules ) {
            return [ 'scripts' => [], 'styles' => [] ];
        }

        global $wp_scripts, $wp_styles;

        $scriptCandidates = $this->collectCandidateHandles( $wp_scripts instanceof \WP_Scripts ? $wp_scripts : null, $rules, 'script' );
        $styleCandidates = $this->collectCandidateHandles( $wp_styles instanceof \WP_Styles ? $wp_styles : null, $rules, 'style' );

        $scripts = $this->filterSafeToUnload( $scriptCandidates, $wp_scripts instanceof \WP_Scripts ? $wp_scripts : null );
        $styles = $this->filterSafeToUnload( $styleCandidates, $wp_styles instanceof \WP_Styles ? $wp_styles : null );

        return [
            'scripts' => array_values( array_unique( $scripts ) ),
            'styles' => array_values( array_unique( $styles ) ),
        ];
    }

    /**
     * @param \WP_Scripts|\WP_Styles|null $registry
     * @param list<array<string, mixed>>    $rules
     * @return string[]
     */
    private function collectCandidateHandles( $registry, array $rules, string $assetKind ): array
    {
        if ( null === $registry || ! isset( $registry->queue, $registry->registered ) ) {
            return [];
        }

        $unload = [];
        foreach ( $registry->queue as $handle ) {
            $handle = (string) $handle;
            if ( $this->shouldUnloadHandle( $handle, $rules, $assetKind ) ) {
                $unload[] = $handle;
            }
        }

        return $unload;
    }

    /**
     * @param list<array<string, mixed>> $rules
     */
    private function shouldUnloadHandle( string $handle, array $rules, string $assetKind ): bool
    {
        if ( $this->isProtectedHandle( $handle ) ) {
            return false;
        }

        if ( $this->isCriticalBuilderHandle( $handle ) ) {
            return false;
        }

        if ( $this->layoutGuard->shouldKeepThemeOrBuilderHandle( $handle ) ) {
            return false;
        }

        $matchingInclude = [];
        $matchingExclude = [];

        foreach ( $rules as $rule ) {
            if ( ! is_array( $rule ) || empty( $rule['enabled'] ) ) {
                continue;
            }

            if ( ! $this->ruleAppliesToAssetKind( $rule, $assetKind ) ) {
                continue;
            }

            if ( ! $this->handleMatchesRule( $handle, $rule ) ) {
                continue;
            }

            $mode = isset( $rule['mode'] ) && 'include' === $rule['mode'] ? 'include' : 'exclude';
            if ( 'include' === $mode ) {
                $matchingInclude[] = $rule;
            } else {
                $matchingExclude[] = $rule;
            }
        }

        if ( [] === $matchingInclude && [] === $matchingExclude ) {
            return false;
        }

        // Widget-scoped includes win over broad builder keeps: unload when the widget is absent.
        foreach ( $matchingInclude as $rule ) {
            if ( empty( $rule['widget_scoped'] ) ) {
                continue;
            }
            $conditions = isset( $rule['conditions'] ) && is_array( $rule['conditions'] ) ? $rule['conditions'] : [];
            if ( ! $this->evaluator->anyConditionMet( $conditions ) ) {
                return true;
            }
        }

        if ( [] !== $matchingInclude ) {
            $keep = false;
            foreach ( $matchingInclude as $rule ) {
                if ( ! empty( $rule['widget_scoped'] ) ) {
                    // Already satisfied above; treat as keep when present.
                    $conditions = isset( $rule['conditions'] ) && is_array( $rule['conditions'] ) ? $rule['conditions'] : [];
                    if ( $this->evaluator->anyConditionMet( $conditions ) ) {
                        $keep = true;
                        break;
                    }
                    continue;
                }
                $conditions = isset( $rule['conditions'] ) && is_array( $rule['conditions'] ) ? $rule['conditions'] : [];
                if ( $this->evaluator->anyConditionMet( $conditions ) ) {
                    $keep = true;
                    break;
                }
            }
            if ( ! $keep ) {
                return true;
            }
        }

        foreach ( $matchingExclude as $rule ) {
            $conditions = isset( $rule['conditions'] ) && is_array( $rule['conditions'] ) ? $rule['conditions'] : [];
            if ( $this->evaluator->anyConditionMet( $conditions ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $rule
     */
    private function ruleAppliesToAssetKind( array $rule, string $assetKind ): bool
    {
        $types = isset( $rule['asset_types'] ) && is_array( $rule['asset_types'] ) ? $rule['asset_types'] : [ 'style', 'script' ];
        $types = array_map( 'strval', $types );

        if ( in_array( 'both', $types, true ) ) {
            return true;
        }

        return in_array( $assetKind, $types, true );
    }

    /**
     * @param array<string, mixed> $rule
     */
    private function handleMatchesRule( string $handle, array $rule ): bool
    {
        $handleLower = strtolower( $handle );

        $handles = isset( $rule['handles'] ) && is_array( $rule['handles'] ) ? $rule['handles'] : [];
        foreach ( $handles as $candidate ) {
            if ( $handleLower === strtolower( (string) $candidate ) ) {
                return true;
            }
        }

        $patterns = isset( $rule['handle_patterns'] ) && is_array( $rule['handle_patterns'] ) ? $rule['handle_patterns'] : [];
        foreach ( $patterns as $pattern ) {
            $pattern = strtolower( trim( (string) $pattern ) );
            if ( '' !== $pattern && false !== strpos( $handleLower, $pattern ) ) {
                return true;
            }
        }

        return (bool) apply_filters( 'beky_cachepilot_asset_unload_handle_matches_rule', false, $handle, $rule );
    }

    /**
     * @param string[] $candidates
     * @param \WP_Scripts|\WP_Styles|null $registry
     * @return string[]
     */
    private function filterSafeToUnload( array $candidates, $registry ): array
    {
        if ( null === $registry || [] === $candidates ) {
            return $candidates;
        }

        $candidateMap = array_fill_keys( $candidates, true );
        $safe = [];

        foreach ( $candidates as $handle ) {
            if ( ! $this->canUnloadWithoutBreakingDependents( $handle, $registry, $candidateMap ) ) {
                continue;
            }
            $safe[] = $handle;
        }

        return $safe;
    }

    /**
     * @param array<string, true> $candidateMap
     * @param \WP_Scripts|\WP_Styles $registry
     */
    private function canUnloadWithoutBreakingDependents( string $handle, $registry, array $candidateMap ): bool
    {
        if ( ! isset( $registry->queue ) || ! is_array( $registry->queue ) ) {
            return true;
        }

        foreach ( $registry->queue as $queuedHandle ) {
            $queuedHandle = (string) $queuedHandle;
            if ( $queuedHandle === $handle || isset( $candidateMap[ $queuedHandle ] ) ) {
                continue;
            }

            if ( $this->dependsOnHandle( $queuedHandle, $handle, $registry, [] ) ) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param \WP_Scripts|\WP_Styles $registry
     * @param string[]               $chain
     */
    private function dependsOnHandle( string $handle, string $target, $registry, array $chain ): bool
    {
        if ( in_array( $handle, $chain, true ) ) {
            return false;
        }

        $chain[] = $handle;
        if ( ! isset( $registry->registered[ $handle ] ) ) {
            return false;
        }

        $deps = isset( $registry->registered[ $handle ]->deps ) && is_array( $registry->registered[ $handle ]->deps )
            ? $registry->registered[ $handle ]->deps
            : [];

        foreach ( $deps as $dep ) {
            $dep = (string) $dep;
            if ( $dep === $target ) {
                return true;
            }
            if ( $this->dependsOnHandle( $dep, $target, $registry, $chain ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Never unload core builder CSS/JS when the current page actually uses that builder.
     * Optional Elementor widget bundles (Swiper, gallery, animations, …) are left to widget-scoped rules.
     */
    private function isCriticalBuilderHandle( string $handle ): bool
    {
        $handleLower = strtolower( $handle );

        if ( $this->layoutGuard->isOptionalBuilderHandle( $handle ) ) {
            return false;
        }

        if ( $this->layoutGuard->isThemeOrBuilderHandle( $handle ) ) {
            if ( $this->evaluator->isAnyBuilderBuiltPage() || $this->evaluator->hasGlobalSiteLayout() ) {
                return true;
            }
        }

        if ( $this->evaluator->hasWooCommerceContent() ) {
            if ( false !== strpos( $handleLower, 'woocommerce' ) || 0 === strpos( $handleLower, 'wc-' ) ) {
                return true;
            }
        }

        return (bool) apply_filters( 'beky_cachepilot_asset_unload_is_critical_builder_handle', false, $handle, $this->evaluator );
    }

    private function isProtectedHandle( string $handle ): bool
    {
        $protected = (array) apply_filters(
            'beky_cachepilot_asset_unload_protected_handles',
            [
                'jquery',
                'jquery-core',
                'jquery-migrate',
                'wp-polyfill',
                'wp-hooks',
                'wp-i18n',
                'wp-embed',
                'admin-bar',
            ]
        );

        if ( in_array( $handle, $protected, true ) ) {
            return true;
        }

        if ( 0 === strpos( $handle, 'jquery' ) ) {
            return true;
        }

        if ( $this->settings->isSafeMode() && 0 === strpos( $handle, 'wp-' ) ) {
            return (bool) apply_filters( 'beky_cachepilot_asset_unload_safe_mode_protect_wp_handle', true, $handle );
        }

        return false;
    }
}
