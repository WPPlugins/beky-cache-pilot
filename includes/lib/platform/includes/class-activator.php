<?php
/**
 * Platform activation / deactivation hooks.
 *
 * @package Beky_Platform
 */

namespace Beky\Platform;

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Beky\Platform\Activator' ) ) {
	return;
}

class Activator {

	public static function activate(): void {
		// One-time migration of pre-rebrand orthoplex_* storage to beky_*.
		Legacy_Bridge::migrate_storage();

		// Site UUID — generated once, shared across all plugins.
		if ( ! Multisite::get_migrated_option( 'beky_site_id' ) ) {
			Multisite::update_migrated_option( 'beky_site_id', wp_generate_uuid4() );
		}

		if ( ! wp_next_scheduled( 'beky_platform_license_check' ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'twicedaily', 'beky_platform_license_check' );
		}

		Legacy_Bridge::purge_legacy_schedules_and_transients();

		set_transient( 'beky_platform_just_activated', 1, 60 );
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'beky_platform_license_check' );
		Legacy_Bridge::purge_legacy_schedules_and_transients();
	}
}
