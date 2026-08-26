<?php

namespace Beky\CachePilot\Assets;

/**
 * Delays third-party scripts until the first user interaction (mousemove, scroll, click, touchstart, keydown).
 */
final class ThirdPartyScriptDelayer
{
    private AssetSettings $settings;

    private ThirdPartyScriptMatcher $matcher;

    /**
     * @var list<array{handle: string, src: string, before: string[], after: string[], attributes: array<string, string>}>
     */
    private array $delayedScripts = [];

    /** @var array<string, true> */
    private array $capturedKeys = [];

    public function __construct( AssetSettings $settings, ThirdPartyScriptMatcher $matcher )
    {
        $this->settings = $settings;
        $this->matcher = $matcher;
    }

    public function register(): void
    {
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueueLoaderScript' ], 20 );
        add_filter( 'script_loader_tag', [ $this, 'filterScriptLoaderTag' ], 100, 3 );
        add_action( 'wp_footer', [ $this, 'printFooterPayload' ], 99 );
        add_filter( 'beky_cachepilot_full_page_cache_html_for_logged_in_viewer', [ $this, 'expandDelayedScriptsForAdministrator' ], 5, 1 );
    }

    public function enqueueLoaderScript(): void
    {
        if ( ! $this->shouldApply() ) {
            return;
        }

        $file = defined( 'BEKY_CACHEPILOT_FILE' ) ? BEKY_CACHEPILOT_FILE : '';
        if ( '' === $file ) {
            return;
        }

        wp_register_script(
            'beky-cachepilot-delay-third-party',
            plugins_url( 'assets/js/delay-third-party.js', $file ),
            [],
            defined( 'BEKY_CACHEPILOT_VERSION' ) ? BEKY_CACHEPILOT_VERSION : '1.0.0',
            true
        );
        wp_enqueue_script( 'beky-cachepilot-delay-third-party' );
    }

    public function shouldApply(): bool
    {
        if ( ! $this->settings->isDelayThirdPartyScriptsEnabled() ) {
            return false;
        }

        if ( is_user_logged_in() && current_user_can( 'manage_options' ) ) {
            return false;
        }

        return (bool) apply_filters( 'beky_cachepilot_should_delay_third_party_scripts', true );
    }

    public function matchesHandleOrSrc( string $handle, string $src ): bool
    {
        if ( $this->isProtectedHandle( $handle ) ) {
            return false;
        }

        return $this->matcher->matches( $handle, $src );
    }

    /**
     * @param string $tag
     * @param string $handle
     * @param string $src
     */
    public function filterScriptLoaderTag( $tag, $handle, $src ): string
    {
        if ( ! $this->shouldApply() || ! is_string( $tag ) || '' === $tag || ! is_string( $handle ) ) {
            return (string) $tag;
        }

        $src = is_string( $src ) ? $src : '';
        if ( ! $this->matchesHandleOrSrc( $handle, $src ) ) {
            return $tag;
        }

        global $wp_scripts;
        if ( $wp_scripts instanceof \WP_Scripts ) {
            $this->captureFromHandle( $handle, $src, $wp_scripts );
        } else {
            $this->appendDelayedEntry(
                [
                    'handle' => $handle,
                    'src' => $src,
                    'before' => [],
                    'after' => [],
                    'attributes' => $this->parseAttributesFromTag( $tag ),
                ]
            );
        }

        return '';
    }

    public function optimizeHtml( string $html ): string
    {
        if ( ! $this->shouldApply() || '' === trim( $html ) ) {
            return $html;
        }

        if ( false === stripos( $html, '<script' ) ) {
            return $html;
        }

        $html = (string) preg_replace_callback(
            '/<script\b([^>]*)\bsrc=(["\'])([^"\']+)\2([^>]*)>\s*<\/script>/i',
            function ( array $m ) {
                $handle = '';
                if ( preg_match( '/\bid=(["\'])([^"\']+)\1/i', $m[1] . $m[4], $idMatch ) ) {
                    $handle = (string) $idMatch[2];
                }

                $src = (string) $m[3];
                if ( ! $this->matchesHandleOrSrc( $handle, $src ) ) {
                    return $m[0];
                }

                if ( false !== stripos( $m[0], 'data-beky-cachepilot-delayed' ) ) {
                    return $m[0];
                }

                $this->appendDelayedEntry(
                    [
                        'handle' => $handle,
                        'src' => $src,
                        'before' => [],
                        'after' => [],
                        'attributes' => $this->parseAttributesFromTag( $m[1] . $m[4] ),
                    ]
                );

                return '';
            },
            $html
        );

        $html = (string) preg_replace_callback(
            '/<script\b((?:[^>]*\bid=(["\'])([^"\']+)\2[^>]*)|([^>]*))>([\s\S]*?)<\/script>/i',
            function ( array $m ) {
                if ( false !== stripos( $m[0], 'src=' ) ) {
                    return $m[0];
                }

                if ( false !== stripos( $m[0], 'beky-cachepilot-delayed' ) || false !== stripos( $m[0], 'beky-cachepilot-delay-loader' ) ) {
                    return $m[0];
                }

                $handle = isset( $m[3] ) && is_string( $m[3] ) ? $m[3] : '';
                $body = isset( $m[5] ) ? trim( (string) $m[5] ) : '';
                if ( '' === $body ) {
                    return $m[0];
                }

                if ( $this->isNonExecutableScriptType( isset( $m[1] ) ? (string) $m[1] : '' ) ) {
                    return $m[0];
                }

                if ( ! $this->matchesHandleOrSrc( $handle, $body ) ) {
                    return $m[0];
                }

                $this->appendDelayedEntry(
                    [
                        'handle' => $handle,
                        'src' => '',
                        'before' => [ $body ],
                        'after' => [],
                        'attributes' => $this->parseAttributesFromTag( isset( $m[1] ) ? (string) $m[1] : '' ),
                    ]
                );

                return '';
            },
            $html
        );

        return $this->injectPayloadIntoHtml( $html );
    }

    public function printFooterPayload(): void
    {
        if ( ! $this->shouldApply() || [] === $this->delayedScripts ) {
            return;
        }

        echo $this->buildPayloadMarkup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON + static loader.
    }

    /**
     * On cache HIT, guest HTML may contain delayed scripts; administrators get immediate tags instead.
     *
     * @param mixed $html
     */
    public function expandDelayedScriptsForAdministrator( $html ): string
    {
        if ( ! is_string( $html ) || '' === $html ) {
            return (string) $html;
        }

        if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
            return $html;
        }

        return $this->expandDelayedPayloadInHtml( $html );
    }

    private function expandDelayedPayloadInHtml( string $html ): string
    {
        if ( ! preg_match(
            '/<script\b[^>]*\bid=(["\'])beky-cachepilot-delayed-scripts\1[^>]*>([\s\S]*?)<\/script>/i',
            $html,
            $match
        ) ) {
            return $html;
        }

        $json = html_entity_decode( (string) $match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        $json = str_replace( '\\u003c', '<', $json );
        $list = json_decode( $json, true );
        if ( ! is_array( $list ) || [] === $list ) {
            return $html;
        }

        $tags = '';
        foreach ( $list as $item ) {
            if ( ! is_array( $item ) ) {
                continue;
            }

            $attrs = isset( $item['attributes'] ) && is_array( $item['attributes'] ) ? $item['attributes'] : [];
            $attrString = $this->attributesToString( $attrs );

            foreach ( (array) ( $item['before'] ?? [] ) as $code ) {
                $code = (string) $code;
                if ( '' === $code ) {
                    continue;
                }
                $tags .= '<script' . $attrString . '>' . $code . '</script>';
            }

            $src = isset( $item['src'] ) ? (string) $item['src'] : '';
            if ( '' !== $src ) {
                $tags .= '<script' . $attrString . ' src="' . esc_url( $src ) . '"></script>';
            }

            foreach ( (array) ( $item['after'] ?? [] ) as $code ) {
                $code = (string) $code;
                if ( '' === $code ) {
                    continue;
                }
                $tags .= '<script' . $attrString . '>' . $code . '</script>';
            }
        }

        $html = (string) preg_replace(
            '/<script\b[^>]*\bid=(["\'])beky-cachepilot-delayed-scripts\1[^>]*>[\s\S]*?<\/script>/i',
            '',
            $html
        );
        $html = (string) preg_replace(
            '/<script\b[^>]*\bid=(["\'])beky-cachepilot-delay-loader\1[^>]*>[\s\S]*?<\/script>/i',
            '',
            $html
        );

        $pos = strripos( $html, '</body>' );
        if ( false === $pos ) {
            return $html . $tags;
        }

        return substr( $html, 0, $pos ) . $tags . substr( $html, $pos );
    }

    /**
     * @param array<string, string> $attributes
     */
    private function attributesToString( array $attributes ): string
    {
        $out = '';
        foreach ( $attributes as $name => $value ) {
            if ( in_array( strtolower( (string) $name ), [ 'src', 'type' ], true ) ) {
                continue;
            }
            $out .= ' ' . sanitize_key( (string) $name );
            if ( '' !== (string) $value ) {
                $out .= '="' . esc_attr( (string) $value ) . '"';
            }
        }

        return $out;
    }

    private function captureFromHandle( string $handle, string $src, \WP_Scripts $scripts ): void
    {
        if ( ! isset( $scripts->registered[ $handle ] ) ) {
            return;
        }

        $obj = $scripts->registered[ $handle ];
        $resolvedSrc = $this->resolveScriptSrc( $src, $obj->src ?? '', $scripts );

        $entry = [
            'handle' => $handle,
            'src' => $resolvedSrc,
            'before' => [],
            'after' => [],
            'attributes' => [],
        ];

        if ( ! empty( $obj->extra['before'] ) && is_array( $obj->extra['before'] ) ) {
            $entry['before'] = array_values( array_map( 'strval', $obj->extra['before'] ) );
            $obj->extra['before'] = [];
        }

        if ( ! empty( $obj->extra['after'] ) && is_array( $obj->extra['after'] ) ) {
            $entry['after'] = array_values( array_map( 'strval', $obj->extra['after'] ) );
            $obj->extra['after'] = [];
        }

        $this->appendDelayedEntry( $entry );
    }

    /**
     * @param array{handle: string, src: string, before: string[], after: string[], attributes: array<string, string>} $entry
     */
    private function appendDelayedEntry( array $entry ): void
    {
        $key = '' !== $entry['src'] ? 'src:' . $entry['src'] : 'inline:' . md5( implode( '|', $entry['before'] ) . '|' . $entry['handle'] );
        if ( isset( $this->capturedKeys[ $key ] ) ) {
            return;
        }

        $this->capturedKeys[ $key ] = true;
        $this->delayedScripts[] = $entry;
    }

    private function resolveScriptSrc( string $tagSrc, string $objSrc, \WP_Scripts $scripts ): string
    {
        $src = '' !== $tagSrc ? $tagSrc : (string) $objSrc;
        if ( '' === $src ) {
            return '';
        }

        if ( preg_match( '#^(https?:)?//#i', $src ) ) {
            return esc_url_raw( $src );
        }

        $base = isset( $scripts->base_url ) ? (string) $scripts->base_url : '';

        return esc_url_raw( $base . ltrim( $src, '/' ) );
    }

    /**
     * @return array<string, string>
     */
    private function parseAttributesFromTag( string $attrString ): array
    {
        $attributes = [];
        if ( preg_match_all( '/\s([a-zA-Z0-9:_-]+)(?:=(["\'])(.*?)\2)?/', $attrString, $matches, PREG_SET_ORDER ) ) {
            foreach ( $matches as $match ) {
                $name = strtolower( (string) $match[1] );
                if ( in_array( $name, [ 'src', 'type', 'defer', 'async' ], true ) ) {
                    continue;
                }
                $attributes[ $name ] = isset( $match[3] ) ? (string) $match[3] : '';
            }
        }

        return $attributes;
    }

    private function injectPayloadIntoHtml( string $html ): string
    {
        if ( [] === $this->delayedScripts ) {
            return $html;
        }

        if ( false !== stripos( $html, 'id="beky-cachepilot-delayed-scripts"' ) ) {
            return $html;
        }

        $payload = $this->buildPayloadMarkup();
        $pos = strripos( $html, '</body>' );
        if ( false === $pos ) {
            return $html . $payload;
        }

        return substr( $html, 0, $pos ) . $payload . substr( $html, $pos );
    }

    private function buildPayloadMarkup(): string
    {
        $json = wp_json_encode( $this->delayedScripts );
        if ( ! is_string( $json ) ) {
            $json = '[]';
        }

        return '<script type="application/json" id="beky-cachepilot-delayed-scripts" data-beky-cachepilot-delayed="1">'
            . str_replace( '<', '\\u003c', $json )
            . '</script>'
            . $this->getLoaderScript();
    }

    private function getLoaderScript(): string
    {
        $url = $this->getLoaderScriptUrl();
        if ( '' === $url || ! function_exists( 'wp_get_script_tag' ) ) {
            return '';
        }

        return wp_get_script_tag(
            [
                'id' => 'beky-cachepilot-delay-loader',
                'src' => esc_url( $url ),
                'data-beky-cachepilot-delayed' => '1',
            ]
        );
    }

    private function getLoaderScriptUrl(): string
    {
        if ( ! defined( 'BEKY_CACHEPILOT_FILE' ) ) {
            return '';
        }

        return (string) plugins_url( 'assets/js/delay-third-party.js', BEKY_CACHEPILOT_FILE );
    }

    private function isProtectedHandle( string $handle ): bool
    {
        $protected = (array) apply_filters(
            'beky_cachepilot_delay_third_party_protected_handles',
            [
                'jquery',
                'jquery-core',
                'jquery-migrate',
                'wp-polyfill',
                'wp-hooks',
                'wp-i18n',
                'wp-embed',
                'lodash',
                'underscore',
                'backbone',
            ]
        );

        if ( in_array( $handle, $protected, true ) ) {
            return true;
        }

        return 0 === strpos( $handle, 'jquery' );
    }

    private function isNonExecutableScriptType( string $attrs ): bool
    {
        if ( ! preg_match( '/\btype\s*=\s*(["\'])([^"\']+)\1/i', $attrs, $match ) ) {
            return false;
        }

        $type = strtolower( (string) ( $match[2] ?? '' ) );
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
}
