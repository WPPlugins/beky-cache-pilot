<?php

namespace Beky\CachePilot\Assets\Unloading;

/**
 * Collects registered WordPress style/script handles for the admin UI.
 */
final class AssetInventory
{
    /**
     * @return array{scripts: list<array{handle: string, src: string}>, styles: list<array{handle: string, src: string}>}
     */
    public static function collect(): array
    {
        self::bootstrapFrontendAssets();

        global $wp_scripts, $wp_styles;

        return [
            'scripts' => self::mapRegistry( $wp_scripts instanceof \WP_Scripts ? $wp_scripts : wp_scripts() ),
            'styles' => self::mapRegistry( $wp_styles instanceof \WP_Styles ? $wp_styles : wp_styles() ),
        ];
    }

    private static function bootstrapFrontendAssets(): void
    {
        if ( did_action( 'beky_cachepilot_asset_inventory_bootstrapped' ) ) {
            return;
        }

        wp_scripts();
        wp_styles();
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Bootstrap theme/plugin assets for admin inventory.
        do_action( 'wp_enqueue_scripts' );
        do_action( 'beky_cachepilot_asset_inventory_bootstrapped' );
    }

    /**
     * @param \WP_Scripts|\WP_Styles $registry
     * @return list<array{handle: string, src: string}>
     */
    private static function mapRegistry( $registry ): array
    {
        if ( ! isset( $registry->registered ) || ! is_array( $registry->registered ) ) {
            return [];
        }

        $rows = [];
        foreach ( $registry->registered as $handle => $obj ) {
            if ( ! is_object( $obj ) ) {
                continue;
            }

            $src = isset( $obj->src ) ? (string) $obj->src : '';
            $rows[] = [
                'handle' => (string) $handle,
                'src' => $src,
            ];
        }

        usort(
            $rows,
            static function ( array $a, array $b ): int {
                return strcmp( $a['handle'], $b['handle'] );
            }
        );

        return $rows;
    }
}
