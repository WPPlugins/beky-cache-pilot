<?php

namespace Beky\CachePilot\Cache\Page;

/**
 * Neutralizes per-user strings in stored HTML; restores them and the admin bar on cache HIT.
 */
final class CachedHtmlPersonalization
{
    private const PLACEHOLDER_DISPLAY_NAME = '<!--beky-cachepilot:display-name-->';

    private const PLACEHOLDER_DISPLAY_NAME_ATTR = '<!--beky-cachepilot:display-name-attr-->';

    private const PLACEHOLDER_USER_LOGIN = '<!--beky-cachepilot:user-login-->';

    /**
     * Cache key segment. Always guest: one optimized HTML pool per URL; logged-in viewers
     * receive personalization (admin bar, tokens) on HIT instead of a separate auth capture
     * that often missed theme/builder stylesheets in the head.
     */
    public static function cacheAudienceSegment(): string
    {
        return 'guest';
    }

    /**
     * Strip user-specific HTML before writing a cache file.
     */
    public static function prepareForStorage( string $html ): string
    {
        $html = self::stripAdminBar( $html );
        $html = self::stripWooCommerceCartMarkup( $html );
        $html = self::neutralizeCurrentUserTokens( $html );

        return (string) apply_filters( 'beky_cachepilot_full_page_cache_html_before_store', $html );
    }

    /**
     * Personalize a cache HIT for the current logged-in viewer (tokens + live admin bar).
     */
    public static function enrichForLoggedInResponse( string $html ): string
    {
        if ( ! is_user_logged_in() ) {
            return $html;
        }

        $html = self::restoreCurrentUserTokens( $html );
        $html = CachedPageAdminBarInjector::inject( $html );

        return (string) apply_filters( 'beky_cachepilot_full_page_cache_html_for_logged_in_viewer', $html );
    }

    private static function stripAdminBar( string $html ): string
    {
        if ( false === stripos( $html, 'wpadminbar' ) ) {
            return $html;
        }

        $html = self::removeElementById( $html, 'wpadminbar' );

        $html = preg_replace( '/<link\b[^>]*\bid=(["\'])admin-bar-css\1[^>]*>/i', '', $html );
        $html = preg_replace( '/<link\b[^>]*\bid=(["\'])dashicons-css\1[^>]*>/i', '', $html );
        $html = preg_replace( '/<style[^>]*>[\s\S]*?admin-bar[\s\S]*?<\/style>/i', '', $html, 1 );
        $body = preg_replace_callback(
            '/<body\b([^>]*)>/i',
            static function ( array $m ): string {
                $attrs = preg_replace( '/\s*admin-bar\s*/', ' ', $m[1] );
                $attrs = preg_replace( '/\s*nojq\s*/', ' ', (string) $attrs );

                return '<body' . ( is_string( $attrs ) ? $attrs : $m[1] ) . '>';
            },
            $html,
            1
        );

        return is_string( $body ) ? $body : $html;
    }

    /**
     * Remove a single outer element by id without touching unrelated "admin-bar" substrings.
     */
    private static function removeElementById( string $html, string $elementId ): string
    {
        $pattern = '#<([a-z][a-z0-9]*)\\b[^>]*\\bid=(["\'])' . preg_quote( $elementId, '#' ) . '\\2[^>]*>#i';
        if ( ! preg_match( $pattern, $html, $match, PREG_OFFSET_CAPTURE ) ) {
            return $html;
        }

        $tag = strtolower( $match[1][0] );
        $start = (int) $match[0][1];
        $openEnd = $start + strlen( $match[0][0] );
        $length = strlen( $html );
        $depth = 1;
        $pos = $openEnd;

        while ( $pos < $length && $depth > 0 ) {
            $nextOpen = stripos( $html, '<' . $tag, $pos );
            $nextClose = stripos( $html, '</' . $tag . '>', $pos );

            if ( false === $nextClose ) {
                break;
            }

            if ( false !== $nextOpen && $nextOpen < $nextClose ) {
                ++$depth;
                $pos = $nextOpen + strlen( $tag ) + 1;

                continue;
            }

            --$depth;
            $pos = $nextClose + strlen( '</' . $tag . '>' );
        }

        if ( $depth > 0 ) {
            return $html;
        }

        return substr( $html, 0, $start ) . substr( $html, $pos );
    }

    private static function stripWooCommerceCartMarkup( string $html ): string
    {
        if ( false === stripos( $html, 'woocommerce' ) && false === stripos( $html, 'widget_shopping_cart' ) ) {
            return $html;
        }

        $patterns = [
            '#<ul class="cart_list product_list_widget[^"]*">[\s\S]*?</ul>#i' => '<ul class="cart_list product_list_widget"></ul>',
            '#<p class="woocommerce-mini-cart__total[^"]*">[\s\S]*?</p>#i' => '',
            '#<p class="woocommerce-mini-cart__buttons[^"]*">[\s\S]*?</p>#i' => '',
            '#<span class="cart-contents-count[^"]*">[\s\S]*?</span>#i' => '<span class="cart-contents-count"></span>',
        ];

        foreach ( $patterns as $pattern => $replacement ) {
            $result = preg_replace( $pattern, $replacement, $html );
            if ( is_string( $result ) ) {
                $html = $result;
            }
        }

        if ( false !== stripos( $html, 'widget_shopping_cart_content' ) ) {
            $html = self::emptyMiniCartWidget( $html );
        }

        return $html;
    }

    /**
     * Clears mini-cart widget inner HTML without breaking nested div structure.
     */
    private static function emptyMiniCartWidget( string $html ): string
    {
        $pattern = '#<div\b([^>]*\bclass=["\'][^"\']*widget_shopping_cart_content[^"\']*["\'][^>]*)>#i';
        if ( ! preg_match( $pattern, $html, $match, PREG_OFFSET_CAPTURE ) ) {
            return $html;
        }

        $start = (int) $match[0][1];
        $openEnd = $start + strlen( $match[0][0] );
        $length = strlen( $html );
        $depth = 1;
        $pos = $openEnd;

        while ( $pos < $length && $depth > 0 ) {
            $nextOpen = stripos( $html, '<div', $pos );
            $nextClose = stripos( $html, '</div>', $pos );

            if ( false === $nextClose ) {
                break;
            }

            if ( false !== $nextOpen && $nextOpen < $nextClose ) {
                ++$depth;
                $pos = $nextOpen + 4;

                continue;
            }

            --$depth;
            $pos = $nextClose + 6;
        }

        if ( $depth > 0 ) {
            return $html;
        }

        $replacement = '<div' . $match[1][0] . '></div>';

        return substr( $html, 0, $start ) . $replacement . substr( $html, $pos );
    }

    private static function neutralizeCurrentUserTokens( string $html ): string
    {
        if ( ! is_user_logged_in() ) {
            return $html;
        }

        $user = wp_get_current_user();
        if ( ! $user->exists() ) {
            return $html;
        }

        $pairs = [];
        $display = (string) $user->display_name;
        $login = (string) $user->user_login;

        if ( '' !== $display ) {
            $pairs[ esc_html( $display ) ] = self::PLACEHOLDER_DISPLAY_NAME;
            $pairs[ esc_attr( $display ) ] = self::PLACEHOLDER_DISPLAY_NAME_ATTR;
            $pairs[ $display ] = self::PLACEHOLDER_DISPLAY_NAME;
        }

        if ( '' !== $login && $login !== $display ) {
            $pairs[ esc_html( $login ) ] = self::PLACEHOLDER_USER_LOGIN;
            $pairs[ $login ] = self::PLACEHOLDER_USER_LOGIN;
        }

        foreach ( $pairs as $search => $placeholder ) {
            if ( '' !== $search ) {
                $html = str_replace( $search, $placeholder, $html );
            }
        }

        return $html;
    }

    private static function restoreCurrentUserTokens( string $html ): string
    {
        $user = wp_get_current_user();
        if ( ! $user->exists() ) {
            return $html;
        }

        $display = (string) $user->display_name;
        $login = (string) $user->user_login;

        $html = str_replace( self::PLACEHOLDER_DISPLAY_NAME, esc_html( $display ), $html );
        $html = str_replace( self::PLACEHOLDER_DISPLAY_NAME_ATTR, esc_attr( $display ), $html );
        $html = str_replace( self::PLACEHOLDER_USER_LOGIN, esc_html( $login ), $html );

        return $html;
    }
}
