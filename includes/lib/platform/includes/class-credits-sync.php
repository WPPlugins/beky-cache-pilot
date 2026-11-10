<?php
/**
 * Keeps per-plugin license credit caches aligned with the central API.
 *
 * @package Beky_Platform
 */

namespace Beky\Platform;

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Beky\Platform\Credits_Sync' ) ) {
	return;
}

class Credits_Sync {

	public static function register(): void {
		add_action( 'beky_platform_api_success', [ __CLASS__, 'on_api_success' ], 10, 3 );
		add_action( 'beky_platform_api_error', [ __CLASS__, 'on_api_error' ], 10, 3 );
	}

	/**
	 * A token-authed call failed: if the server says this license was released,
	 * mirror that locally so the plugin stops treating it as active.
	 *
	 * @param string               $path  API path.
	 * @param array<string, mixed> $resp  Api_Client error payload.
	 * @param string|null          $token Bearer site token, if any.
	 */
	public static function on_api_error( string $path, array $resp, ?string $token ): void {
		unset( $path );
		if ( ! $token ) {
			return;
		}
		$license = self::license_for_token( $token );
		if ( $license ) {
			$license->sync_server_release( $resp );
		}
	}

	/**
	 * @param string               $path  API path.
	 * @param array<string, mixed> $resp  Api_Client success payload.
	 * @param string|null          $token Bearer site token, if any.
	 */
	public static function on_api_success( string $path, array $resp, ?string $token ): void {
		unset( $path );
		if ( ! $token ) {
			return;
		}
		$license = self::license_for_token( $token );
		if ( $license ) {
			$license->apply_credits_from_response( $resp );
		}
	}

	public static function license_for_token( string $token ): ?License {
		if ( '' === $token ) {
			return null;
		}
		foreach ( Platform::instance()->registry->all() as $feature ) {
			if ( ! $feature->requires_license ) {
				continue;
			}
			/** @var License $license */
			$license = Platform::instance()->registry->service( $feature->slug, 'license' );
			if ( $license instanceof License && hash_equals( $license->token(), $token ) ) {
				return $license;
			}
		}
		return null;
	}

	/**
	 * Heartbeat every active plugin and return per-plugin seat figures.
	 *
	 * The per-plugin entries are the useful part: each licence has its own
	 * credit pool, so summing across them produced a headline number that
	 * belonged to no licence in particular. `total_credits` / `total_limit`
	 * are retained for the topbar, but only mean anything when exactly one
	 * licensed plugin is active — the topbar prefers the current plugin's
	 * own entry and falls back to these.
	 *
	 * @return array{total_credits: int, total_limit: int, plugins: array<string, array<string, int|string|bool>>}
	 */
	public static function sync_all_active(): array {
		$platform = Platform::instance();
		$total    = 0;
		$limit    = 0;
		$plugins  = [];

		foreach ( $platform->registry->all() as $feature ) {
			if ( ! $feature->requires_license ) {
				continue;
			}
			/** @var License $license */
			$license = $platform->registry->service( $feature->slug, 'license' );
			if ( ! $license instanceof License || ! $license->is_active() ) {
				continue;
			}
			$license->heartbeat( $feature->version );
			/** @var Credits $credits */
			$credits = $platform->registry->service( $feature->slug, 'credits' );
			if ( ! $credits instanceof Credits ) {
				continue;
			}
			// Seat figures, not licence-wide ones: on a multi-site licence the
			// pool is divided, so the licence total is not what this install
			// may spend.
			$summary = $credits->seat_summary();
			$plugins[ $feature->slug ] = [
				'remaining'       => (int) $summary['remaining'],
				'used'            => (int) $summary['used'],
				'total'           => (int) $summary['total'],
				'percent_used'    => (int) $summary['percent_used'],
				'is_seat'         => (bool) ( $summary['is_seat'] ?? false ),
				'allocation_mode' => (string) ( $summary['allocation_mode'] ?? 'even' ),
				'pool_remaining'  => (int) ( $summary['pool_remaining'] ?? 0 ),
			];
			$total += (int) $summary['used'];
			$limit += (int) $summary['total'];
		}

		return [
			'total_credits' => $total,
			'total_limit'   => $limit,
			'plugins'       => $plugins,
		];
	}
}
