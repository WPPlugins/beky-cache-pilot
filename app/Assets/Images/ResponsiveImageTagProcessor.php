<?php

namespace Beky\CachePilot\Assets\Images;

use Beky\CachePilot\Assets\AssetSettings;

/**
 * Rewrites a single <img> tag with srcset/sizes and a right-sized src when possible.
 */
final class ResponsiveImageTagProcessor
{
    private const OVERSIZE_RATIO = 1.25;

    private AssetSettings $settings;

    private bool $collectReport;

    public function __construct( AssetSettings $settings, bool $collectReport = false )
    {
        $this->settings = $settings;
        $this->collectReport = $collectReport;
    }

    /**
     * @return array{tag: string, report: array<string, mixed>|null}
     */
    public function processAttributes( string $attrs ): array
    {
        $report = null;
        $attrs  = trim( $attrs );
        $attrs  = (string) preg_replace( '/\s+\/\s*$/', '', $attrs );
        $lower  = strtolower( $attrs );

        if ( $this->shouldSkip( $lower ) ) {
            return [
                'tag' => '<img ' . ltrim( $attrs ) . '>',
                'report' => null,
            ];
        }

        $src = $this->extractAttribute( $attrs, 'src' );
        if ( '' === $src || 0 === strpos( $src, 'data:' ) ) {
            return [
                'tag' => '<img ' . ltrim( $attrs ) . '>',
                'report' => null,
            ];
        }

        $renderedWidth = $this->detectRenderedWidth( $attrs, $lower );
        $attachmentId = AttachmentImageHelper::attachmentIdFromUrl( $src );
        $intrinsic = AttachmentImageHelper::intrinsicDimensionsForUrl( $src );
        $intrinsicWidth = is_array( $intrinsic ) ? (int) $intrinsic['width'] : 0;

        $devicePixelRatio = (float) apply_filters( 'beky_cachepilot_responsive_images_device_pixel_ratio', 1.5 );
        $targetWidth = $renderedWidth > 0 ? (int) ceil( $renderedWidth * max( 1.0, $devicePixelRatio ) ) : 0;

        $newSrc = $src;
        $srcset = $this->extractAttribute( $attrs, 'srcset' );
        $sizes = $this->extractAttribute( $attrs, 'sizes' );

        if ( $attachmentId > 0 ) {
            $sizeName = $targetWidth > 0
                ? ( AttachmentImageHelper::pickBestSizeName( $attachmentId, $targetWidth ) ?? 'full' )
                : 'full';

            $builtSrcset = AttachmentImageHelper::buildSrcset( $attachmentId, $sizeName );
            if ( '' !== $builtSrcset ) {
                $srcset = $builtSrcset;
            }

            if ( '' === $sizes ) {
                $sizes = AttachmentImageHelper::buildSizes( $attachmentId, $renderedWidth, $sizeName );
            }

            $candidateUrl = AttachmentImageHelper::urlForSize( $attachmentId, $sizeName );
            if ( '' !== $candidateUrl ) {
                $newSrc = $candidateUrl;
            }
        }

        if ( $this->collectReport && $intrinsicWidth > 0 && $renderedWidth > 0 ) {
            $report = $this->buildReport( $src, $newSrc, $intrinsicWidth, $renderedWidth, $attachmentId );
        }

        if ( ! $this->settings->isResponsiveImagesEnabled() ) {
            return [
                'tag' => '<img ' . ltrim( $attrs ) . '>',
                'report' => $report,
            ];
        }

        if ( $attachmentId < 1 && '' === $srcset ) {
            return [
                'tag' => '<img ' . ltrim( $attrs ) . '>',
                'report' => $report,
            ];
        }

        $attrs = $this->setAttribute( $attrs, 'src', $newSrc );
        if ( '' !== $srcset ) {
            $attrs = $this->setAttribute( $attrs, 'srcset', $srcset );
        }
        if ( '' !== $sizes ) {
            $attrs = $this->setAttribute( $attrs, 'sizes', $sizes );
        }

        if ( false === strpos( $lower, 'data-beky-cachepilot-responsive' ) ) {
            $attrs .= ' data-beky-cachepilot-responsive="1"';
        }

        return [
            'tag' => '<img ' . trim( $attrs ) . '>',
            'report' => $report,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function buildReport( string $originalSrc, string $recommendedSrc, int $intrinsicWidth, int $renderedWidth, int $attachmentId ): ?array
    {
        if ( $intrinsicWidth <= (int) ceil( $renderedWidth * self::OVERSIZE_RATIO ) ) {
            return null;
        }

        $actualBytes = AttachmentImageHelper::fileSizeForUrl( $originalSrc, $attachmentId );
        $recommendedBytes = $recommendedSrc !== $originalSrc
            ? AttachmentImageHelper::fileSizeForUrl( $recommendedSrc, $attachmentId )
            : $actualBytes;

        $savingsBytes = max( 0, $actualBytes - $recommendedBytes );
        if ( $actualBytes < 1 && $savingsBytes < 1 ) {
            $areaActual = $intrinsicWidth * max( 1, $renderedWidth );
            $areaRendered = $renderedWidth * $renderedWidth;
            $savingsBytes = (int) max( 0, ( $areaActual - $areaRendered ) * 0.5 );
        }

        return [
            'url' => $originalSrc,
            'recommendedUrl' => $recommendedSrc,
            'actualWidth' => $intrinsicWidth,
            'renderedWidth' => $renderedWidth,
            'potentialSavingsBytes' => $savingsBytes,
            'attachmentId' => $attachmentId,
        ];
    }

    private function shouldSkip( string $lower ): bool
    {
        if ( false !== strpos( $lower, '.svg' ) || false !== strpos( $lower, 'data:image/svg' ) ) {
            return true;
        }

        if ( false !== strpos( $lower, 'fetchpriority="high"' ) || false !== strpos( $lower, "fetchpriority='high'" ) ) {
            return true;
        }

        if ( false !== strpos( $lower, 'data-beky-cachepilot-lcp' ) ) {
            return true;
        }

        if ( false !== strpos( $lower, 'data-no-lazy' ) || false !== strpos( $lower, 'skip-lazy' ) ) {
            return (bool) apply_filters( 'beky_cachepilot_responsive_images_skip_data_no_lazy', true );
        }

        if ( false !== strpos( $lower, 'n2-ss-' ) || false !== strpos( $lower, 'n2-section-smartslider' ) ) {
            return true;
        }

        return (bool) apply_filters( 'beky_cachepilot_responsive_images_skip_tag', false, $lower );
    }

    private function detectRenderedWidth( string $attrs, string $lower ): int
    {
        $width = (int) $this->extractAttribute( $attrs, 'width' );
        if ( $width > 0 ) {
            return $width;
        }

        if ( preg_match( '/\bstyle=["\'][^"\']*width\s*:\s*(\d+)px/i', $attrs, $match ) ) {
            return (int) $match[1];
        }

        if ( preg_match( '/\bclass=["\'][^"\']*(?:alignfull|size-full|wp-block-cover)[^"\']*["\']/i', $attrs ) ) {
            return (int) apply_filters( 'beky_cachepilot_responsive_images_full_width_estimate', 1200 );
        }

        return (int) apply_filters( 'beky_cachepilot_responsive_images_default_rendered_width', 0, $attrs );
    }

    private function extractAttribute( string $attrs, string $name ): string
    {
        $pattern = '/\b' . preg_quote( $name, '/' ) . '\s*=\s*(["\'])([^"\']*)\1/i';
        if ( preg_match( $pattern, $attrs, $match ) ) {
            return html_entity_decode( (string) $match[2], ENT_QUOTES, 'UTF-8' );
        }

        return '';
    }

    private function setAttribute( string $attrs, string $name, string $value ): string
    {
        $pattern = '/\b' . preg_quote( $name, '/' ) . '\s*=\s*(["\'])([^"\']*)\1/i';
        $replacement = $name . '="' . esc_attr( $value ) . '"';
        if ( preg_match( $pattern, $attrs ) ) {
            $out = preg_replace( $pattern, $replacement, $attrs, 1 );

            return is_string( $out ) ? $out : $attrs;
        }

        return trim( $attrs ) . ' ' . $replacement;
    }
}
