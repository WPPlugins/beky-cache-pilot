<?php
/**
 * Strict forward-only version lock.
 *
 * @package Beky_Platform
 */

namespace Beky\Platform;

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Beky\Platform\Version_Lock' ) ) {
	return;
}

/**
 * Refuses to boot when the code on disk is older than the version recorded in
 * the database, to prevent running stale code against a newer schema.
 * Deliberately does not hook into WordPress's plugin install/update process
 * (`upgrader_*` filters): WordPress.org guidelines prohibit plugins from
 * interfering with core's update mechanism, so this only guards runtime boot,
 * never the update itself.
 */
class Version_Lock {

	/** @var array<string, bool> */
	private static $blocked = [];

	/**
	 * Register runtime downgrade protection for a plugin.
	 *
	 * @param array{
	 *     version: string,
	 *     option_key: string,
	 *     plugin_name: string,
	 *     basename: string,
	 *     enforce_runtime?: bool,
	 * } $config Plugin version lock configuration.
	 *
	 * Set enforce_runtime to false for the shared embedded platform library: its
	 * active version legitimately floats up and down as feature plugins carrying
	 * newer/older copies are activated and deactivated, so a runtime "downgrade"
	 * is a safe fallback to another active copy, not corruption to be blocked.
	 */
	public static function register( array $config ): void {
		$version         = $config['version'] ?? '';
		$option_key      = $config['option_key'] ?? '';
		$plugin_name     = $config['plugin_name'] ?? '';
		$basename        = $config['basename'] ?? '';
		$enforce_runtime = $config['enforce_runtime'] ?? true;

		if ( '' === $version || '' === $option_key || '' === $plugin_name || '' === $basename ) {
			return;
		}

		add_action(
			'plugins_loaded',
			static function () use ( $version, $option_key, $plugin_name, $enforce_runtime ): void {
				self::enforce_runtime( $version, $option_key, $plugin_name, (bool) $enforce_runtime );
			},
			5
		);
	}

	/**
	 * Whether runtime boot was blocked for this plugin's DB version option.
	 */
	public static function is_blocked( string $option_key ): bool {
		return ! empty( self::$blocked[ $option_key ] );
	}

	/**
	 * @param bool $enforce_runtime When false, a running version older than the
	 *                              recorded DB version is treated as a safe
	 *                              fallback (the high-water mark is lowered to the
	 *                              running version) instead of blocking boot.
	 * @return void
	 */
	private static function enforce_runtime( string $current, string $option_key, string $plugin_name, bool $enforce_runtime = true ): void {
		$db_version = get_option( $option_key, '' );

		if ( '' === $db_version || false === $db_version ) {
			update_option( $option_key, $current, false );
			return;
		}

		$db_version = (string) $db_version;

		if ( version_compare( $current, $db_version, '<' ) ) {
			if ( ! $enforce_runtime ) {
				// Floating embedded library fell back to an older active copy.
				// Re-sync the mark down and boot normally instead of disabling.
				update_option( $option_key, $current, false );
				return;
			}

			self::$blocked[ $option_key ] = true;

			add_action(
				'admin_' . 'notices',
				static function () use ( $plugin_name, $current, $db_version ): void {
					if ( ! current_user_can( 'activate_plugins' ) ) {
						return;
					}

					printf(
						'<div class="notice notice-error"><p>%s</p></div>',
						esc_html(
							sprintf(
								/* translators: 1: database version, 2: running version */
								__( 'Plugin safety lock: The database is configured for version %1$s, but you are running version %2$s. The plugin has disabled itself to prevent data corruption. Please update.', 'beky-cache-pilot' ),
								$db_version,
								$current
							)
						)
					);
				}
			);

			return;
		}

		if ( version_compare( $current, $db_version, '>' ) ) {
			update_option( $option_key, $current, false );
		}
	}

}
