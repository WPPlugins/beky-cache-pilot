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
	 * Heartbeat every active plugin and return aggregated topbar totals.
	 *
	 * @return array{total_credits: int, plugins: array<string, array<string, int>>}
	 */
	public static function sync_all_active(): array {
		$platform = Platform::instance();
		$total    = 0;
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
			$summary = $credits->summary();
			$plugins[ $feature->slug ] = [
				'remaining'    => (int) $summary['remaining'],
				'used'         => (int) $summary['used'],
				'total'        => (int) $summary['total'],
				'granted'      => (int) $summary['granted'],
				'carried_over' => (int) $summary['carried_over'],
				'topup'        => (int) ( $summary['topup'] ?? 0 ),
			];
			$total += (int) $summary['remaining'];
		}

		return [
			'total_credits' => $total,
			'plugins'       => $plugins,
		];
	}
}
