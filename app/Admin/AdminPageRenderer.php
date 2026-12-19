<?php

namespace Beky\CachePilot\Admin;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Builders\BuilderDetector;
use Beky\CachePilot\Cache\Page\CacheManager;
use Beky\CachePilot\Contracts\SettingsSanitizerInterface;

/**
 * Renders Beky CachePilot admin screens (unified React dashboard on every menu page).
 */
final class AdminPageRenderer
{
    /** Action fired inside the page shell where Cache Pilot notices render. */
    public const NOTICES_HOOK = 'beky_cachepilot_admin_page_notices';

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
        // Where WordPress puts admin notices (otherwise it moves them under the first
        // heading, which is inside the dashboard's header card).
        echo '<hr class="wp-header-end">';

        settings_errors();
        settings_errors( 'beky_cachepilot_settings' );

        /**
         * Fires inside the Cache Pilot page shell to render its contextual notices.
         *
         * @param string $pageSlug Current Cache Pilot page slug.
         */
        do_action( self::NOTICES_HOOK, $pageSlug );

        echo '<div id="beky-cachepilot-dashboard" class="beky-cachepilot-dashboard-root"></div>';
        echo '</div>';
    }
}
