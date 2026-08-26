<?php
/**
 * WP-CLI commands for the Beky platform.
 *
 *   wp beky status
 *   wp beky license activate KEY [--plugin=ai-blog]
 *
 * @package Beky_Platform
 */

namespace Beky\Platform;

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Beky\Platform\CLI' ) ) {
	return;
}

if ( ! defined( 'WP_CLI' ) || ! \WP_CLI ) {
	return;
}

class CLI {

	/**
	 * Show platform + per-plugin status.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format. accepts: table, csv, json, yaml. default: table
	 *
	 * @when after_wp_load
	 */
	public function status( $args, $assoc ): void {
		$platform = Platform::instance();
		$features = $platform->registry->all();
		if ( empty( $features ) ) {
			\WP_CLI::warning( 'No Beky feature plugins are registered.' );
			return;
		}

		$rows = [];
		foreach ( $features as $f ) {
			$license = $platform->registry->service( $f->slug, 'license' );
			$state   = $license instanceof License ? $license->state() : [];
			$credits = $platform->registry->service( $f->slug, 'credits' );
			$summary = $credits instanceof Credits ? $credits->summary() : [];
			$rows[]  = [
				'plugin'    => $f->slug,
				'version'   => $f->version,
				'status'    => $state['status']     ?? 'unknown',
				'plan'      => $state['plan']       ?? '',
				'seats'     => sprintf( '%d / %d', (int) ( $state['seats_used'] ?? 0 ), (int) ( $state['seats'] ?? 0 ) ),
				'credits'   => isset( $summary['remaining'] ) ? number_format( $summary['remaining'] ) : '0',
			];
		}

		$format = $assoc['format'] ?? 'table';
		\WP_CLI\Utils\format_items( $format, $rows, [ 'plugin', 'version', 'status', 'plan', 'seats', 'credits' ] );
	}

	/**
	 * License management.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : One of: activate, deactivate, heartbeat, validate
	 *
	 * [<key>]
	 * : License key (only for `activate`).
	 *
	 * [--plugin=<slug>]
	 * : Feature plugin slug. default: ai-blog
	 *
	 * ## EXAMPLES
	 *
	 *     wp beky license activate OAB-AAAA-BBBB-CCCC --plugin=ai-blog
	 *     wp beky license heartbeat
	 *     wp beky license deactivate
	 *
	 * @when after_wp_load
	 */
	public function license( $args, $assoc ): void {
		$action = $args[0] ?? '';
		$slug   = $assoc['plugin'] ?? 'ai-blog';
		$svc = Platform::instance()->registry->service( $slug, 'license' );
		if ( ! $svc instanceof License ) {
			\WP_CLI::error( "No license service registered for plugin '$slug'." );
			return;
		}

		switch ( $action ) {
			case 'activate':
				$key = $args[1] ?? '';
				if ( ! $key ) { \WP_CLI::error( 'License key required.' ); return; }
				$feature = Platform::instance()->registry->get( $slug );
				$resp = $svc->activate( $key, $feature ? $feature->version : '0.0.0' );
				$this->report( $resp );
				break;
			case 'deactivate':
				$resp = $svc->deactivate();
				$this->report( $resp );
				break;
			case 'heartbeat':
				$feature = Platform::instance()->registry->get( $slug );
				$resp = $svc->heartbeat( $feature ? $feature->version : null );
				$this->report( $resp );
				break;
			case 'validate':
				$resp = $svc->validate();
				$this->report( $resp );
				break;
			default:
				\WP_CLI::error( "Unknown action: $action. Use activate | deactivate | heartbeat | validate." );
		}
	}

	private function report( array $resp ): void {
		if ( ! empty( $resp['ok'] ) ) {
			\WP_CLI::success( 'OK' );
			\WP_CLI::log( wp_json_encode( $resp['data'] ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
			return;
		}
		$err = $resp['error'] ?? [ 'code' => 'unknown', 'message' => 'Unknown error' ];
		\WP_CLI::error( sprintf( '[%s] %s', $err['code'] ?? 'error', $err['message'] ?? '' ) );
	}
}

\WP_CLI::add_command( 'beky', CLI::class );
