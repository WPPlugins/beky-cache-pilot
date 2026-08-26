<?php

namespace Beky\CachePilot\Audit;

use Beky\CachePilot\Assets\AssetSettings;
use Beky\CachePilot\Assets\Images\AttachmentImageHelper;
use Beky\CachePilot\Assets\Images\OversizedImageScanner;
use Beky\CachePilot\Assets\ThirdPartyScriptDetector;
use Beky\CachePilot\Assets\ThirdPartyScriptMatcher;

/**
 * Builds a performance audit report from fetched HTML (admin-only).
 */
final class PerformanceAuditScanner
{
    private HtmlResourceParser $parser;

    private ResourceSizeResolver $sizes;

    private AssetSettings $settings;

    public function __construct( ?HtmlResourceParser $parser = null, ?ResourceSizeResolver $sizes = null, ?AssetSettings $settings = null )
    {
        $this->parser = $parser ?? new HtmlResourceParser();
        $this->sizes = $sizes ?? new ResourceSizeResolver();
        $this->settings = $settings ?? new AssetSettings();
    }

    /**
     * @return array<string, mixed>
     */
    public function scan( string $html, string $pageUrl ): array
    {
        $parsed = $this->parser->parse( $html );

        $styles = $this->enrichResources( $parsed['stylesheets'], $pageUrl, 'stylesheet' );
        $scripts = $this->enrichResources( $parsed['scripts'], $pageUrl, 'script' );
        $images = $this->enrichImages( $parsed['images'], $pageUrl );

        $renderBlocking = $this->collectRenderBlocking( $parsed, $styles, $scripts, $pageUrl );
        $thirdParty = $this->collectThirdPartyScripts( $parsed, $scripts, $pageUrl );
        $unusedCss = $this->estimateUnusedCss( $styles, $html );

        $oversizedScanner = new OversizedImageScanner( $this->settings );
        $oversized = $oversizedScanner->scanHtml( $html, $pageUrl );

        usort(
            $images,
            static function ( array $a, array $b ): int {
                return ( $b['bytes'] ?? 0 ) <=> ( $a['bytes'] ?? 0 );
            }
        );

        $largestImages = array_slice( $images, 0, 10 );
        $htmlBytes = strlen( $html );

        $resourceBytes = 0;
        foreach ( array_merge( $styles, $scripts, $images ) as $item ) {
            $resourceBytes += (int) ( $item['bytes'] ?? 0 );
        }

        $totalRequests = count( $styles ) + count( $scripts ) + count( $images ) + count( $parsed['preloads'] );
        $oversizedSavings = (int) ( $oversized['totalPotentialSavingsBytes'] ?? 0 );
        $unusedCssBytes = (int) ( $unusedCss['estimateBytes'] ?? 0 );
        $thirdPartyBytes = $this->sumBytes( $thirdParty );
        $blockingBytes = $this->sumBytes( $renderBlocking );

        $potentialSavings = $oversizedSavings
            + $unusedCssBytes
            + (int) round( $thirdPartyBytes * 0.35 )
            + (int) round( $blockingBytes * 0.15 );

        $report = [
            'scannedUrl' => $pageUrl,
            'scannedAt' => gmdate( 'c' ),
            'summary' => [
                'totalRequests' => $totalRequests,
                'totalWeightBytes' => $htmlBytes + $resourceBytes,
                'htmlBytes' => $htmlBytes,
                'transferBytes' => $resourceBytes,
                'stylesheetCount' => count( $styles ),
                'scriptCount' => count( $scripts ),
                'imageCount' => count( $images ),
                'potentialSavingsBytes' => $potentialSavings,
            ],
            'largestImages' => $largestImages,
            'oversizedImages' => array_values( $oversized['items'] ?? [] ),
            'oversizedCount' => (int) ( $oversized['oversizedCount'] ?? 0 ),
            'renderBlocking' => $renderBlocking,
            'thirdPartyScripts' => $thirdParty,
            'unusedCss' => $unusedCss,
            'recommendations' => [],
        ];

        $report['recommendations'] = PerformanceRecommendationsBuilder::build( $report, $this->settings );

        return (array) apply_filters( 'beky_cachepilot_performance_audit_report', $report, $html, $pageUrl );
    }

    /**
     * @param list<array<string, mixed>> $raw
     * @return list<array<string, mixed>>
     */
    private function enrichResources( array $raw, string $pageUrl, string $type ): array
    {
        $out = [];
        foreach ( $raw as $item ) {
            $url = (string) ( $item['url'] ?? '' );
            $bytes = $this->sizes->resolveBytes( $url, $pageUrl );
            $out[] = [
                'type' => $type,
                'url' => $url,
                'bytes' => $bytes,
                'inHead' => ! empty( $item['inHead'] ),
            ];
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $raw
     * @return list<array<string, mixed>>
     */
    private function enrichImages( array $raw, string $pageUrl ): array
    {
        $out = [];
        foreach ( $raw as $item ) {
            $url = (string) ( $item['url'] ?? '' );
            $bytes = $this->sizes->resolveBytes( $url, $pageUrl );
            $dims = AttachmentImageHelper::intrinsicDimensionsForUrl( $url );

            $out[] = [
                'url' => $url,
                'bytes' => $bytes,
                'width' => is_array( $dims ) ? (int) ( $dims['width'] ?? 0 ) : (int) ( $item['width'] ?? 0 ),
                'height' => is_array( $dims ) ? (int) ( $dims['height'] ?? 0 ) : (int) ( $item['height'] ?? 0 ),
            ];
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $parsed
     * @param list<array<string, mixed>> $styles
     * @param list<array<string, mixed>> $scripts
     * @return list<array<string, mixed>>
     */
    private function collectRenderBlocking( array $parsed, array $styles, array $scripts, string $pageUrl ): array
    {
        $blocking = [];
        $styleBytes = [];
        foreach ( $styles as $style ) {
            $styleBytes[] = (int) ( $style['bytes'] ?? 0 );
        }
        $scriptBytes = [];
        foreach ( $scripts as $script ) {
            $scriptBytes[] = (int) ( $script['bytes'] ?? 0 );
        }

        foreach ( $parsed['stylesheets'] as $index => $sheet ) {
            if ( ! $this->parser->isRenderBlockingStylesheet( (string) $sheet['attrs'], ! empty( $sheet['inHead'] ) ) ) {
                continue;
            }

            $blocking[] = [
                'type' => 'stylesheet',
                'url' => (string) $sheet['url'],
                'bytes' => (int) ( $styleBytes[ $index ] ?? 0 ),
                'reason' => __( 'CSS in the document head blocks first paint until downloaded.', 'beky-cache-pilot' ),
            ];
        }

        foreach ( $parsed['scripts'] as $index => $script ) {
            if ( ! $this->parser->isRenderBlockingScript( (string) $script['attrs'], ! empty( $script['inHead'] ) ) ) {
                continue;
            }

            $blocking[] = [
                'type' => 'script',
                'url' => (string) $script['url'],
                'bytes' => (int) ( $scriptBytes[ $index ] ?? 0 ),
                'reason' => __( 'Synchronous script in the head blocks HTML parsing.', 'beky-cache-pilot' ),
            ];
        }

        usort(
            $blocking,
            static function ( array $a, array $b ): int {
                return ( $b['bytes'] ?? 0 ) <=> ( $a['bytes'] ?? 0 );
            }
        );

        return array_slice( $blocking, 0, 15 );
    }

    /**
     * @param array<string, mixed> $parsed
     * @param list<array<string, mixed>> $scripts
     * @return list<array<string, mixed>>
     */
    private function collectThirdPartyScripts( array $parsed, array $scripts, string $pageUrl ): array
    {
        $detector = new ThirdPartyScriptDetector();
        $matcher = new ThirdPartyScriptMatcher( $this->settings, $detector );
        $patterns = $matcher->getPatterns();
        $items = [];
        $seen = [];

        foreach ( $scripts as $script ) {
            $url = (string) ( $script['url'] ?? '' );
            if ( '' === $url || ! $detector->isThirdPartyUrl( $url, $pageUrl ) ) {
                continue;
            }

            $absolute = $this->sizes->absoluteUrl( $url, $pageUrl );
            $key = 'src:' . md5( $absolute );
            if ( isset( $seen[ $key ] ) ) {
                continue;
            }

            $seen[ $key ] = true;
            $items[] = [
                'url' => $url,
                'bytes' => (int) ( $script['bytes'] ?? 0 ),
                'domain' => $detector->hostFromUrl( $absolute, $pageUrl ),
                'matchedPattern' => $this->matchedPatternLabel( $url, $patterns ),
                'source' => 'external',
            ];
        }

        $inlineScripts = isset( $parsed['inlineScripts'] ) && is_array( $parsed['inlineScripts'] )
            ? $parsed['inlineScripts']
            : [];

        foreach ( $inlineScripts as $inline ) {
            $body = (string) ( $inline['body'] ?? '' );
            if ( '' === $body ) {
                continue;
            }

            foreach ( $detector->extractThirdPartyUrls( $body, $pageUrl ) as $matchUrl ) {
                $key = 'inline:' . md5( $matchUrl );
                if ( isset( $seen[ $key ] ) ) {
                    continue;
                }

                $seen[ $key ] = true;
                $items[] = [
                    'url' => $matchUrl,
                    'bytes' => $this->sizes->resolveBytes( $matchUrl, $pageUrl ),
                    'domain' => $detector->hostFromUrl( $matchUrl, $pageUrl ),
                    'matchedPattern' => $this->matchedPatternLabel( $body, $patterns ) ?: 'inline',
                    'source' => 'inline',
                ];
            }
        }

        usort(
            $items,
            static function ( array $a, array $b ): int {
                return ( $b['bytes'] ?? 0 ) <=> ( $a['bytes'] ?? 0 );
            }
        );

        return $items;
    }

    /**
     * @param string[] $patterns
     */
    private function matchedPatternLabel( string $haystack, array $patterns ): string
    {
        $lower = strtolower( $haystack );
        foreach ( $patterns as $pattern ) {
            if ( '' !== $pattern && false !== strpos( $lower, $pattern ) ) {
                return $pattern;
            }
        }

        return '';
    }

    /**
     * @param list<array<string, mixed>> $styles
     * @return array{estimateBytes: int, items: list<array<string, mixed>>}
     */
    private function estimateUnusedCss( array $styles, string $html ): array
    {
        $htmlLower = strtolower( $html );
        $items = [];
        $total = 0;

        $bundles = [
            'woocommerce' => [ 'woocommerce', 'wc-block', 'wc-blocks' ],
            'elementor' => [ 'elementor' ],
            'contact-form-7' => [ 'contact-form-7', 'wpcf7' ],
            'wpbakery' => [ 'js_composer', 'js-composer', 'vc_' ],
            'beaver-builder' => [ 'fl-builder' ],
        ];

        $signals = [
            'woocommerce' => [ 'woocommerce', 'add_to_cart', 'product' ],
            'elementor' => [ 'elementor', 'elementor-widget' ],
            'contact-form-7' => [ 'wpcf7', 'contact-form-7' ],
            'wpbakery' => [ 'wpb_wrapper', 'vc_row', 'vc_column' ],
            'beaver-builder' => [ 'fl-builder', 'fl-row' ],
        ];

        foreach ( $styles as $style ) {
            $urlLower = strtolower( (string) ( $style['url'] ?? '' ) );
            $bytes = (int) ( $style['bytes'] ?? 0 );
            if ( $bytes < 1 ) {
                continue;
            }

            foreach ( $bundles as $bundle => $needles ) {
                $matchesBundle = false;
                foreach ( $needles as $needle ) {
                    if ( false !== strpos( $urlLower, $needle ) ) {
                        $matchesBundle = true;
                        break;
                    }
                }

                if ( ! $matchesBundle ) {
                    continue;
                }

                $usedOnPage = false;
                foreach ( $signals[ $bundle ] as $signal ) {
                    if ( false !== strpos( $htmlLower, $signal ) ) {
                        $usedOnPage = true;
                        break;
                    }
                }

                if ( $usedOnPage ) {
                    break;
                }

                $estimate = (int) round( $bytes * 0.85 );
                $total += $estimate;
                $items[] = [
                    'url' => (string) $style['url'],
                    'bytes' => $estimate,
                    'bundle' => $bundle,
                    'reason' => __( 'Stylesheet appears loaded but no matching markup was found on this page.', 'beky-cache-pilot' ),
                ];
                break;
            }
        }

        usort(
            $items,
            static function ( array $a, array $b ): int {
                return ( $b['bytes'] ?? 0 ) <=> ( $a['bytes'] ?? 0 );
            }
        );

        return [
            'estimateBytes' => $total,
            'items' => array_slice( $items, 0, 10 ),
        ];
    }

    /**
     * @param list<array<string, mixed>> $items
     */
    private function sumBytes( array $items ): int
    {
        $total = 0;
        foreach ( $items as $item ) {
            $total += (int) ( $item['bytes'] ?? 0 );
        }

        return $total;
    }
}
