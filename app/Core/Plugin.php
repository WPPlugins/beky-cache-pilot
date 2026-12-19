<?php

namespace Beky\CachePilot\Core;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Admin\Admin;
use Beky\CachePilot\Admin\AdminBarMenu;
use Beky\CachePilot\Admin\AdminClearCacheHandler;
use Beky\CachePilot\Admin\AdminMenu;
use Beky\CachePilot\Admin\AdminNotices;
use Beky\CachePilot\Admin\AdminPageRenderer;
use Beky\CachePilot\Admin\DashboardAssetsController;
use Beky\CachePilot\Admin\SettingsFieldsRegistrar;
use Beky\CachePilot\Admin\SettingsRegistration;
use Beky\CachePilot\Admin\SettingsSanitizer;
use Beky\CachePilot\API\AssetUnloadController;
use Beky\CachePilot\API\PerformanceAuditController;
use Beky\CachePilot\API\ImageOptimizationController;
use Beky\CachePilot\API\DashboardController;
use Beky\CachePilot\API\IntelligenceController;
use Beky\CachePilot\API\ManageOptionsGate;
use Beky\CachePilot\API\PageCacheController;
use Beky\CachePilot\Assets\AssetManager;
use Beky\CachePilot\Assets\InstantNavigation;
use Beky\CachePilot\Assets\CdnRewriter;
use Beky\CachePilot\API\ToolsController;
use Beky\CachePilot\Tools\CronHealth;
use Beky\CachePilot\Tools\DatabaseCleaner;
use Beky\CachePilot\Tools\SettingsTransfer;
use Beky\CachePilot\API\RouteRegistrar;
use Beky\CachePilot\API\SettingsController;
use Beky\CachePilot\Builders\BuilderRegistry;
use Beky\CachePilot\CLI\CacheCommand;
use Beky\CachePilot\Cache\CacheManagerInterface;
use Beky\CachePilot\Cache\Asset\AssetCacheExpirationCleaner;
use Beky\CachePilot\Cache\Asset\AssetChangeWatcher;
use Beky\CachePilot\Cache\Asset\AssetVersionBuster;
use Beky\CachePilot\Cache\EarlyServe\EarlyServeManager;
use Beky\CachePilot\Cache\External\ExternalCachePurger;
use Beky\CachePilot\Cache\External\ExternalCacheSettings;
use Beky\CachePilot\Cache\Asset\AssetCacheManager;
use Beky\CachePilot\Cache\Asset\AssetCacheStatsCollector;
use Beky\CachePilot\Cache\Page\CacheExpirationCleaner;
use Beky\CachePilot\Cache\Page\CacheInvalidator;
use Beky\CachePilot\Cache\Page\CacheManager as PageCacheManager;
use Beky\CachePilot\Cache\Page\CacheScheduler;
use Beky\CachePilot\Cache\Page\CacheStatsCollector;
use Beky\CachePilot\Cache\Page\CacheWarmer;
use Beky\CachePilot\Cache\Page\SitemapUrlSource;
use Beky\CachePilot\Cache\TransientCacheManager;
use Beky\CachePilot\Compatibility\CompatibilityManager;
use Beky\CachePilot\Helpers\Logger;
use Beky\CachePilot\Helpers\StoragePaths;
use Beky\CachePilot\Builders\BuilderDetector;
use Beky\CachePilot\Builders\Elementor\ElementorDetector;
use Beky\CachePilot\Builders\Elementor\ElementorDynamicContentScanner;
use Beky\CachePilot\Builders\Elementor\ElementorSafeCachePolicy;
use Beky\CachePilot\Builders\Standard\StandardBuilderDetector;
use Beky\CachePilot\Builders\Standard\StandardBuilderSafeCachePolicy;
use Beky\CachePilot\Cache\Page\CompositePageBuilderCachePolicy;
use Beky\CachePilot\Intelligence\IntelligenceManager;
use Beky\CachePilot\Traits\SingletonTrait;

/**
 * Main plugin composition root.
 */
class Plugin
{
    use SingletonTrait;

    private string $pluginFile;
    private HookLoader $loader;
    private CacheManagerInterface $cacheManager;
    private CompatibilityManager $compatibilityManager;
    private Admin $admin;
    private RouteRegistrar $routeRegistrar;
    private Logger $logger;
    private PageCacheManager $pageCacheManager;
    private CacheInvalidator $pageCacheInvalidator;
    private CacheWarmer $pageCacheWarmer;
    private CacheScheduler $pageCacheScheduler;
    private AssetManager $assetManager;

    private AssetCacheManager $assetCacheManager;

    private IntelligenceManager $intelligenceManager;

    private ExternalCachePurger $externalCachePurger;

    private EarlyServeManager $earlyServe;

    public function __construct( string $pluginFile )
    {
        $this->pluginFile = $pluginFile;
        SelfUpdate::register( $pluginFile );
        SettingsMigrator::maybeMigrate();
        $this->loader = new HookLoader();
        $logFile = StoragePaths::resolveLogFile();
        $this->logger = new Logger( $logFile );
        $this->cacheManager = new TransientCacheManager();
        $this->compatibilityManager = new CompatibilityManager( new BuilderDetector() );
        $elementorDetector = new ElementorDetector();
        $elementorScanner = new ElementorDynamicContentScanner( $elementorDetector );
        $standardBuilderDetector = new StandardBuilderDetector();
        $builderCachePolicy = new CompositePageBuilderCachePolicy(
            [
                new ElementorSafeCachePolicy( $elementorDetector, $elementorScanner ),
                new StandardBuilderSafeCachePolicy( $standardBuilderDetector ),
            ]
        );
        $builderCachePolicy->register();
        $this->assetCacheManager = new AssetCacheManager( $this->pluginPath() );
        $this->pageCacheManager = new PageCacheManager(
            $this->pluginPath(),
            null,
            $builderCachePolicy,
            $this->assetCacheManager
        );
        $externalCacheSettings = new ExternalCacheSettings();
        $this->externalCachePurger = new ExternalCachePurger( $externalCacheSettings );
        $this->pageCacheWarmer = new CacheWarmer( $this->pageCacheManager->getConfig() );
        $this->pageCacheInvalidator = new CacheInvalidator( $this->pageCacheManager, $this->pageCacheWarmer );
        $this->pageCacheScheduler = new CacheScheduler(
            new CacheExpirationCleaner( $this->pageCacheManager->getWriter(), $this->pageCacheManager->getConfig() ),
            $this->pageCacheWarmer,
            $this->pageCacheManager->getConfig(),
            new AssetCacheExpirationCleaner(
                $this->assetCacheManager->getWriter(),
                $this->assetCacheManager->getConfig()
            )
        );
        $this->pageCacheManager->getWriter()->ensureStorageLayout();
        $this->assetCacheManager->getWriter()->ensureStorageLayout();

        $sanitizer = new SettingsSanitizer();
        $auth = new ManageOptionsGate();
        $settingsRegistration = new SettingsRegistration( $sanitizer );
        $settingsFieldsRegistrar = new SettingsFieldsRegistrar( $sanitizer );
        $adminPageRenderer = new AdminPageRenderer(
            $sanitizer,
            $this->pageCacheManager,
            $this->compatibilityManager->getBuilderDetector()
        );
        $adminMenu = new AdminMenu( $adminPageRenderer, $this->pluginFile );
        $dashboardAssets = new DashboardAssetsController( $this->pluginFile );
        $clearCacheHandler = new AdminClearCacheHandler( $this->pageCacheManager, 'manage_options', $this->externalCachePurger );
        $adminNotices = new AdminNotices(
            $sanitizer,
            $this->pageCacheManager,
            $this->compatibilityManager->getBuilderDetector()
        );

        $this->admin = new Admin(
            $this->compatibilityManager,
            $this->cacheManager,
            $sanitizer,
            $settingsRegistration,
            $settingsFieldsRegistrar,
            $adminMenu,
            $dashboardAssets,
            $clearCacheHandler,
            $adminNotices
        );

        $cacheStats = new CacheStatsCollector( $this->pluginPath() );
        $assetCacheStats = new AssetCacheStatsCollector( $this->pluginPath() );
        $builderRegistry = new BuilderRegistry( $this->compatibilityManager->getBuilderDetector() );

        $this->intelligenceManager = new IntelligenceManager( $this->pluginFile );

        $dashboardController = new DashboardController( $auth, $sanitizer, $cacheStats, $builderRegistry, $assetCacheStats, $this->externalCachePurger );
        $this->routeRegistrar = new RouteRegistrar(
            new SettingsController( $sanitizer, $auth ),
            new PageCacheController( $this->pageCacheManager, $auth, $this->pageCacheWarmer, $this->externalCachePurger ),
            $dashboardController,
            new AssetUnloadController( $auth ),
            new ImageOptimizationController( $auth ),
            new PerformanceAuditController( $auth ),
            new IntelligenceController(
                $auth,
                $this->intelligenceManager->getRegistry(),
                null,
                null,
                null,
                null,
                $this->pageCacheManager
            )
        );

        $this->pageCacheManager->register();
        $this->pageCacheInvalidator->register();
        $this->externalCachePurger->register();
        // A full purge starts a new sitemap preload pass.
        add_action( 'beky_cachepilot_purged_all', [ SitemapUrlSource::class, 'reset' ], 5, 0 );
        // A full purge an update of this plugin could not run with its old code.
        add_action(
            'init',
            function (): void {
                SelfUpdate::runDeferredPurge( [ $this->pageCacheInvalidator, 'purgeAllAndWarmAfterStyleChange' ] );
            },
            20
        );
        $this->earlyServe = new EarlyServeManager( $this->pageCacheManager );
        $this->earlyServe->register();
        ( new InstantNavigation() )->register();
        ( new CdnRewriter( $this->pageCacheManager ) )->register();
        ( new CronHealth() )->register();
        $databaseCleaner = new DatabaseCleaner();
        $databaseCleaner->register();
        $settingsTransfer = new SettingsTransfer( $sanitizer );
        $toolsController = new ToolsController( $auth, $databaseCleaner, $settingsTransfer, $this->earlyServe );
        $this->routeRegistrar->setToolsController( $toolsController );
        $dashboardController->setToolsController( $toolsController );
        $assetChangeWatcher = new AssetChangeWatcher( $externalCacheSettings, $this->pageCacheInvalidator );
        $assetChangeWatcher->register();
        ( new AdminBarMenu() )->register();
        if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( '\\WP_CLI' ) ) {
            \WP_CLI::add_command(
                'cache-pilot',
                new CacheCommand(
                    $this->pageCacheManager,
                    $this->externalCachePurger,
                    $this->pageCacheWarmer,
                    $assetChangeWatcher,
                    $this->pluginPath(),
                    $this->earlyServe,
                    $databaseCleaner,
                    $settingsTransfer
                )
            );
        }
        ( new AssetVersionBuster( $externalCacheSettings ) )->register();
        $this->pageCacheScheduler->register();
        $this->assetCacheManager->register();
        $this->assetManager = new AssetManager( $this->pageCacheManager );
        $this->assetManager->register();
        $this->intelligenceManager->register();
        $this->registerHooks();
    }

    private function pluginPath( string $path = '' ): string
    {
        return plugin_dir_path( $this->pluginFile ) . ltrim( $path, '\\/' );
    }

    private function registerHooks(): void
    {
        $this->loader->addAction( 'plugins_loaded', [ HookCompat::class, 'register' ], 5 );
        $this->loader->addAction( 'activate_' . plugin_basename( $this->pluginFile ), [ Activator::class, 'activate' ] );
        $this->loader->addAction( 'deactivate_' . plugin_basename( $this->pluginFile ), [ Deactivator::class, 'deactivate' ] );
        $this->loader->addAction( 'wp_initialize_site', [ Activator::class, 'onNewSite' ], 200 );
        $this->loader->addAction( 'plugins_loaded', [ $this, 'onPluginsLoaded' ], 20 );
        $this->loader->addAction( 'init', [ $this, 'registerRestRoutes' ] );
        $this->loader->addAction( 'admin_init', [ $this->admin, 'registerSettings' ] );
    }

    public function onPluginsLoaded(): void
    {
        $this->compatibilityManager->initialize();
        $this->admin->initialize();
        $this->logger->info( 'Beky Cache Pilot initialized.' );
    }

    public function registerRestRoutes(): void
    {
        $this->routeRegistrar->registerRoutes();
    }

    public function getCacheManager(): CacheManagerInterface
    {
        return $this->cacheManager;
    }

    public function getLogger(): Logger
    {
        return $this->logger;
    }

    public function getPageCacheManager(): PageCacheManager
    {
        return $this->pageCacheManager;
    }

    public function getAssetManager(): AssetManager
    {
        return $this->assetManager;
    }

    /**
     * Render Cache Pilot UI inside the Beky Platform admin shell.
     */
    public function renderAdminPage( string $pageSlug = AdminMenu::SLUG_CACHE ): void
    {
        $this->admin->renderAdminPage( $pageSlug );
    }
}
