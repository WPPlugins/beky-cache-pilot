<?php
/**
 * First-run onboarding card on the Dashboard. Renders a checklist that
 * highlights the next thing the admin needs to do (install/activate/etc.)
 * and disappears once everything is wired up.
 *
 * @package Beky_Platform
 */

namespace Beky\Platform;

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Beky\Platform\Onboarding' ) ) {
	return;
}

class Onboarding {

	/** Compute the checklist for the current state. */
	public static function steps( Platform $platform ): array {
		$features = $platform->registry->all();

		$steps = [
			[
				'key'   => 'plugins_installed',
				'label' => __( 'Install a Beky plugin', 'beky-cache-pilot' ),
				'done'  => count( $features ) > 0,
				'href'  => admin_url( 'plugin-install.php?s=beky&tab=search' ),
			],
		];

		if ( $platform->licenses_ui_visible() ) {
			$steps[] = [
				'key'   => 'license_active',
				'label' => __( 'Activate your license', 'beky-cache-pilot' ),
				'done'  => self::has_active_license( $platform ),
				'href'  => Admin::section_url( 'licenses' ),
			];
		}

		$steps[] = [
			'key'   => 'start_using',
			'label' => __( 'Start using your plugins', 'beky-cache-pilot' ),
			'done'  => self::has_started_using( $platform ),
			'href'  => self::start_using_url( $platform ),
		];

		return $steps;
	}

	private static function has_active_license( Platform $platform ): bool {
		foreach ( $platform->licensed_features() as $f ) {
			$license = $platform->registry->service( $f->slug, 'license' );
			if ( $license instanceof License && $license->is_active() ) {
				return true;
			}
		}
		return false;
	}

	/** Link to the first ready plugin section. */
	private static function start_using_url( Platform $platform ): string {
		$features = $platform->registry->all();
		if ( ! $features ) {
			return $platform->licenses_ui_visible()
				? Admin::section_url( 'licenses' )
				: Admin::section_url( 'dashboard' );
		}

		foreach ( $features as $f ) {
			if ( ! $platform->feature_is_ready( $f ) ) {
				continue;
			}
			$first = $f->section_keys()[0] ?? '';
			if ( $first ) {
				return Admin::section_url_feature( $f->slug, $first );
			}
		}

		$first_feature = $features[ array_key_first( $features ) ];
		$first_section = $first_feature->section_keys()[0] ?? '';
		if ( $first_section ) {
			return Admin::section_url_feature( $first_feature->slug, $first_section );
		}

		return $platform->licenses_ui_visible()
			? Admin::section_url( 'licenses' )
			: Admin::section_url( 'dashboard' );
	}

	/** True once any installed plugin shows signs of real use. */
	private static function has_started_using( Platform $platform ): bool {
		$started = apply_filters( 'beky_onboarding_has_started', false, $platform );
		if ( $started ) {
			return true;
		}

		foreach ( $platform->registry->all() as $f ) {
			$settings = $platform->registry->service( $f->slug, 'settings' );
			if ( $settings instanceof Settings ) {
				$state = $settings->get();
				if ( ( $state['version'] ?? 0 ) > 1 ) {
					return true;
				}
			}

			if ( $f->requires_license ) {
				$credits = $platform->registry->service( $f->slug, 'credits' );
				if ( $credits instanceof Credits && ( $credits->summary()['used'] ?? 0 ) > 0 ) {
					return true;
				}
			}
		}

		return self::has_ai_blog_titles();
	}

	/** AI Blog–specific fallback when no generic usage signal exists yet. */
	private static function has_ai_blog_titles(): bool {
		if ( ! class_exists( '\\Beky\\AI_Blog\\Pipeline' ) ) {
			return false;
		}
		$counts = \Beky\AI_Blog\Pipeline::count_titles_by_status();
		return ( $counts['all'] ?? 0 ) > 0;
	}

	public static function is_complete( Platform $platform ): bool {
		foreach ( self::steps( $platform ) as $step ) {
			if ( ! $step['done'] ) {
				return false;
			}
		}
		return true;
	}

	public static function dismiss(): void {
		Multisite::update_migrated_option( 'beky_onboarding_dismissed', 1 );
	}

	public static function is_dismissed(): bool {
		return (bool) Multisite::get_migrated_option( 'beky_onboarding_dismissed', 0 );
	}
}
