<?php

namespace Beky\CachePilot\Admin;

use Beky\CachePilot\Contracts\SettingsSanitizerInterface;

/**
 * Registers the {@see beky_cachepilot_settings} option with a typed sanitizer callback.
 */
final class SettingsRegistration
{
    public const OPTION_GROUP = 'beky_cachepilot_settings_group';

    public const OPTION_NAME = 'beky_cachepilot_settings';

    private SettingsSanitizerInterface $sanitizer;

    public function __construct( SettingsSanitizerInterface $sanitizer )
    {
        $this->sanitizer = $sanitizer;
    }

    public function register(): void
    {
        register_setting(
            self::OPTION_GROUP,
            self::OPTION_NAME,
            [
                'type' => 'array',
                'description' => __( 'Beky Cache Pilot plugin settings', 'beky-cache-pilot' ),
                'sanitize_callback' => [ $this, 'sanitizeOption' ],
                'default' => [],
            ]
        );
    }

    /**
     * @param mixed $value Raw option value.
     * @return array<string, mixed>
     */
    public function sanitizeOption( $value ): array
    {
        $incoming = is_array( $value ) ? $value : [];
        $current = $this->sanitizer->getStored();

        return $this->sanitizer->sanitize( array_merge( $current, $incoming ) );
    }
}
