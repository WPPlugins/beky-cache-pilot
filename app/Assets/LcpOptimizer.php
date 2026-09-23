<?php

namespace Beky\CachePilot\Assets;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Assets\Lcp\HeroImageDetector;

/**
 * Improves LCP via fetchpriority=high on the hero image and <link rel="preload" as="image">.
 * Hero detection is site-aware (Elementor backgrounds, Divi, Bricks, WooCommerce, core blocks).
 */
final class LcpOptimizer
{
    private AssetSettings $settings;

    private ?HeroImageDetector $detector = null;

    public function __construct( AssetSettings $settings )
    {
        $this->settings = $settings;
    }

    public function isEnabled(): bool
    {
        return $this->settings->isLcpOptimizationEnabled();
    }

    public function optimizeHtml( string $html ): string
    {
        if ( ! $this->isEnabled() || '' === trim( $html ) ) {
            return $html;
        }

        // Preload-only passes must still be able to stamp fetchpriority on the matching <img>.
        if ( $this->hasFetchPriorityHighOnImage( $html ) && $this->isHtmlAlreadyLcpOptimized( $html ) ) {
            return $html;
        }

        $candidate = $this->findLcpImage( $html );
        if ( null === $candidate ) {
            return $html;
        }

        $html = $this->ensureFetchPriorityOnHtml( $html, $candidate );

        if ( ! $this->isHtmlAlreadyLcpOptimized( $html ) ) {
            $html = $this->injectPreloadIntoHead( $html, $candidate );
        }

        return (string) apply_filters( 'beky_cachepilot_lcp_optimized_html', $html, $candidate );
    }

    /**
     * @return string|null Absolute image URL for Link response header.
     */
    public function getPreloadUrl( string $html ): ?string
    {
        if ( ! $this->isEnabled() ) {
            return null;
        }

        $baked = $this->getPreloadUrlFromHtml( $html );
        if ( null !== $baked && '' !== $baked ) {
            return $baked;
        }

        $candidate = $this->findLcpImage( $html );

        return null !== $candidate && '' !== $candidate['url'] ? $candidate['url'] : null;
    }

    /**
     * @return array{url: string, tag: string, srcset: string, type: string, source: string}|null
     */
    private function findLcpImage( string $html ): ?array
    {
        $detected = $this->getDetector()->detect( $html );
        if ( null === $detected || '' === ( $detected['url'] ?? '' ) ) {
            return null;
        }

        return [
            'url' => (string) $detected['url'],
            'tag' => (string) ( $detected['tag'] ?? '' ),
            'srcset' => (string) ( $detected['srcset'] ?? '' ),
            'type' => (string) ( $detected['type'] ?? 'img' ),
            'source' => (string) ( $detected['source'] ?? '' ),
        ];
    }

    private function getDetector(): HeroImageDetector
    {
        if ( null === $this->detector ) {
            $this->detector = new HeroImageDetector();
        }

        return $this->detector;
    }

    /**
     * Always try to put fetchpriority=high on a real <img> (PageSpeed LCP audit).
     *
     * @param array{url: string, tag: string, srcset: string, type?: string, source?: string} $candidate
     */
    private function ensureFetchPriorityOnHtml( string $html, array $candidate ): string
    {
        if ( $this->hasFetchPriorityHighOnImage( $html ) ) {
            return $html;
        }

        if ( 'img' === ( $candidate['type'] ?? 'img' ) && '' !== ( $candidate['tag'] ?? '' ) ) {
            $updated = $this->applyFetchPriorityToCandidate( $html, $candidate );
            if ( $updated !== $html || $this->hasFetchPriorityHighOnImage( $updated ) ) {
                return $updated;
            }
        }

        $byUrl = $this->applyFetchPriorityByUrl( $html, (string) $candidate['url'] );
        if ( $byUrl !== $html ) {
            return $byUrl;
        }

        return $this->applyFetchPriorityToFirstContentImage( $html );
    }

    /**
     * @param array{url: string, tag: string, srcset: string, type?: string, source?: string} $candidate
     */
    private function applyFetchPriorityToCandidate( string $html, array $candidate ): string
    {
        $tag = $candidate['tag'];
        if ( '' === $tag ) {
            return $html;
        }

        if ( false !== stripos( $tag, 'fetchpriority' ) ) {
            return $this->upgradeExistingFetchPriority( $html, $tag );
        }

        $replacement = $this->rewriteImgTagWithFetchPriority( $tag );
        if ( '' === $replacement || $replacement === $tag ) {
            return $html;
        }

        return str_replace( $tag, $replacement, $html );
    }

    private function applyFetchPriorityByUrl( string $html, string $url ): string
    {
        $url = trim( $url );
        if ( '' === $url ) {
            return $html;
        }

        $basename = basename( (string) ( wp_parse_url( $url, PHP_URL_PATH ) ?: '' ) );
        if ( '' === $basename || ! preg_match_all( '/<img\b[^>]*>/i', $html, $matches ) ) {
            return $html;
        }

        foreach ( $matches[0] as $tag ) {
            if ( false !== stripos( $tag, 'fetchpriority="high"' ) || false !== stripos( $tag, "fetchpriority='high'" ) ) {
                return $html;
            }

            $haystack = $tag;
            if ( false === stripos( $haystack, $url ) && ( '' === $basename || false === stripos( $haystack, $basename ) ) ) {
                continue;
            }

            $replacement = $this->rewriteImgTagWithFetchPriority( $tag );
            if ( '' !== $replacement && $replacement !== $tag ) {
                return str_replace( $tag, $replacement, $html );
            }
        }

        return $html;
    }

    /**
     * Fallback: first reasonably-sized content image in the body.
     */
    private function applyFetchPriorityToFirstContentImage( string $html ): string
    {
        if ( ! preg_match_all( '/<img\b[^>]*>/i', $html, $matches ) ) {
            return $html;
        }

        foreach ( $matches[0] as $tag ) {
            $lower = strtolower( $tag );
            if ( false !== strpos( $lower, 'fetchpriority="high"' ) || false !== strpos( $lower, "fetchpriority='high'" ) ) {
                return $html;
            }

            if ( preg_match( '/\b(?:logo|avatar|emoji|icon|sprite|gravatar|wp-smiley)\b/i', $lower ) ) {
                continue;
            }

            if ( preg_match( '/\bwidth\s*=\s*["\'](\d+)["\']/i', $tag, $w ) && (int) $w[1] > 0 && (int) $w[1] < 80 ) {
                continue;
            }

            $replacement = $this->rewriteImgTagWithFetchPriority( $tag );
            if ( '' !== $replacement && $replacement !== $tag ) {
                return str_replace( $tag, $replacement, $html );
            }
        }

        return $html;
    }

    private function rewriteImgTagWithFetchPriority( string $tag ): string
    {
        if ( ! preg_match( '/<img\b/i', $tag ) ) {
            return $tag;
        }

        $cleanTag = preg_replace( '/\sloading\s*=\s*["\'][^"\']*["\']/i', '', $tag );
        $cleanTag = is_string( $cleanTag ) ? $cleanTag : $tag;
        $cleanTag = preg_replace( '/\sfetchpriority\s*=\s*["\'][^"\']*["\']/i', '', $cleanTag );
        $cleanTag = is_string( $cleanTag ) ? $cleanTag : $tag;
        $cleanTag = preg_replace( '/\sdecoding\s*=\s*["\'][^"\']*["\']/i', '', $cleanTag );
        $cleanTag = is_string( $cleanTag ) ? $cleanTag : $tag;

        $replacement = preg_replace(
            '/<img\b/i',
            '<img fetchpriority="high" loading="eager" decoding="async" ',
            $cleanTag,
            1
        );

        return is_string( $replacement ) ? $replacement : $tag;
    }

    private function upgradeExistingFetchPriority( string $html, string $tag ): string
    {
        if ( false !== stripos( $tag, 'fetchpriority="high"' ) || false !== stripos( $tag, "fetchpriority='high'" ) ) {
            $withEager = preg_replace( '/\sloading\s*=\s*["\']lazy["\']/i', ' loading="eager"', $tag );
            if ( is_string( $withEager ) && $withEager !== $tag ) {
                return str_replace( $tag, $withEager, $html );
            }

            return $html;
        }

        return $this->applyFetchPriorityToCandidate(
            $html,
            [
                'tag' => $tag,
                'url' => '',
                'srcset' => '',
            ]
        );
    }

    /**
     * @param array{url: string, tag: string, srcset: string, type?: string, source?: string} $candidate
     */
    private function injectPreloadIntoHead( string $html, array $candidate ): string
    {
        if ( false === stripos( $html, '</head>' ) ) {
            return $html;
        }

        $href = esc_url( $candidate['url'] );
        if ( '' === $href ) {
            return $html;
        }

        if ( $this->hasExistingImagePreload( $html, $href ) ) {
            return $html;
        }

        $source = esc_attr( (string) ( $candidate['source'] ?? 'auto' ) );
        $link = sprintf(
            '<link rel="preload" as="image" href="%s" fetchpriority="high" data-beky-cachepilot-lcp="%s"',
            $href,
            $source
        );

        if ( '' !== $candidate['srcset'] ) {
            $link .= sprintf( ' imagesrcset="%s"', esc_attr( $candidate['srcset'] ) );
        }

        $link .= " />\n";

        $replaced = preg_replace( '/<\/head>/i', $link . '</head>', $html, 1 );

        return is_string( $replaced ) ? $replaced : $html;
    }

    private function isHtmlAlreadyLcpOptimized( string $html ): bool
    {
        return false !== stripos( $html, 'data-beky-cachepilot-lcp=' );
    }

    private function hasFetchPriorityHighOnImage( string $html ): bool
    {
        return (bool) preg_match( '/<img\b[^>]*\bfetchpriority\s*=\s*["\']high["\']/i', $html );
    }

    private function hasExistingImagePreload( string $html, string $href ): bool
    {
        if ( $this->isHtmlAlreadyLcpOptimized( $html ) ) {
            return true;
        }

        $quoted = preg_quote( $href, '/' );

        return (bool) preg_match(
            '/<link[^>]+rel=["\']preload["\'][^>]+as=["\']image["\'][^>]+href=["\']' . $quoted . '["\']/i',
            $html
        ) || (bool) preg_match(
            '/<link[^>]+href=["\']' . $quoted . '["\'][^>]+rel=["\']preload["\'][^>]+as=["\']image["\']/i',
            $html
        );
    }

    /**
     * URL from baked-in preload (avoids re-detection picking a different resource on cache HIT).
     */
    public function getPreloadUrlFromHtml( string $html ): ?string
    {
        if ( preg_match( '/<link[^>]+data-beky-cachepilot-lcp[^>]+href=["\']([^"\']+)["\']/i', $html, $m ) ) {
            return (string) $m[1];
        }

        if ( preg_match( '/<link[^>]+href=["\']([^"\']+)["\'][^>]+data-beky-cachepilot-lcp/i', $html, $m ) ) {
            return (string) $m[1];
        }

        return null;
    }
}
