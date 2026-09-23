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

define( 'BEKY_PLATFORM_VERSION',  $beky_platform_version );
define( 'BEKY_PLATFORM_FILE',     __FILE__ );
define( 'BEKY_PLATFORM_DIR',      trailingslashit( __DIR__ ) );
define( 'BEKY_PLATFORM_URL',      plugin_dir_url( __FILE__ ) );
define( 'BEKY_PLATFORM_BASENAME', plugin_basename( __FILE__ ) );

if ( ! defined( 'BEKY_PLATFORM_API' ) ) {
	define( 'BEKY_PLATFORM_API', 'https://api.beky.io/api/v1' );
}

if ( ! defined( 'BEKY_PLATFORM_STOREFRONT' ) ) {
	define( 'BEKY_PLATFORM_STOREFRONT', 'https://beky.io/' );
}

/*
 * Back-compat constant aliases for plugins built against the pre-rebrand
 * Orthoplex platform. Safe to remove once every feature plugin embeds a
 * Beky-era platform library.
 */
defined( 'ORTHOPLEX_PLATFORM_VERSION' )  || define( 'ORTHOPLEX_PLATFORM_VERSION',  BEKY_PLATFORM_VERSION );
defined( 'ORTHOPLEX_PLATFORM_FILE' )     || define( 'ORTHOPLEX_PLATFORM_FILE',     BEKY_PLATFORM_FILE );
defined( 'ORTHOPLEX_PLATFORM_DIR' )      || define( 'ORTHOPLEX_PLATFORM_DIR',      BEKY_PLATFORM_DIR );
defined( 'ORTHOPLEX_PLATFORM_URL' )      || define( 'ORTHOPLEX_PLATFORM_URL',      BEKY_PLATFORM_URL );
defined( 'ORTHOPLEX_PLATFORM_BASENAME' ) || define( 'ORTHOPLEX_PLATFORM_BASENAME', BEKY_PLATFORM_BASENAME );
defined( 'ORTHOPLEX_PLATFORM_API' )      || define( 'ORTHOPLEX_PLATFORM_API',      BEKY_PLATFORM_API );
defined( 'ORTHOPLEX_PLATFORM_STOREFRONT' ) || define( 'ORTHOPLEX_PLATFORM_STOREFRONT', BEKY_PLATFORM_STOREFRONT );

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
		'version'         => BEKY_PLATFORM_VERSION,
		'option_key'      => 'beky_platform_db_version',
		'plugin_name'     => 'Beky Platform',
		'basename'        => BEKY_PLATFORM_BASENAME,
		// The platform ships embedded in every feature plugin; its active version
		// floats with which plugins are active. Deactivating the plugin that
		// carried the newest copy must fall back to an older active copy, not
		// disable the platform (which would hide every dependent plugin's UI).
		'enforce_runtime' => false,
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
