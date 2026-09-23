<?php

namespace Beky\CachePilot\Optimization\Cls;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Assets\AssetSettings;

/**
 * Builder-agnostic CLS reduction for the full page (images, iframes, videos, builder media).
 *
 * Uses {@see BuilderDetector} plus HTML attribute hardening so shifts are reduced
 * throughout the document — not only the hero / first section.
 */
class CLSLayoutOptimizer
{
    private const MARKER = 'data-beky-cachepilot-bg-media-cls';

    private const STYLE_ID = 'beky-cachepilot-bg-media-cls';

    private AssetSettings $settings;

    private BuilderDetector $builderDetector;

    /**
     * @param ClsLayoutHandlerInterface[]|null $handlers
     */
    public function __construct( ?AssetSettings $settings = null, ?array $handlers = null )
    {
        $this->settings = $settings ?? new AssetSettings();
        $this->builderDetector = new BuilderDetector( $handlers );
    }

    public function isEnabled(): bool
    {
        return $this->settings->isBgMediaClsReserveSpaceEnabled();
    }

    public function rewriteHtml( string $html ): string
    {
        if ( ! $this->isEnabled() || '' === trim( $html ) ) {
            return $html;
        }

        // Always harden image / media attributes across the full document.
        $html = $this->stabilizeImageAttributes( $html );
        $html = $this->stabilizeIframeAttributes( $html );

        if ( false !== stripos( $html, self::MARKER ) ) {
            return $html;
        }

        $css = $this->buildCssForPage( $html );
        if ( '' === $css ) {
            return $html;
        }

        if ( false === stripos( $html, '</head>' ) ) {
            return $html;
        }

        $style = sprintf(
            '<style id="%s" %s>%s</style>' . "\n",
            esc_attr( self::STYLE_ID ),
            self::MARKER,
            $css
        );

        $replaced = preg_replace( '/<\/head>/i', $style . '</head>', $html, 1 );

        return is_string( $replaced ) ? $replaced : $html;
    }

    private function buildCssForPage( string $html ): string
    {
        $handlers = $this->builderDetector->resolveActiveHandlers( $html );
        if ( [] === $handlers ) {
            return '';
        }

        $rules = [];

        foreach ( $handlers as $handler ) {
            $css = trim( $handler->buildCss( $this->settings ) );
            if ( '' !== $css ) {
                $rules[] = $css;
            }
        }

        return implode( '', $rules );
    }

    /**
     * Reserve intrinsic size on images anywhere in the page when dimensions are known.
     */
    private function stabilizeImageAttributes( string $html ): string
    {
        return (string) preg_replace_callback(
            '/<img\b([^>]*)>/i',
            static function ( array $m ): string {
                $attrs = (string) $m[1];
                $lower = strtolower( $attrs );

                $hasWidth = (bool) preg_match( '/\bwidth\s*=/i', $attrs );
                $hasHeight = (bool) preg_match( '/\bheight\s*=/i', $attrs );

                if ( $hasWidth && $hasHeight ) {
                    return $m[0];
                }

                // Infer missing side from style="width:…;height:…" when present.
                $styleW = 0;
                $styleH = 0;
                if ( preg_match( '/\bstyle\s*=\s*["\']([^"\']*)["\']/i', $attrs, $styleMatch ) ) {
                    $style = (string) $styleMatch[1];
                    if ( preg_match( '/\bwidth\s*:\s*(\d+(?:\.\d+)?)\s*px/i', $style, $sw ) ) {
                        $styleW = (int) round( (float) $sw[1] );
                    }
                    if ( preg_match( '/\bheight\s*:\s*(\d+(?:\.\d+)?)\s*px/i', $style, $sh ) ) {
                        $styleH = (int) round( (float) $sh[1] );
                    }
                }

                $extra = '';
                if ( ! $hasWidth && $styleW > 0 ) {
                    $extra .= ' width="' . $styleW . '"';
                    $hasWidth = true;
                }
                if ( ! $hasHeight && $styleH > 0 ) {
                    $extra .= ' height="' . $styleH . '"';
                    $hasHeight = true;
                }

                // Aspect-ratio hint when only one dimension is known (prevents vertical jump).
                if ( ( $hasWidth xor $hasHeight ) && false === strpos( $lower, 'aspect-ratio' ) ) {
                    if ( false === stripos( $attrs, 'style=' ) ) {
                        $extra .= ' style="aspect-ratio:auto;height:auto"';
                    }
                }

                if ( '' === $extra ) {
                    return $m[0];
                }

                $trimmed = rtrim( $attrs );
                if ( '' !== $trimmed && '/' === substr( $trimmed, -1 ) ) {
                    $trimmed = rtrim( substr( $trimmed, 0, -1 ) );
                }

                return '<img' . $trimmed . $extra . '>';
            },
            $html
        );
    }

    /**
     * Add loading=lazy only for below-fold iframes already having size; ensure title-less embeds keep box.
     */
    private function stabilizeIframeAttributes( string $html ): string
    {
        return (string) preg_replace_callback(
            '/<iframe\b([^>]*)>/i',
            static function ( array $m ): string {
                $attrs = (string) $m[1];
                $lower = strtolower( $attrs );

                $hasWidth = (bool) preg_match( '/\bwidth\s*=/i', $attrs );
                $hasHeight = (bool) preg_match( '/\bheight\s*=/i', $attrs );

                if ( $hasWidth && $hasHeight ) {
                    return $m[0];
                }

                // Default 16:9 box for common embed hosts when size attrs are missing.
                if ( preg_match( '/youtube|youtu\.be|vimeo|google\.com\/maps|maps\.google/i', $lower ) ) {
                    $extra = '';
                    if ( ! $hasWidth ) {
                        $extra .= ' width="640"';
                    }
                    if ( ! $hasHeight ) {
                        $extra .= ' height="360"';
                    }
                    if ( '' !== $extra ) {
                        $trimmed = rtrim( $attrs );
                        if ( '' !== $trimmed && '/' === substr( $trimmed, -1 ) ) {
                            $trimmed = rtrim( substr( $trimmed, 0, -1 ) );
                        }

                        return '<iframe' . $trimmed . $extra . '>';
                    }
                }

                return $m[0];
            },
            $html
        );
    }
}
