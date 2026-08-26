<?php

namespace Beky\CachePilot\Assets;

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

        if ( $this->isHtmlAlreadyLcpOptimized( $html ) ) {
            return $html;
        }

        $candidate = $this->findLcpImage( $html );
        if ( null === $candidate ) {
            return $html;
        }

        if ( 'img' === ( $candidate['type'] ?? 'img' ) && '' !== ( $candidate['tag'] ?? '' ) ) {
            $html = $this->applyFetchPriorityToCandidate( $html, $candidate );
        }

        $html = $this->injectPreloadIntoHead( $html, $candidate );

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
     * @param array{url: string, tag: string, srcset: string, type?: string, source?: string} $candidate
     */
    private function applyFetchPriorityToCandidate( string $html, array $candidate ): string
    {
        $tag = $candidate['tag'];
        if ( '' === $tag || false !== stripos( $tag, 'fetchpriority' ) ) {
            return $html;
        }

        $cleanTag = preg_replace( '/\sloading\s*=\s*["\'][^"\']*["\']/i', '', $tag );
        $cleanTag = is_string( $cleanTag ) ? $cleanTag : $tag;

        $replacement = preg_replace( '/<img\b/i', '<img fetchpriority="high" loading="eager" decoding="async" ', $cleanTag, 1 );
        if ( ! is_string( $replacement ) || $replacement === $cleanTag ) {
            return $html;
        }

        return str_replace( $tag, $replacement, $html );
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
