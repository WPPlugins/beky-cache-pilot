<?php

namespace Beky\CachePilot\Core;

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Admin\SettingsRegistration;

/**
 * One-time settings changes for sites that already ran an older version.
 *
 * Features added in 1.2.0 that change how a live site behaves (early serving, link
 * prefetching, sitemap preloading) start switched off on such sites, so an update
 * never changes what their visitors get. New installs use the new defaults.
 */
final class SettingsMigrator
{
    public const VERSION_OPTION = 'beky_cachepilot_settings_version';
    public const CURRENT = '1.2.0';

    /** Values given to an existing site that has never saved these keys. */
    private const UPGRADE_VALUES = [
        'early_serve_enabled' => false,
        'instant_navigation' => 'default',
        'preload_sitemap_enabled' => false,
    ];

    public static function maybeMigrate(): void
    {
        $done = get_option( self::VERSION_OPTION );
        if ( is_string( $done ) && version_compare( $done, self::CURRENT, '>=' ) ) {
            return;
        }

        $settings = get_option( SettingsRegistration::OPTION_NAME );
        // Every earlier version records its database version on activation, even when
        // nobody ever saved the settings.
        $existingSite = is_array( $settings ) || '' !== (string) get_option( 'beky_cachepilot_intel_db_version', '' );
        if ( $existingSite ) {
            $settings = is_array( $settings ) ? $settings : [];
            $changes = array_diff_key( self::UPGRADE_VALUES, $settings );
            if ( [] !== $changes ) {
                update_option( SettingsRegistration::OPTION_NAME, array_merge( $settings, $changes ) );
            }
        }

        update_option( self::VERSION_OPTION, self::CURRENT, true );
    }
}
