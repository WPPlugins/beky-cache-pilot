<?php
/**
 * WordPress multisite (network) helpers for Beky Platform.
 *
 * @package Beky_Platform
 */

namespace Beky\Platform;

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Beky\Platform\Multisite' ) ) {
	return;
}

class Multisite {

	/** True when running on multisite AND the platform is network-active. */
	public static function is_network_active(): bool {
		if ( ! function_exists( 'is_multisite' ) || ! is_multisite() ) {
			return false;
		}
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return (bool) is_plugin_active_for_network( BEKY_PLATFORM_BASENAME );
	}

	/** True when running on multisite but the platform is per-site activated. */
	public static function is_subsite_active_on_multisite(): bool {
		return function_exists( 'is_multisite' ) && is_multisite() && ! self::is_network_active();
	}

	public static function get_option( string $name, $default = false ) {
		return self::is_network_active()
			? get_site_option( $name, $default )
			: get_option( $name, $default );
	}

	public static function update_option( string $name, $value ): bool {
		return self::is_network_active()
			? (bool) update_site_option( $name, $value )
			: (bool) update_option( $name, $value, false );
	}

	public static function delete_option( string $name ): bool {
		return self::is_network_active()
			? (bool) delete_site_option( $name )
			: (bool) delete_option( $name );
	}

	/**
	 * Read an option preferring the `beky_*` key, falling back to the legacy
	 * pre-rebrand key when the new one is absent. On a hit via the legacy key
	 * the value is copied forward so subsequent reads use the new key.
	 *
	 * @param string $key     Beky-prefixed option name.
	 * @param mixed  $default Default when neither key exists.
	 * @return mixed
	 */
	public static function get_migrated_option( string $key, $default = false ) {
		$sentinel = new \stdClass();
		$val      = self::get_option( $key, $sentinel );
		if ( $sentinel !== $val ) {
			return $val;
		}

		if ( 0 !== strpos( $key, 'beky_' ) ) {
			return $default;
		}

		$legacy     = Legacy_Bridge::legacy_option_key_for_beky( $key );
		$legacy_val = self::get_option( $legacy, $sentinel );
		if ( $sentinel !== $legacy_val ) {
			self::update_option( $key, $legacy_val );
			return $legacy_val;
		}

		return $default;
	}

	/** Persist to the new `beky_*` option key only. */
	public static function update_migrated_option( string $key, $value ): bool {
		return self::update_option( $key, $value );
	}

	public static function home_url(): string {
		return self::is_network_active() ? network_home_url( '/' ) : home_url( '/' );
	}

	public static function admin_url( string $path = '' ): string {
		return self::is_network_active() ? network_admin_url( $path ) : admin_url( $path );
	}

	public static function required_capability(): string {
		return self::is_network_active() ? 'manage_network_options' : 'manage_options';
	}

	/** Renders an admin notice when activated per-subsite on a multisite — encourages network activation. */
	public static function maybe_show_subsite_notice(): void {
		if ( ! self::is_subsite_active_on_multisite() ) {
			return;
		}
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		$user_id = get_current_user_id();
		if ( $user_id && get_user_meta( $user_id, 'beky_dismiss_subsite_notice', true ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified immediately below when present.
		if (
			$user_id
			&& isset( $_GET['beky_dismiss_subsite_notice'], $_GET['_wpnonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'beky_dismiss_subsite_notice' )
		) {
			update_user_meta( $user_id, 'beky_dismiss_subsite_notice', '1' );
			return;
		}

		$dismiss_url = wp_nonce_url(
			add_query_arg( 'beky_dismiss_subsite_notice', '1' ),
			'beky_dismiss_subsite_notice'
		);
		printf(
			'<div class="notice notice-warning is-dismissible"><p>%s <a href="%s">%s</a></p></div>',
			esc_html__(
				'Beky Platform is running per-subsite on a multisite network. For best results, deactivate it here and network-activate it from the Network Admin → Plugins screen, then add a single license at the network level.',
				'beky-cache-pilot'
			),
			esc_url( $dismiss_url ),
			esc_html__( 'Dismiss', 'beky-cache-pilot' )
		);
	}
}
