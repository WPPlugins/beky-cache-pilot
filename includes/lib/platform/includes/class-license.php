<?php
/**
 * Per-feature-plugin license lifecycle.
 *
 * @package Beky_Platform
 */

namespace Beky\Platform;

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Beky\Platform\License' ) ) {
	return;
}

class License {

	private string     $slug;
	private string     $opt_key;
	private string     $opt_token;
	private string     $opt_state;
	private Api_Client $api;
	private Logger     $logger;

	public function __construct( string $slug, Api_Client $api, Logger $logger ) {
		$this->slug      = $slug;
		$this->api       = $api;
		$this->logger    = $logger;
		$ns              = 'beky_' . str_replace( '-', '_', $slug );
		$this->opt_key   = $ns . '_license_key';
		$this->opt_token = $ns . '_site_token';
		$this->opt_state = $ns . '_license_state';
	}

	public function slug(): string {
		return $this->slug;
	}

	public function key(): string {
		return (string) Multisite::get_option( $this->opt_key, '' );
	}

	public function token(): string {
		return (string) Multisite::get_option( $this->opt_token, '' );
	}

	public function state(): array {
		$default = [
			'status'       => 'not_activated',
			'plan'         => '',
			'seats'        => 0,
			'seats_used'   => 0,
			'sites'        => [],
			'expires_at'   => 0,
			'renewal_at'   => 0,
			'mbg_until'    => 0,
			// Licenses issued by Orthoplex directly (demos / client quotas) can
			// only be released by Orthoplex. Permissive default so a server that
			// does not send the flag behaves exactly as before.
			'custom'           => false,
			'can_self_release' => true,
			'credits'      => [
				'granted'         => 0,
				'used'            => 0,
				'carried_over'    => 0,
				'topup'           => 0,
				'period_end'      => 0,
				// Per-seat figures. null (not 0) means the server has not sent
				// them — an older server, or a state cached before this plugin
				// understood seats. 0 would be indistinguishable from a seat
				// that has genuinely run out.
				'seat_limit'      => null,
				'seat_used'       => null,
				'seat_remaining'  => null,
				'pool_used'       => null,
				'pool_remaining'  => null,
				'allocation_mode' => 'even',
			],
			'features'     => [],
			'last_check'   => 0,
			'last_message' => '',
		];
		$state = Multisite::get_option( $this->opt_state, [] );
		if ( ! is_array( $state ) ) {
			$state = [];
		}
		return array_replace_recursive( $default, $state );
	}

	public function set_state( array $patch ): array {
		$state               = array_replace_recursive( $this->state(), $patch );
		$state['last_check'] = time();
		Multisite::update_option( $this->opt_state, $state );
		return $state;
	}

	public function is_active(): bool {
		return 'active' === $this->state()['status'];
	}

	/**
	 * Effective credit pool (matches central server wallet).
	 */
	public static function credits_pool( array $credits ): int {
		return (int) ( $credits['granted'] ?? 0 )
			+ (int) ( $credits['carried_over'] ?? 0 )
			+ (int) ( $credits['topup'] ?? 0 );
	}

	/**
	 * Remaining credits from cached license state.
	 */
	public function credits_remaining(): int {
		$c = $this->state()['credits'];
		return max( 0, self::credits_pool( $c ) - (int) ( $c['used'] ?? 0 ) );
	}

	/**
	 * Patch local used balance from post-call API hints (body or headers).
	 *
	 * @param array{ok?: bool, data?: array, headers?: array} $resp Api_Client result.
	 */
	public function apply_credits_from_response( array $resp ): void {
		if ( empty( $resp['ok'] ) ) {
			return;
		}

		$remaining = null;
		$data      = is_array( $resp['data'] ?? null ) ? $resp['data'] : [];
		if ( isset( $data['credits_remaining'] ) && is_numeric( $data['credits_remaining'] ) ) {
			$remaining = (int) $data['credits_remaining'];
		}

		$headers = is_array( $resp['headers'] ?? null ) ? $resp['headers'] : [];
		if ( null === $remaining && isset( $headers['X-Credits-Remaining'] ) && is_numeric( $headers['X-Credits-Remaining'] ) ) {
			$remaining = (int) $headers['X-Credits-Remaining'];
		}

		if ( null === $remaining ) {
			return;
		}

		$remaining = max( 0, $remaining );
		$c         = $this->state()['credits'];

		// Prefer an explicit seat limit sent alongside the response — either in
		// the body or the X-Seat-Limit header — over the cached one, so a limit
		// the account owner just changed lands immediately.
		$limit = null;
		if ( isset( $data['seat_limit'] ) && is_numeric( $data['seat_limit'] ) ) {
			$limit = (int) $data['seat_limit'];
		} elseif ( isset( $headers['X-Seat-Limit'] ) && is_numeric( $headers['X-Seat-Limit'] ) ) {
			$limit = (int) $headers['X-Seat-Limit'];
		} elseif ( null !== ( $c['seat_limit'] ?? null ) ) {
			$limit = (int) $c['seat_limit'];
		}

		if ( null !== $limit ) {
			// `credits_remaining` is this seat's remaining, so `used` must be
			// derived from the seat's limit. Deriving it from the licence-wide
			// pool — what this method used to do — would overstate usage badly
			// on any licence with more than one seat.
			$seat_used = max( 0, $limit - $remaining );
			$this->set_state( [
				'credits' => [
					'seat_limit'     => $limit,
					'seat_used'      => $seat_used,
					'seat_remaining' => $remaining,
					// Kept coherent for views and older code paths that still
					// read the flat `used`.
					'used'           => $seat_used,
				],
			] );
			return;
		}

		$pool = self::credits_pool( $c );
		$used = max( 0, $pool - $remaining );
		$this->set_state( [
			'credits' => [
				'used' => $used,
			],
		] );
	}

	/** This seat's cap, or null when the server has not reported one. */
	public function seat_limit(): ?int {
		$c = $this->state()['credits'];
		return null === ( $c['seat_limit'] ?? null ) ? null : (int) $c['seat_limit'];
	}

	/**
	 * Credits this seat can still spend. Falls back to the licence-wide
	 * remaining when the server has not sent seat figures.
	 */
	public function seat_remaining(): int {
		$c = $this->state()['credits'];
		if ( null === ( $c['seat_limit'] ?? null ) ) {
			return $this->credits_remaining();
		}
		if ( null !== ( $c['seat_remaining'] ?? null ) ) {
			return max( 0, (int) $c['seat_remaining'] );
		}
		return max( 0, (int) $c['seat_limit'] - (int) ( $c['seat_used'] ?? 0 ) );
	}

	public function activate( string $license_key, string $plugin_version ): array {
		$license_key = $this->normalize_key( $license_key );
		if ( '' === $license_key ) {
			return $this->fail( 'license_invalid', __( 'Please enter a license key.', 'beky-cache-pilot' ) );
		}

		$resp = $this->api->post( 'license/activate', [
			'license_key'    => $license_key,
			'plugin_slug'    => $this->slug,
			'site_url'       => Multisite::home_url(),
			'site_id'        => Platform::site_id(),
			'wp_version'     => get_bloginfo( 'version' ),
			'plugin_version' => $plugin_version,
		] );

		if ( ! $resp['ok'] ) {
			$this->set_state( [
				'status'       => $this->map_error_to_status( $resp['error']['code'] ?? '' ),
				'last_message' => $resp['error']['message'] ?? '',
			] );
			return $resp;
		}

		Multisite::update_option( $this->opt_key, $license_key );
		Multisite::update_option( $this->opt_token, (string) ( $resp['data']['site_token'] ?? '' ) );
		$this->absorb_data( $resp['data'] );
		$this->logger->info( 'license activated', [ 'slug' => $this->slug, 'plan' => $resp['data']['plan'] ?? '' ] );

		return $resp;
	}

	public function deactivate(): array {
		$token = $this->token();
		if ( '' === $token ) {
			$this->reset();
			return [ 'ok' => true, 'data' => [ 'released' => true ] ];
		}
		$resp = $this->api->post( 'license/deactivate', [], $token );
		$this->reset();
		return $resp;
	}

	/**
	 * Full license release — terminal state on the server side.
	 *
	 * Calls `POST license/release` with the site_token; on success the
	 * server flips the license row to `status='released'` and deletes
	 * every bound site (so the seat counter resets to zero and any
	 * cached site_token at the edge is no longer matchable). Local
	 * options are then wiped so this WP install stops sending the
	 * (now-invalid) token on the next heartbeat.
	 *
	 * REST capability is enforced server-side in class-rest.php
	 * (`manage_options`); this method does not re-check.
	 */
	public function release(): array {
		if ( ! $this->can_self_release() ) {
			return $this->fail(
				'release_not_allowed',
				__( 'This license was issued by Orthoplex and can only be released by Orthoplex. Please contact your Orthoplex representative.', 'beky-cache-pilot' )
			);
		}
		$token = $this->token();
		if ( '' === $token ) {
			// No active session to invalidate server-side. Still leave a
			// local "released" record so the admin sees what this site
			// consumed and can remove the entry afterwards.
			$this->mark_released( $this->state() );
			return [ 'ok' => true, 'data' => [ 'released' => true ] ];
		}
		$resp = $this->api->post( 'license/release', [], $token );
		if ( empty( $resp['ok'] ) && 'license_released' === ( $resp['error']['code'] ?? '' ) ) {
			// Already released on the server (e.g. by a super admin), so there
			// is nothing left to invalidate — just reflect it locally.
			$this->sync_server_release( $resp );
			return [ 'ok' => true, 'data' => [ 'released' => true ] ];
		}
		if ( ! empty( $resp['ok'] ) ) {
			// The server has moved the license to `released`. Drop the
			// credentials but keep a read-only record (plan + credits used)
			// so the admin can review usage on the Licenses tab and then
			// remove it via forget(), which returns the card to its
			// activate state so a new license key can be entered.
			$this->mark_released( $this->state() );
		}
		return $resp;
	}

	/**
	 * Whether this site's admin may release the license. False for licenses
	 * Orthoplex issued directly; the server enforces the same rule, this lets the
	 * UI hide the button and avoids a pointless round trip.
	 */
	public function can_self_release(): bool {
		return false !== ( $this->state()['can_self_release'] ?? true );
	}

	/**
	 * Drop the license credentials but retain a read-only `released`
	 * record (plan + credits used) for the admin to review. The raw key
	 * and site_token are deleted; only the usage snapshot survives.
	 *
	 * @param array  $prev    The license state captured before release.
	 * @param string $message Note stored with the record; defaults to the site-admin wording.
	 */
	private function mark_released( array $prev, string $message = '' ): void {
		Multisite::delete_option( $this->opt_key );
		Multisite::delete_option( $this->opt_token );
		Multisite::update_option( $this->opt_state, [
			'status'       => 'released',
			'plan'         => (string) ( $prev['plan'] ?? '' ),
			'credits'      => is_array( $prev['credits'] ?? null ) ? $prev['credits'] : [],
			'last_message' => '' !== $message ? $message : __( 'License released by site administrator.', 'beky-cache-pilot' ),
		] );
	}

	/**
	 * Local-only removal of a released (or otherwise dead) license record.
	 *
	 * No server call — the seat was already freed by release(). This wipes
	 * the retained usage snapshot and returns the card to `not_activated`
	 * so a fresh license key can be entered without any block.
	 */
	public function forget(): array {
		$this->reset();
		return [ 'ok' => true, 'data' => [ 'removed' => true ] ];
	}

	public function validate(): array {
		$token = $this->token();
		if ( '' === $token ) {
			return $this->fail( 'token_invalid', __( 'Not activated.', 'beky-cache-pilot' ) );
		}
		$resp = $this->api->post( 'license/validate', [], $token );
		if ( $resp['ok'] ) {
			$this->absorb_data( $resp['data'] );
		} elseif ( $this->sync_server_rejection( $resp ) ) {
			// License row was removed or released on the server (admin action);
			// the credentials have just been dropped locally. Nothing else to do.
			return $resp;
		} elseif ( 'token_expired' === ( $resp['error']['code'] ?? '' ) ) {
			$this->set_state( [ 'status' => 'expired' ] );
		}
		return $resp;
	}

	public function heartbeat( ?string $plugin_version = null ): array {
		$token = $this->token();
		if ( '' === $token ) {
			return $this->fail( 'token_invalid', __( 'Not activated.', 'beky-cache-pilot' ) );
		}
		$resp = $this->api->post( 'license/heartbeat', [
			'wp_version'     => get_bloginfo( 'version' ),
			'plugin_version' => $plugin_version,
		], $token );

		if ( $resp['ok'] ) {
			if ( ! empty( $resp['data']['site_token'] ) ) {
				Multisite::update_option( $this->opt_token, (string) $resp['data']['site_token'] );
			}
			$this->absorb_data( $resp['data'] );
		} else {
			$this->sync_server_rejection( $resp );
		}
		return $resp;
	}

	/**
	 * Reconcile local state with a server rejection of this license's token.
	 *
	 * Used by heartbeat() and validate() so an admin action on the server
	 * (deleting or releasing the license) reaches this site on its next check
	 * rather than leaving the card showing "Active". A release is also picked up
	 * from any other token-authed call via Credits_Sync::on_api_error().
	 *
	 * @param array $resp Api_Client result for a token-authed call.
	 * @return bool True if the local license record was changed to match the server.
	 */
	private function sync_server_rejection( array $resp ): bool {
		return $this->maybe_release_deleted( $resp ) || $this->sync_server_release( $resp );
	}

	/**
	 * A super admin released the license on the server (status `released`, every
	 * bound site deleted), so pluginGuard now answers 402 `license_released` to
	 * this site's token. Drop the credentials and keep the read-only usage
	 * record, exactly as a self-service release does, so the admin sees the
	 * state and can remove it to enter a new key.
	 *
	 * @param array $resp Api_Client result for a token-authed call.
	 * @return bool True when the server reported the license as released.
	 */
	public function sync_server_release( array $resp ): bool {
		if ( ! empty( $resp['ok'] ) || 'license_released' !== ( $resp['error']['code'] ?? '' ) ) {
			return false;
		}
		$state = $this->state();
		if ( 'released' !== $state['status'] ) {
			$this->mark_released( $state, __( 'This license was released by Orthoplex.', 'beky-cache-pilot' ) );
			$this->logger->warn( 'license released on server: local record marked released', [ 'slug' => $this->slug ] );
		}
		return true;
	}

	/**
	 * Auto-release when the license no longer exists on the server.
	 *
	 * When an administrator deletes a license row from the central
	 * database, the site_token this install still holds references a
	 * license id that the server's pluginGuard can no longer find, so every
	 * token-authed call (heartbeat / validate) comes back with
	 * `license_invalid` ("License not found"). Left unhandled, the feature
	 * plugin keeps its cached `active` state and keeps sending the dead
	 * token on every heartbeat — an "active but unbacked" limbo that
	 * conflicts with a fresh activation (the same key/site cannot be
	 * re-bound while stale credentials linger).
	 *
	 * There is nothing to release server-side (the row is already gone), so
	 * we release locally: wipe the stored key + site_token and return the
	 * card to `not_activated` so the admin can enter a new key cleanly and
	 * no plugin keeps using the removed license.
	 *
	 * @param array $resp Api_Client result for a token-authed call.
	 * @return bool True if the license was auto-released.
	 */
	private function maybe_release_deleted( array $resp ): bool {
		if ( ! empty( $resp['ok'] ) ) {
			return false;
		}
		if ( 'license_invalid' !== ( $resp['error']['code'] ?? '' ) ) {
			return false;
		}
		Multisite::delete_option( $this->opt_key );
		Multisite::delete_option( $this->opt_token );
		Multisite::update_option( $this->opt_state, [
			'status'       => 'not_activated',
			'last_message' => __( 'License was removed on the server and has been released from this site automatically.', 'beky-cache-pilot' ),
		] );
		$this->logger->warn( 'license auto-released: deleted on server', [ 'slug' => $this->slug ] );
		return true;
	}

	public function release_other( string $license_key, string $site_id ): array {
		// When the caller doesn't supply the key (the new default: the
		// admin UI no longer keeps the raw key client-side), fall back
		// to the server-side stored value. This is the only place the
		// raw key briefly enters memory inside a WP request — it's not
		// returned to the browser or logged.
		$key = $license_key !== '' ? $license_key : $this->key();
		return $this->api->post( 'license/release-other', [
			'license_key'     => $this->normalize_key( $key ),
			'plugin_slug'     => $this->slug,
			'release_site_id' => $site_id,
		] );
	}

	public function reset(): void {
		Multisite::delete_option( $this->opt_key );
		Multisite::delete_option( $this->opt_token );
		Multisite::update_option( $this->opt_state, [ 'status' => 'not_activated' ] );
	}

	private function absorb_data( array $data ): void {
		$state = [
			'status'     => isset( $data['status'] ) ? (string) $data['status'] : 'active',
			'plan'       => (string) ( $data['plan'] ?? '' ),
			'seats'      => (int) ( $data['seats'] ?? 0 ),
			'seats_used' => (int) ( $data['seats_used'] ?? 0 ),
			'sites'      => is_array( $data['sites'] ?? null ) ? $data['sites'] : [],
			'expires_at' => (int) ( $data['expires_at'] ?? 0 ),
			'renewal_at' => (int) ( $data['renewal_at'] ?? 0 ),
			'mbg_until'  => (int) ( $data['mbg_until'] ?? 0 ),
			'features'   => is_array( $data['features'] ?? null ) ? $data['features'] : [],
			'custom'           => ! empty( $data['custom'] ),
			'can_self_release' => array_key_exists( 'can_self_release', $data ) ? (bool) $data['can_self_release'] : true,
		];
		if ( isset( $data['credits'] ) && is_array( $data['credits'] ) ) {
			$c = $data['credits'];

			$state['credits'] = [
				'granted'      => (int) ( $c['granted'] ?? 0 ),
				'used'         => (int) ( $c['used'] ?? 0 ),
				'carried_over' => (int) ( $c['carried_over'] ?? 0 ),
				'topup'        => (int) ( $c['topup'] ?? 0 ),
				'period_end'   => (int) ( $c['period_end'] ?? 0 ),
			];

			// Per-seat block. `isset()` rather than `?? 0` on purpose: a server
			// that does not send these is a different situation from a seat
			// that has 0 credits left, and the views need to tell them apart.
			$state['credits']['seat_limit']      = isset( $c['seat_limit'] )     ? (int) $c['seat_limit']     : null;
			$state['credits']['seat_used']       = isset( $c['seat_used'] )      ? (int) $c['seat_used']      : null;
			$state['credits']['seat_remaining']  = isset( $c['seat_remaining'] ) ? (int) $c['seat_remaining'] : null;
			$state['credits']['pool_used']       = isset( $c['pool_used'] )      ? (int) $c['pool_used']      : null;
			$state['credits']['pool_remaining']  = isset( $c['pool_remaining'] ) ? (int) $c['pool_remaining'] : null;
			$state['credits']['allocation_mode'] = (string) ( $c['allocation_mode'] ?? 'even' );
		}
		$this->set_state( $state );
	}

	private function map_error_to_status( string $code ): string {
		switch ( $code ) {
			case 'license_expired':         return 'expired';
			case 'license_cancelled':       return 'cancelled';
			case 'license_paused':          return 'paused';
			// Sent by the server when a super-admin has released the
			// license (see server/src/routes/admin-licenses.ts and the
			// `released` arm in plugin-guard.ts). Render as its own
			// state so the UI can distinguish operator-driven
			// invalidation from a billing failure.
			case 'license_released':        return 'released';
			case 'license_seats_exhausted': return 'seats_exhausted';
			case 'license_bound_elsewhere': return 'bound_elsewhere';
			case 'token_expired':           return 'expired';
			case 'license_invalid':         return 'not_activated';
			default:                        return 'unknown';
		}
	}

	private function normalize_key( string $key ): string {
		return strtoupper( preg_replace( '/[^A-Za-z0-9\-]/', '', trim( $key ) ) );
	}

	/**
	 * Mask a license key for display. Keeps the first 3 characters and
	 * replaces every other alphanumeric with `x`; separators like `-` are
	 * preserved so the key shape stays readable. The full key remains
	 * intact in storage and on the wire — this is a display-only helper
	 * so keys behave like passwords in the UI.
	 *
	 * Example: "OAB-1234-5678-ABCD" → "OAB-xxxx-xxxx-xxxx"
	 */
	public static function mask_key( string $key ): string {
		if ( '' === $key || strlen( $key ) < 3 ) {
			return '***';
		}
		$head = substr( $key, 0, 3 );
		$tail = preg_replace( '/[A-Za-z0-9]/', 'x', substr( $key, 3 ) );
		return $head . $tail;
	}

	private function fail( string $code, string $message ): array {
		return [ 'ok' => false, 'error' => [ 'code' => $code, 'message' => $message ] ];
	}
}
