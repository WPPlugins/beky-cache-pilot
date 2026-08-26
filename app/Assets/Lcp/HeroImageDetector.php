<?php

namespace Beky\CachePilot\Assets\Lcp;

/**
 * Site-aware hero / LCP image detection (Elementor, Divi, Bricks, WooCommerce, WordPress core).
 */
final class HeroImageDetector
{
    /**
     * @return array{url: string, tag: string, srcset: string, type: string, source: string, priority: int}|null
     */
    public function detect( string $html ): ?array
    {
        if ( '' === trim( $html ) ) {
            return null;
        }

        $ctx = LcpDetectionContext::fromCurrentRequest( $html );
        $candidates = [];

        $this->collectForContext( $html, $ctx, $candidates );

        $candidates = (array) apply_filters( 'beky_cachepilot_lcp_hero_candidates', $candidates, $html, $ctx );

        if ( [] === $candidates ) {
            return null;
        }

        usort( $candidates, [ LcpImageCandidate::class, 'compare' ] );

        $best = $this->resolveWinner( $candidates, $html );
        $filtered = apply_filters( 'beky_cachepilot_lcp_hero_candidate', $best, $html, $ctx );

        return is_array( $filtered ) && ! empty( $filtered['url'] ) ? $filtered : $best;
    }

    /**
     * Prefer a real above-the-fold <img> over CSS backgrounds (background preload can steal bandwidth from the true LCP).
     *
     * @param array<int, array<string, mixed>> $candidates
     * @return array<string, mixed>
     */
    private function resolveWinner( array $candidates, string $html ): array
    {
        $best = $candidates[0];
        if ( 'background' !== ( $best['type'] ?? 'img' ) ) {
            return $best;
        }

        $aboveFold = $this->extractAboveFold( $html );

        $bestImg = null;
        foreach ( $candidates as $candidate ) {
            if ( 'img' !== ( $candidate['type'] ?? '' ) || '' === ( $candidate['tag'] ?? '' ) ) {
                continue;
            }

            if ( (int) ( $candidate['priority'] ?? 0 ) < 75 ) {
                continue;
            }

            if ( '' !== $aboveFold && false !== strpos( $aboveFold, (string) $candidate['tag'] ) ) {
                if ( null === $bestImg || (int) $candidate['priority'] > (int) $bestImg['priority'] ) {
                    $bestImg = $candidate;
                }
            }
        }

        if ( null !== $bestImg ) {
            return $bestImg;
        }

        foreach ( $candidates as $candidate ) {
            if ( 'img' === ( $candidate['type'] ?? '' ) && (int) ( $candidate['priority'] ?? 0 ) >= 85 ) {
                return $candidate;
            }
        }

        return $best;
    }

    private function extractAboveFold( string $html ): string
    {
        $body = $html;
        if ( preg_match( '/<body\b[^>]*>([\s\S]{0,16000})/i', $html, $m ) ) {
            $body = (string) $m[1];
        }

        return $body;
    }

    /**
     * @param LcpDetectionContext $ctx
     * @param array<int, array<string, mixed>> $candidates
     */
    private function collectForContext( string $html, LcpDetectionContext $ctx, array &$candidates ): void
    {
        if ( null !== $ctx->postThumbnailUrl && '' !== $ctx->postThumbnailUrl ) {
            $this->pushBackground( $candidates, $ctx->postThumbnailUrl, 'wordpress_featured', 88 );
        }

        if ( $ctx->htmlHasElementor || 'elementor' === $ctx->builder ) {
            $this->collectElementor( $html, $candidates );
        }

        if ( $ctx->htmlHasDivi || 'divi' === $ctx->builder ) {
            $this->collectDivi( $html, $candidates );
        }

        if ( $ctx->htmlHasBricks || 'bricks' === $ctx->builder ) {
            $this->collectBricks( $html, $candidates );
        }

        if ( 'product' === $ctx->pageType || $ctx->htmlHasWooCommerce ) {
            $this->collectWooCommerce( $html, $candidates, $ctx );
        }

        $this->collectOpenGraph( $html, $candidates );
        $this->collectCoverBlocks( $html, $candidates );
        $this->collectPictureElements( $html, $candidates );
        $this->collectHeroClassImages( $html, $candidates );
        $this->collectMainContentImages( $html, $candidates, $ctx );
    }

    /**
     * @param array<int, array<string, mixed>> $candidates
     */
    private function collectElementor( string $html, array &$candidates ): void
    {
        $content = $this->extractElementorContent( $html );
        if ( '' === $content ) {
            $content = $html;
        }

        if ( preg_match( '/<div[^>]*\belementor-section\b[^>]*>[\s\S]*?<img\b([^>]*?)>/i', $content, $firstSectionImg ) ) {
            $parsed = $this->parseImgTag( $firstSectionImg[1], (string) $firstSectionImg[0], 'elementor_first_section_img', 98 );
            if ( null !== $parsed ) {
                $candidates[] = $parsed;
            }
        }

        if ( preg_match( '/<div[^>]*\belementor-section\b[^>]*data-settings=(["\'])(.*?)\1/i', $content, $m ) ) {
            $url = $this->urlFromElementorDataSettings( $m[2] );
            if ( '' !== $url ) {
                $this->pushBackground( $candidates, $url, 'elementor_data_settings', 68 );
            }
        }

        if ( preg_match( '/<div[^>]*\belementor-section\b[^>]*style=["\'][^"\']*background-image:\s*url\(\s*[\'"]?([^\'")]+)/i', $content, $style ) ) {
            $this->pushBackground( $candidates, $style[1], 'elementor_section_style', 66 );
        }

        if ( preg_match( '/<div[^>]*\belementor-background-slideshow\b[^>]*>[\s\S]*?<img\b([^>]*?)>/i', $content, $slide ) ) {
            $parsed = $this->parseImgTag( $slide[1], (string) $slide[0], 'elementor_slideshow', 93 );
            if ( null !== $parsed ) {
                $candidates[] = $parsed;
            }
        }

        if ( preg_match( '/<div[^>]*\belementor-widget(?:-wrap)?\b[^>]*\belementor-widget-image\b[^>]*>[\s\S]*?<img\b([^>]*?)>/i', $content, $widgetImg ) ) {
            $parsed = $this->parseImgTag( $widgetImg[1], (string) $widgetImg[0], 'elementor_widget_image', 92 );
            if ( null !== $parsed ) {
                $candidates[] = $parsed;
            }
        }

        $this->collectHeroClassImages( $content, $candidates, 90, 'elementor_hero_class' );
    }

    /**
     * @param array<int, array<string, mixed>> $candidates
     */
    private function collectDivi( string $html, array &$candidates ): void
    {
        if ( preg_match( '/<div[^>]*\bet_pb_section\b[^>]*style=["\'][^"\']*background-image:\s*url\(\s*[\'"]?([^\'")]+)/i', $html, $m ) ) {
            $this->pushBackground( $candidates, $m[1], 'divi_section_bg', 66 );
        }

        if ( preg_match( '/<div[^>]*\bet_pb_section\b[^>]*>[\s\S]*?<img\b([^>]*?)>/i', $html, $img ) ) {
            $parsed = $this->parseImgTag( $img[1], (string) $img[0], 'divi_section_img', 85 );
            if ( null !== $parsed ) {
                $candidates[] = $parsed;
            }
        }
    }

    /**
     * @param array<int, array<string, mixed>> $candidates
     */
    private function collectBricks( string $html, array &$candidates ): void
    {
        if ( preg_match( '/<div[^>]*\b(bricks-)?background\b[^>]*style=["\'][^"\']*background-image:\s*url\(\s*[\'"]?([^\'")]+)/i', $html, $m ) ) {
            $this->pushBackground( $candidates, $m[2], 'bricks_background', 66 );
        }

        if ( preg_match( '/<section[^>]*\bbrxe-section\b[^>]*>[\s\S]*?<img\b([^>]*?)>/i', $html, $img ) ) {
            $parsed = $this->parseImgTag( $img[1], (string) $img[0], 'bricks_section_img', 86 );
            if ( null !== $parsed ) {
                $candidates[] = $parsed;
            }
        }
    }

    /**
     * @param array<int, array<string, mixed>> $candidates
     * @param LcpDetectionContext $ctx
     */
    private function collectWooCommerce( string $html, array &$candidates, LcpDetectionContext $ctx ): void
    {
        if ( 'product' === $ctx->pageType ) {
            if ( preg_match( '/<div[^>]*\bwoocommerce-product-gallery\b[^>]*>[\s\S]*?<img\b([^>]*?)>/i', $html, $gallery ) ) {
                $parsed = $this->parseImgTag( $gallery[1], (string) $gallery[0], 'woocommerce_gallery', 97 );
                if ( null !== $parsed ) {
                    $candidates[] = $parsed;
                }
            }
        }

        if ( preg_match( '/<img[^>]*\bwp-post-image\b[^>]*>/i', $html, $match ) && preg_match( '/<img\b([^>]*?)>/i', $match[0], $attrs ) ) {
            $parsed = $this->parseImgTag( $attrs[1], (string) $attrs[0], 'woocommerce_post_image', 80 );
            if ( null !== $parsed ) {
                $candidates[] = $parsed;
            }
        }
    }

    /**
     * @param array<int, array<string, mixed>> $candidates
     */
    private function collectOpenGraph( string $html, array &$candidates ): void
    {
        if ( preg_match( '/<meta[^>]+property=["\']og:image["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $m )
            || preg_match( '/<meta[^>]+content=["\']([^"\']+)["\'][^>]+property=["\']og:image["\']/i', $html, $m ) ) {
            $this->pushBackground( $candidates, $m[1], 'open_graph', 70 );
        }
    }

    /**
     * @param array<int, array<string, mixed>> $candidates
     */
    private function collectCoverBlocks( string $html, array &$candidates ): void
    {
        if ( preg_match( '/<div[^>]*\bwp-block-cover\b[^>]*style=["\'][^"\']*background-image:\s*url\(\s*[\'"]?([^\'")]+)/i', $html, $m ) ) {
            $this->pushBackground( $candidates, $m[1], 'wp_block_cover', 82 );
        }

        if ( preg_match( '/<img[^>]*\bwp-block-cover__image-background\b[^>]*>/i', $html, $match ) && preg_match( '/<img\b([^>]*?)>/i', $match[0], $attrs ) ) {
            $parsed = $this->parseImgTag( $attrs[1], (string) $attrs[0], 'wp_block_cover_img', 84 );
            if ( null !== $parsed ) {
                $candidates[] = $parsed;
            }
        }
    }

    /**
     * @param array<int, array<string, mixed>> $candidates
     */
    private function collectPictureElements( string $html, array &$candidates ): void
    {
        if ( ! preg_match( '/<picture\b[^>]*>([\s\S]*?)<\/picture>/i', $html, $picture ) ) {
            return;
        }

        $fragment = (string) $picture[1];
        $url = '';
        $srcset = '';

        if ( preg_match( '/<source[^>]+srcset=["\']([^"\']+)["\']/i', $fragment, $source ) ) {
            $srcset = (string) $source[1];
            $url = $this->largestUrlFromSrcset( $srcset );
        }

        if ( '' === $url && preg_match( '/<img\b([^>]*?)>/i', $fragment, $img ) ) {
            $parsed = $this->parseImgTag( $img[1], (string) $img[0], 'picture', 78 );
            if ( null !== $parsed ) {
                $candidates[] = $parsed;

                return;
            }
        }

        if ( '' !== $url ) {
            $this->pushBackground( $candidates, $url, 'picture_source', 78 );
        }
    }

    /**
     * @param array<int, array<string, mixed>> $candidates
     */
    private function collectHeroClassImages( string $html, array &$candidates, int $priority = 75, string $source = 'hero_class' ): void
    {
        if ( ! preg_match_all(
            '/<(?:section|div|header|article)[^>]*\bclass=["\'][^"\']*(?:hero|banner|jumbotron|masthead|page-hero|performance-shop|elementor-top-section)[^"\']*["\'][^>]*>([\s\S]{0,8000}?)<\/(?:section|div|header|article)>/i',
            $html,
            $blocks,
            PREG_SET_ORDER
        ) ) {
            return;
        }

        foreach ( $blocks as $block ) {
            if ( ! preg_match( '/<img\b([^>]*?)>/i', (string) $block[1], $img ) ) {
                continue;
            }

            $parsed = $this->parseImgTag( $img[1], (string) $img[0], $source, $priority );
            if ( null !== $parsed ) {
                $candidates[] = $parsed;

                return;
            }
        }
    }

    /**
     * @param array<int, array<string, mixed>> $candidates
     * @param LcpDetectionContext $ctx
     */
    private function collectMainContentImages( string $html, array &$candidates, LcpDetectionContext $ctx ): void
    {
        $scan = $this->extractMainContent( $html );
        if ( '' === $scan ) {
            $scan = $this->extractBody( $html );
        }
        if ( '' === $scan ) {
            $scan = $html;
        }

        if ( ! preg_match_all( '/<img\b([^>]*?)>/i', $scan, $matches, PREG_SET_ORDER ) ) {
            return;
        }

        $priority = 'front_page' === $ctx->pageType ? 60 : 50;
        $matches = (array) apply_filters( 'beky_cachepilot_lcp_img_candidates', $matches, $html );

        foreach ( $matches as $match ) {
            if ( ! is_array( $match ) || empty( $match[1] ) ) {
                continue;
            }

            $parsed = $this->parseImgTag( $match[1], (string) ( $match[0] ?? '' ), 'main_content_img', $priority );
            if ( null !== $parsed ) {
                $candidates[] = $parsed;

                return;
            }
        }
    }

    /**
     * @param array<int, array<string, mixed>> $candidates
     */
    private function pushBackground( array &$candidates, string $rawUrl, string $source, int $priority ): void
    {
        $url = LcpImageCandidate::normalizeUrl( $rawUrl );
        if ( '' === $url || LcpImageCandidate::isSkippableUrl( $url, $source ) ) {
            return;
        }

        $candidates[] = LcpImageCandidate::background( $url, $source, $priority );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function parseImgTag( string $attrs, string $fullTag, string $source, int $priority ): ?array
    {
        $lower = strtolower( $attrs );

        if ( false !== strpos( $lower, 'fetchpriority=high' ) ) {
            if ( preg_match( '/\bsrc\s*=\s*["\']([^"\']+)["\']/i', $attrs, $srcMatch ) ) {
                $url = LcpImageCandidate::normalizeUrl( (string) $srcMatch[1] );
                if ( '' !== $url && ! LcpImageCandidate::isSkippableUrl( $url, $attrs ) ) {
                    return LcpImageCandidate::img( $url, $fullTag, '', $source . '_fetchpriority', $priority + 5 );
                }
            }
        }

        if ( false !== strpos( $lower, 'loading=' ) && false === strpos( $lower, 'loading="eager"' ) && false === strpos( $lower, "loading='eager'" ) ) {
            if ( false === strpos( $lower, 'elementor' ) && false === strpos( $lower, 'wp-post-image' ) ) {
                return null;
            }
        }

        if ( false === preg_match( '/\bsrc\s*=\s*["\']([^"\']+)["\']/i', $attrs, $srcMatch ) ) {
            return null;
        }

        $url = LcpImageCandidate::normalizeUrl( (string) $srcMatch[1] );
        if ( '' === $url || LcpImageCandidate::isSkippableUrl( $url, $attrs ) ) {
            return null;
        }

        if ( preg_match( '/\bwidth\s*=\s*["\'](\d+)["\']/i', $attrs, $w ) && (int) $w[1] < 80 ) {
            return null;
        }

        if ( preg_match( '/\bheight\s*=\s*["\'](\d+)["\']/i', $attrs, $h ) && (int) $h[1] < 80 ) {
            return null;
        }

        $srcset = '';
        if ( preg_match( '/\bsrcset\s*=\s*["\']([^"\']+)["\']/i', $attrs, $setMatch ) ) {
            $srcset = (string) $setMatch[1];
        }

        if ( false !== strpos( $lower, 'wp-post-image' ) ) {
            $priority += 8;
        }

        return LcpImageCandidate::img( $url, $fullTag, $srcset, $source, $priority );
    }

    private function urlFromElementorDataSettings( string $raw ): string
    {
        $decoded = html_entity_decode( $raw, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        $decoded = str_replace( '\\/', '/', $decoded );

        if ( preg_match( '/"background_image"\s*:\s*\{\s*"url"\s*:\s*"([^"]+)"/', $decoded, $m ) ) {
            return LcpImageCandidate::normalizeUrl( $m[1] );
        }

        if ( preg_match( '/background_image.*?url["\']?\s*:\s*["\']([^"\']+)/i', $decoded, $m ) ) {
            return LcpImageCandidate::normalizeUrl( $m[1] );
        }

        return '';
    }

    private function largestUrlFromSrcset( string $srcset ): string
    {
        $bestUrl = '';
        $bestWidth = 0;

        foreach ( explode( ',', $srcset ) as $part ) {
            $part = trim( $part );
            if ( '' === $part ) {
                continue;
            }

            if ( preg_match( '/^(\S+)\s+(\d+)w$/', $part, $m ) ) {
                $width = (int) $m[2];
                if ( $width >= $bestWidth ) {
                    $bestWidth = $width;
                    $bestUrl = $m[1];
                }
            } elseif ( '' === $bestUrl ) {
                $bestUrl = preg_split( '/\s+/', $part )[0];
            }
        }

        return LcpImageCandidate::normalizeUrl( $bestUrl );
    }

    private function extractElementorContent( string $html ): string
    {
        if ( preg_match( '/<div[^>]*\belementor\b[^>]*\blocation\b[^>]*\bcontent\b[^>]*>([\s\S]*?)<\/div>\s*<\/div>\s*<\/div>/i', $html, $m ) ) {
            return (string) $m[1];
        }

        if ( preg_match( '/<div[^>]*\belementor\b[^>]*>([\s\S]*?)<\/div>\s*<footer/i', $html, $m ) ) {
            return (string) $m[1];
        }

        return $this->extractMainContent( $html );
    }

    private function extractBody( string $html ): string
    {
        if ( preg_match( '/<body\b[^>]*>([\s\S]*)<\/body>/i', $html, $m ) ) {
            return (string) $m[1];
        }

        return '';
    }

    private function extractMainContent( string $html ): string
    {
        $patterns = [
            '/<main\b[^>]*>([\s\S]*?)<\/main>/i',
            '/<article\b[^>]*>([\s\S]*?)<\/article>/i',
        ];

        foreach ( $patterns as $pattern ) {
            if ( preg_match( $pattern, $html, $m ) && '' !== trim( $m[1] ) ) {
                return (string) $m[1];
            }
        }

        $body = $this->extractBody( $html );
        if ( '' !== $body && preg_match( '/<\/header>([\s\S]+)/i', $body, $afterHeader ) ) {
            return (string) $afterHeader[1];
        }

        return '';
    }
}
