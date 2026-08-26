<?php
/**
 * Per-feature-plugin license lifecycle.
 *
 * Each registered feature plugin owns its own License instance keyed by
 * slug. Activation tells the central server which plugin we're activating
 * for; the issued site_token's `pid`/`pslug` claim binds it to that plugin.
 *
 * Status values: not_activated | active | expired | cancelled | past_due |
 *                seats_exhausted | bound_elsewhere | unknown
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
		return (string) Multisite::get_migrated_option( $this->opt_key, '' );
	}

	public function token(): string {
		return (string) Multisite::get_migrated_option( $this->opt_token, '' );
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
			'credits'      => [
				'granted'      => 0,
				'used'         => 0,
				'carried_over' => 0,
				'topup'        => 0,
				'period_end'   => 0,
			],
			'features'     => [],
			'last_check'   => 0,
			'last_message' => '',
		];
		$state = Multisite::get_migrated_option( $this->opt_state, [] );
		if ( ! is_array( $state ) ) {
			$state = [];
		}
		return array_replace_recursive( $default, $state );
	}

	public function set_state( array $patch ): array {
		$state               = array_replace_recursive( $this->state(), $patch );
		$state['last_check'] = time();
		Multisite::update_migrated_option( $this->opt_state, $state );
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

		$c    = $this->state()['credits'];
		$pool = self::credits_pool( $c );
		$used = max( 0, $pool - max( 0, $remaining ) );
		$this->set_state( [
			'credits' => [
				'used' => $used,
			],
		] );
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

		Multisite::update_migrated_option( $this->opt_key, $license_key );
		Multisite::update_migrated_option( $this->opt_token, (string) ( $resp['data']['site_token'] ?? '' ) );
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
		$token = $this->token();
		if ( '' === $token ) {
			// No active session — nothing to invalidate server-side. Treat
			// as a local-only reset so the UI returns to its activate state.
			$this->reset();
			return [ 'ok' => true, 'data' => [ 'released' => true ] ];
		}
		$resp = $this->api->post( 'license/release', [], $token );
		if ( ! empty( $resp['ok'] ) ) {
			// Wipe local state. The server has already moved the license
			// to `released`; reactivating would require a new license key
			// issued by operations.
			$this->reset();
			Multisite::update_migrated_option( $this->opt_state, [
				'status'       => 'released',
				'last_message' => __( 'License released by site administrator.', 'beky-cache-pilot' ),
			] );
		}
		return $resp;
	}

	public function validate(): array {
		$token = $this->token();
		if ( '' === $token ) {
			return $this->fail( 'token_invalid', __( 'Not activated.', 'beky-cache-pilot' ) );
		}
		$resp = $this->api->post( 'license/validate', [], $token );
		if ( $resp['ok'] ) {
			$this->absorb_data( $resp['data'] );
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
				Multisite::update_migrated_option( $this->opt_token, (string) $resp['data']['site_token'] );
			}
			$this->absorb_data( $resp['data'] );
		}
		return $resp;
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
		Multisite::update_migrated_option( $this->opt_state, [ 'status' => 'not_activated' ] );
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
		];
		if ( isset( $data['credits'] ) && is_array( $data['credits'] ) ) {
			$state['credits'] = [
				'granted'      => (int) ( $data['credits']['granted'] ?? 0 ),
				'used'         => (int) ( $data['credits']['used'] ?? 0 ),
				'carried_over' => (int) ( $data['credits']['carried_over'] ?? 0 ),
				'topup'        => (int) ( $data['credits']['topup'] ?? 0 ),
				'period_end'   => (int) ( $data['credits']['period_end'] ?? 0 ),
			];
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
