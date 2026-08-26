<?php

namespace Beky\CachePilot\Assets;

/**
 * Matches registered script handles and URLs against administrator-configured patterns.
 */
final class ThirdPartyScriptMatcher
{
    private AssetSettings $settings;

    private ThirdPartyScriptDetector $detector;

    public function __construct( AssetSettings $settings, ?ThirdPartyScriptDetector $detector = null )
    {
        $this->settings = $settings;
        $this->detector = $detector ?? new ThirdPartyScriptDetector();
    }

    /**
     * @return string[]
     */
    public function getPatterns(): array
    {
        if ( ! $this->settings->isDelayThirdPartyScriptsEnabled() ) {
            return [];
        }

        $s = $this->settings->get();
        $raw = isset( $s['assets_delay_third_party_patterns'] ) ? (string) $s['assets_delay_third_party_patterns'] : '';
        $parts = preg_split( '/[\s,]+/', $raw, -1, PREG_SPLIT_NO_EMPTY );
        if ( ! is_array( $parts ) ) {
            $parts = [];
        }

        $patterns = array_values(
            array_unique(
                array_filter(
                    array_map(
                        static function ( $p ) {
                            return strtolower( trim( (string) $p ) );
                        },
                        $parts
                    )
                )
            )
        );

        /**
         * @param string[] $patterns
         */
        return (array) apply_filters( 'beky_cachepilot_delay_third_party_patterns', $patterns );
    }

    public function matches( string $handle, string $src ): bool
    {
        if ( ! $this->settings->isDelayThirdPartyScriptsEnabled() ) {
            return false;
        }

        $src = html_entity_decode( $src, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        if ( '' !== $this->detector->isThirdPartyScript( $handle, $src, $this->currentPageUrl() ) ) {
            return true;
        }

        $patterns = $this->getPatterns();
        if ( [] === $patterns ) {
            return (bool) apply_filters( 'beky_cachepilot_delay_third_party_matches', false, $handle, $src, $patterns );
        }

        $handleLower = strtolower( $handle );
        $srcLower = strtolower( $src );

        foreach ( $patterns as $pattern ) {
            if ( '' === $pattern ) {
                continue;
            }

            if ( false !== strpos( $handleLower, $pattern ) || false !== strpos( $srcLower, $pattern ) ) {
                return true;
            }
        }

        return (bool) apply_filters( 'beky_cachepilot_delay_third_party_matches', false, $handle, $src, $patterns );
    }

    private function currentPageUrl(): string
    {
        global $wp;

        if ( isset( $wp ) && $wp instanceof \WP ) {
            $path = is_string( $wp->request ) ? $wp->request : '';
            if ( '' !== $path ) {
                return home_url( '/' . ltrim( $path, '/' ) );
            }
        }

        if ( isset( $_SERVER['HTTP_HOST'] ) ) {
            $scheme = is_ssl() ? 'https' : 'http';
            $uri = isset( $_SERVER['REQUEST_URI'] )
                ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) )
                : '/';
            $host = sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) );

            return esc_url_raw( $scheme . '://' . $host . $uri );
        }

        return home_url( '/' );
    }
}
