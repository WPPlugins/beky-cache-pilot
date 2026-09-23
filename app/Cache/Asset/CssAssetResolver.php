<?php

namespace Beky\CachePilot\Cache\Asset;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves nested assets inside mirrored CSS and rewrites URLs.
 */
final class CssAssetResolver
{
    private AssetMirror $mirror;

    private AssetUrlExtractor $extractor;

    public function __construct( AssetMirror $mirror, AssetUrlExtractor $extractor )
    {
        $this->mirror    = $mirror;
        $this->extractor = $extractor;
    }

    /**
     * @return array{css: string, url_map: array<string, string>}
     */
    public function process( string $css, string $cssUrl ): array
    {
        $urlMap  = [];
        $baseUrl = $cssUrl;

        $nestedUrls = $this->extractor->extractUrlsFromCss( $css, $baseUrl );
        foreach ( $nestedUrls as $nestedUrl ) {
            $mirrored = $this->mirror->mirror( $nestedUrl );
            if ( null !== $mirrored && '' !== $mirrored['public_url'] ) {
                $urlMap[ $nestedUrl ] = $mirrored['public_url'];
            }
        }

        $rewritten = $this->rewriteCssUrls( $css, $urlMap );

        return [
            'css'     => $rewritten,
            'url_map' => $urlMap,
        ];
    }

    /**
     * @param array<string, string> $urlMap
     */
    private function rewriteCssUrls( string $css, array $urlMap ): string
    {
        if ( [] === $urlMap ) {
            return $css;
        }

        uksort(
            $urlMap,
            static function ( string $a, string $b ): int {
                return strlen( $b ) <=> strlen( $a );
            }
        );

        foreach ( $urlMap as $original => $replacement ) {
            $css = str_replace( $original, $replacement, $css );
        }

        return $css;
    }
}
