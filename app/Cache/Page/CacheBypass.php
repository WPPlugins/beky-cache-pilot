<?php

namespace Beky\CachePilot\Cache\Page;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Contracts\PageBuilderCachePolicyInterface;
use Beky\CachePilot\Helpers\DebugLog;

class CacheBypass
{
    public const REASON_LOGGED_IN_USER = 'logged_in_user';

    public const REASON_ADMIN_REQUEST = 'admin_request';

    public const REASON_AJAX_REQUEST = 'ajax_request';

    public const REASON_REST_REQUEST = 'rest_request';

    public const REASON_POST_REQUEST = 'post_request';

    public const REASON_QUERY_STRING = 'query_string';

    public const REASON_WOOCOMMERCE_CART_COOKIE = 'woocommerce_cart_cookie';

    public const REASON_WOOCOMMERCE_CHECKOUT = 'woocommerce_checkout';

    public const REASON_WOOCOMMERCE_ACCOUNT = 'woocommerce_account';

    public const REASON_PREVIEW_MODE = 'preview_mode';

    public const REASON_FEED_REQUEST = 'feed_request';

    public const REASON_CACHE_DISABLED = 'cache_disabled';

    public const REASON_CRON_REQUEST = 'cron_request';

    public const REASON_XMLRPC_REQUEST = 'xmlrpc_request';

    public const REASON_WP_CLI = 'wp_cli';

    public const REASON_WP_INSTALLING = 'wp_installing';

    public const REASON_DO_NOT_CACHE_PAGE = 'do_not_cache_page';

    public const REASON_EMBED_REQUEST = 'embed_request';

    public const REASON_ROBOTS_REQUEST = 'robots_request';

    public const REASON_TRACKBACK_REQUEST = 'trackback_request';

    public const REASON_THIRD_PARTY_BYPASS_FILTER = 'third_party_bypass_filter';

    public const REASON_ELEMENTOR_EDITOR = 'elementor_editor';

    public const REASON_ELEMENTOR_DYNAMIC = 'elementor_dynamic_content';

    public const REASON_BUILDER_EDITOR = 'builder_editor';

    public const REASON_BUILDER_DYNAMIC = 'builder_dynamic_content';

    public const REASON_UNKNOWN = 'unknown';
    public const REASON_PERSONAL_COOKIE = 'personal_cookie';
    public const REASON_PASSWORD_PROTECTED = 'password_protected';

    /**
     * Cookies that make WordPress render a page for one visitor: an unlocked password
     * post, a commenter's saved name and email, a WooCommerce/EDD cart. Such pages are
     * neither served from the cache nor stored in it (they would show one visitor's
     * data to everyone). Keep in step with Beky_CachePilot_Early_Serve::BYPASS_COOKIE_PREFIXES
     * (which also lists the logged-in cookie, handled here by is_user_logged_in()).
     */
    public const PERSONAL_COOKIE_PREFIXES = [
        'wp-postpass_',
        'comment_author_',
        'woocommerce_items_in_cart',
        'woocommerce_cart_hash',
        'wp_woocommerce_session_',
        'edd_items_in_cart',
    ];

    private CacheConfig $config;

    private ?PageBuilderCachePolicyInterface $builderCachePolicy;

    /** null = not evaluated yet; true/false = {@see shouldBypass()} result */
    private ?bool $bypassDecided = null;

    private ?string $bypassReason = null;

    /** Human-readable detail for logs / HTML (includes reason and optional context). */
    private ?string $bypassLogDetail = null;

    /** Note for {@see PageCacheDebug} when Elementor dynamic delivery is required. */
    private ?string $elementorDynamicHtmlNote = null;

    public function __construct( CacheConfig $config, ?PageBuilderCachePolicyInterface $builderCachePolicy = null )
    {
        $this->config = $config;
        $this->builderCachePolicy = $builderCachePolicy;
    }

    public function shouldBypass(): bool
    {
        if ( null === $this->bypassDecided ) {
            $this->computeBypass();
        }

        return $this->bypassDecided;
    }

    /**
     * Human-readable bypass code when {@see shouldBypass()} is true; null when cache may run.
     */
    public function getBypassReason(): ?string
    {
        if ( null === $this->bypassDecided ) {
            $this->computeBypass();
        }

        return $this->bypassDecided ? $this->bypassReason : null;
    }

    /**
     * Full bypass explanation for debug output (reason plus optional listener / context data).
     */
    public function getBypassDebugDetail(): string
    {
        if ( null === $this->bypassDecided ) {
            $this->computeBypass();
        }

        if ( ! $this->bypassDecided || null === $this->bypassLogDetail || '' === $this->bypassLogDetail ) {
            return '';
        }

        return $this->bypassLogDetail;
    }

    public function getElementorDynamicHtmlNote(): ?string
    {
        if ( null === $this->bypassDecided ) {
            $this->computeBypass();
        }

        return $this->elementorDynamicHtmlNote;
    }

    private function computeBypass(): void
    {
        $this->bypassReason = null;
        $this->bypassLogDetail = null;
        $this->elementorDynamicHtmlNote = null;

        if ( ! $this->config->isEnabled() ) {
            $this->setBypass( self::REASON_CACHE_DISABLED );

            return;
        }

        if ( ! in_array( $this->getRequestMethod(), [ 'GET' ], true ) ) {
            $this->setBypass( self::REASON_POST_REQUEST );

            return;
        }

        if ( is_admin() ) {
            $this->setBypass( self::REASON_ADMIN_REQUEST );

            return;
        }

        if ( wp_doing_ajax() ) {
            $this->setBypass( self::REASON_AJAX_REQUEST );

            return;
        }

        if ( wp_doing_cron() ) {
            $this->setBypass( self::REASON_CRON_REQUEST );

            return;
        }

        if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
            $this->setBypass( self::REASON_REST_REQUEST );

            return;
        }

        if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
            $this->setBypass( self::REASON_XMLRPC_REQUEST );

            return;
        }

        if ( defined( 'WP_CLI' ) && WP_CLI ) {
            $this->setBypass( self::REASON_WP_CLI );

            return;
        }

        if ( function_exists( 'wp_installing' ) && wp_installing() ) {
            $this->setBypass( self::REASON_WP_INSTALLING );

            return;
        }

        if ( is_feed() ) {
            $this->setBypass( self::REASON_FEED_REQUEST );

            return;
        }

        if ( is_trackback() ) {
            $this->setBypass( self::REASON_TRACKBACK_REQUEST );

            return;
        }

        if ( is_robots() ) {
            $this->setBypass( self::REASON_ROBOTS_REQUEST );

            return;
        }

        if ( is_embed() ) {
            $this->setBypass( self::REASON_EMBED_REQUEST );

            return;
        }

        if ( is_user_logged_in() && ! $this->config->servesLoggedInVisitors() ) {
            $this->setBypass( self::REASON_LOGGED_IN_USER );

            return;
        }

        if ( is_preview() || is_customize_preview() ) {
            $this->setBypass( self::REASON_PREVIEW_MODE );

            return;
        }

        if ( self::hasPersonalCookie( $_COOKIE ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- names compared only.
            $this->setBypass( self::REASON_PERSONAL_COOKIE );

            return;
        }

        // Password-protected posts: neither the password form nor the unlocked content.
        if ( is_singular() ) {
            $queried = get_queried_object();
            if ( $queried instanceof \WP_Post && '' !== (string) $queried->post_password ) {
                $this->setBypass( self::REASON_PASSWORD_PROTECTED );

                return;
            }
        }

        if ( defined( 'DONOTCACHEPAGE' ) && constant( 'DONOTCACHEPAGE' ) ) {
            $postId = self::resolveCacheContextPostId();
            if ( (bool) apply_filters( 'beky_cachepilot_full_page_cache_honor_donotcachepage', true, $postId ) ) {
                $this->setBypass( self::REASON_DO_NOT_CACHE_PAGE, DonotcachepageProbe::getHint() );
                DebugLog::write( 'Active beky_cachepilot_full_page_cache_bypass: ' . $this->describeBypassFilterCallbacks() );

                return;
            }

            DebugLog::write(
                'DONOTCACHEPAGE ignored for FPC eligibility | ' . DonotcachepageProbe::getHint()
                . ' | post_id=' . $postId
            );
        }

        if ( $this->requestHasExcludedQueryParameters() ) {
            $this->setBypass( self::REASON_QUERY_STRING );

            return;
        }

        $wcReason = $this->getWooCommerceBypassReason();
        if ( null !== $wcReason ) {
            $this->setBypass( $wcReason );

            return;
        }

        if ( null !== $this->builderCachePolicy ) {
            $builderBypass = $this->builderCachePolicy->evaluateFullPageCacheBypass();
            if ( null !== $builderBypass && ! empty( $builderBypass['bypass'] ) ) {
                $this->elementorDynamicHtmlNote = isset( $builderBypass['html_note'] ) ? (string) $builderBypass['html_note'] : null;
                $this->setBypass( (string) $builderBypass['reason'], isset( $builderBypass['detail'] ) ? (string) $builderBypass['detail'] : null );

                return;
            }
        }

        $listeners = $this->describeBypassFilterCallbacks();
        if ( (bool) apply_filters( 'beky_cachepilot_full_page_cache_bypass', false, $this ) ) {
            $this->setBypass( self::REASON_THIRD_PARTY_BYPASS_FILTER, $listeners );

            return;
        }

        $this->bypassDecided = false;
        $this->bypassReason = null;
        $this->bypassLogDetail = null;
    }

    /**
     * @param string|null $extraContext Appended to logs / debug detail (e.g. filter callback list).
     */
    private function setBypass( string $reason, ?string $extraContext = null ): void
    {
        $this->bypassDecided = true;
        $this->bypassReason = $reason;
        $this->bypassLogDetail = ( null !== $extraContext && '' !== $extraContext )
            ? $reason . ' | ' . $extraContext
            : $reason;

        DebugLog::write( 'Bypass triggered by: ' . $this->bypassLogDetail );
    }

    private function describeBypassFilterCallbacks(): string
    {
        global $wp_filter;

        $tag = 'beky_cachepilot_full_page_cache_bypass';
        if ( ! isset( $wp_filter[ $tag ] ) ) {
            return '(no listeners registered for ' . $tag . ')';
        }

        $hook = $wp_filter[ $tag ];
        $lines = [];

        if ( $hook instanceof \WP_Hook ) {
            foreach ( $hook->callbacks as $priority => $group ) {
                if ( ! is_array( $group ) ) {
                    continue;
                }
                foreach ( $group as $item ) {
                    $fn = is_array( $item ) && isset( $item['function'] ) ? $item['function'] : $item;
                    $lines[] = '[' . (int) $priority . '] ' . $this->callbackToString( $fn );
                }
            }
        } elseif ( is_array( $hook ) ) {
            foreach ( $hook as $priority => $group ) {
                if ( ! is_array( $group ) ) {
                    continue;
                }
                foreach ( $group as $item ) {
                    $fn = is_array( $item ) && isset( $item['function'] ) ? $item['function'] : $item;
                    $lines[] = '[' . (int) $priority . '] ' . $this->callbackToString( $fn );
                }
            }
        }

        if ( [] === $lines ) {
            return '(hook exists but no callbacks resolved)';
        }

        $out = implode( '; ', $lines );

        if ( strlen( $out ) > 4000 ) {
            return substr( $out, 0, 4000 ) . '...(truncated)';
        }

        return $out;
    }

    /**
     * @param mixed $callback
     */
    private function callbackToString( $callback ): string
    {
        if ( is_string( $callback ) ) {
            return $callback;
        }

        if ( is_array( $callback ) && isset( $callback[0], $callback[1] ) ) {
            if ( is_object( $callback[0] ) ) {
                return get_class( $callback[0] ) . '::' . (string) $callback[1];
            }

            return (string) $callback[0] . '::' . (string) $callback[1];
        }

        if ( $callback instanceof \Closure ) {
            return 'closure';
        }

        if ( is_object( $callback ) && is_callable( $callback ) ) {
            return '__invoke@' . get_class( $callback );
        }

        return 'callable';
    }

    private static function resolveCacheContextPostId(): int
    {
        if ( is_singular() ) {
            $id = (int) get_queried_object_id();

            return $id > 0 ? $id : 0;
        }

        if ( is_front_page() && ! is_home() ) {
            $id = (int) get_option( 'page_on_front' );

            return $id > 0 ? $id : 0;
        }

        if ( function_exists( 'is_shop' ) && is_shop() ) {
            $id = (int) get_option( 'woocommerce_shop_page_id' );

            return $id > 0 ? $id : 0;
        }

        return (int) apply_filters( 'beky_cachepilot_resolve_cache_context_post_id', 0 );
    }

    /**
     * @param array<string, mixed> $cookies
     */
    public static function hasPersonalCookie( array $cookies ): bool
    {
        $prefixes = array_merge(
            self::PERSONAL_COOKIE_PREFIXES,
            array_values( array_filter( array_map( 'strval', (array) apply_filters( 'beky_cachepilot_early_serve_bypass_cookies', [] ) ) ) )
        );
        foreach ( array_keys( $cookies ) as $name ) {
            foreach ( $prefixes as $prefix ) {
                if ( '' !== $prefix && 0 === strpos( (string) $name, $prefix ) ) {
                    return true;
                }
            }
        }

        return false;
    }

    private function getRequestMethod(): string
    {
        if ( ! isset( $_SERVER['REQUEST_METHOD'] ) ) {
            return 'GET';
        }

        return strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) );
    }

    private function requestHasExcludedQueryParameters(): bool
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only query key inspection for cache bypass.
        if ( empty( $_GET ) || ! is_array( $_GET ) ) {
            return false;
        }

        $excluded = array_flip( $this->config->getExcludedQueryParameters() );

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only query key inspection for cache bypass.
        foreach ( array_keys( $_GET ) as $key ) {
            $normalized = strtolower( (string) $key );
            if ( isset( $excluded[ $normalized ] ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * WooCommerce template conditionals are only reliable on actual WooCommerce routes.
     * Calling {@see is_cart()} / {@see is_checkout()} on the site front page can false-positive before WC resolves the query.
     */
    private function getWooCommerceBypassReason(): ?string
    {
        if ( ! function_exists( 'is_woocommerce' ) || ! is_woocommerce() ) {
            return null;
        }

        if ( function_exists( 'is_cart' ) && is_cart() ) {
            return self::REASON_WOOCOMMERCE_CART_COOKIE;
        }

        if ( function_exists( 'is_checkout' ) && is_checkout() ) {
            return self::REASON_WOOCOMMERCE_CHECKOUT;
        }

        if ( function_exists( 'is_account_page' ) && is_account_page() ) {
            return self::REASON_WOOCOMMERCE_ACCOUNT;
        }

        if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url() ) {
            return $this->reasonForWcEndpoint();
        }

        return null;
    }

    private function reasonForWcEndpoint(): string
    {
        if ( ! function_exists( 'is_wc_endpoint_url' ) ) {
            return self::REASON_WOOCOMMERCE_ACCOUNT;
        }

        $checkoutSlugs = [ 'order-pay', 'order-received', 'checkout' ];
        foreach ( $checkoutSlugs as $slug ) {
            if ( is_wc_endpoint_url( $slug ) ) {
                return self::REASON_WOOCOMMERCE_CHECKOUT;
            }
        }

        return self::REASON_WOOCOMMERCE_ACCOUNT;
    }
}
