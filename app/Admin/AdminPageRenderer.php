<?php

namespace Beky\CachePilot\Admin;

use Beky\CachePilot\Builders\BuilderDetector;
use Beky\CachePilot\Cache\Page\CacheManager;
use Beky\CachePilot\Contracts\SettingsSanitizerInterface;

/**
 * Renders Beky CachePilot admin screens (unified React dashboard on every menu page).
 */
final class AdminPageRenderer
{
    private SettingsSanitizerInterface $sanitizer;

    private CacheManager $pageCacheManager;

    private BuilderDetector $builderDetector;

    public function __construct(
        SettingsSanitizerInterface $sanitizer,
        CacheManager $pageCacheManager,
        BuilderDetector $builderDetector
    ) {
        $this->sanitizer = $sanitizer;
        $this->pageCacheManager = $pageCacheManager;
        $this->builderDetector = $builderDetector;
    }

    /**
     * Outputs the requested admin page by slug (must match {@see AdminMenu} slugs).
     */
    public function render( string $pageSlug ): void
    {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'beky-cache-pilot' ) );
        }

        $this->renderAppShell( $pageSlug );
    }

    private function renderAppShell( string $pageSlug ): void
    {
        echo '<div class="wrap beky-cachepilot-wrap beky-cachepilot-wrap--dashboard" data-beky-cachepilot-page="' . esc_attr( $pageSlug ) . '">';

        settings_errors();
        settings_errors( 'beky_cachepilot_settings' );

        echo '<div id="beky-cachepilot-dashboard" class="beky-cachepilot-dashboard-root"></div>';
        echo '</div>';
    }
}
