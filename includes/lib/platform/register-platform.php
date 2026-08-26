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
			$GLOBALS['beky_platform_candidates'] = [];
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

		$previous     = get_option( 'beky_platform_active_version', '' );
		$previousPath = get_option( 'beky_platform_active_path', '' );
		$previousSrc  = get_option( 'beky_platform_active_source', '' );

		require_once $load;

		$changed = ( $previous !== $winner['version'] )
			|| ( $previousPath !== $winner['dir'] )
			|| ( $previousSrc !== $winner['source'] );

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
