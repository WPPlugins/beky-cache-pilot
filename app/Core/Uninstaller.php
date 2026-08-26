<?php

namespace Beky\CachePilot\Core;

class Uninstaller
{
    public static function run(): void
    {
        if ( ! current_user_can( 'activate_plugins' ) ) {
            return;
        }

        self::cleanupOptions();
    }

    private static function cleanupOptions(): void
    {
        delete_option( 'beky_cachepilot_settings' );
        delete_site_option( 'beky_cachepilot_settings' );
        delete_option( LegacyBridge::settingsOptionName() );
        delete_site_option( LegacyBridge::settingsOptionName() );
    }
}
