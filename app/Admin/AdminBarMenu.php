<?php

namespace Beky\CachePilot\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * "Cache Pilot" admin bar menu: clear this page, clear the page cache, or purge
 * everything (server, Nginx and Cloudflare included). Shows the last purge result.
 */
final class AdminBarMenu
{
    private const NODE = 'beky-cachepilot';

    private const FLASH_PREFIX = 'beky_cachepilot_purge_flash_';

    private string $capability;

    public function __construct( string $capability = 'manage_options' )
    {
        $this->capability = $capability;
    }

    public function register(): void
    {
        add_action( 'admin_bar_menu', [ $this, 'addNodes' ], 100 );
        add_action( 'admin_notices', [ $this, 'printAdminNotice' ] );
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueueStyles' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueueStyles' ] );
    }

    /**
     * Remember a purge result for the current user, shown once on the next page.
     */
    public static function flash( bool $ok, string $message ): void
    {
        $userId = get_current_user_id();
        if ( $userId < 1 ) {
            return;
        }

        set_transient( self::FLASH_PREFIX . $userId, [ 'ok' => $ok, 'message' => $message ], 5 * MINUTE_IN_SECONDS );
    }

    /**
     * @return array{ok: bool, message: string}|null
     */
    private function takeFlash(): ?array
    {
        $userId = get_current_user_id();
        if ( $userId < 1 ) {
            return null;
        }

        $key = self::FLASH_PREFIX . $userId;
        $flash = get_transient( $key );
        if ( ! is_array( $flash ) || ! isset( $flash['message'] ) ) {
            return null;
        }
        delete_transient( $key );

        return [ 'ok' => ! empty( $flash['ok'] ), 'message' => (string) $flash['message'] ];
    }

    /**
     * @param \WP_Admin_Bar $adminBar
     */
    public function addNodes( $adminBar ): void
    {
        if ( ! is_object( $adminBar ) || ! current_user_can( $this->capability ) ) {
            return;
        }

        // In wp-admin the flash is shown as a notice instead.
        $flash = is_admin() ? null : $this->takeFlash();
        $title = esc_html__( 'Cache Pilot', 'beky-cache-pilot' );
        if ( null !== $flash ) {
            $title .= $flash['ok'] ? ' ✓' : ' ⚠';
        }

        $adminBar->add_node(
            [
                'id' => self::NODE,
                'title' => '<span class="ab-icon" aria-hidden="true"></span><span class="ab-label">' . $title . '</span>',
                'href' => self::dashboardUrl(),
                'meta' => [
                    'class' => null !== $flash ? ( $flash['ok'] ? 'beky-cachepilot-ab-ok' : 'beky-cachepilot-ab-error' ) : '',
                    'title' => null !== $flash ? $flash['message'] : __( 'Cache Pilot', 'beky-cache-pilot' ),
                ],
            ]
        );

        if ( null !== $flash ) {
            $adminBar->add_node(
                [
                    'parent' => self::NODE,
                    'id' => self::NODE . '-result',
                    'title' => esc_html( $flash['message'] ),
                ]
            );
        }

        if ( ! is_admin() ) {
            $adminBar->add_node(
                [
                    'parent' => self::NODE,
                    'id' => self::NODE . '-purge-page',
                    'title' => esc_html__( 'Clear this page', 'beky-cache-pilot' ),
                    'href' => AdminClearCacheHandler::url( 'url', $this->currentUrl() ),
                ]
            );
        }

        $adminBar->add_node(
            [
                'parent' => self::NODE,
                'id' => self::NODE . '-purge-all',
                'title' => esc_html__( 'Clear all cache', 'beky-cache-pilot' ),
                'href' => AdminClearCacheHandler::url( 'all' ),
            ]
        );

        $adminBar->add_node(
            [
                'parent' => self::NODE,
                'id' => self::NODE . '-purge-everything',
                'title' => esc_html__( 'Purge everything (server, CDN, builder CSS)', 'beky-cache-pilot' ),
                'href' => AdminClearCacheHandler::url( 'everything' ),
            ]
        );

        $adminBar->add_node(
            [
                'parent' => self::NODE,
                'id' => self::NODE . '-settings',
                'title' => esc_html__( 'Settings', 'beky-cache-pilot' ),
                'href' => self::dashboardUrl(),
            ]
        );
    }

    public function printAdminNotice(): void
    {
        if ( ! current_user_can( $this->capability ) ) {
            return;
        }

        $flash = $this->takeFlash();
        if ( null === $flash ) {
            return;
        }

        printf(
            '<div class="notice %1$s is-dismissible"><p>%2$s</p></div>',
            $flash['ok'] ? 'notice-success' : 'notice-error',
            esc_html( $flash['message'] )
        );
    }

    public function enqueueStyles(): void
    {
        if ( ! is_admin_bar_showing() || ! current_user_can( $this->capability ) ) {
            return;
        }

        // Attached to core's admin-bar stylesheet, which WordPress loads whenever the bar shows.
        wp_add_inline_style(
            'admin-bar',
            '#wpadminbar #wp-admin-bar-beky-cachepilot .ab-icon:before{content:"\\f311";top:2px;}'
            . '#wpadminbar #wp-admin-bar-beky-cachepilot.beky-cachepilot-ab-ok>.ab-item{color:#68de7c;}'
            . '#wpadminbar #wp-admin-bar-beky-cachepilot.beky-cachepilot-ab-error>.ab-item{color:#f86368;}'
            . '#wpadminbar #wp-admin-bar-beky-cachepilot-result .ab-item{white-space:normal;max-width:420px;height:auto;line-height:1.5;padding:6px 10px;}'
        );
    }

    /**
     * The Cache settings screen: inside the Beky Platform shell when it is loaded,
     * otherwise the standalone page.
     */
    public static function dashboardUrl(): string
    {
        if ( class_exists( 'Beky\\Platform\\Admin' ) && method_exists( 'Beky\\Platform\\Admin', 'section_url_feature' ) ) {
            return \Beky\Platform\Admin::section_url_feature( 'cache-pilot', 'cache' );
        }

        return admin_url( 'admin.php?page=' . AdminMenu::SLUG_CACHE );
    }

    private function currentUrl(): string
    {
        $uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( (string) $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- escaped by esc_url_raw.
        $home = wp_parse_url( home_url( '/' ) );
        if ( ! is_array( $home ) || empty( $home['host'] ) ) {
            return home_url( '/' );
        }

        $port = isset( $home['port'] ) ? ':' . (int) $home['port'] : '';

        return esc_url_raw( ( is_ssl() ? 'https' : 'http' ) . '://' . $home['host'] . $port . '/' . ltrim( $uri, '/' ) );
    }
}
