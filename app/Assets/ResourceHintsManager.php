<?php

namespace Beky\CachePilot\Assets;

/**
 * Emits preconnect / dns-prefetch hints for fonts and third-party origins (LCP / TTFB helpers).
 */
final class ResourceHintsManager
{
    private AssetSettings $settings;

    public function __construct( AssetSettings $settings )
    {
        $this->settings = $settings;
    }

    public function register(): void
    {
        if ( ! $this->settings->isResourceHintsEnabled() ) {
            return;
        }

        add_action( 'wp_head', [ $this, 'printHints' ], 1 );
    }

    public function printHints(): void
    {
        $hints = $this->collectHints();
        $hints = (array) apply_filters( 'beky_cachepilot_resource_hints', $hints );

        foreach ( $hints as $hint ) {
            if ( ! is_array( $hint ) || empty( $hint['href'] ) ) {
                continue;
            }

            $href = esc_url( (string) $hint['href'] );
            if ( '' === $href ) {
                continue;
            }

            $rel = isset( $hint['rel'] ) ? preg_replace( '/[^a-z\-]/', '', (string) $hint['rel'] ) : 'preconnect';
            if ( '' === $rel ) {
                $rel = 'preconnect';
            }

            if ( ! empty( $hint['crossorigin'] ) ) {
                printf(
                    "<link rel=\"%s\" href=\"%s\" crossorigin />\n",
                    esc_attr( $rel ),
                    esc_url( (string) $hint['href'] )
                );
                continue;
            }

            printf(
                "<link rel=\"%s\" href=\"%s\" />\n",
                esc_attr( $rel ),
                esc_url( (string) $hint['href'] )
            );
        }
    }

    /**
     * @return array<int, array{rel: string, href: string, crossorigin?: bool}>
     */
    private function collectHints(): array
    {
        $hints = [];

        $hints[] = [
            'rel' => 'preconnect',
            'href' => home_url( '/' ),
        ];

        $uploads = wp_upload_dir();
        if ( is_array( $uploads ) && ! empty( $uploads['baseurl'] ) ) {
            $hints[] = [
                'rel' => 'preconnect',
                'href' => (string) $uploads['baseurl'],
            ];
        }

        $hints[] = [
            'rel' => 'preconnect',
            'href' => 'https://fonts.googleapis.com',
        ];
        $hints[] = [
            'rel' => 'preconnect',
            'href' => 'https://fonts.gstatic.com',
            'crossorigin' => true,
        ];

        return $hints;
    }
}
