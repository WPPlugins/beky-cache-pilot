<?php

namespace Beky\CachePilot\Optimization\Cls\Handlers;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Assets\AssetSettings;
use Beky\CachePilot\Optimization\Cls\ClsLayoutHandlerInterface;

/**
 * Elementor page-wide CLS: background video, image widgets, carousels, and embeds.
 */
final class ElementorHandler implements ClsLayoutHandlerInterface
{
    private const BUILDER_MARKER = 'elementor-element';

    private const VIDEO_CONTAINER_CLASS = 'elementor-background-video-container';

    public function getBuilderId(): string
    {
        return 'elementor';
    }

    public function isBuilderPresent( string $html ): bool
    {
        if ( '' === trim( $html ) ) {
            return false;
        }

        return false !== stripos( $html, self::BUILDER_MARKER );
    }

    public function needsOptimization( string $html ): bool
    {
        return $this->isBuilderPresent( $html );
    }

    public function buildCss( AssetSettings $settings ): string
    {
        $minHeight = max( 120, $settings->getBgMediaClsMinHeight() );
        $useAspectRatio = $settings->usesBgMediaClsAspectRatio();
        $aspectRatio = $settings->getBgMediaClsAspectRatio();

        $rules = [];

        // Background video sections anywhere on the page (not first section only).
        $videoSelector = '.elementor-element:has(.elementor-background-video-container)';
        $rules[] = $videoSelector . '{position:relative;min-height:' . $minHeight . 'px}';
        if ( $useAspectRatio && '' !== $aspectRatio ) {
            $rules[] = $videoSelector . '{aspect-ratio:' . $aspectRatio . '}';
        }
        $rules[] = '.elementor-background-video-container{width:100%;height:100%;overflow:hidden}';
        $rules[] = '.elementor-background-video-container video,.elementor-background-video-container iframe{width:100%;height:100%;object-fit:cover}';

        // Image widgets / lightbox placeholders across all sections.
        $rules[] = '.elementor-widget-image img,.elementor-widget-image a img{max-width:100%;height:auto}';
        $rules[] = '.elementor-widget-image:has(img:not([width]):not([height])){min-height:1px}';

        // Slideshow / carousel slides — reserve box so Swiper initiation does not shift layout.
        $rules[] = '.elementor-widget-image-carousel .swiper,.elementor-widget-image-carousel .elementor-main-swiper{min-height:' . min( 240, $minHeight ) . 'px}';
        $rules[] = '.elementor-slides-wrapper,.elementor-swiper{min-height:' . min( 200, $minHeight ) . 'px}';

        // Video / lightbox widgets anywhere in the document.
        $videoWidget = '.elementor-widget-video .elementor-wrapper';
        if ( $useAspectRatio && '' !== $aspectRatio ) {
            $rules[] = $videoWidget . '{aspect-ratio:' . $aspectRatio . ';width:100%}';
        } else {
            $rules[] = $videoWidget . '{min-height:' . $minHeight . 'px;width:100%}';
        }
        $rules[] = '.elementor-widget-video iframe,.elementor-custom-embed-image-overlay{width:100%;height:auto;max-width:100%}';

        // Google Maps / HTML embeds.
        $rules[] = '.elementor-widget-google_maps iframe,.elementor-widget-html iframe{max-width:100%}';
        if ( $useAspectRatio && '' !== $aspectRatio ) {
            $rules[] = '.elementor-widget-google_maps iframe{width:100%;aspect-ratio:' . $aspectRatio . ';height:auto}';
        }

        $css = implode( '', $rules );

        /**
         * @deprecated 1.1.0 Use beky_cachepilot_cls_layout_css instead.
         */
        $css = (string) apply_filters( 'beky_cachepilot_elementor_bg_video_cls_css', $css, $minHeight, $useAspectRatio );

        return (string) apply_filters(
            'beky_cachepilot_cls_layout_css',
            $css,
            $this->getBuilderId(),
            $minHeight,
            $useAspectRatio
        );
    }
}
