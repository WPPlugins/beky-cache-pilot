<?php
/**
 * Cache Pilot dashboard — embedded in the Beky Platform shell.
 *
 * @package Beky_CachePilot
 */

defined( 'ABSPATH' ) || exit;

use Beky\CachePilot\Admin\AdminMenu;
use Beky\CachePilot\Core\Plugin;

if ( ! defined( 'BEKY_CACHEPILOT_FILE' ) ) {
	return;
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only admin section routing.
$beky_cp_page_slug = AdminMenu::SLUG_CACHE;
if ( isset( $_GET['section'] ) ) {
	$beky_cp_section = sanitize_key( wp_unslash( (string) $_GET['section'] ) );
	$beky_cp_map     = [
		'cache'              => AdminMenu::SLUG_CACHE,
		'optimization'       => AdminMenu::SLUG_OPTIMIZATION,
		'asset-unloading'    => AdminMenu::SLUG_ASSET_UNLOADING,
		'preload'            => AdminMenu::SLUG_PRELOAD,
		'compatibility'      => AdminMenu::SLUG_COMPATIBILITY,
		'performance-audit'  => AdminMenu::SLUG_PERFORMANCE_AUDIT,
		'tools'              => AdminMenu::SLUG_TOOLS,
	];
	if ( isset( $beky_cp_map[ $beky_cp_section ] ) ) {
		$beky_cp_page_slug = $beky_cp_map[ $beky_cp_section ];
	}
}
// phpcs:enable WordPress.Security.NonceVerification.Recommended

Plugin::instance( BEKY_CACHEPILOT_FILE )->renderAdminPage( $beky_cp_page_slug );
