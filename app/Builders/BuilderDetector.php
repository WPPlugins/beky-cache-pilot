<?php

namespace Beky\CachePilot\Builders;

class BuilderDetector
{
    public function detect(): ?string
    {
        if ( defined( 'ELEMENTOR_VERSION' ) || class_exists( '\\Elementor\\Plugin' ) ) {
            return 'elementor';
        }

        if ( defined( 'WPB_VC_VERSION' ) || class_exists( 'Vc_Manager', false ) ) {
            return 'wpbakery';
        }

        if ( defined( 'FL_BUILDER_VERSION' ) || class_exists( 'FLBuilderModel', false ) ) {
            return 'beaver';
        }

        if ( defined( 'SITEORIGIN_PANELS_VERSION' ) || class_exists( 'SiteOrigin_Panels', false ) ) {
            return 'siteorigin';
        }

        if ( defined( 'ET_BUILDER_VERSION' ) || class_exists( 'ET_Builder_Plugin' ) ) {
            return 'divi';
        }

        if ( class_exists( '\\Bricks\\App' ) ) {
            return 'bricks';
        }

        if ( class_exists( '\\WooCommerce' ) ) {
            return 'woocommerce';
        }

        return null;
    }
}
