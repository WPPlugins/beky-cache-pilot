<?php

namespace Beky\CachePilot\Assets;

defined( 'ABSPATH' ) || exit;

/**
 * Instant navigation with the Speculation Rules API: the browser prefetches (or
 * prerenders) a page when the visitor hovers or presses on its link, so the next page
 * appears at once. Uses WordPress 6.8+ speculative loading where present, and prints
 * equivalent rules on older versions. Browsers without support ignore it.
 */
final class InstantNavigation
{
    /** Never speculatively load these: state-changing or personal pages. */
    private const EXCLUDE_PATHS = [
        '/cart/*',
        '/checkout/*',
        '/my-account/*',
        '/*add-to-cart=*',
        '/*\\?*(^|&)add-to-cart=*',
        '/*\\?*(^|&)wc-ajax=*',
        '/*logout*',
        '/*wp-login.php*',
        '/wp-admin/*',
    ];

    public function register(): void
    {
        $mode = $this->mode();
        if ( 'default' === $mode ) {
            return;
        }

        if ( function_exists( 'wp_get_speculation_rules_configuration' ) ) {
            add_filter( 'wp_speculation_rules_configuration', [ $this, 'filterCoreConfiguration' ] );
            add_filter( 'wp_speculation_rules_href_exclude_paths', [ $this, 'filterExcludePaths' ] );

            return;
        }

        if ( 'off' !== $mode ) {
            add_action( 'wp_footer', [ $this, 'printRules' ], 99 );
        }
    }

    public function mode(): string
    {
        $settings = get_option( 'beky_cachepilot_settings', [] );
        $mode = is_array( $settings ) && isset( $settings['instant_navigation'] ) ? (string) $settings['instant_navigation'] : 'prefetch';

        return in_array( $mode, [ 'off', 'default', 'prefetch', 'prerender' ], true ) ? $mode : 'prefetch';
    }

    /**
     * @param mixed $config
     * @return array{mode: string, eagerness: string}|null
     */
    public function filterCoreConfiguration( $config )
    {
        $mode = $this->mode();
        if ( 'off' === $mode ) {
            return null;
        }

        return [
            'mode' => 'prerender' === $mode ? 'prerender' : 'prefetch',
            'eagerness' => 'moderate',
        ];
    }

    /**
     * @param mixed $paths
     * @return string[]
     */
    public function filterExcludePaths( $paths ): array
    {
        return array_values( array_unique( array_merge( is_array( $paths ) ? $paths : [], self::EXCLUDE_PATHS ) ) );
    }

    /**
     * Rules for WordPress before 6.8 (guests only, as admin pages need no speculation).
     */
    public function printRules(): void
    {
        if ( is_user_logged_in() || is_admin() ) {
            return;
        }

        echo self::rulesScript( $this->mode() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON built from fixed strings.
    }

    public static function rulesScript( string $mode ): string
    {
        $type = 'prerender' === $mode ? 'prerender' : 'prefetch';
        $rules = [
            $type => [
                [
                    'source' => 'document',
                    'where' => [
                        'and' => [
                            [ 'href_matches' => '/*' ],
                            [ 'not' => [ 'href_matches' => self::EXCLUDE_PATHS ] ],
                            [ 'not' => [ 'href_matches' => '/*\\?*(^|&)_wpnonce=*' ] ],
                            [ 'not' => [ 'selector_matches' => 'a[rel~="nofollow"], .no-prefetch, .no-prefetch a' ] ],
                        ],
                    ],
                    'eagerness' => 'moderate',
                ],
            ],
        ];

        return '<script type="speculationrules">' . wp_json_encode( $rules, JSON_UNESCAPED_SLASHES ) . '</script>' . "\n";
    }
}
