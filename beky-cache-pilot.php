<?php
/**
 * Plugin Name: Beky Cache Pilot
 * Plugin URI: https://beky.io/plugins-and-pricing/beky-cache-plugin
 * Description: Safe WordPress caching for builders and stores — compatibility-first page cache, optimization, and performance diagnostics for Elementor, Divi, Bricks, Beaver Builder, and WooCommerce.
 * Version: 1.2.0
 * Requires at least: 6.3
 * Requires PHP: 7.4
 *
 * Author: Beky
 * Author URI: https://beky.io/
 * Text Domain: beky-cache-pilot
 * Domain Path: /languages
 * License: GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'BEKY_CACHEPILOT_VERSION' ) ) {
	return;
}

define( 'BEKY_CACHEPILOT_VERSION',  '1.2.0' );
define( 'BEKY_CACHEPILOT_FILE',     __FILE__ );
define( 'BEKY_CACHEPILOT_DIR',      plugin_dir_path( __FILE__ ) );
define( 'BEKY_CACHEPILOT_URL',      plugin_dir_url( __FILE__ ) );
define( 'BEKY_CACHEPILOT_BASENAME', plugin_basename( __FILE__ ) );
define( 'BEKY_CACHEPILOT_SLUG',     'cache-pilot' );
// Output-buffer depth when the plugin loaded (see Helpers\OutputBuffers).
if ( ! defined( 'BEKY_CACHEPILOT_OB_PLUGIN_LEVEL' ) ) {
	define( 'BEKY_CACHEPILOT_OB_PLUGIN_LEVEL', ob_get_level() );
}

$beky_platform_lib = BEKY_CACHEPILOT_DIR . 'includes/lib/platform/';
if ( is_readable( $beky_platform_lib . 'register-platform.php' ) ) {
	require_once $beky_platform_lib . 'register-platform.php';
	beky_platform_register( (string) require $beky_platform_lib . 'version.php', $beky_platform_lib );
}

$beky_version_lock = $beky_platform_lib . 'includes/class-version-lock.php';
if ( is_readable( $beky_version_lock ) ) {
	require_once $beky_version_lock;
	Beky\Platform\Version_Lock::register(
		[
			'version'     => BEKY_CACHEPILOT_VERSION,
			'option_key'  => 'beky_cachepilot_db_version',
			'plugin_name' => 'Beky Cache Pilot',
			'basename'    => BEKY_CACHEPILOT_BASENAME,
		]
	);
}

add_action(
	'plugins_loaded',
	static function () {
		if ( class_exists( 'Beky\\Platform\\Version_Lock' )
			&& Beky\Platform\Version_Lock::is_blocked( 'beky_cachepilot_db_version' ) ) {
			return;
		}

		if ( ! class_exists( 'Beky\\Platform\\Bootstrap' ) ) {
			return;
		}

		Beky\Platform\Bootstrap::register_plugin(
			[
				'slug'             => BEKY_CACHEPILOT_SLUG,
				'name'             => 'Cache Pilot',
				'version'          => BEKY_CACHEPILOT_VERSION,
				'file'             => BEKY_CACHEPILOT_FILE,
				// Callables, not translated strings: this runs on `plugins_loaded`,
				// before `init`, so translating here trips WordPress 6.7+'s
				// _load_textdomain_just_in_time notice. The platform resolves
				// them when the label is rendered.
				'menu_label'       => static fn() => __( 'Cache Pilot', 'beky-cache-pilot' ),
				'menu_icon'        => 'dashicons-performance',
				'menu_icon_url'    => \Beky\CachePilot\Admin\AdminMenuIcon::getIcon( BEKY_CACHEPILOT_FILE ),
				'requires_license' => false,
				'sections'         => [
					'cache' => [
						'label' => static fn() => __( 'Cache Pilot', 'beky-cache-pilot' ),
						'view'  => BEKY_CACHEPILOT_DIR . 'admin/views/section-cache.php',
					],
				],
				'settings_schema'  => [],
			]
		);
	},
	10
);

// The plugin's own autoloader always runs: a Composer vendor/ folder (installed for
// the test suite) must never be the only way the plugin's classes load.
require_once __DIR__ . '/includes/class-beky-cachepilot-autoload.php';
Beky_CachePilot_Autoload::register( __DIR__ );

/*
 * Bootstrap here (not inside plugins_loaded): the Plugin constructor registers
 * its own plugins_loaded listener. Registering that listener from inside the same
 * do_action('plugins_loaded') pass is unreliable, so onPluginsLoaded may never run
 * and the admin menu would never attach.
 */
if ( class_exists( \Beky\CachePilot\Core\Plugin::class ) ) {
	\Beky\CachePilot\Core\Plugin::instance( __FILE__ );
}
