<?php
/**
 * Internal REST API — namespace `beky/v1`.
 *
 * Generic platform endpoints handle license / settings / billing per slug
 * via a `slug` URL parameter. Feature plugins register their own routes
 * (e.g. AI proxy) inside their registration callback (`rest_routes`).
 *
 * @package Beky_Platform
 */

namespace Beky\Platform;

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Beky\Platform\REST' ) ) {
	return;
}

class REST {

	public const NS = 'beky/v1';

	private Platform $platform;

	public function __construct( Platform $platform ) {
		$this->platform = $platform;
	}

	public function register(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	public function register_routes(): void {
		// Most endpoints back the Beky admin UI, which is visible to
		// non-admin users (editors, authors). Lower the gate on
		// read-only / non-destructive routes to `edit_posts` so the
		// menu works for them. Settings save, licensing mutations, and
		// billing require the platform's admin capability (sitewide
		// plugin config) — `manage_network_options` when network-active
		// on multisite, `manage_options` otherwise, so a single-site
		// admin can't trigger network-wide billing/license actions.
		$cap_user  = function () { return current_user_can( 'edit_posts' ); };
		$cap_admin = function () { return current_user_can( Multisite::required_capability() ); };

		register_rest_route( self::NS, '/state', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'state' ],
			'permission_callback' => $cap_admin,
		] );

		register_rest_route( self::NS, '/credits', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'credits_sync' ],
			'permission_callback' => $cap_admin,
		] );

		// Read-only sibling of /credits for the topbar. Available to any
		// `edit_posts` user because per-seat limits are precisely what an
		// author or editor needs to see — and unlike /credits it serves the
		// cached state rather than heartbeating every active plugin, which
		// matters when the editor refreshes it after every AI call.
		register_rest_route( self::NS, '/seat-credits', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'seat_credits' ],
			'permission_callback' => $cap_user,
		] );

		register_rest_route( self::NS, '/plugins/(?P<slug>[a-z0-9\-]+)/settings', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'save_settings' ],
			'permission_callback' => $cap_admin,
		] );

		register_rest_route( self::NS, '/plugins/(?P<slug>[a-z0-9\-]+)/license/activate', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'license_activate' ],
			'permission_callback' => $cap_user,
		] );
		// Deactivate / release-other are the only destructive license
		// operations a logged-in WP user could attempt and they must
		// stay admin-only. The simplified Licenses view hides the
		// corresponding buttons for non-admins; this gate is the
		// authoritative enforcement.
		register_rest_route( self::NS, '/plugins/(?P<slug>[a-z0-9\-]+)/license/deactivate', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'license_deactivate' ],
			'permission_callback' => $cap_admin,
		] );
		register_rest_route( self::NS, '/plugins/(?P<slug>[a-z0-9\-]+)/license/release-other', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'license_release_other' ],
			'permission_callback' => $cap_admin,
		] );
		// Full license release. Admin-only; terminal state. The button
		// rendered next to each license card on the Licenses tab calls
		// this; the server-side endpoint (POST /api/v1/license/release)
		// further requires a valid site_token via pluginGuard.
		register_rest_route( self::NS, '/plugins/(?P<slug>[a-z0-9\-]+)/license/release', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'license_release' ],
			'permission_callback' => $cap_admin,
		] );
		// Local-only removal of a released license record. No server call —
		// it just clears the retained usage snapshot so a new key can be
		// entered. Admin-only, matching the other destructive operations.
		register_rest_route( self::NS, '/plugins/(?P<slug>[a-z0-9\-]+)/license/remove', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'license_remove' ],
			'permission_callback' => $cap_admin,
		] );
		register_rest_route( self::NS, '/plugins/(?P<slug>[a-z0-9\-]+)/license/heartbeat', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'license_heartbeat' ],
			'permission_callback' => $cap_admin,
		] );

		// Pull can overwrite local plugin settings with whatever the server
		// returns (settings_sync()->pull() calls Settings::save()), so this
		// needs the same admin gate as the direct /settings save route above.
		register_rest_route( self::NS, '/plugins/(?P<slug>[a-z0-9\-]+)/settings/sync/(?P<dir>pull|push)', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'settings_sync' ],
			'permission_callback' => $cap_admin,
		] );

		// Billing — initiates Stripe Checkout / opens the Customer
		// Portal — stays admin-only.
		register_rest_route( self::NS, '/billing/checkout', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'billing_checkout' ],
			'permission_callback' => $cap_admin,
		] );
		register_rest_route( self::NS, '/billing/portal', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'billing_portal' ],
			'permission_callback' => $cap_admin,
		] );
		register_rest_route( self::NS, '/billing/topup', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'billing_topup' ],
			'permission_callback' => $cap_admin,
		] );

		register_rest_route( self::NS, '/logs', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'logs' ],
			'permission_callback' => $cap_admin,
		] );

		// Account-wide audit trail (spans every site under the account, not
		// just this one — see audit_proxy() below), so it gets the same
		// admin-only gate as /logs.
		register_rest_route( self::NS, '/audit', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'audit_proxy' ],
			'permission_callback' => $cap_admin,
		] );

		register_rest_route( self::NS, '/onboarding/dismiss', [
			'methods'             => 'POST',
			'callback'            => function () {
				Onboarding::dismiss();
				return rest_ensure_response( [ 'ok' => true ] );
			},
			'permission_callback' => $cap_user,
		] );
	}

	public function credits_sync(): \WP_REST_Response {
		return rest_ensure_response( [
			'ok'   => true,
			'data' => Credits_Sync::sync_all_active(),
		] );
	}

	/**
	 * Per-seat credit figures from the cached licence state — no network I/O.
	 * The heartbeat paths (admin page loads, cron, post-AI-call hooks) keep
	 * that cache fresh.
	 */
	public function seat_credits(): \WP_REST_Response {
		$platform = Platform::instance();
		$plugins  = [];
		$total    = 0;
		$limit    = 0;

		foreach ( $platform->registry->all() as $feature ) {
			if ( ! $feature->requires_license ) {
				continue;
			}
			$license = $platform->registry->service( $feature->slug, 'license' );
			if ( ! $license instanceof License || ! $license->is_active() ) {
				continue;
			}
			$credits = $platform->registry->service( $feature->slug, 'credits' );
			if ( ! $credits instanceof Credits ) {
				continue;
			}
			$summary = $credits->seat_summary();
			$plugins[ $feature->slug ] = [
				'remaining'       => (int) $summary['remaining'],
				'used'            => (int) $summary['used'],
				'total'           => (int) $summary['total'],
				'percent_used'    => (int) $summary['percent_used'],
				'is_seat'         => (bool) ( $summary['is_seat'] ?? false ),
				'allocation_mode' => (string) ( $summary['allocation_mode'] ?? 'even' ),
			];
			$total += (int) $summary['used'];
			$limit += (int) $summary['total'];
		}

		return rest_ensure_response( [
			'ok'   => true,
			'data' => [
				'total_credits' => $total,
				'total_limit'   => $limit,
				'plugins'       => $plugins,
			],
		] );
	}

	public function state(): \WP_REST_Response {
		$out = [
			'platform' => [
				'version' => BEKY_PLATFORM_VERSION,
				'siteId'  => Platform::site_id(),
				'apiBase' => Platform::api_base(),
			],
			'plugins'  => [],
		];
		foreach ( $this->platform->registry->all() as $feature ) {
			/** @var Settings $settings */
			$settings = $this->platform->registry->service( $feature->slug, 'settings' );
			$entry    = [
				'slug'              => $feature->slug,
				'name'              => $feature->name,
				'version'           => $feature->version,
				'requires_license'  => $feature->requires_license,
				'settings'          => $settings instanceof Settings ? $settings->get() : [],
			];
			if ( $feature->requires_license ) {
				/** @var License $license */
				$license = $this->platform->registry->service( $feature->slug, 'license' );
				/** @var Credits $credits */
				$credits = $this->platform->registry->service( $feature->slug, 'credits' );
				$entry['license'] = $license instanceof License ? $license->state() : [];
				$entry['credits'] = $credits instanceof Credits ? $credits->summary() : [];
			} else {
				$entry['license'] = [ 'status' => 'ready' ];
				$entry['credits'] = [];
			}
			$out['plugins'][ $feature->slug ] = $entry;
		}
		return rest_ensure_response( [ 'ok' => true, 'data' => $out ] );
	}

	public function save_settings( \WP_REST_Request $req ): \WP_REST_Response {
		$slug     = (string) $req->get_param( 'slug' );
		$settings = $this->platform->registry->service( $slug, 'settings' );
		if ( ! $settings ) { return $this->not_found( $slug ); }
		/** @var Settings $settings */
		return rest_ensure_response( [ 'ok' => true, 'data' => $settings->save( $req->get_json_params() ?: [] ) ] );
	}

	public function license_activate( \WP_REST_Request $req ): \WP_REST_Response {
		$slug    = (string) $req->get_param( 'slug' );
		$license = $this->platform->license_for( $slug );
		if ( ! $license ) { return $this->not_found( $slug ); }
		/** @var License $license */
		$result = $license->activate(
			(string) $req->get_param( 'license_key' ),
			$this->platform->plugin_version_for( $slug )
		);
		if ( ! empty( $result['ok'] ) ) {
			/**
			 * Fires after a feature-plugin license is successfully activated.
			 *
			 * @param string $slug   The feature-plugin slug (e.g. 'ai-blog').
			 * @param array  $result The raw activate() response array.
			 */
			do_action( 'beky_platform_license_activated', $slug, $result );
		}
		return rest_ensure_response( $result );
	}

	public function license_deactivate( \WP_REST_Request $req ): \WP_REST_Response {
		$slug    = (string) $req->get_param( 'slug' );
		$license = $this->platform->license_for( $slug );
		if ( ! $license ) { return $this->not_found( $slug ); }
		/** @var License $license */
		$result = $license->deactivate();
		/**
		 * Fires after a feature-plugin license is deactivated locally.
		 * deactivate() always clears local credentials.
		 *
		 * @param string $slug   The feature-plugin slug (e.g. 'ai-blog').
		 * @param array  $result The raw deactivate() response array.
		 */
		do_action( 'beky_platform_license_deactivated', $slug, $result );
		return rest_ensure_response( $result );
	}

	public function license_release( \WP_REST_Request $req ): \WP_REST_Response {
		$slug    = (string) $req->get_param( 'slug' );
		$license = $this->platform->license_for( $slug );
		if ( ! $license ) { return $this->not_found( $slug ); }
		/** @var License $license */
		$result = $license->release();
		if ( ! empty( $result['ok'] ) ) {
			/**
			 * Fires after a feature-plugin license is released.
			 *
			 * @param string $slug   The feature-plugin slug (e.g. 'ai-blog').
			 * @param array  $result The raw release() response array.
			 */
			do_action( 'beky_platform_license_deactivated', $slug, $result );
		}
		return rest_ensure_response( $result );
	}

	public function license_remove( \WP_REST_Request $req ): \WP_REST_Response {
		$slug    = (string) $req->get_param( 'slug' );
		$license = $this->platform->license_for( $slug );
		if ( ! $license ) { return $this->not_found( $slug ); }
		/** @var License $license */
		$result = $license->forget();
		/**
		 * Fires after a feature-plugin license record is removed locally.
		 *
		 * @param string $slug   The feature-plugin slug (e.g. 'ai-blog').
		 * @param array  $result The raw forget() response array.
		 */
		do_action( 'beky_platform_license_deactivated', $slug, $result );
		return rest_ensure_response( $result );
	}

	public function license_release_other( \WP_REST_Request $req ): \WP_REST_Response {
		$slug    = (string) $req->get_param( 'slug' );
		$license = $this->platform->license_for( $slug );
		if ( ! $license ) { return $this->not_found( $slug ); }
		/** @var License $license */
		// The raw license key is no longer rendered into the admin DOM,
		// so the request body cannot supply it. Use the server-side
		// stored key (set during activate) and let release_other()
		// fall back to it when the caller omits license_key.
		$key_from_request = (string) $req->get_param( 'license_key' );
		$release_site_id  = (string) $req->get_param( 'release_site_id' );
		return rest_ensure_response( $license->release_other(
			$key_from_request,
			$release_site_id
		) );
	}

	public function license_heartbeat( \WP_REST_Request $req ): \WP_REST_Response {
		$slug    = (string) $req->get_param( 'slug' );
		$license = $this->platform->license_for( $slug );
		if ( ! $license ) { return $this->not_found( $slug ); }
		/** @var License $license */
		return rest_ensure_response( $license->heartbeat( $this->platform->plugin_version_for( $slug ) ) );
	}

	public function settings_sync( \WP_REST_Request $req ): \WP_REST_Response {
		$slug = (string) $req->get_param( 'slug' );
		$dir  = (string) $req->get_param( 'dir' );
		$sync = $this->platform->registry->service( $slug, 'settings_sync' );
		if ( ! $sync ) { return $this->not_found( $slug ); }
		/** @var Settings_Sync $sync */
		return rest_ensure_response( 'pull' === $dir ? $sync->pull() : $sync->push() );
	}

	public function billing_checkout( \WP_REST_Request $req ): \WP_REST_Response {
		$slug    = (string) $req->get_param( 'plugin_slug' );
		$license = $this->any_active_license( $slug );
		if ( ! $license ) {
			return rest_ensure_response( [ 'ok' => false, 'error' => [ 'code' => 'no_active_license', 'message' => 'Activate any license first to authenticate billing.' ] ] );
		}
		return rest_ensure_response( $this->platform->billing->checkout(
			$license,
			(string) $req->get_param( 'plan_id' ),
			$slug,
			(string) ( $req->get_param( 'interval' ) ?: 'month' )
		) );
	}

	public function billing_portal(): \WP_REST_Response {
		$license = $this->any_active_license();
		if ( ! $license ) { return rest_ensure_response( [ 'ok' => false, 'error' => [ 'code' => 'no_active_license' ] ] ); }
		return rest_ensure_response( $this->platform->billing->portal( $license ) );
	}

	public function billing_topup( \WP_REST_Request $req ): \WP_REST_Response {
		$slug    = (string) $req->get_param( 'plugin_slug' );
		$license = $this->any_active_license( $slug );
		if ( ! $license ) {
			return rest_ensure_response( [ 'ok' => false, 'error' => [ 'code' => 'no_active_license', 'message' => 'Activate any license first to authenticate billing.' ] ] );
		}
		return rest_ensure_response( $this->platform->billing->topup(
			$license,
			(string) $req->get_param( 'pack_id' ),
			$slug
		) );
	}

	public function logs(): \WP_REST_Response {
		return rest_ensure_response( [ 'ok' => true, 'data' => $this->platform->logger->all() ] );
	}

	/**
	 * Audit proxy. Reaches the central server's /me/audit using whichever
	 * active license token we have on hand — the JWT carries the account_id,
	 * so the server returns events for the whole account regardless of
	 * which plugin's token authenticated.
	 */
	public function audit_proxy(): \WP_REST_Response {
		$license = $this->any_active_license();
		if ( ! $license ) {
			return rest_ensure_response( [ 'ok' => true, 'data' => [ 'events' => [] ] ] );
		}
		$resp = $this->platform->api->get( 'me/audit', [], $license->token() );
		return rest_ensure_response( $resp );
	}

	private function not_found( string $slug ): \WP_REST_Response {
		return rest_ensure_response( [
			'ok'    => false,
			'error' => [ 'code' => 'unknown_plugin', 'message' => sprintf( 'Plugin "%s" is not registered.', $slug ) ],
		] );
	}

	private function any_active_license( string $preferred_slug = '' ): ?License {
		if ( $preferred_slug ) {
			$license = $this->platform->license_for( $preferred_slug );
			if ( $license instanceof License && $license->is_active() ) { return $license; }
		}
		foreach ( $this->platform->licenses_page_plugins() as $p ) {
			$license = $this->platform->license_for( $p['slug'] );
			if ( $license instanceof License && $license->is_active() ) { return $license; }
		}
		return null;
	}
}
