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
		return [
			'total'        => $pool,
			'used'         => $used,
			'remaining'    => $remain,
			'percent_used' => $pct,
			'period_end'   => (int) $c['period_end'],
			'carried_over' => (int) $c['carried_over'],
			'granted'      => (int) $c['granted'],
			'topup'        => (int) ( $c['topup'] ?? 0 ),
		];
	}

	public function format( int $n ): string {
		return number_format_i18n( $n );
	}
}
