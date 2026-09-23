<?php

namespace Beky\CachePilot\Cache\Asset;

defined( 'ABSPATH' ) || exit;

/**
 * Rewrites original asset URLs to mirrored public URLs in HTML.
 */
final class AssetHtmlRewriter
{
    /**
     * @param array<string, string> $urlMap original => mirrored
     */
    public function rewrite( string $html, array $urlMap ): string
    {
        if ( '' === $html || [] === $urlMap ) {
            return $html;
        }

        uksort(
            $urlMap,
            static function ( string $a, string $b ): int {
                return strlen( $b ) <=> strlen( $a );
            }
        );

        foreach ( $urlMap as $original => $mirrored ) {
            if ( '' === $original || '' === $mirrored || $original === $mirrored ) {
                continue;
            }
            $html = str_replace( $original, $mirrored, $html );
        }

        return $html;
    }
}
