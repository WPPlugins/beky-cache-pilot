<?php

namespace Beky\CachePilot\Optimization\Cls\Handlers;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Assets\AssetSettings;
use Beky\CachePilot\Optimization\Cls\ClsLayoutHandlerInterface;

/**
 * Theme / generic markup CLS for pages without a specific builder handler match.
 */
final class ThemeHandler implements ClsLayoutHandlerInterface
{
    public function getBuilderId(): string
    {
        return 'theme';
    }

    public function isBuilderPresent( string $html ): bool
    {
        // Always available as a fallback for classic themes / partial builder pages.
        return '' !== trim( $html ) && false !== stripos( $html, '<body' );
    }

    public function needsOptimization( string $html ): bool
    {
        if ( ! $this->isBuilderPresent( $html ) ) {
            return false;
        }

        // Prefer builder-specific handlers when Elementor/Divi/etc. markers exist;
        // still apply light theme rules for logos/header media that builders miss.
        return (bool) preg_match( '/<(?:img|iframe|video)\b/i', $html );
    }

    public function buildCss( AssetSettings $settings ): string
    {
        $minHeight = max( 120, $settings->getBgMediaClsMinHeight() );
        $useAspect = $settings->usesBgMediaClsAspectRatio();
        $ratio = $settings->getBgMediaClsAspectRatio();

        $rules = [
            '.custom-logo-link img,.site-logo img,.wp-block-site-logo img{height:auto;max-width:100%}',
            '.wp-block-cover,.wp-block-media-text__media img{max-width:100%;height:auto}',
            '.wp-block-image img{max-width:100%;height:auto}',
        ];

        if ( $useAspect && '' !== $ratio ) {
            $rules[] = '.wp-block-cover:has(video),.wp-block-cover:has(iframe){aspect-ratio:' . $ratio . '}';
            $rules[] = '.entry-content iframe[src*="youtube"],.entry-content iframe[src*="vimeo"]{width:100%;aspect-ratio:' . $ratio . ';height:auto}';
        } else {
            $rules[] = '.entry-content iframe[src*="youtube"],.entry-content iframe[src*="vimeo"]{width:100%;min-height:' . $minHeight . 'px}';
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
