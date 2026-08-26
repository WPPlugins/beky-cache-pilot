<?php
/**
 * Strict forward-only version lock — blocks downgrades at runtime and install.
 *
 * @package Beky_Platform
 */

namespace Beky\Platform;

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Beky\Platform\Version_Lock' ) ) {
	return;
}

class Version_Lock {

	/** @var array<string, bool> */
	private static $blocked = [];

	/**
	 * Register runtime and install-time downgrade protection for a plugin.
	 *
	 * @param array{
	 *     version: string,
	 *     option_key: string,
	 *     plugin_name: string,
	 *     basename: string,
	 * } $config Plugin version lock configuration.
	 */
	public static function register( array $config ): void {
		$version     = $config['version'] ?? '';
		$option_key  = $config['option_key'] ?? '';
		$plugin_name = $config['plugin_name'] ?? '';
		$basename    = $config['basename'] ?? '';

		if ( '' === $version || '' === $option_key || '' === $plugin_name || '' === $basename ) {
			return;
		}

		add_action(
			'plugins_loaded',
			static function () use ( $version, $option_key ): void {
				self::enforce_runtime( $version, $option_key );
			},
			5
		);

		add_filter(
			'upgrader_pre_install',
			static function ( $response, $hook_extra ) use ( $option_key, $basename ) {
				return self::block_downgrade_pre_install( $response, $hook_extra, $option_key, $basename );
			},
			10,
			2
		);

		add_filter(
			'upgrader_source_selection',
			static function ( $source, $remote_source, $upgrader, $hook_extra ) use ( $option_key, $basename, $plugin_name ) {
				return self::block_downgrade_source_selection( $source, $remote_source, $hook_extra, $option_key, $basename, $plugin_name );
			},
			10,
			4
		);
	}

	/**
	 * Whether runtime boot was blocked for this plugin's DB version option.
	 */
	public static function is_blocked( string $option_key ): bool {
		return ! empty( self::$blocked[ $option_key ] );
	}

	/**
	 * @return void
	 */
	private static function enforce_runtime( string $current, string $option_key ): void {
		$db_version = get_option( $option_key, '' );

		if ( '' === $db_version || false === $db_version ) {
			update_option( $option_key, $current, false );
			return;
		}

		$db_version = (string) $db_version;

		if ( version_compare( $current, $db_version, '<' ) ) {
			self::$blocked[ $option_key ] = true;

			add_action(
				'admin_notices',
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

	/**
	 * Block repository/API-driven downgrades before files are replaced.
	 *
	 * @param bool|\WP_Error $response   Install response.
	 * @param array          $hook_extra Upgrader context.
	 * @return bool|\WP_Error
	 */
	private static function block_downgrade_pre_install( $response, array $hook_extra, string $option_key, string $basename ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		if ( empty( $hook_extra['plugin'] ) || $hook_extra['plugin'] !== $basename ) {
			return $response;
		}

		$db_version = get_option( $option_key, '' );
		if ( '' === $db_version || false === $db_version ) {
			return $response;
		}

		$incoming = self::incoming_version_from_transient( $basename );
		if ( '' === $incoming ) {
			// Manual ZIP uploads are validated in upgrader_source_selection.
			return $response;
		}

		if ( version_compare( $incoming, (string) $db_version, '<' ) ) {
			return new \WP_Error(
				'beky_downgrade_blocked',
				sprintf(
					/* translators: 1: database version, 2: incoming version */
					__( 'Plugin safety lock: Cannot install version %2$s because the database is configured for version %1$s. Downgrades are blocked to prevent data corruption.', 'beky-cache-pilot' ),
					(string) $db_version,
					$incoming
				)
			);
		}

		return $response;
	}

	/**
	 * Block manual ZIP downgrades after the package is unpacked.
	 *
	 * @param string|\WP_Error $source        Local source path.
	 * @param string           $remote_source Remote source path.
	 * @param array            $hook_extra    Upgrader context.
	 * @return string|\WP_Error
	 */
	private static function block_downgrade_source_selection( $source, string $remote_source, array $hook_extra, string $option_key, string $basename, string $plugin_name ) {
		if ( is_wp_error( $source ) ) {
			return $source;
		}

		if ( empty( $hook_extra['plugin'] ) || $hook_extra['plugin'] !== $basename ) {
			return $source;
		}

		$db_version = get_option( $option_key, '' );
		if ( '' === $db_version || false === $db_version ) {
			return $source;
		}

		$incoming = self::incoming_version_from_directory( (string) $source, $basename );
		if ( '' === $incoming ) {
			return $source;
		}

		if ( version_compare( $incoming, (string) $db_version, '<' ) ) {
			return new \WP_Error(
				'beky_downgrade_blocked',
				sprintf(
					/* translators: 1: plugin name, 2: database version, 3: incoming version */
					__( 'Plugin safety lock: %1$s cannot be downgraded from database version %2$s to version %3$s. Please upload a newer release.', 'beky-cache-pilot' ),
					$plugin_name,
					(string) $db_version,
					$incoming
				)
			);
		}

		return $source;
	}

	private static function incoming_version_from_transient( string $basename ): string {
		$updates = get_site_transient( 'update_plugins' );
		if ( ! is_object( $updates ) || empty( $updates->response[ $basename ] ) ) {
			return '';
		}

		$package = $updates->response[ $basename ];
		if ( ! empty( $package->new_version ) && is_string( $package->new_version ) ) {
			return $package->new_version;
		}

		return '';
	}

	private static function incoming_version_from_directory( string $source, string $basename ): string {
		if ( ! is_dir( $source ) ) {
			return '';
		}

		$plugin_file = self::resolve_plugin_file_in_directory( $source, $basename );
		if ( '' === $plugin_file || ! is_readable( $plugin_file ) ) {
			return '';
		}

		if ( ! function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$data = get_plugin_data( $plugin_file, false, false );
		return ! empty( $data['Version'] ) && is_string( $data['Version'] ) ? $data['Version'] : '';
	}

	private static function resolve_plugin_file_in_directory( string $source, string $basename ): string {
		$expected = WP_PLUGIN_DIR . '/' . $basename;
		if ( is_readable( $expected ) ) {
			$relative = str_replace( trailingslashit( WP_PLUGIN_DIR ), '', $expected );
			$candidate = trailingslashit( $source ) . $relative;
			if ( is_readable( $candidate ) ) {
				return $candidate;
			}
		}

		$slug = dirname( $basename );
		if ( '.' === $slug ) {
			return '';
		}

		$entries = glob( trailingslashit( $source ) . $slug . '/*.php' );
		if ( ! is_array( $entries ) ) {
			return '';
		}

		foreach ( $entries as $file ) {
			if ( ! is_readable( $file ) ) {
				continue;
			}
			if ( ! function_exists( 'get_plugin_data' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			$data = get_plugin_data( $file, false, false );
			if ( ! empty( $data['PluginURI'] ) || ! empty( $data['Name'] ) ) {
				return $file;
			}
		}

		return '';
	}
}
