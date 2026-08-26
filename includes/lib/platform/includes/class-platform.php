<?php
/**
 * Platform DI container — replaces v0's Plugin class.
 *
 * Owns shared singletons and the per-feature service map. Feature plugins
 * call register() on plugins_loaded(10+); the platform creates per-slug
 * License/Settings/Updater/Settings_Sync/Credits services and wires them
 * into the admin shell, REST namespace, and update hooks.
 *
 * @package Beky_Platform
 */

namespace Beky\Platform;

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Beky\Platform\Platform' ) ) {
	return;
}

final class Platform {

	private static ?Platform $instance = null;

	public Logger     $logger;
	public Api_Client $api;
	public Billing    $billing;
	public Media      $media;
	public Registry   $registry;
	public REST       $rest;
	public Admin      $admin;

	private bool $booted = false;

	/** @var array<string, License> Catalogue-only license handles (plugin not installed). */
	private array $catalogue_licenses = [];

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->logger   = new Logger();
		$this->api      = new Api_Client( $this->logger );
		$this->billing  = new Billing( $this->api );
		$this->media    = new Media( $this->logger );
		$this->registry = new Registry();
		$this->rest     = new REST( $this );
		$this->admin    = new Admin( $this );
	}

	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		Legacy_Bridge::migrate_storage();

		// phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- Required for self-hosted Beky plugins outside WordPress.org.
		load_plugin_textdomain(
			'beky-cache-pilot',
			false,
			dirname( BEKY_PLATFORM_BASENAME ) . '/languages'
		);

		$this->rest->register();
		$this->admin->register();
		Credits_Sync::register();

		add_action( 'beky_platform_license_check', [ $this, 'cron_validate_all' ] );

		// Defer feature wiring until plugins_loaded(20) so feature plugins
		// (priority 10) have called register_plugin().
		add_action( 'plugins_loaded', [ $this, 'wire_features' ], 20 );
	}

	/**
	 * Called by Bootstrap::register_plugin() — instantiates the per-slug
	 * services and stores them in the registry.
	 */
	public function register( Feature $feature ): void {
		$settings = new Settings( $feature->slug, $feature->settings_schema );
		$services = [ 'settings' => $settings ];

		if ( $feature->requires_license ) {
			$license       = new License( $feature->slug, $this->api, $this->logger );
			$updater       = new Updater( $feature, $this->api, $license );
			$settings_sync = new Settings_Sync( $feature->slug, $settings, $this->api, $license, $this->logger );
			$credits       = new Credits( $feature->slug, $license );

			$services['license']       = $license;
			$services['updater']       = $updater;
			$services['settings_sync'] = $settings_sync;
			$services['credits']       = $credits;
		}

		$this->registry->add( $feature, $services );
	}

	public function feature_requires_license( Feature $feature ): bool {
		return $feature->requires_license;
	}

	/** @return array<string, Feature> */
	public function licensed_features(): array {
		$out = [];
		foreach ( $this->registry->all() as $slug => $feature ) {
			if ( $feature->requires_license ) {
				$out[ $slug ] = $feature;
			}
		}
		return $out;
	}

	public function licenses_ui_visible(): bool {
		return count( $this->licensed_features() ) > 0;
	}

	public function feature_is_ready( Feature $feature ): bool {
		if ( ! $feature->requires_license ) {
			return true;
		}
		$license = $this->registry->service( $feature->slug, 'license' );
		return $license instanceof License && $license->is_active();
	}

	public function wire_features(): void {
		foreach ( $this->registry->all() as $feature ) {
			if ( $feature->requires_license ) {
				/** @var Updater $updater */
				$updater = $this->registry->service( $feature->slug, 'updater' );
				if ( $updater instanceof Updater ) {
					$updater->register();
				}

				/** @var Settings_Sync $sync */
				$sync = $this->registry->service( $feature->slug, 'settings_sync' );
				if ( $sync instanceof Settings_Sync ) {
					$sync->register();
				}
			}

			// Feature-specific REST registrations.
			if ( $feature->rest_routes ) {
				call_user_func( $feature->rest_routes, $this->rest, $feature );
			}

			// Feature plugin's settings-link.
			if ( $feature->basename ) {
				add_filter( 'plugin_action_links_' . $feature->basename, function ( $links ) use ( $feature ) {
					$url = admin_url( 'admin.php?page=beky&plugin=' . rawurlencode( $feature->slug ) );
					array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'beky-cache-pilot' ) . '</a>' );
					return $links;
				} );
			}
		}
	}

	public function cron_validate_all(): void {
		foreach ( $this->licensed_features() as $feature ) {
			/** @var License $license */
			$license = $this->registry->service( $feature->slug, 'license' );
			if ( ! $license instanceof License ) {
				continue;
			}
			$resp = $license->heartbeat();
			if ( ! $resp['ok'] ) {
				$this->logger->warn( 'heartbeat failed', [ 'slug' => $feature->slug, 'error' => $resp['error'] ?? null ] );
			}
		}
	}

	/**
	 * License handle for a plugin slug — registered feature or catalogue entry.
	 */
	public function license_for( string $slug ): ?License {
		if ( $this->registry->has( $slug ) ) {
			$license = $this->registry->service( $slug, 'license' );
			return $license instanceof License ? $license : null;
		}
		if ( ! $this->is_catalogue_slug( $slug ) ) {
			return null;
		}
		if ( ! isset( $this->catalogue_licenses[ $slug ] ) ) {
			$this->catalogue_licenses[ $slug ] = new License( $slug, $this->api, $this->logger );
		}
		return $this->catalogue_licenses[ $slug ];
	}

	/**
	 * Plugin version for license activation — installed version or 0.0.0.
	 */
	public function plugin_version_for( string $slug ): string {
		$feature = $this->registry->get( $slug );
		return $feature ? $feature->version : '0.0.0';
	}

	/**
	 * Short display name for admin UI (Licenses cards, etc.).
	 * Strips a legacy vendor prefix from catalogue rows.
	 */
	public static function display_plugin_name( string $name ): string {
		foreach ( [ 'Beky ' ] as $prefix ) {
			if ( 0 === strpos( $name, $prefix ) ) {
				return substr( $name, strlen( $prefix ) );
			}
		}
		return $name;
	}

	/**
	 * Every plugin row for the Licenses admin page (catalogue-first).
	 *
	 * @return array<int, array{slug: string, name: string, version: string, installed: bool, tagline: string, marketing_url: string}>
	 */
	public function licenses_page_plugins(): array {
		$out  = [];
		$seen = [];

		foreach ( $this->billing->catalogue() as $entry ) {
			$slug = (string) ( $entry['slug'] ?? '' );
			if ( '' === $slug || 'platform' === $slug ) {
				continue;
			}
			$feature = $this->registry->get( $slug );
			$raw_name = $feature ? $feature->name : (string) ( $entry['name'] ?? $slug );
			$marketing = (string) ( $entry['marketing_url'] ?? $entry['storefront_url'] ?? '' );
			$out[]   = [
				'slug'           => $slug,
				'name'           => self::display_plugin_name( $raw_name ),
				'version'        => $feature ? $feature->version : '',
				'installed'      => (bool) $feature,
				'tagline'        => (string) ( $entry['tagline'] ?? '' ),
				'marketing_url'  => $marketing ?: Admin::pricing_url( $slug ),
			];
			$seen[ $slug ] = true;
		}

		foreach ( $this->registry->all() as $feature ) {
			if ( isset( $seen[ $feature->slug ] ) || 'platform' === $feature->slug ) {
				continue;
			}
			if ( ! $feature->requires_license ) {
				continue;
			}
			$out[] = [
				'slug'          => $feature->slug,
				'name'          => self::display_plugin_name( $feature->name ),
				'version'       => $feature->version,
				'installed'     => true,
				'tagline'       => '',
				'marketing_url' => Admin::pricing_url( $feature->slug ),
			];
		}

		return $out;
	}

	private function is_catalogue_slug( string $slug ): bool {
		foreach ( $this->billing->catalogue() as $entry ) {
			if ( ( $entry['slug'] ?? '' ) === $slug ) {
				return true;
			}
		}
		return false;
	}

	public static function api_base(): string {
		$url = (string) apply_filters( 'beky_platform_api_base', BEKY_PLATFORM_API );
		return untrailingslashit( $url );
	}

	public static function site_id(): string {
		$id = Multisite::get_migrated_option( 'beky_site_id' );
		if ( ! $id ) {
			$id = wp_generate_uuid4();
			Multisite::update_migrated_option( 'beky_site_id', $id );
		}
		return (string) $id;
	}
}
