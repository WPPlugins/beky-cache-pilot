<?php
/**
 * Public registration API for feature plugins.
 *
 * Usage from a feature plugin's main file (after `plugins_loaded` priority 6):
 *
 *   add_action( 'plugins_loaded', static function () {
 *       if ( ! class_exists( 'Beky\\\\Platform\\\\Bootstrap' ) ) { return; }
 *       Beky\Platform\Bootstrap::register_plugin( [ ... ] );
 *   }, 10 );
 *
 * @package Beky_Platform
 */

namespace Beky\Platform;

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Beky\Platform\Bootstrap' ) ) {
	return;
}

class Bootstrap {

	/**
	 * Register a feature plugin with the platform.
	 *
	 * @param array $config See Feature::__construct() for keys.
	 */
	public static function register_plugin( array $config ): void {
		$feature = new Feature( $config );
		if ( '' === $feature->slug || '' === $feature->file ) {
			return;
		}
		Platform::instance()->register( $feature );
	}
}
