<?php

namespace Beky\CachePilot\Builders\WooCommerce;

class WooCommerceCompatibility
{
    public function initialize(): void
    {
        add_filter( 'beky_cachepilot_should_optimize', [ $this, 'shouldOptimize' ], 10, 2 );
        add_filter( 'woocommerce_is_cart', [ $this, 'excludeWooPage' ] );
    }

    public function shouldOptimize( bool $allowed, string $context ): bool
    {
        if ( is_woocommerce() || $this->isManyProductsQuery() ) {
            return false;
        }

        return $allowed;
    }

    public function excludeWooPage( $value )
    {
        return $value;
    }

    private function isManyProductsQuery(): bool
    {
        return function_exists( 'is_product_category' ) && is_product_category();
    }
}
