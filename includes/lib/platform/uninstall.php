<?php
/**
 * Uninstall handler — removes platform-wide options. Per-feature plugin
 * options (beky_<slug>_*) are removed by their own uninstall.php.
 *
 * @package Beky_Platform
 */

defined( 'ABSPATH' ) || exit;
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Uninstall script locals.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time uninstall cleanup.

global $wpdb;

// Platform-wide options.
$options = [
	'beky_site_id',
	'beky_log',
];
foreach ( $options as $opt ) {
	delete_option( $opt );
	delete_site_option( $opt );
}

delete_transient( 'beky_platform_just_activated' );
wp_clear_scheduled_hook( 'beky_platform_license_check' );

// Best-effort cleanup of any orphaned per-plugin options if those plugins
// uninstall.php weren't run for whatever reason.
$rows = $wpdb->get_col(
	"SELECT option_name FROM {$wpdb->options}
	  WHERE option_name LIKE 'beky\\_%'"
);
foreach ( (array) $rows as $name ) {
	delete_option( $name );
}

// Best-effort cleanup of any pre-rebrand orphaned options/schedules.
$legacy_prefix = 'orthoplex_';
if ( '' !== $legacy_prefix ) {
	wp_clear_scheduled_hook( $legacy_prefix . 'platform_license_check' );
	delete_transient( $legacy_prefix . 'platform_just_activated' );

	$legacy_like = $wpdb->esc_like( $legacy_prefix ) . '%';
	$legacy_rows = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
			$legacy_like
		)
	);
	foreach ( (array) $legacy_rows as $name ) {
		delete_option( (string) $name );
		delete_site_option( (string) $name );
	}
}

// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
