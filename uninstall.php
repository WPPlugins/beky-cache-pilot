<?php

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( ! class_exists( 'Beky\\CachePilot\\Core\\Uninstaller' ) ) {
	if ( file_exists( __DIR__ . '/vendor/autoload.php' ) ) {
		require_once __DIR__ . '/vendor/autoload.php';
	} elseif ( file_exists( __DIR__ . '/includes/class-beky-cachepilot-autoload.php' ) ) {
		require_once __DIR__ . '/includes/class-beky-cachepilot-autoload.php';
		Beky_CachePilot_Autoload::register( __DIR__ );
	}
}

if ( class_exists( 'Beky\\CachePilot\\Core\\Uninstaller' ) ) {
	\Beky\CachePilot\Core\Uninstaller::run();
}
