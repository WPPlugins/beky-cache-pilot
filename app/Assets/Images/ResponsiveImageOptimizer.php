<?php

namespace Beky\CachePilot\Assets\Images;

use Beky\CachePilot\Assets\AssetSettings;
use WP_Post;

/**
 * Adds srcset/sizes and right-sized src values for media-library images.
 */
final class ResponsiveImageOptimizer
{
    private AssetSettings $settings;

    private ResponsiveImageTagProcessor $processor;

    public function __construct( AssetSettings $settings )
    {
        $this->settings = $settings;
        $this->processor = new ResponsiveImageTagProcessor( $settings );
    }

    public function register(): void
    {
        add_filter( 'wp_get_attachment_image_attributes', [ $this, 'filterAttachmentImageAttributes' ], 20, 3 );
        add_filter( 'the_content', [ $this, 'filterContent' ], 98 );
        if ( function_exists( 'wp_content_img_tag' ) ) {
            add_filter( 'wp_content_img_tag', [ $this, 'filterContentImgTag' ], 20, 3 );
        }
    }

    /**
     * @param array<string, string> $attr
     * @return array<string, string>
     */
    public function filterAttachmentImageAttributes( array $attr, WP_Post $attachment, $size ): array
    {
        if ( ! $this->settings->isResponsiveImagesEnabled() ) {
            return $attr;
        }

        $attachmentId = (int) $attachment->ID;
        if ( $attachmentId < 1 ) {
            return $attr;
        }

        $sizeName = is_string( $size ) && '' !== $size ? $size : 'full';
        $renderedWidth = isset( $attr['width'] ) ? (int) $attr['width'] : 0;

        if ( empty( $attr['srcset'] ) ) {
            $srcset = AttachmentImageHelper::buildSrcset( $attachmentId, $sizeName );
            if ( '' !== $srcset ) {
                $attr['srcset'] = $srcset;
            }
        }

        if ( empty( $attr['sizes'] ) ) {
            $attr['sizes'] = AttachmentImageHelper::buildSizes( $attachmentId, $renderedWidth, $sizeName );
        }

        return $attr;
    }

    /**
     * @param mixed $content
     * @return mixed
     */
    public function filterContent( $content )
    {
        if ( ! is_string( $content ) || '' === $content ) {
            return $content;
        }

        return $this->optimizeHtml( $content );
    }

    /**
     * @param string $filtered_image
     * @param mixed  $context
     * @param mixed  $attachment_id
     */
    public function filterContentImgTag( string $filtered_image, $context, $attachment_id ): string
    {
        if ( ! $this->settings->isResponsiveImagesEnabled() || '' === $filtered_image ) {
            return $filtered_image;
        }

        if ( ! preg_match( '/<img\b([^>]*?)>/i', $filtered_image, $match ) ) {
            return $filtered_image;
        }

        $result = $this->processor->processAttributes( (string) $match[1] );

        return $result['tag'];
    }

    public function optimizeHtml( string $html ): string
    {
        if ( ! $this->settings->isResponsiveImagesEnabled() || '' === trim( $html ) ) {
            return $html;
        }

        if ( false === stripos( $html, '<img' ) ) {
            return $html;
        }

        $out = preg_replace_callback(
            '/<img\b([^>]*?)>/i',
            function ( array $match ) {
                $result = $this->processor->processAttributes( (string) $match[1] );

                return $result['tag'];
            },
            $html
        );

        return is_string( $out ) ? $out : $html;
    }
}
