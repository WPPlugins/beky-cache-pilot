<?php

namespace Beky\CachePilot\Intelligence;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Assets\AssetSettings;
use Beky\CachePilot\Intelligence\Modules\MeasuredClsFixModule;
use Beky\CachePilot\Intelligence\Modules\MeasuredLcpTargetModule;

/**
 * Boots the Optimization Intelligence Engine (collectors, modules, HTML bridge).
 */
final class IntelligenceManager
{
    private string $pluginFile;

    private AssetSettings $settings;

    private OptimizationRegistry $registry;

    private ProbeEnqueuer $probeEnqueuer;

    private IntelligenceHtmlBridge $htmlBridge;

    public function __construct( string $pluginFile, ?AssetSettings $settings = null, ?OptimizationRegistry $registry = null )
    {
        $this->pluginFile = $pluginFile;
        $this->settings = $settings ?? new AssetSettings();
        $this->registry = $registry ?? new OptimizationRegistry();
        $this->probeEnqueuer = new ProbeEnqueuer( $this->pluginFile, $this->settings );
        $this->htmlBridge = new IntelligenceHtmlBridge( $this->settings );
    }

    public function register(): void
    {
        Schema::maybeUpgrade();

        $this->registry->register( new MeasuredLcpTargetModule() );
        $this->registry->register( new MeasuredClsFixModule() );
        $this->registry->boot();

        $this->probeEnqueuer->register();
        $this->htmlBridge->register();
    }

    public function getRegistry(): OptimizationRegistry
    {
        return $this->registry;
    }
}
