<?php
/**
 * Platform-wide rolling log (shared across all feature plugins).
 *
 * @package Beky_Platform
 */

namespace Beky\Platform;

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Beky\Platform\Logger' ) ) {
	return;
}

class Logger {

	private const OPTION   = 'beky_log';
	private const MAX_ROWS = 250;

	public function debug( string $message, array $context = [] ): void {
		$this->write( 'debug', $message, $context );
	}

	public function info( string $message, array $context = [] ): void {
		$this->write( 'info', $message, $context );
	}

	public function warn( string $message, array $context = [] ): void {
		$this->write( 'warn', $message, $context );
	}

	public function error( string $message, array $context = [] ): void {
		$this->write( 'error', $message, $context );
	}

	public function all(): array {
		$rows = Multisite::get_migrated_option( self::OPTION, [] );
		return is_array( $rows ) ? $rows : [];
	}

	public function clear(): void {
		Multisite::delete_option( self::OPTION );
		Multisite::delete_option( Legacy_Bridge::legacy_option_key_for_beky( self::OPTION ) );
	}

	private function write( string $level, string $message, array $context ): void {
		$rows   = $this->all();
		$rows[] = [
			'ts'      => time(),
			'level'   => $level,
			'message' => wp_strip_all_tags( $message ),
			'context' => $this->scrub( $context ),
		];
		if ( count( $rows ) > self::MAX_ROWS ) {
			$rows = array_slice( $rows, -self::MAX_ROWS );
		}
		Multisite::update_migrated_option( self::OPTION, $rows );
	}

	private function scrub( array $context ): array {
		$secret_keys = [ 'license_key', 'site_token', 'api_key', 'authorization', 'password', 'secret' ];
		$walker      = static function ( &$value, $key ) use ( $secret_keys ) {
			if ( is_string( $value ) && in_array( strtolower( (string) $key ), $secret_keys, true ) && '' !== $value ) {
				$value = '***';
			}
		};
		array_walk_recursive( $context, $walker );
		return $context;
	}
}
