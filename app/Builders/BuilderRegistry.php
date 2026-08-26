<?php

namespace Beky\CachePilot\Builders;

/**
 * Describes known page builders and their installation state for the admin dashboard.
 */
final class BuilderRegistry
{
    private BuilderDetector $detector;

    public function __construct( BuilderDetector $detector )
    {
        $this->detector = $detector;
    }

    /**
     * @return list<array{id: string, label: string, installed: bool, primary: bool}>
     */
    public function getSnapshot(): array
    {
        $primary = $this->detector->detect();

        $rows = [
            $this->row( 'elementor', __( 'Elementor', 'beky-cache-pilot' ), $this->isElementorInstalled(), $primary ),
            $this->row( 'wpbakery', __( 'WP Bakery', 'beky-cache-pilot' ), $this->isWpBakeryInstalled(), $primary ),
            $this->row( 'beaver', __( 'Beaver Builder', 'beky-cache-pilot' ), $this->isBeaverBuilderInstalled(), $primary ),
            $this->row( 'siteorigin', __( 'SiteOrigin Page Builder', 'beky-cache-pilot' ), $this->isSiteOriginInstalled(), $primary ),
            $this->row( 'divi', __( 'Divi Builder', 'beky-cache-pilot' ), $this->isDiviInstalled(), $primary ),
            $this->row( 'bricks', __( 'Bricks', 'beky-cache-pilot' ), $this->isBricksInstalled(), $primary ),
            $this->row( 'woocommerce', __( 'WooCommerce', 'beky-cache-pilot' ), class_exists( '\\WooCommerce' ), $primary ),
        ];

        $snapshot = apply_filters( 'beky_cachepilot_builder_registry_snapshot', $rows );

        return is_array( $snapshot ) ? $snapshot : $rows;
    }

    private function row( string $id, string $label, bool $installed, ?string $primary ): array
    {
        return [
            'id' => $id,
            'label' => $label,
            'installed' => $installed,
            'primary' => $primary === $id,
        ];
    }

    private function isElementorInstalled(): bool
    {
        return defined( 'ELEMENTOR_VERSION' ) || class_exists( '\\Elementor\\Plugin', false );
    }

    private function isDiviInstalled(): bool
    {
        return defined( 'ET_BUILDER_VERSION' ) || class_exists( 'ET_Builder_Plugin', false );
    }

    private function isBricksInstalled(): bool
    {
        return class_exists( '\\Bricks\\App', false );
    }

    private function isWpBakeryInstalled(): bool
    {
        return defined( 'WPB_VC_VERSION' ) || class_exists( 'Vc_Manager', false );
    }

    private function isBeaverBuilderInstalled(): bool
    {
        return defined( 'FL_BUILDER_VERSION' ) || class_exists( 'FLBuilderModel', false );
    }

    private function isSiteOriginInstalled(): bool
    {
        return defined( 'SITEORIGIN_PANELS_VERSION' ) || class_exists( 'SiteOrigin_Panels', false );
    }
}
