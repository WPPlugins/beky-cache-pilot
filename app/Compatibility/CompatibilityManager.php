<?php

namespace Beky\CachePilot\Compatibility;

use Beky\CachePilot\Builders\BuilderDetector;
use Beky\CachePilot\Builders\Elementor\ElementorCompatibility;
use Beky\CachePilot\Builders\Divi\DiviCompatibility;
use Beky\CachePilot\Builders\Bricks\BricksCompatibility;
use Beky\CachePilot\Builders\Standard\StandardBuilderCompatibility;
use Beky\CachePilot\Builders\WooCommerce\WooCommerceCompatibility;

class CompatibilityManager
{
    private BuilderDetector $builderDetector;
    private array $adapters = [];

    public function __construct( BuilderDetector $builderDetector )
    {
        $this->builderDetector = $builderDetector;
        $this->registerAdapters();
    }

    private function registerAdapters(): void
    {
        $this->adapters = [
            'elementor' => new ElementorCompatibility(),
            'standard' => new StandardBuilderCompatibility(),
            'divi' => new DiviCompatibility(),
            'bricks' => new BricksCompatibility(),
            'woocommerce' => new WooCommerceCompatibility(),
        ];
    }

    public function initialize(): void
    {
        $builder = $this->builderDetector->detect();

        if ( in_array( $builder, [ 'wpbakery', 'beaver', 'siteorigin' ], true ) ) {
            $builder = 'standard';
        }

        if ( $builder && isset( $this->adapters[ $builder ] ) ) {
            $this->adapters[ $builder ]->initialize();
        }

        if ( 'standard' !== $builder ) {
            $standard = $this->adapters['standard'] ?? null;
            if ( $standard instanceof StandardBuilderCompatibility ) {
                $standard->initialize();
            }
        }
    }

    public function getBuilderDetector(): BuilderDetector
    {
        return $this->builderDetector;
    }
}
