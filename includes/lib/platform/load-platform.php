<?php
/**
 * Step 2 boot entry — called only by beky_platform_load_winner() for the winning copy.
 *
 * @package Beky_Platform
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'BEKY_PLATFORM_VERSION' ) ) {
	return;
}

$beky_platform_version = (string) require __DIR__ . '/version.php';

define( 'BEKY_PLATFORM_VERSION',    $beky_platform_version );
define( 'BEKY_PLATFORM_FILE',       __FILE__ );
define( 'BEKY_PLATFORM_DIR',        trailingslashit( __DIR__ ) );
define( 'BEKY_PLATFORM_URL',        plugin_dir_url( __FILE__ ) );
define( 'BEKY_PLATFORM_BASENAME',   plugin_basename( __FILE__ ) );

if ( ! defined( 'BEKY_PLATFORM_API' ) ) {
	define( 'BEKY_PLATFORM_API', 'https://api.beky.io/api/v1' );
}

if ( ! defined( 'BEKY_PLATFORM_STOREFRONT' ) ) {
	define( 'BEKY_PLATFORM_STOREFRONT', 'https://beky.io/' );
}

require_once BEKY_PLATFORM_DIR . 'includes/class-autoloader.php';
Beky\Platform\Autoloader::register();

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	add_action(
		'plugins_loaded',
		static function () {
			if ( Beky\Platform\Version_Lock::is_blocked( 'beky_platform_db_version' ) ) {
				return;
			}

			require_once BEKY_PLATFORM_DIR . 'includes/class-cli.php';
		},
		30
	);
}

Beky\Platform\Version_Lock::register(
	[
		'version'     => BEKY_PLATFORM_VERSION,
		'option_key'  => 'beky_platform_db_version',
		'plugin_name' => 'Beky Platform',
		'basename'    => BEKY_PLATFORM_BASENAME,
	]
);

/**
 * Boot the platform on plugins_loaded(6), after the version lock at priority 5.
 * Feature plugins should register themselves on plugins_loaded(10+) via
 * Beky\Platform\Bootstrap::register_plugin().
 */
add_action(
	'plugins_loaded',
	static function () {
		if ( Beky\Platform\Version_Lock::is_blocked( 'beky_platform_db_version' ) ) {
			return;
		}

		Beky\Platform\Platform::instance()->boot();
	},
	6
);
