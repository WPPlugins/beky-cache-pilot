<?php

namespace Beky\CachePilot\Cache\Page;

/**
 * Re-injects enqueued stylesheet tags when builder output buffers drop part of wp_head.
 */
final class PageCacheHeadStyleReplenisher
{
    public static function replenish( string $html ): string
    {
        if ( PageCacheHtmlInspector::headHasEssentialFrontendStyles( $html ) ) {
            return $html;
        }

        if ( false === stripos( $html, '</head>' ) ) {
            return $html;
        }

        $injection = self::captureMissingEnqueuedStyleTags( $html );
        if ( '' === trim( $injection ) ) {
            return $html;
        }

        $replaced = preg_replace( '/<\/head>/i', $injection . '</head>', $html, 1 );

        return is_string( $replaced ) ? $replaced : $html;
    }

    private static function captureMissingEnqueuedStyleTags( string $html ): string
    {
        global $wp_styles;

        if ( ! ( $wp_styles instanceof \WP_Styles ) ) {
            return '';
        }

        $handles = array_values(
            array_unique(
                array_merge(
                    (array) $wp_styles->queue,
                    (array) $wp_styles->done
                )
            )
        );

        if ( [] === $handles ) {
            return '';
        }

        $tags = '';

        foreach ( $handles as $handle ) {
            if ( ! is_string( $handle ) || '' === $handle ) {
                continue;
            }

            if ( ! isset( $wp_styles->registered[ $handle ] ) ) {
                continue;
            }

            $before = ob_get_level();
            ob_start();
            try {
                $wp_styles->do_item( $handle );
            } catch ( \Throwable $e ) {
                while ( ob_get_level() > $before ) {
                    ob_end_clean();
                }

                continue;
            }

            $tag = (string) ob_get_clean();
            if ( '' === trim( $tag ) ) {
                continue;
            }

            if ( ! preg_match( '/\bhref=(["\'])([^"\']+)\1/i', $tag, $hrefMatch ) ) {
                continue;
            }

            $href = (string) $hrefMatch[2];
            if ( '' === $href || false !== strpos( $html, $href ) ) {
                continue;
            }

            $tags .= $tag . "\n";
        }

        return $tags;
    }
}
