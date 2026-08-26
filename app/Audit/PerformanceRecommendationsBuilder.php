<?php

namespace Beky\CachePilot\Audit;

use Beky\CachePilot\Assets\AssetSettings;

/**
 * Turns audit metrics into actionable admin recommendations.
 */
final class PerformanceRecommendationsBuilder
{
    /**
     * @param array<string, mixed> $report
     * @return list<array<string, mixed>>
     */
    public static function build( array $report, AssetSettings $settings ): array
    {
        $items = [];
        $s = $settings->get();
        $summary = isset( $report['summary'] ) && is_array( $report['summary'] ) ? $report['summary'] : [];
        $potential = (int) ( $summary['potentialSavingsBytes'] ?? 0 );

        if ( (int) ( $report['oversizedCount'] ?? 0 ) > 0 && empty( $s['assets_responsive_images'] ) ) {
            $items[] = self::item(
                'enable_responsive_images',
                'high',
                __( 'Enable responsive images', 'beky-cache-pilot' ),
                __( 'Oversized images were detected. Turn on srcset/sizes optimization to serve appropriately scaled images.', 'beky-cache-pilot' ),
                'optimization',
                'assets_responsive_images',
                (int) ( $oversized['totalPotentialSavingsBytes'] ?? 0 )
            );
        }

        $thirdParty = isset( $report['thirdPartyScripts'] ) && is_array( $report['thirdPartyScripts'] )
            ? $report['thirdPartyScripts']
            : [];
        if ( [] !== $thirdParty && empty( $s['assets_delay_third_party_scripts'] ) ) {
            $items[] = self::item(
                'delay_third_party',
                'high',
                __( 'Delay third-party scripts', 'beky-cache-pilot' ),
                sprintf(
                    /* translators: %d: script count */
                    __( '%d third-party script(s) load during initial page render. Delay them until user interaction.', 'beky-cache-pilot' ),
                    count( $thirdParty )
                ),
                'optimization',
                'assets_delay_third_party_scripts',
                self::sumBytes( $thirdParty )
            );
        }

        $unusedCss = isset( $report['unusedCss'] ) && is_array( $report['unusedCss'] ) ? $report['unusedCss'] : [];
        $unusedBytes = (int) ( $unusedCss['estimateBytes'] ?? 0 );
        if ( $unusedBytes > 10240 && empty( $s['asset_unload_enabled'] ) ) {
            $items[] = self::item(
                'enable_asset_unload',
                'medium',
                __( 'Enable smart asset unloading', 'beky-cache-pilot' ),
                __( 'Plugin stylesheets appear on this page without matching content. Use conditional unloading presets.', 'beky-cache-pilot' ),
                'asset-unloading',
                'asset_unload_enabled',
                $unusedBytes
            );
        }

        $blocking = isset( $report['renderBlocking'] ) && is_array( $report['renderBlocking'] )
            ? $report['renderBlocking']
            : [];
        if ( count( $blocking ) > 2 && empty( $s['assets_fcp_optimization'] ) ) {
            $items[] = self::item(
                'enable_fcp',
                'medium',
                __( 'Enable FCP / Speed Index optimization', 'beky-cache-pilot' ),
                sprintf(
                    /* translators: %d: resource count */
                    __( '%d render-blocking resources were found in the document head.', 'beky-cache-pilot' ),
                    count( $blocking )
                ),
                'optimization',
                'assets_fcp_optimization',
                self::sumBytes( $blocking )
            );
        }

        if ( empty( $s['full_page_cache_enabled'] ) ) {
            $items[] = self::item(
                'enable_page_cache',
                'medium',
                __( 'Enable full page cache', 'beky-cache-pilot' ),
                __( 'Static HTML caching reduces TTFB and server load for repeat visitors.', 'beky-cache-pilot' ),
                'cache',
                'full_page_cache_enabled',
                0
            );
        }

        if ( empty( $s['assets_enabled'] ) && empty( $s['full_page_cache_enabled'] ) && $potential > 51200 ) {
            $items[] = self::item(
                'enable_assets',
                'low',
                __( 'Enable asset optimization', 'beky-cache-pilot' ),
                __( 'Beky Cache Pilot can optimize CSS, JavaScript, and images once asset optimization or page cache is active.', 'beky-cache-pilot' ),
                'optimization',
                'assets_enabled',
                $potential
            );
        }

        /**
         * @param list<array<string, mixed>> $items
         */
        return (array) apply_filters( 'beky_cachepilot_performance_audit_recommendations', $items, $report, $settings );
    }

    /**
     * @return array<string, mixed>
     */
    private static function item(
        string $id,
        string $priority,
        string $title,
        string $description,
        string $actionTab,
        string $settingKey,
        int $savingsBytes
    ): array {
        return [
            'id' => $id,
            'priority' => $priority,
            'title' => $title,
            'description' => $description,
            'actionTab' => $actionTab,
            'settingKey' => $settingKey,
            'savingsBytes' => max( 0, $savingsBytes ),
        ];
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private static function sumBytes( array $rows ): int
    {
        $total = 0;
        foreach ( $rows as $row ) {
            $total += (int) ( $row['bytes'] ?? 0 );
        }

        return $total;
    }
}
