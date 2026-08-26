<?php
/**
 * Account-wide billing facade. Asks the server for Stripe Checkout /
 * Customer Portal URLs. Plugin-aware via the Bearer token's `pid` claim,
 * but the methods themselves are slug-agnostic — the caller passes the
 * License (any slug) whose token will identify the account.
 *
 * @package Beky_Platform
 */

namespace Beky\Platform;

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Beky\Platform\Billing' ) ) {
	return;
}

class Billing {

	private Api_Client $api;

	public function __construct( Api_Client $api ) {
		$this->api = $api;
	}

	public function plans( string $plugin_slug = '' ): array {
		$query = $plugin_slug ? [ 'plugin' => $plugin_slug ] : [];
		return $this->api->get( 'billing/plans', $query );
	}

	public function topups( string $plugin_slug = '' ): array {
		$query = $plugin_slug ? [ 'plugin' => $plugin_slug ] : [];
		return $this->api->get( 'billing/topups', $query );
	}

	/**
	 * Public catalogue: every Beky plugin available to subscribe to,
	 * regardless of whether it's installed on this site. Powers the
	 * Licenses page's "available — buy on storefront" cards.
	 *
	 * Returns a list of `{ slug, name, tagline, marketing_url, plans }`.
	 * Cached for 6 hours per site to keep the licenses page snappy.
	 */
	public function catalogue(): array {
		$cache_key = 'beky_catalogue';
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$res = $this->api->get( 'catalogue' );
		if ( empty( $res['ok'] ) || ! is_array( $res['data'] ?? null ) ) {
			return [];
		}
		$plugins = is_array( $res['data']['plugins'] ?? null ) ? $res['data']['plugins'] : [];
		set_transient( $cache_key, $plugins, 6 * HOUR_IN_SECONDS );
		return $plugins;
	}

	public function checkout( License $auth, string $plan_id, string $plugin_slug, string $interval = 'month' ): array {
		return $this->api->post( 'billing/checkout', [
			'plan_id'     => $plan_id,
			'plugin_slug' => $plugin_slug,
			'interval'    => in_array( $interval, [ 'month', 'year' ], true ) ? $interval : 'month',
			'success_url' => admin_url( 'admin.php?page=beky-licenses&checkout=success' ),
			'cancel_url'  => admin_url( 'admin.php?page=beky-licenses&checkout=cancel' ),
		], $auth->token() );
	}

	public function portal( License $auth ): array {
		return $this->api->post( 'billing/portal', [
			'return_url' => admin_url( 'admin.php?page=beky-licenses' ),
		], $auth->token() );
	}

	public function topup( License $auth, string $pack_id, string $plugin_slug ): array {
		return $this->api->post( 'billing/topup', [
			'pack_id'     => $pack_id,
			'plugin_slug' => $plugin_slug,
			'success_url' => admin_url( 'admin.php?page=beky-licenses&topup=success' ),
			'cancel_url'  => admin_url( 'admin.php?page=beky-licenses&topup=cancel' ),
		], $auth->token() );
	}
}
