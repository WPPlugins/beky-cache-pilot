<?php

namespace Beky\CachePilot\Admin;

use Beky\CachePilot\Cache\CacheManagerInterface;
use Beky\CachePilot\Compatibility\CompatibilityManager;
use Beky\CachePilot\Contracts\SettingsSanitizerInterface;

/**
 * Admin bootstrap: menus, notices, assets, settings API, and cache actions.
 */
final class Admin
{
    private CompatibilityManager $compatibilityManager;

    private CacheManagerInterface $cacheManager;

    private SettingsSanitizerInterface $settingsSanitizer;

    private SettingsRegistration $settingsRegistration;

    private SettingsFieldsRegistrar $settingsFieldsRegistrar;

    private AdminMenu $adminMenu;

    private DashboardAssetsController $dashboardAssets;

    private AdminClearCacheHandler $clearCacheHandler;

    private AdminNotices $adminNotices;

    public function __construct(
        CompatibilityManager $compatibilityManager,
        CacheManagerInterface $cacheManager,
        SettingsSanitizerInterface $settingsSanitizer,
        SettingsRegistration $settingsRegistration,
        SettingsFieldsRegistrar $settingsFieldsRegistrar,
        AdminMenu $adminMenu,
        DashboardAssetsController $dashboardAssets,
        AdminClearCacheHandler $clearCacheHandler,
        AdminNotices $adminNotices
    ) {
        $this->compatibilityManager = $compatibilityManager;
        $this->cacheManager = $cacheManager;
        $this->settingsSanitizer = $settingsSanitizer;
        $this->settingsRegistration = $settingsRegistration;
        $this->settingsFieldsRegistrar = $settingsFieldsRegistrar;
        $this->adminMenu = $adminMenu;
        $this->dashboardAssets = $dashboardAssets;
        $this->clearCacheHandler = $clearCacheHandler;
        $this->adminNotices = $adminNotices;
    }

    public function initialize(): void
    {
        $this->adminMenu->register();
        $this->dashboardAssets->register();
        $this->clearCacheHandler->register();
        $this->adminNotices->register();
    }

    public function registerSettings(): void
    {
        $this->settingsRegistration->register();
        $this->settingsFieldsRegistrar->register();
    }

    public function getSettingsSanitizer(): SettingsSanitizerInterface
    {
        return $this->settingsSanitizer;
    }

    public function getCompatibilityManager(): CompatibilityManager
    {
        return $this->compatibilityManager;
    }

    public function getCacheManager(): CacheManagerInterface
    {
        return $this->cacheManager;
    }

    public function renderAdminPage( string $pageSlug ): void
    {
        $this->adminMenu->renderPage( $pageSlug );
    }
}
