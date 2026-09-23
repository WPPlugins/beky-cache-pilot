<?php
/**
 * Per-plugin credit helpers — read-only views over the cached license
 * state for that slug.
 *
 * @package Beky_Platform
 */

namespace Beky\Platform;

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Beky\Platform\Credits' ) ) {
	return;
}

class Credits {

	private string  $slug;
	private License $license;

	public function __construct( string $slug, License $license ) {
		$this->slug    = $slug;
		$this->license = $license;
	}

	public function slug(): string {
		return $this->slug;
	}

	public function summary(): array {
		$state  = $this->license->state();
		$c      = $state['credits'];
		$pool   = License::credits_pool( $c );
		$used   = (int) $c['used'];
		$remain = max( 0, $pool - $used );
		$pct    = $pool > 0 ? min( 100, (int) round( ( $used / $pool ) * 100 ) ) : 0;
		$out    = [
			'total'        => $pool,
			'used'         => $used,
			'remaining'    => $remain,
			'percent_used' => $pct,
			'period_end'   => (int) $c['period_end'],
			'carried_over' => (int) $c['carried_over'],
			'granted'      => (int) $c['granted'],
			'topup'        => (int) ( $c['topup'] ?? 0 ),
		];

		/**
		 * Filter the licence-wide credit summary.
		 *
		 * @param array  $out  Summary figures.
		 * @param string $slug Plugin slug the summary belongs to.
		 */
		return (array) apply_filters( 'beky_platform_credit_summary', $out, $this->slug, false );
	}

	/**
	 * What THIS site may spend, as opposed to the whole licence.
	 *
	 * On a licence with several activated sites the pool is divided between
	 * them, so this is the number a user should actually be shown. Falls back
	 * to the licence-wide summary when the server has sent no seat figures —
	 * an older server, or a single-seat licence where the two are the same.
	 */
	public function seat_summary(): array {
		$c     = $this->license->state()['credits'];
		$limit = $c['seat_limit'] ?? null;

		if ( null === $limit ) {
			$summary = $this->summary();
			$out     = array_merge(
				$summary,
				[
					'is_seat'         => false,
					'allocation_mode' => 'even',
					'pool_used'       => $summary['used'],
					'pool_remaining'  => $summary['remaining'],
				]
			);
			return (array) apply_filters( 'beky_platform_credit_summary', $out, $this->slug, true );
		}

		$limit  = (int) $limit;
		$used   = (int) ( $c['seat_used'] ?? 0 );
		$remain = max( 0, (int) ( $c['seat_remaining'] ?? ( $limit - $used ) ) );
		$out    = [
			'is_seat'         => true,
			'total'           => $limit,
			'used'            => $used,
			'remaining'       => $remain,
			'percent_used'    => $limit > 0 ? min( 100, (int) round( ( $used / $limit ) * 100 ) ) : 0,
			'period_end'      => (int) $c['period_end'],
			'allocation_mode' => (string) ( $c['allocation_mode'] ?? 'even' ),
			'pool_used'       => (int) ( $c['pool_used'] ?? 0 ),
			'pool_remaining'  => (int) ( $c['pool_remaining'] ?? 0 ),
		];

		return (array) apply_filters( 'beky_platform_credit_summary', $out, $this->slug, true );
	}

	public function format( int $n ): string {
		return number_format_i18n( $n );
	}
}
