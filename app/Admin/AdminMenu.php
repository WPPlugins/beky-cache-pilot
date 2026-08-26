<?php

namespace Beky\CachePilot\Admin;

/**
 * Registers the Beky Cache Pilot top-level menu and submenu pages.
 */
final class AdminMenu
{
    /** Parent slug matches the first submenu (Cache) so the top-level item always loads a real page. */
    public const SLUG_PARENT = 'beky-cachepilot-cache';

    public const SLUG_CACHE = 'beky-cachepilot-cache';

    public const SLUG_OPTIMIZATION = 'beky-cachepilot-optimization';

    public const SLUG_ASSET_UNLOADING = 'beky-cachepilot-asset-unloading';

    public const SLUG_PRELOAD = 'beky-cachepilot-preload';

    public const SLUG_COMPATIBILITY = 'beky-cachepilot-compatibility';

    public const SLUG_TOOLS = 'beky-cachepilot-tools';

    public const SLUG_PERFORMANCE_AUDIT = 'beky-cachepilot-performance-audit';

    /** @var int Position after Settings (80). */
    private const MENU_POSITION = 81;

    private string $capability;

    private AdminPageRenderer $pageRenderer;

    private string $pluginFile;

    public function __construct( AdminPageRenderer $pageRenderer, string $pluginFile, string $capability = 'manage_options' )
    {
        $this->pageRenderer = $pageRenderer;
        $this->pluginFile = $pluginFile;
        $this->capability = $capability;
    }

    public function register(): void
    {
        add_action( 'admin_menu', [ $this, 'registerMenus' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueueMenuIconStyles' ] );
        add_action( 'admin_init', [ $this, 'redirectLegacyDashboardSlug' ] );
    }

    public function enqueueMenuIconStyles(): void
    {
        if ( ! current_user_can( $this->capability ) ) {
            return;
        }

        $css = 'assets/css/admin-menu-icon.css';
        $path = plugin_dir_path( $this->pluginFile ) . $css;

        if ( ! file_exists( $path ) ) {
            return;
        }

        $version = defined( 'BEKY_CACHEPILOT_VERSION' ) ? BEKY_CACHEPILOT_VERSION : '1.0.0';

        wp_enqueue_style(
            'beky-cachepilot-menu-icon',
            plugin_dir_url( $this->pluginFile ) . $css,
            [],
            $version
        );
    }

    /**
     * Redirect legacy standalone admin slugs to the active menu registration.
     */
    public function redirectLegacyDashboardSlug(): void
    {
        if ( ! is_admin() || ! current_user_can( $this->capability ) ) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( ! isset( $_GET['page'] ) ) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin GET routing; no state change.
        $page = sanitize_key( wp_unslash( (string) $_GET['page'] ) );

        if ( class_exists( 'Beky\\Platform\\Bootstrap' ) ) {
            $standalone_to_section = [
                self::SLUG_CACHE => 'cache',
                self::SLUG_OPTIMIZATION => 'optimization',
                self::SLUG_ASSET_UNLOADING => 'asset-unloading',
                self::SLUG_PRELOAD => 'preload',
                self::SLUG_COMPATIBILITY => 'compatibility',
                self::SLUG_PERFORMANCE_AUDIT => 'performance-audit',
                self::SLUG_TOOLS => 'tools',
            ];

            if ( ! isset( $standalone_to_section[ $page ] ) ) {
                return;
            }

            $url = class_exists( 'Beky\\Platform\\Admin' )
                ? \Beky\Platform\Admin::section_url_feature( 'cache-pilot', $standalone_to_section[ $page ] )
                : admin_url(
                    'admin.php?page=beky-cache-pilot&section=' . rawurlencode( $standalone_to_section[ $page ] )
                );

            wp_safe_redirect( $url );
            exit;
        }

        if ( 'beky-cache-pilot' === $page ) {
            wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG_CACHE ) );
            exit;
        }
    }

    /**
     * Registers top-level and submenu entries.
     */
    public function registerMenus(): void
    {
        if ( ! current_user_can( $this->capability ) ) {
            return;
        }

        // When Beky Platform is active, Cache Pilot lives under the Beky menu only.
        if ( class_exists( 'Beky\\Platform\\Bootstrap' ) ) {
            return;
        }

        add_menu_page(
            __( 'Beky Cache Pilot', 'beky-cache-pilot' ),
            __( 'Cache Pilot', 'beky-cache-pilot' ),
            $this->capability,
            self::SLUG_CACHE,
            [ $this, 'renderCache' ],
            AdminMenuIcon::getIcon( $this->pluginFile ),
            self::MENU_POSITION
        );

        add_submenu_page(
            self::SLUG_CACHE,
            __( 'Cache', 'beky-cache-pilot' ),
            __( 'Cache', 'beky-cache-pilot' ),
            $this->capability,
            self::SLUG_CACHE,
            [ $this, 'renderCache' ]
        );

        add_submenu_page(
            self::SLUG_CACHE,
            __( 'Optimization', 'beky-cache-pilot' ),
            __( 'Optimization', 'beky-cache-pilot' ),
            $this->capability,
            self::SLUG_OPTIMIZATION,
            [ $this, 'renderOptimization' ]
        );

        add_submenu_page(
            self::SLUG_CACHE,
            __( 'Asset Unloading', 'beky-cache-pilot' ),
            __( 'Asset Unloading', 'beky-cache-pilot' ),
            $this->capability,
            self::SLUG_ASSET_UNLOADING,
            [ $this, 'renderAssetUnloading' ]
        );

        add_submenu_page(
            self::SLUG_CACHE,
            __( 'Preload', 'beky-cache-pilot' ),
            __( 'Preload', 'beky-cache-pilot' ),
            $this->capability,
            self::SLUG_PRELOAD,
            [ $this, 'renderPreload' ]
        );

        add_submenu_page(
            self::SLUG_CACHE,
            __( 'Compatibility', 'beky-cache-pilot' ),
            __( 'Compatibility', 'beky-cache-pilot' ),
            $this->capability,
            self::SLUG_COMPATIBILITY,
            [ $this, 'renderCompatibility' ]
        );

        add_submenu_page(
            self::SLUG_CACHE,
            __( 'Performance Audit', 'beky-cache-pilot' ),
            __( 'Performance Audit', 'beky-cache-pilot' ),
            $this->capability,
            self::SLUG_PERFORMANCE_AUDIT,
            [ $this, 'renderPerformanceAudit' ]
        );

        add_submenu_page(
            self::SLUG_CACHE,
            __( 'Tools', 'beky-cache-pilot' ),
            __( 'Tools', 'beky-cache-pilot' ),
            $this->capability,
            self::SLUG_TOOLS,
            [ $this, 'renderTools' ]
        );

        $this->hideSubmenusFromWordPressSidebar();
    }

    /**
     * Pages stay registered for direct URLs; tabs are navigated inside the plugin UI only.
     */
    private function hideSubmenusFromWordPressSidebar(): void
    {
        foreach ( self::pageSlugs() as $slug ) {
            remove_submenu_page( self::SLUG_CACHE, $slug );
        }
    }

    public function renderCache(): void
    {
        $this->pageRenderer->render( self::SLUG_CACHE );
    }

    public function renderOptimization(): void
    {
        $this->pageRenderer->render( self::SLUG_OPTIMIZATION );
    }

    public function renderAssetUnloading(): void
    {
        $this->pageRenderer->render( self::SLUG_ASSET_UNLOADING );
    }

    public function renderPreload(): void
    {
        $this->pageRenderer->render( self::SLUG_PRELOAD );
    }

    public function renderCompatibility(): void
    {
        $this->pageRenderer->render( self::SLUG_COMPATIBILITY );
    }

    public function renderTools(): void
    {
        $this->pageRenderer->render( self::SLUG_TOOLS );
    }

    public function renderPerformanceAudit(): void
    {
        $this->pageRenderer->render( self::SLUG_PERFORMANCE_AUDIT );
    }

    /**
     * Render a Cache Pilot admin screen by page slug (used from the Beky Platform shell).
     */
    public function renderPage( string $pageSlug ): void
    {
        $this->pageRenderer->render( $pageSlug );
    }

    /**
     * @return list<string> Admin screen hook suffixes used by {@see wp_enqueue_scripts} $hook.
     */
    public static function enqueueHookSuffixes(): array
    {
        return [
            'toplevel_page_' . self::SLUG_CACHE,
            self::SLUG_CACHE . '_page_' . self::SLUG_OPTIMIZATION,
            self::SLUG_CACHE . '_page_' . self::SLUG_ASSET_UNLOADING,
            self::SLUG_CACHE . '_page_' . self::SLUG_PRELOAD,
            self::SLUG_CACHE . '_page_' . self::SLUG_COMPATIBILITY,
            self::SLUG_CACHE . '_page_' . self::SLUG_PERFORMANCE_AUDIT,
            self::SLUG_CACHE . '_page_' . self::SLUG_TOOLS,
        ];
    }

    /**
     * Whether the current admin screen belongs to Beky Cache Pilot.
     */
    public static function isBekyCachePilotScreen( ?\WP_Screen $screen ): bool
    {
        if ( ! $screen instanceof \WP_Screen ) {
            return false;
        }

        return in_array( $screen->id, self::screenIds(), true );
    }

    /**
     * @return list<string>
     */
    public static function screenIds(): array
    {
        return [
            'toplevel_page_' . self::SLUG_CACHE,
            self::SLUG_CACHE . '_page_' . self::SLUG_OPTIMIZATION,
            self::SLUG_CACHE . '_page_' . self::SLUG_ASSET_UNLOADING,
            self::SLUG_CACHE . '_page_' . self::SLUG_PRELOAD,
            self::SLUG_CACHE . '_page_' . self::SLUG_COMPATIBILITY,
            self::SLUG_CACHE . '_page_' . self::SLUG_PERFORMANCE_AUDIT,
            self::SLUG_CACHE . '_page_' . self::SLUG_TOOLS,
        ];
    }

    /**
     * @return list<string>
     */
    public static function pageSlugs(): array
    {
        return [
            self::SLUG_CACHE,
            self::SLUG_OPTIMIZATION,
            self::SLUG_ASSET_UNLOADING,
            self::SLUG_PRELOAD,
            self::SLUG_COMPATIBILITY,
            self::SLUG_PERFORMANCE_AUDIT,
            self::SLUG_TOOLS,
        ];
    }
}
