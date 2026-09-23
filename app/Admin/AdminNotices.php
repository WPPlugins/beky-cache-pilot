<?php

namespace Beky\CachePilot\Admin;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Builders\BuilderDetector;
use Beky\CachePilot\Cache\Page\CacheManager as PageCacheManager;
use Beky\CachePilot\Contracts\SettingsSanitizerInterface;

/**
 * Contextual admin notices for Beky Cache Pilot screens.
 */
final class AdminNotices
{
    private SettingsSanitizerInterface $sanitizer;

    private PageCacheManager $pageCacheManager;

    private BuilderDetector $builderDetector;

    public function __construct(
        SettingsSanitizerInterface $sanitizer,
        PageCacheManager $pageCacheManager,
        BuilderDetector $builderDetector
    ) {
        $this->sanitizer = $sanitizer;
        $this->pageCacheManager = $pageCacheManager;
        $this->builderDetector = $builderDetector;
    }

    public function register(): void
    {
        // Guideline 11: rendered from inside the Cache Pilot page shell
        // (AdminPageRenderer), never on the global admin notice hook, so these
        // notices cannot appear on core or third-party screens.
        add_action( AdminPageRenderer::NOTICES_HOOK, [ $this, 'output' ] );
    }

    public function output(): void
    {
        // No screen check needed: NOTICES_HOOK only fires inside the Cache Pilot
        // page shell, which covers both the standalone menu and the Beky
        // platform screen (whose screen id isn't in AdminMenu::screenIds()).
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $this->maybeFlashCacheNotice();
        $this->cacheFolderNotice();
        $this->cacheEnabledNotice();
        $this->builderCompatibilityNotice();
        $this->compatibilityNotice();
    }

    private function maybeFlashCacheNotice(): void
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Admin notice flash after cache clear redirect.
        if ( ! isset( $_GET['beky_cachepilot_cache'] ) ) {
            return;
        }

        $flag = sanitize_key( wp_unslash( (string) $_GET['beky_cachepilot_cache'] ) );
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        if ( 'cleared' === $flag ) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Page cache cleared.', 'beky-cache-pilot' ) . '</p></div>';
        } elseif ( 'failed' === $flag ) {
            echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Could not clear the entire cache. Check file permissions.', 'beky-cache-pilot' ) . '</p></div>';
        }
    }

    private function cacheFolderNotice(): void
    {
        $writer = $this->pageCacheManager->getWriter();
        $writer->ensureStorageLayout();

        if ( $writer->isStorageReady() ) {
            return;
        }

        echo '<div class="notice notice-warning"><p>';
        printf(
            /* translators: 1: absolute filesystem path to the HTML cache directory */
            esc_html__( 'Beky Cache Pilot HTML cache directory is not writable (%1$s). Page caching cannot store files until the web server can write there (preferred path: wp-content/cache/beky-cachepilot/html). On Linux, chown to the PHP user (e.g. www-data) and use mode 0775, or ask your host.', 'beky-cache-pilot' ),
            esc_html( $writer->getCacheRoot() )
        );
        echo '</p></div>';
    }

    private function cacheEnabledNotice(): void
    {
        $settings = $this->sanitizer->getStored();
        if ( empty( $settings['full_page_cache_enabled'] ) ) {
            return;
        }

        if ( ! $this->pageCacheManager->getWriter()->isStorageReady() ) {
            return;
        }

        echo '<div class="notice notice-info is-dismissible"><p>';
        echo esc_html__( 'Full page cache is enabled and storage is ready.', 'beky-cache-pilot' );
        echo '</p></div>';
    }

    private function builderCompatibilityNotice(): void
    {
        $builder = $this->builderDetector->detect();
        if ( null === $builder || '' === $builder ) {
            return;
        }

        echo '<div class="notice notice-info is-dismissible"><p>';
        printf(
            /* translators: %s: detected builder slug, e.g. elementor */
            esc_html__( 'Compatibility layer active for: %s', 'beky-cache-pilot' ),
            esc_html( ucfirst( $builder ) )
        );
        echo '</p></div>';
    }

    private function compatibilityNotice(): void
    {
        $settings = $this->sanitizer->getStored();
        if ( ! empty( $settings['safe_mode'] ) ) {
            return;
        }

        echo '<div class="notice notice-warning"><p>';
        echo esc_html__( 'Safe mode is disabled. Use caution on production sites until you have validated optimizations.', 'beky-cache-pilot' );
        echo '</p></div>';
    }
}
