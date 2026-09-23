<?php
/**
 * Step 1 of the shared-library bootstrap: register an embedded Platform candidate.
 *
 * Feature plugins call beky_platform_register() at parse time. The winning copy
 * is loaded on plugins_loaded priority 0 via beky_platform_load_winner().
 *
 * @package Beky_Platform
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'beky_platform_register' ) ) {
	/**
	 * Register this plugin's embedded Platform library for newest-version-wins loading.
	 *
	 * @param string $version Semantic version of the embedded library.
	 * @param string $lib_dir Absolute path to includes/lib/platform/ (trailing slash optional).
	 */
	function beky_platform_register( string $version, string $lib_dir ): void {
		if ( ! isset( $GLOBALS['beky_platform_candidates'] ) ) {
			$GLOBALS['beky_platform_candidates']    = [];
			$GLOBALS['beky_platform_version_locks'] = [];
			add_action( 'plugins_loaded', 'beky_platform_load_winner', 0 );
		}

		$trace  = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 2 ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- Caller file identifies the embedded library source plugin.
		$caller = isset( $trace[1]['file'] ) ? (string) $trace[1]['file'] : '';

		$GLOBALS['beky_platform_candidates'][] = [
			'version' => $version,
			'dir'     => trailingslashit( $lib_dir ),
			'source'  => $caller ? plugin_basename( $caller ) : '',
		];
	}
}

if ( ! function_exists( 'beky_platform_register_version_lock' ) ) {
	/**
	 * Queue per-plugin version-lock registration (applied once from the winning library).
	 *
	 * Do not require class-version-lock.php from feature plugins — multiple embedded
	 * copies caused "Cannot declare class Version_Lock" fatals when two Beky plugins
	 * were active.
	 *
	 * @param array{
	 *     version: string,
	 *     option_key: string,
	 *     plugin_name: string,
	 *     basename: string,
	 * } $config Plugin version lock configuration.
	 */
	function beky_platform_register_version_lock( array $config ): void {
		if ( ! isset( $GLOBALS['beky_platform_version_locks'] ) ) {
			$GLOBALS['beky_platform_version_locks'] = [];
		}
		$GLOBALS['beky_platform_version_locks'][] = $config;
	}
}

if ( ! function_exists( 'beky_platform_apply_version_locks' ) ) {
	/**
	 * Register all queued version locks after the winning platform library is loaded.
	 */
	function beky_platform_apply_version_locks(): void {
		if ( ! class_exists( 'Beky\\Platform\\Version_Lock' ) ) {
			return;
		}

		$queued = $GLOBALS['beky_platform_version_locks'] ?? [];
		foreach ( $queued as $config ) {
			if ( ! is_array( $config ) ) {
				continue;
			}
			Beky\Platform\Version_Lock::register( $config );
		}
	}
}

if ( ! function_exists( 'beky_platform_load_winner' ) ) {
	/**
	 * Step 2: load the highest-version embedded Platform copy once per request.
	 */
	function beky_platform_load_winner(): void {
		if ( defined( 'BEKY_PLATFORM_LOADED' ) ) {
			return;
		}

		$candidates = $GLOBALS['beky_platform_candidates'] ?? [];
		if ( empty( $candidates ) ) {
			return;
		}

		usort(
			$candidates,
			static function ( array $a, array $b ): int {
				$cmp = version_compare( $b['version'], $a['version'] );
				if ( 0 !== $cmp ) {
					return $cmp;
				}
				return strcmp( $a['source'], $b['source'] );
			}
		);

		$winner = $candidates[0];
		$load   = $winner['dir'] . 'load-platform.php';

		if ( ! is_readable( $load ) ) {
			return;
		}

		$version_lock = $winner['dir'] . 'includes/class-version-lock.php';
		if ( is_readable( $version_lock ) ) {
			require_once $version_lock;
		}

		$previous      = get_option( 'beky_platform_active_version', '' );
		$previous_path = get_option( 'beky_platform_active_path', '' );
		$previous_src  = get_option( 'beky_platform_active_source', '' );

		require_once $load;

		beky_platform_apply_version_locks();

		// Only persist the active-copy pointers when they actually changed,
		// to avoid an autoloaded-option write on every request.
		$changed = ( $previous !== $winner['version'] )
			|| ( $previous_path !== $winner['dir'] )
			|| ( $previous_src !== $winner['source'] );

		if ( $changed ) {
			update_option( 'beky_platform_active_version', $winner['version'], false );
			update_option( 'beky_platform_active_path', $winner['dir'], false );
			update_option( 'beky_platform_active_source', $winner['source'], false );
		}

		if ( is_string( $previous ) && '' !== $previous
			&& version_compare( $winner['version'], $previous, '>' )
			&& class_exists( 'Beky\\Platform\\Activator' ) ) {
			Beky\Platform\Activator::activate();
		}

		if ( ! defined( 'BEKY_PLATFORM_LOADED' ) ) {
			define( 'BEKY_PLATFORM_LOADED', true );
		}
	}
}
