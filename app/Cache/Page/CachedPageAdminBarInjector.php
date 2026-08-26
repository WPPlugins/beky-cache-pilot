<?php

namespace Beky\CachePilot\Cache\Page;

use Beky\CachePilot\Helpers\DebugLog;

/**
 * Injects a live admin bar (markup + assets) when serving a full-page cache HIT to logged-in users.
 */
final class CachedPageAdminBarInjector
{
    public static function shouldInject(): bool
    {
        if ( ! is_user_logged_in() ) {
            return false;
        }

        if ( ! (bool) apply_filters( 'beky_cachepilot_inject_admin_bar_on_cache_hit', true ) ) {
            return false;
        }

        if ( function_exists( 'is_admin_bar_showing' ) && is_admin_bar_showing() ) {
            return true;
        }

        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core admin bar visibility filter.
        return (bool) apply_filters( 'show_admin_bar', true );
    }

    public static function inject( string $html ): string
    {
        if ( ! self::shouldInject() ) {
            return $html;
        }

        if ( false !== stripos( $html, 'id="wpadminbar"' ) || false !== stripos( $html, "id='wpadminbar'" ) ) {
            return $html;
        }

        try {
            self::bootstrapAdminBar();
            $html = self::ensureHtmlAdminBarClass( $html );
            $html = self::ensureBodyAdminBarClass( $html );
            $html = self::injectHeadAssets( $html );
            $bar = self::captureAdminBarMarkup();
            if ( '' !== $bar ) {
                $html = self::insertAfterOpeningBody( $html, $bar );
            }
            $html = self::injectFooterScripts( $html );
        } catch ( \Throwable $e ) {
            DebugLog::write( 'Admin bar cache injection failed: ' . $e->getMessage() );
        }

        return $html;
    }

    private static function bootstrapAdminBar(): void
    {
        if ( function_exists( 'wp_admin_bar_init' ) ) {
            wp_admin_bar_init();
        } elseif ( function_exists( '_wp_admin_bar_init' ) ) {
            _wp_admin_bar_init();
        }
    }

    private static function injectHeadAssets( string $html ): string
    {
        if ( false === stripos( $html, '</head>' ) ) {
            return $html;
        }

        self::enqueueAdminBarStyles();
        $styles = self::capturePrintedStyles( [ 'dashicons', 'admin-bar' ] );
        if ( '' === trim( $styles ) ) {
            return $html;
        }

        $replaced = preg_replace( '/<\/head>/i', $styles . '</head>', $html, 1 );

        return is_string( $replaced ) ? $replaced : $html;
    }

    private static function enqueueAdminBarStyles(): void
    {
        wp_enqueue_style( 'dashicons' );
        wp_enqueue_style( 'admin-bar' );

        if ( current_theme_supports( 'admin-bar', 'callback' ) ) {
            return;
        }

        $bump = 'html { margin-top: 32px !important; }'
            . '* html body { margin-top: 32px !important; }'
            . '@media screen and ( max-width: 782px ) {'
            . 'html { margin-top: 46px !important; }'
            . '* html body { margin-top: 46px !important; }'
            . '}';

        wp_add_inline_style( 'admin-bar', $bump );
    }

    private static function capturePrintedStyles( array $handles ): string
    {
        ob_start();
        wp_print_styles( $handles );

        return (string) ob_get_clean();
    }

    private static function injectFooterScripts( string $html ): string
    {
        if ( false === stripos( $html, '</body>' ) ) {
            return $html;
        }

        if ( false !== stripos( $html, 'admin-bar.min.js' ) ) {
            return $html;
        }

        self::enqueueAdminBarScripts( false !== stripos( $html, 'jquery' ) );
        $scripts = self::capturePrintedScripts( self::adminBarScriptHandles() );
        if ( '' === trim( $scripts ) ) {
            return $html;
        }

        $replaced = preg_replace( '/<\/body>/i', $scripts . '</body>', $html, 1 );

        return is_string( $replaced ) ? $replaced : $html;
    }

    private static function enqueueAdminBarScripts( bool $skipJquery ): void
    {
        if ( ! $skipJquery ) {
            wp_enqueue_script( 'jquery' );
        }

        wp_enqueue_script( 'hoverintent-js' );
        wp_enqueue_script( 'admin-bar' );
    }

    /**
     * @return string[]
     */
    private static function adminBarScriptHandles(): array
    {
        $handles = [ 'hoverintent-js', 'admin-bar' ];
        if ( wp_script_is( 'jquery', 'enqueued' ) || wp_script_is( 'jquery', 'done' ) ) {
            array_unshift( $handles, 'jquery' );
        }

        return $handles;
    }

    private static function capturePrintedScripts( array $handles ): string
    {
        ob_start();
        wp_print_scripts( $handles );

        return (string) ob_get_clean();
    }

    private static function captureAdminBarMarkup(): string
    {
        if ( ! function_exists( 'wp_admin_bar_render' ) ) {
            return '';
        }

        $prior = ob_get_level();
        ob_start();
        try {
            wp_admin_bar_render();
        } catch ( \Throwable $e ) {
            while ( ob_get_level() > $prior ) {
                ob_end_clean();
            }
            DebugLog::write( 'wp_admin_bar_render failed: ' . $e->getMessage() );

            return '';
        }

        $bar = (string) ob_get_clean();

        if ( false === stripos( $bar, 'wpadminbar' ) ) {
            return '';
        }

        return $bar;
    }

    private static function insertAfterOpeningBody( string $html, string $snippet ): string
    {
        $result = preg_replace( '/(<body\b[^>]*>)/i', '$1' . $snippet, $html, 1 );

        return is_string( $result ) ? $result : $html;
    }

    private static function ensureHtmlAdminBarClass( string $html ): string
    {
        $result = preg_replace_callback(
            '/<html\b([^>]*)>/i',
            static function ( array $matches ): string {
                $attrs = $matches[1];
                if ( false !== stripos( $attrs, 'admin-bar' ) ) {
                    return '<html' . $attrs . '>';
                }

                if ( preg_match( '/\bclass=(["\'])([^"\']*)\1/i', $attrs, $classMatch ) ) {
                    $quote = $classMatch[1];
                    $classes = trim( $classMatch[2] . ' wp-toolbar' );
                    $newAttrs = preg_replace(
                        '/\bclass=(["\'])([^"\']*)\1/i',
                        'class=' . $quote . $classes . $quote,
                        $attrs,
                        1
                    );

                    return '<html' . ( is_string( $newAttrs ) ? $newAttrs : $attrs ) . '>';
                }

                return '<html' . $attrs . ' class="wp-toolbar">';
            },
            $html,
            1
        );

        return is_string( $result ) ? $result : $html;
    }

    private static function ensureBodyAdminBarClass( string $html ): string
    {
        $result = preg_replace_callback(
            '/<body\b([^>]*)>/i',
            static function ( array $matches ): string {
                $attrs = $matches[1];
                if ( false !== stripos( $attrs, 'admin-bar' ) ) {
                    return '<body' . $attrs . '>';
                }

                if ( preg_match( '/\bclass=(["\'])([^"\']*)\1/i', $attrs, $classMatch ) ) {
                    $quote = $classMatch[1];
                    $classes = trim( $classMatch[2] . ' admin-bar wp-admin-bar-ready' );
                    $newAttrs = preg_replace(
                        '/\bclass=(["\'])([^"\']*)\1/i',
                        'class=' . $quote . $classes . $quote,
                        $attrs,
                        1
                    );

                    return '<body' . ( is_string( $newAttrs ) ? $newAttrs : $attrs ) . '>';
                }

                return '<body' . $attrs . ' class="admin-bar wp-admin-bar-ready">';
            },
            $html,
            1
        );

        return is_string( $result ) ? $result : $html;
    }
}
