<?php

namespace Beky\CachePilot\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Loads admin styles and the dashboard bundle on all Beky CachePilot admin screens.
 */
final class DashboardAssetsController
{
    private string $pluginFile;

    private string $scriptHandle = 'beky-cachepilot-dashboard';

    private string $styleHandle = 'beky-cachepilot-admin';

    public function __construct( string $pluginFile )
    {
        $this->pluginFile = $pluginFile;
    }

    public function register(): void
    {
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ], 5 );
    }

    public function enqueue( string $hook ): void
    {
        if ( ! $this->isCachePilotScreen( $hook ) ) {
            return;
        }

        $baseUrl = plugin_dir_url( $this->pluginFile );
        $basePath = plugin_dir_path( $this->pluginFile );
        $version = defined( 'BEKY_CACHEPILOT_VERSION' ) ? BEKY_CACHEPILOT_VERSION : '1.0.0';

        $adminCssRel = 'assets/css/admin.css';
        if ( file_exists( $basePath . $adminCssRel ) ) {
            wp_enqueue_style(
                $this->styleHandle,
                $baseUrl . $adminCssRel,
                [ 'wp-admin', 'wp-components' ],
                $version
            );

            if ( $this->isPlatformScreen( $hook ) ) {
                wp_add_inline_style( $this->styleHandle, $this->platformShellCss() );
            }
        }

        $scriptRel = 'assets/build/dashboard.js';
        $styleRel = is_rtl() ? 'assets/build/style-index-rtl.css' : 'assets/build/style-index.css';
        $assetPhp = $basePath . 'assets/build/dashboard.asset.php';
        $scriptPath = $basePath . $scriptRel;

        if ( file_exists( $scriptPath ) ) {
            $asset = file_exists( $assetPhp ) ? require $assetPhp : [ 'dependencies' => [], 'version' => $version ];
            $deps = array_values(
                array_unique(
                    array_merge(
                        [ 'wp-components', 'wp-element', 'wp-api-fetch', 'wp-i18n', 'wp-url' ],
                        $asset['dependencies'] ?? []
                    )
                )
            );
            $ver = $asset['version'] ?? $version;

            if ( file_exists( $basePath . $styleRel ) ) {
                wp_enqueue_style(
                    $this->scriptHandle . '-style',
                    $baseUrl . $styleRel,
                    [ 'wp-components', $this->styleHandle ],
                    $ver
                );
            }

            wp_enqueue_script(
                $this->scriptHandle,
                $baseUrl . $scriptRel,
                $deps,
                $ver,
                true
            );

            if ( function_exists( 'wp_set_script_translations' ) ) {
                wp_set_script_translations( $this->scriptHandle, 'beky-cache-pilot', $basePath . 'languages' );
            }
        } else {
            wp_enqueue_script(
                $this->scriptHandle . '-placeholder',
                $baseUrl . 'assets/js/dashboard-placeholder.js',
                [ 'wp-components' ],
                $version,
                true
            );
        }

        $handle = file_exists( $scriptPath ) ? $this->scriptHandle : $this->scriptHandle . '-placeholder';

        wp_localize_script(
            $handle,
            'bekyCachepilotDashboard',
            [
                'restRoot' => esc_url_raw( rest_url() ),
                'nonce' => wp_create_nonce( 'wp_rest' ),
                'version' => $version,
                'initialTab' => $this->initialTabFromHook( $hook ),
                'pageSlug' => $this->pageSlugFromHook( $hook ),
                'logoUrl' => esc_url_raw( AdminMenuIcon::getIcon( $this->pluginFile ) ),
                'adminUrls' => $this->adminUrls(),
            ]
        );
    }

    private function isCachePilotScreen( string $hook ): bool
    {
        if ( in_array( $hook, AdminMenu::enqueueHookSuffixes(), true ) ) {
            return true;
        }

        return $this->isPlatformScreen( $hook );
    }

    private function isPlatformScreen( string $hook ): bool
    {
        return false !== strpos( $hook, 'beky-cache-pilot' );
    }

    /**
     * @return array<string, string>
     */
    private function adminUrls(): array
    {
        if ( class_exists( 'Beky\\Platform\\Admin' ) ) {
            $section = static function ( string $key ): string {
                return \Beky\Platform\Admin::section_url_feature( 'cache-pilot', $key );
            };

            return [
                'dashboard' => $section( 'cache' ),
                'cache' => $section( 'cache' ),
                'optimization' => $section( 'optimization' ),
                'assetUnloading' => $section( 'asset-unloading' ),
                'preload' => $section( 'preload' ),
                'compatibility' => $section( 'compatibility' ),
                'performanceAudit' => $section( 'performance-audit' ),
                'tools' => $section( 'tools' ),
            ];
        }

        return [
            'dashboard' => admin_url( 'admin.php?page=' . AdminMenu::SLUG_CACHE ),
            'cache' => admin_url( 'admin.php?page=' . AdminMenu::SLUG_CACHE ),
            'optimization' => admin_url( 'admin.php?page=' . AdminMenu::SLUG_OPTIMIZATION ),
            'assetUnloading' => admin_url( 'admin.php?page=' . AdminMenu::SLUG_ASSET_UNLOADING ),
            'preload' => admin_url( 'admin.php?page=' . AdminMenu::SLUG_PRELOAD ),
            'compatibility' => admin_url( 'admin.php?page=' . AdminMenu::SLUG_COMPATIBILITY ),
            'performanceAudit' => admin_url( 'admin.php?page=' . AdminMenu::SLUG_PERFORMANCE_AUDIT ),
            'tools' => admin_url( 'admin.php?page=' . AdminMenu::SLUG_TOOLS ),
        ];
    }

    private function initialTabFromHook( string $hook ): string
    {
        if ( $this->isPlatformScreen( $hook ) ) {
            // Inside the Beky shell each tab is ?section=<tab>, so reloads and shared links keep the tab.
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab selection.
            $section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( (string) $_GET['section'] ) ) : '';
            $tabs = [ 'cache', 'optimization', 'asset-unloading', 'preload', 'compatibility', 'performance-audit', 'tools' ];

            return in_array( $section, $tabs, true ) ? $section : 'cache';
        }

        $map = [
            'toplevel_page_' . AdminMenu::SLUG_CACHE => 'cache',
            AdminMenu::SLUG_CACHE . '_page_' . AdminMenu::SLUG_OPTIMIZATION => 'optimization',
            AdminMenu::SLUG_CACHE . '_page_' . AdminMenu::SLUG_ASSET_UNLOADING => 'asset-unloading',
            AdminMenu::SLUG_CACHE . '_page_' . AdminMenu::SLUG_PRELOAD => 'preload',
            AdminMenu::SLUG_CACHE . '_page_' . AdminMenu::SLUG_COMPATIBILITY => 'compatibility',
            AdminMenu::SLUG_CACHE . '_page_' . AdminMenu::SLUG_PERFORMANCE_AUDIT => 'performance-audit',
            AdminMenu::SLUG_CACHE . '_page_' . AdminMenu::SLUG_TOOLS => 'tools',
        ];

        return $map[ $hook ] ?? 'cache';
    }

    private function pageSlugFromHook( string $hook ): string
    {
        if ( $this->isPlatformScreen( $hook ) ) {
            return AdminMenu::SLUG_CACHE;
        }

        $map = [
            'toplevel_page_' . AdminMenu::SLUG_CACHE => AdminMenu::SLUG_CACHE,
            AdminMenu::SLUG_CACHE . '_page_' . AdminMenu::SLUG_OPTIMIZATION => AdminMenu::SLUG_OPTIMIZATION,
            AdminMenu::SLUG_CACHE . '_page_' . AdminMenu::SLUG_ASSET_UNLOADING => AdminMenu::SLUG_ASSET_UNLOADING,
            AdminMenu::SLUG_CACHE . '_page_' . AdminMenu::SLUG_PRELOAD => AdminMenu::SLUG_PRELOAD,
            AdminMenu::SLUG_CACHE . '_page_' . AdminMenu::SLUG_COMPATIBILITY => AdminMenu::SLUG_COMPATIBILITY,
            AdminMenu::SLUG_CACHE . '_page_' . AdminMenu::SLUG_PERFORMANCE_AUDIT => AdminMenu::SLUG_PERFORMANCE_AUDIT,
            AdminMenu::SLUG_CACHE . '_page_' . AdminMenu::SLUG_TOOLS => AdminMenu::SLUG_TOOLS,
        ];

        return $map[ $hook ] ?? AdminMenu::SLUG_CACHE;
    }

    /** Inline CSS for Cache Pilot when embedded in the Beky Platform shell. */
    private function platformShellCss(): string
    {
        return '.oab[data-plugin="cache-pilot"] .beky-cachepilot-hero__mark{display:none!important}'
            . '.oab[data-plugin="cache-pilot"] .beky-cachepilot-title{font-size:0!important;line-height:1!important;margin:0!important;gap:0!important}'
            . '.oab[data-plugin="cache-pilot"] .beky-cachepilot-version{font-size:12px!important;line-height:1.4!important}'
            . '.oab[data-plugin="cache-pilot"] .beky-cachepilot-page-header__brand{align-items:flex-start;gap:0}'
            . '.oab[data-plugin="cache-pilot"] .beky-cachepilot-page-header__titles{gap:6px}'
            . '.oab[data-plugin="cache-pilot"] .beky-cachepilot-subtitle{margin:0;font-size:13px}';
    }
}
