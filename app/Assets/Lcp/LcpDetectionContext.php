<?php

namespace Beky\CachePilot\Assets\Lcp;

use Beky\CachePilot\Builders\BuilderDetector;

/**
 * Request + HTML signals used to pick the right hero/LCP detection strategy per site type.
 */
final class LcpDetectionContext
{
    public ?string $builder = null;

    public string $pageType = 'other';

    public ?string $postThumbnailUrl = null;

    public bool $htmlHasElementor = false;

    public bool $htmlHasDivi = false;

    public bool $htmlHasBricks = false;

    public bool $htmlHasWooCommerce = false;

    public static function fromCurrentRequest( string $html ): self
    {
        $ctx = new self();
        $detector = new BuilderDetector();
        $ctx->builder = $detector->detect();

        $lower = strtolower( $html );
        $ctx->htmlHasElementor = false !== strpos( $lower, 'elementor' );
        $ctx->htmlHasDivi = false !== strpos( $lower, 'et_pb' ) || false !== strpos( $lower, 'et-boc' );
        $ctx->htmlHasBricks = false !== strpos( $lower, 'bricks-' ) || false !== strpos( $lower, 'brxe-' );
        $ctx->htmlHasWooCommerce = false !== strpos( $lower, 'woocommerce' );

        $ctx->pageType = self::resolvePageType( $ctx );
        $ctx->postThumbnailUrl = self::resolvePostThumbnailUrl();

        $filtered = apply_filters( 'beky_cachepilot_lcp_detection_context', $ctx, $html );

        return $filtered instanceof self ? $filtered : $ctx;
    }

    private static function resolvePageType( self $ctx ): string
    {
        if ( function_exists( 'is_product' ) && is_product() ) {
            return 'product';
        }

        if ( function_exists( 'is_shop' ) && ( is_shop() || is_product_category() || is_product_tag() ) ) {
            return 'shop';
        }

        if ( function_exists( 'is_front_page' ) && is_front_page() ) {
            return 'front_page';
        }

        if ( function_exists( 'is_singular' ) && is_singular() ) {
            return 'singular';
        }

        if ( $ctx->htmlHasWooCommerce && false !== strpos( strtolower( (string) wp_get_document_title() ), 'shop' ) ) {
            return 'shop';
        }

        return 'other';
    }

    private static function resolvePostThumbnailUrl(): ?string
    {
        if ( ! function_exists( 'get_queried_object_id' ) || ! function_exists( 'get_the_post_thumbnail_url' ) ) {
            return null;
        }

        $postId = (int) get_queried_object_id();
        if ( $postId < 1 ) {
            return null;
        }

        $url = get_the_post_thumbnail_url( $postId, 'full' );

        return is_string( $url ) && '' !== $url ? $url : null;
    }
}
