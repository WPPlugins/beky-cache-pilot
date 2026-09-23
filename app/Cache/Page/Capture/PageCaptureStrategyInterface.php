<?php

namespace Beky\CachePilot\Cache\Page\Capture;

defined( 'ABSPATH' ) || exit;

interface PageCaptureStrategyInterface
{
    public function getId(): string;

    /**
     * When {@see CacheManager::register()} should start capture on template_redirect.
     * WP Bakery uses an early priority; Elementor and classic pages use the default hook.
     */
    public function usesEarlyBufferHook(): bool;

    public function startCapture( PageCaptureState $state ): void;

    public function finalizeCapture( PageCaptureState $state ): CaptureFinalizeResult;
}
