<?php
/**
 * Per-plugin settings store. Each registered feature plugin owns one
 * Settings instance; defaults come from the feature plugin's
 * settings_schema and are merged + sanitized generically.
 *
 * Sanitization is shallow + structural — feature plugins can hook
 * `BEKY_PLATFORM_sanitize_settings` (slug-scoped) to enforce
 * field-specific validation.
 *
 * @package Beky_Platform
 */

namespace Beky\Platform;

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Beky\Platform\Settings' ) ) {
	return;
}

class Settings {

	private string $slug;
	private array  $defaults;
	private string $option_key;

	public function __construct( string $slug, array $defaults = [] ) {
		$this->slug       = $slug;
		$this->defaults   = array_merge( [
			'version'    => 1,
			'updated_at' => 0,
		], $defaults );
		$this->option_key = 'beky_' . str_replace( '-', '_', $slug ) . '_settings';
	}

	public function slug(): string {
		return $this->slug;
	}

	public function defaults(): array {
		return $this->defaults;
	}

	public function get(): array {
		$saved = Multisite::get_migrated_option( $this->option_key, [] );
		if ( ! is_array( $saved ) ) {
			$saved = [];
		}
		return $this->merge( $this->defaults, $saved );
	}

	public function save( array $input ): array {
		$current   = $this->get();
		$merged    = $this->merge( $current, $input );
		$sanitized = $this->sanitize( $merged );

		$sanitized['version']    = (int) $current['version'] + 1;
		$sanitized['updated_at'] = time();

		Multisite::update_migrated_option( $this->option_key, $sanitized );

		do_action( 'beky_platform_settings_saved', $this->slug, $sanitized, $current );
		return $sanitized;
	}

	public function install_defaults(): void {
		$sentinel = new \stdClass();
		if ( $sentinel === Multisite::get_migrated_option( $this->option_key, $sentinel ) ) {
			Multisite::update_migrated_option( $this->option_key, $this->defaults );
		}
	}

	private function merge( array $base, array $override ): array {
		foreach ( $override as $key => $value ) {
			if ( is_array( $value ) && isset( $base[ $key ] ) && is_array( $base[ $key ] ) ) {
				$base[ $key ] = $this->merge( $base[ $key ], $value );
			} else {
				$base[ $key ] = $value;
			}
		}
		return $base;
	}

	private function sanitize( array $data ): array {
		$cleaned = $this->sanitize_recursive( $data );
		return apply_filters( 'beky_platform_sanitize_settings_' . $this->slug, $cleaned, $data );
	}

	private function sanitize_recursive( $value ) {
		if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
			return $value;
		}
		if ( is_array( $value ) ) {
			return array_map( [ $this, 'sanitize_recursive' ], $value );
		}
		if ( is_string( $value ) ) {
			$trim = trim( $value );
			if ( '' !== $trim && false !== filter_var( $trim, FILTER_VALIDATE_URL ) ) {
				return esc_url_raw( $trim );
			}
			return sanitize_text_field( $value );
		}
		return null;
	}
}
