<?php

namespace Beky\CachePilot\Admin;

defined( 'ABSPATH' ) || exit;

class SettingsManager
{
    private const OPTION_KEY = 'beky_cachepilot_settings';

    private const LEGACY_OPTION_KEY = 'beky_cachepilot_settings';

    public function getSettings(): array
    {
        $settings = get_option( self::OPTION_KEY, null );

        if ( ! is_array( $settings ) ) {
            $legacy = get_option( self::LEGACY_OPTION_KEY, null );
            if ( is_array( $legacy ) ) {
                update_option( self::OPTION_KEY, $legacy );
                $settings = $legacy;
            }
        }

        return is_array( $settings ) ? $settings : [ 'safe_mode' => true ];
    }

    public function updateSettings( array $settings ): bool
    {
        return update_option( self::OPTION_KEY, $settings );
    }
}
