<?php

namespace Beky\CachePilot\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * Builder-specific full-page cache rules (bypass editor sessions, honor static documents).
 */
interface PageBuilderCachePolicyInterface
{
    public function register(): void;

    /**
     * @return array{bypass: bool, reason: string, detail: string, html_note: string}|null Null when this policy does not require a bypass.
     */
    public function evaluateFullPageCacheBypass(): ?array;
}
