<?php

namespace Beky\CachePilot\Optimization\Cls\Handlers;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Assets\AssetSettings;
use Beky\CachePilot\Optimization\Cls\ClsLayoutHandlerInterface;

/**
 * Page-wide CLS CSS for images, iframes, videos, embeds, and sticky chrome — not hero-only.
 */
final class PageWideHandler implements ClsLayoutHandlerInterface
{
    public function getBuilderId(): string
    {
        return 'page_wide';
    }

    public function isBuilderPresent( string $html ): bool
    {
        return '' !== trim( $html ) && false !== stripos( $html, '<body' );
    }

    public function needsOptimization( string $html ): bool
    {
        if ( ! $this->isBuilderPresent( $html ) ) {
            return false;
        }

        return (bool) preg_match(
            '/<(?:img|iframe|video|embed|object)\b/i',
            $html
        );
    }

    public function buildCss( AssetSettings $settings ): string
    {
        $minHeight = max( 120, $settings->getBgMediaClsMinHeight() );
        $useAspect = $settings->usesBgMediaClsAspectRatio();
        $ratio = $settings->getBgMediaClsAspectRatio();

        $rules = [
            // Keep replaced media from collapsing the layout while bytes arrive.
            'img:not([width]):not([height]){height:auto;max-width:100%}',
            'img[width][height]{height:auto;max-width:100%}',
            // Full-document embeds / media players (not limited to first section).
            'iframe,embed,object{max-width:100%}',
            'video{max-width:100%;height:auto;display:block}',
        ];

        if ( $useAspect && '' !== $ratio ) {
            $rules[] = 'iframe[src*="youtube"],iframe[src*="youtu.be"],iframe[src*="vimeo"],iframe[src*="player.vimeo"],iframe[src*="maps.google"],iframe[src*="google.com/maps"]{width:100%;aspect-ratio:' . $ratio . ';height:auto}';
            $rules[] = 'video:not([height]),.wp-block-embed__wrapper,figure.wp-block-embed{aspect-ratio:' . $ratio . '}';
        } else {
            $rules[] = 'iframe[src*="youtube"],iframe[src*="youtu.be"],iframe[src*="vimeo"],iframe[src*="player.vimeo"]{width:100%;min-height:' . $minHeight . 'px}';
        }

        $css = implode( '', $rules );

        return (string) apply_filters(
            'beky_cachepilot_cls_layout_css',
            $css,
            $this->getBuilderId(),
            $minHeight,
            $useAspect
        );
    }
}
