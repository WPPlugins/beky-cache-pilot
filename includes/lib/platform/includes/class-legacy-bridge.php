<?php
/**
 * One-time migration from pre-Beky platform storage keys (no public API).
 *
 * @package Beky_Platform
 */

namespace Beky\Platform;

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Beky\Platform\Legacy_Bridge' ) ) {
	return;
}

/**
 * Internal upgrade helpers for reading pre-rebrand storage keys.
 */
final class Legacy_Bridge {

	/** Option/transient prefix used before the Beky rebrand. */
	private const LEGACY_PREFIX = 'orthoplex_';

	/** Admin page slug used before the Beky rebrand. */
	private const LEGACY_ADMIN_SLUG = 'orthoplex';

	private static function legacy_option_prefix(): string {
		return self::LEGACY_PREFIX;
	}

	private static function legacy_admin_slug(): string {
		return self::LEGACY_ADMIN_SLUG;
	}

	private static function legacy_post_meta_prefix(): string {
		return '_' . self::legacy_option_prefix();
	}

	public static function legacy_option_key_for_beky( string $beky_key ): string {
		if ( 0 !== strpos( $beky_key, 'beky_' ) ) {
			return $beky_key;
		}

		return self::legacy_option_prefix() . substr( $beky_key, 5 );
	}

	public static function beky_option_key_from_legacy( string $legacy_key ): string {
		$prefix = self::legacy_option_prefix();
		if ( 0 === strpos( $legacy_key, $prefix ) ) {
			return 'beky_' . substr( $legacy_key, strlen( $prefix ) );
		}

		return $legacy_key;
	}

	public static function migrate_storage(): void {
		global $wpdb;

		$like = $wpdb->esc_like( self::legacy_option_prefix() ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time bulk prefix scan; no core API for LIKE option migration.
		$site_keys = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
				$like
			)
		);

		foreach ( (array) $site_keys as $legacy_key ) {
			$new_key = self::beky_option_key_from_legacy( (string) $legacy_key );
			if ( $new_key === $legacy_key ) {
				continue;
			}
			$sentinel = new \stdClass();
			if ( $sentinel === get_option( $new_key, $sentinel ) ) {
				$val = get_option( $legacy_key );
				if ( false !== $val ) {
					update_option( $new_key, $val, false );
				}
			}
		}

		if ( is_multisite() ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time bulk prefix scan; no core API for LIKE sitemeta migration.
			$network_keys = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s",
					$like
				)
			);
			foreach ( (array) $network_keys as $legacy_key ) {
				$new_key = self::beky_option_key_from_legacy( (string) $legacy_key );
				if ( $new_key === $legacy_key ) {
					continue;
				}
				$sentinel = new \stdClass();
				if ( $sentinel === get_site_option( $new_key, $sentinel ) ) {
					$val = get_site_option( $legacy_key );
					if ( false !== $val ) {
						update_site_option( $new_key, $val );
					}
				}
			}
		}

		self::migrate_post_meta();
	}

	private static function migrate_post_meta(): void {
		global $wpdb;

		$meta_prefix = $wpdb->esc_like( self::legacy_post_meta_prefix() ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time bulk prefix scan; no core API for LIKE postmeta migration.
		$rows        = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
				$meta_prefix
			),
			ARRAY_A
		);

		$legacy_meta_prefix = self::legacy_post_meta_prefix();
		foreach ( (array) $rows as $row ) {
			$legacy_key = (string) ( $row['meta_key'] ?? '' );
			if ( 0 !== strpos( $legacy_key, $legacy_meta_prefix ) ) {
				continue;
			}
			$new_key = '_beky_' . substr( $legacy_key, strlen( $legacy_meta_prefix ) );
			$post_id = (int) ( $row['post_id'] ?? 0 );
			if ( $post_id <= 0 || '' === get_post_meta( $post_id, $new_key, true ) ) {
				update_post_meta( $post_id, $new_key, $row['meta_value'] ?? '' );
			}
		}
	}

	public static function purge_legacy_schedules_and_transients(): void {
		$prefix = self::legacy_option_prefix();
		wp_clear_scheduled_hook( $prefix . 'platform_license_check' );
		delete_transient( $prefix . 'platform_just_activated' );
	}

	public static function maybe_redirect_legacy_admin_page(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Safe admin GET redirect; read-only routing.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( '' === $page ) {
			return;
		}

		$legacy = self::legacy_admin_slug();
		if ( $legacy !== $page && 0 !== strpos( $page, $legacy . '-' ) ) {
			return;
		}

		$new_page     = 'beky' . substr( $page, strlen( $legacy ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$args         = array_map( 'wp_unslash', $_GET );
		$args['page'] = $new_page;

		wp_safe_redirect( add_query_arg( array_map( 'sanitize_text_field', $args ), admin_url( 'admin.php' ) ), 301 );
		exit;
	}

	/** @return string[] */
	public static function legacy_option_names_for_uninstall(): array {
		global $wpdb;

		$like = $wpdb->esc_like( self::legacy_option_prefix() ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup; bulk prefix lookup only.
		$keys = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
				$like
			)
		);

		return array_map( 'strval', (array) $keys );
	}
}
