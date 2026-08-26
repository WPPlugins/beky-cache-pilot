<?php

namespace Beky\CachePilot\Audit;

use Beky\CachePilot\Core\LegacyBridge;

/**
 * Parses HTML markup into audit resource lists.
 */
final class HtmlResourceParser
{
    /**
     * @return array{
     *   head: string,
     *   stylesheets: list<array{url: string, inHead: bool, attrs: string}>,
     *   scripts: list<array{url: string, inHead: bool, attrs: string}>,
     *   inlineScripts: list<array{body: string, inHead: bool, attrs: string, handle: string}>,
     *   images: list<array{url: string, width: int, height: int, attrs: string}>,
     *   preloads: list<array{url: string, as: string}>
     * }
     */
    public function parse( string $html ): array
    {
        $head = '';
        if ( preg_match( '/<head\b[^>]*>([\s\S]*?)<\/head>/i', $html, $headMatch ) ) {
            $head = (string) $headMatch[1];
        }

        $htmlWithoutComments = $this->stripHtmlComments( $html );
        $headWithoutComments = $this->stripHtmlComments( $head );

        return [
            'head' => $head,
            'stylesheets' => $this->extractStylesheets( $htmlWithoutComments, $headWithoutComments ),
            'scripts' => $this->extractScripts( $htmlWithoutComments, $headWithoutComments ),
            'inlineScripts' => $this->extractInlineScripts( $htmlWithoutComments, $headWithoutComments ),
            'images' => $this->extractImages( $html ),
            'preloads' => $this->extractPreloads( $head ),
        ];
    }

    /**
     * @return list<array{url: string, inHead: bool, attrs: string}>
     */
    private function extractStylesheets( string $html, string $head ): array
    {
        $items = [];
        $seen = [];

        foreach ( [ [ $head, true ], [ $html, false ] ] as $chunk ) {
            $fragment = $chunk[0];
            $inHead = $chunk[1];
            if ( '' === $fragment ) {
                continue;
            }

            if ( ! preg_match_all( '/<link\b([^>]*?)>/i', $fragment, $matches, PREG_SET_ORDER ) ) {
                continue;
            }

            foreach ( $matches as $match ) {
                $attrs = (string) $match[1];
                if ( ! preg_match( '/\brel\s*=\s*(["\'])stylesheet\1/i', $attrs ) ) {
                    continue;
                }

                $url = $this->extractAttr( $attrs, 'href' );
                if ( '' === $url ) {
                    continue;
                }

                $key = md5( $url );
                if ( isset( $seen[ $key ] ) ) {
                    continue;
                }

                $seen[ $key ] = true;
                $items[] = [
                    'url' => $url,
                    'inHead' => $inHead,
                    'attrs' => $attrs,
                ];
            }
        }

        return $items;
    }

    /**
     * @return list<array{url: string, inHead: bool, attrs: string}>
     */
    private function extractScripts( string $html, string $head ): array
    {
        $items = [];
        $seen = [];

        foreach ( [ [ $head, true ], [ $html, false ] ] as $chunk ) {
            $fragment = $chunk[0];
            $inHead = $chunk[1];
            if ( '' === $fragment ) {
                continue;
            }

            if ( ! preg_match_all( '/<script\b([^>]*?)\bsrc\s*=\s*(["\'])([^"\']+)\2([^>]*)>/i', $fragment, $matches, PREG_SET_ORDER ) ) {
                continue;
            }

            foreach ( $matches as $match ) {
                $url = (string) $match[3];
                $attrs = (string) $match[1] . (string) $match[4];
                $key = md5( $url );
                if ( isset( $seen[ $key ] ) ) {
                    continue;
                }

                $seen[ $key ] = true;
                $items[] = [
                    'url' => $url,
                    'inHead' => $inHead,
                    'attrs' => $attrs,
                ];
            }
        }

        return $items;
    }

    /**
     * @return list<array{body: string, inHead: bool, attrs: string, handle: string}>
     */
    private function extractInlineScripts( string $html, string $head ): array
    {
        $items = [];
        $seen = [];

        foreach ( [ [ $head, true ], [ $html, false ] ] as $chunk ) {
            $fragment = $chunk[0];
            $inHead = $chunk[1];
            if ( '' === $fragment ) {
                continue;
            }

            if ( ! preg_match_all(
                '/<script\b((?:[^>]*\bid=(["\'])([^"\']+)\2[^>]*)|([^>]*))>([\s\S]*?)<\/script>/i',
                $fragment,
                $matches,
                PREG_SET_ORDER
            ) ) {
                continue;
            }

            foreach ( $matches as $match ) {
                $attrs = isset( $match[1] ) ? (string) $match[1] : '';
                if ( false !== stripos( $attrs, 'src=' ) ) {
                    continue;
                }

                if ( $this->isNonExecutableScriptType( $attrs ) ) {
                    continue;
                }

                if ( false !== stripos( $attrs, 'beky-cachepilot-delayed' ) || false !== stripos( $attrs, 'beky-cachepilot-delay-loader' ) ) {
                    continue;
                }

                $handle = isset( $match[3] ) && is_string( $match[3] ) ? (string) $match[3] : '';
                $body = isset( $match[5] ) ? trim( (string) $match[5] ) : '';
                if ( '' === $body ) {
                    continue;
                }

                $key = md5( $body );
                if ( isset( $seen[ $key ] ) ) {
                    continue;
                }

                $seen[ $key ] = true;
                $items[] = [
                    'body' => $body,
                    'inHead' => $inHead,
                    'attrs' => $attrs,
                    'handle' => $handle,
                ];
            }
        }

        return $items;
    }

    private function stripHtmlComments( string $html ): string
    {
        if ( '' === $html ) {
            return '';
        }

        return (string) preg_replace( '/<!--[\s\S]*?-->/', '', $html );
    }

    private function isNonExecutableScriptType( string $attrs ): bool
    {
        $type = strtolower( $this->extractAttr( $attrs, 'type' ) );
        if ( '' === $type || 'text/javascript' === $type || 'application/javascript' === $type || 'module' === $type ) {
            return false;
        }

        return in_array(
            $type,
            [
                'application/json',
                'application/ld+json',
                'importmap',
                'speculationrules',
            ],
            true
        );
    }

    /**
     * @return list<array{url: string, width: int, height: int, attrs: string}>
     */
    private function extractImages( string $html ): array
    {
        $items = [];
        $seen = [];

        if ( ! preg_match_all( '/<img\b([^>]*?)>/i', $html, $matches, PREG_SET_ORDER ) ) {
            return $items;
        }

        foreach ( $matches as $match ) {
            $attrs = (string) $match[1];
            $url = $this->extractAttr( $attrs, 'src' );
            if ( '' === $url || 0 === strpos( $url, 'data:' ) ) {
                continue;
            }

            $key = md5( $url );
            if ( isset( $seen[ $key ] ) ) {
                continue;
            }

            $seen[ $key ] = true;
            $items[] = [
                'url' => $url,
                'width' => (int) $this->extractAttr( $attrs, 'width' ),
                'height' => (int) $this->extractAttr( $attrs, 'height' ),
                'attrs' => $attrs,
            ];
        }

        return $items;
    }

    /**
     * @return list<array{url: string, as: string}>
     */
    private function extractPreloads( string $head ): array
    {
        $items = [];
        if ( '' === $head || ! preg_match_all( '/<link\b([^>]*?)>/i', $head, $matches, PREG_SET_ORDER ) ) {
            return $items;
        }

        foreach ( $matches as $match ) {
            $attrs = (string) $match[1];
            if ( ! preg_match( '/\brel\s*=\s*(["\'])preload\1/i', $attrs ) ) {
                continue;
            }

            $url = $this->extractAttr( $attrs, 'href' );
            if ( '' === $url ) {
                continue;
            }

            $items[] = [
                'url' => $url,
                'as' => $this->extractAttr( $attrs, 'as' ),
            ];
        }

        return $items;
    }

    public function isRenderBlockingStylesheet( string $attrs, bool $inHead ): bool
    {
        if ( ! $inHead ) {
            return false;
        }

        if ( preg_match( '/\bmedia\s*=\s*(["\'])(print|screen\s+and\s+\([^"\']*prefers-color-scheme:\s*dark)\1/i', $attrs ) ) {
            return false;
        }

        if ( false !== stripos( $attrs, 'data-beky-cachepilot-fcp="defer"' ) ) {
            return false;
        }

        return true;
    }

    public function isRenderBlockingScript( string $attrs, bool $inHead ): bool
    {
        if ( ! $inHead ) {
            return false;
        }

        $lower = strtolower( $attrs );
        if ( false !== strpos( $lower, 'defer' ) || false !== strpos( $lower, 'async' ) ) {
            return false;
        }

        if ( false !== strpos( $lower, LegacyBridge::htmlDataAttributeNeedle() ) ) {
            return false;
        }

        return true;
    }

    private function extractAttr( string $attrs, string $name ): string
    {
        $pattern = '/\b' . preg_quote( $name, '/' ) . '\s*=\s*(["\'])([^"\']*)\1/i';
        if ( preg_match( $pattern, $attrs, $match ) ) {
            return html_entity_decode( (string) $match[2], ENT_QUOTES, 'UTF-8' );
        }

        return '';
    }
}
