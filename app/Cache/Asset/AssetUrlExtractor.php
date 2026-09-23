<?php

namespace Beky\CachePilot\Cache\Asset;

defined( 'ABSPATH' ) || exit;

/**
 * Extracts asset URLs from HTML documents.
 */
final class AssetUrlExtractor
{
    /**
     * @return string[]
     */
    public function extractFromHtml( string $html, ?string $pageUrl = null ): array
    {
        if ( '' === trim( $html ) ) {
            return [];
        }

        $baseUrl = $pageUrl ?: home_url( '/' );
        $urls    = [];

        if ( preg_match_all( '/<link\b[^>]*>/i', $html, $linkMatches ) ) {
            foreach ( $linkMatches[0] as $tag ) {
                if ( preg_match( '/\brel=["\']([^"\']+)["\']/i', $tag, $relMatch ) ) {
                    $rel = strtolower( $relMatch[1] );
                    if ( false === strpos( $rel, 'stylesheet' )
                        && false === strpos( $rel, 'preload' )
                        && false === strpos( $rel, 'icon' ) ) {
                        continue;
                    }
                }
                $href = $this->extractAttribute( $tag, 'href' );
                if ( '' !== $href ) {
                    $urls[] = $href;
                }
            }
        }

        if ( preg_match_all( '/<script\b[^>]*>/i', $html, $scriptMatches ) ) {
            foreach ( $scriptMatches[0] as $tag ) {
                $src = $this->extractAttribute( $tag, 'src' );
                if ( '' !== $src ) {
                    $urls[] = $src;
                }
            }
        }

        if ( preg_match_all( '/<img\b[^>]*>/i', $html, $imgMatches ) ) {
            foreach ( $imgMatches[0] as $tag ) {
                $src = $this->extractAttribute( $tag, 'src' );
                if ( '' !== $src ) {
                    $urls[] = $src;
                }
                $srcset = $this->extractAttribute( $tag, 'srcset' );
                if ( '' !== $srcset ) {
                    $urls = array_merge( $urls, $this->parseSrcset( $srcset ) );
                }
            }
        }

        if ( preg_match_all( '/<(?:video|source|audio)\b[^>]*>/i', $html, $mediaMatches ) ) {
            foreach ( $mediaMatches[0] as $tag ) {
                foreach ( [ 'src', 'poster', 'data-src' ] as $attr ) {
                    $value = $this->extractAttribute( $tag, $attr );
                    if ( '' !== $value ) {
                        $urls[] = $value;
                    }
                }
            }
        }

        // Elementor / builder hosted background video URLs in data-settings JSON.
        if ( preg_match_all( '/\b(?:background_video_link|background_video|hosted_url|video_link)\s*[:=]\s*["\']([^"\']+)["\']/i', $html, $videoSettingMatches ) ) {
            foreach ( $videoSettingMatches[1] as $videoUrl ) {
                $urls[] = $videoUrl;
            }
        }

        if ( preg_match_all( '/\bsrcset=["\']([^"\']+)["\']/i', $html, $srcsetMatches ) ) {
            foreach ( $srcsetMatches[1] as $srcset ) {
                $urls = array_merge( $urls, $this->parseSrcset( $srcset ) );
            }
        }

        if ( preg_match_all( '/style=["\']([^"\']+)["\']/i', $html, $styleMatches ) ) {
            foreach ( $styleMatches[1] as $inlineStyle ) {
                $urls = array_merge( $urls, $this->extractUrlsFromCss( $inlineStyle ) );
            }
        }

        return $this->normalizeUnique( $urls, $baseUrl );
    }

    /**
     * @return string[]
     */
    public function extractUrlsFromCss( string $css, ?string $baseUrl = null ): array
    {
        $urls = [];
        $base = $baseUrl ?: home_url( '/' );

        if ( preg_match_all( '/@import\s+(?:url\(\s*)?["\']?([^"\')\s;]+)["\']?\s*\)?/i', $css, $imports ) ) {
            foreach ( $imports[1] as $importUrl ) {
                $urls[] = $importUrl;
            }
        }

        if ( preg_match_all( '/url\(\s*["\']?([^"\')\s]+)["\']?\s*\)/i', $css, $urlMatches ) ) {
            foreach ( $urlMatches[1] as $url ) {
                $urls[] = $url;
            }
        }

        return $this->normalizeUnique( $urls, $base );
    }

    private function extractAttribute( string $tag, string $attribute ): string
    {
        $pattern = '/\b' . preg_quote( $attribute, '/' ) . '=["\']([^"\']+)["\']/i';
        if ( preg_match( $pattern, $tag, $match ) ) {
            return trim( $match[1] );
        }

        return '';
    }

    /**
     * @return string[]
     */
    private function parseSrcset( string $srcset ): array
    {
        $urls = [];
        $parts = explode( ',', $srcset );

        foreach ( $parts as $part ) {
            $part = trim( $part );
            if ( '' === $part ) {
                continue;
            }
            $segments = preg_split( '/\s+/', $part );
            if ( is_array( $segments ) && ! empty( $segments[0] ) ) {
                $urls[] = $segments[0];
            }
        }

        return $urls;
    }

    /**
     * @param string[] $urls
     * @return string[]
     */
    private function normalizeUnique( array $urls, string $baseUrl ): array
    {
        $normalized = [];

        foreach ( $urls as $url ) {
            if ( AssetUrlNormalizer::isSkippableScheme( $url ) ) {
                continue;
            }

            // Skip remote embed pages; only cache self-hosted / CDN video files.
            $lower = strtolower( $url );
            if ( preg_match( '#(youtube\.com|youtu\.be|vimeo\.com|dailymotion\.com)#', $lower )
                && ! preg_match( '/\.(mp4|webm|ogg|ogv|m4v|mov)(?:\?|$)/i', $lower ) ) {
                continue;
            }

            $abs = AssetUrlNormalizer::normalize( $url, $baseUrl );
            if ( '' !== $abs ) {
                $normalized[ $abs ] = true;
            }
        }

        return array_keys( $normalized );
    }
}
