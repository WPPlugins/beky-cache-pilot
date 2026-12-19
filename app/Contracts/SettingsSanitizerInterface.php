<?php

namespace Beky\CachePilot\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * Normalizes Beky CachePilot settings arrays for storage and API responses.
 */
interface SettingsSanitizerInterface
{
    /**
     * @param array<string, mixed> $settings Raw settings (partial or full).
     * @return array<string, mixed>
     */
    public function sanitize( array $settings ): array;

    /**
     * @return array<string, mixed>
     */
    public function getStored(): array;

    /**
     * Every setting with its default value.
     *
     * @return array<string, mixed>
     */
    public function defaults(): array;
}
