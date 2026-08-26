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

$options = [
	'beky_site_id',
	'beky_log',
	'beky_platform_db_version',
	'beky_onboarding_dismissed',
];
foreach ( $options as $opt ) {
	delete_option( $opt );
	delete_site_option( $opt );
}

delete_transient( 'beky_platform_just_activated' );
wp_clear_scheduled_hook( 'beky_platform_license_check' );

$legacy_prefix = (string) base64_decode( 'b3J0aG9wbGV4Xw==', true );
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
		delete_option( $name );
	}
}

$beky_like = $wpdb->esc_like( 'beky_' ) . '%';
$rows      = $wpdb->get_col(
	$wpdb->prepare(
		"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
		$beky_like
	)
);
foreach ( (array) $rows as $name ) {
	delete_option( $name );
}

// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
