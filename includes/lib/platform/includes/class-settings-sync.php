<?php
/**
 * Per-feature debounced settings sync to the central server.
 *
 * @package Beky_Platform
 */

namespace Beky\Platform;

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Beky\Platform\Settings_Sync' ) ) {
	return;
}

class Settings_Sync {

	private string     $slug;
	private string     $hook;
	private Settings   $settings;
	private Api_Client $api;
	private License    $license;
	private Logger     $logger;

	public function __construct( string $slug, Settings $settings, Api_Client $api, License $license, Logger $logger ) {
		$this->slug     = $slug;
		$this->hook     = 'beky_' . str_replace( '-', '_', $slug ) . '_settings_push';
		$this->settings = $settings;
		$this->api      = $api;
		$this->license  = $license;
		$this->logger   = $logger;
	}

	public function register(): void {
		add_action( 'beky_platform_settings_saved', [ $this, 'maybe_queue_push' ], 10, 3 );
		add_action( $this->hook, [ $this, 'push' ] );
	}

	public function maybe_queue_push( string $slug, array $sanitized, array $previous ): void {
		if ( $slug !== $this->slug ) {
			return;
		}
		if ( wp_next_scheduled( $this->hook ) ) {
			return;
		}
		wp_schedule_single_event( time() + 5, $this->hook );
	}

	public function push(): array {
		if ( ! $this->license->is_active() ) {
			return [ 'ok' => false, 'error' => [ 'code' => 'license_inactive' ] ];
		}
		$payload = $this->settings->get();
		$resp    = $this->api->post( 'plugins/' . rawurlencode( $this->slug ) . '/settings/sync', [
			'version'    => (int) $payload['version'],
			'updated_at' => (int) $payload['updated_at'],
			'settings'   => $payload,
		], $this->license->token() );
		if ( ! $resp['ok'] ) {
			$this->logger->warn( 'settings push failed', [ 'slug' => $this->slug, 'error' => $resp['error'] ?? null ] );
		}
		return $resp;
	}

	public function pull(): array {
		if ( ! $this->license->is_active() ) {
			return [ 'ok' => false, 'error' => [ 'code' => 'license_inactive' ] ];
		}
		$resp = $this->api->get( 'plugins/' . rawurlencode( $this->slug ) . '/settings/sync', [], $this->license->token() );
		if ( ! $resp['ok'] || empty( $resp['data']['settings'] ) ) {
			return $resp;
		}
		$incoming = $resp['data']['settings'];
		$current  = $this->settings->get();
		if ( (int) ( $incoming['version'] ?? 0 ) > (int) $current['version'] ) {
			$this->settings->save( $incoming );
		}
		return $resp;
	}

}
