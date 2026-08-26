<?php
/**
 * Admin shell — top-level Beky menu with platform sections and feature plugins.
 *
 * @package Beky_Platform
 */

namespace Beky\Platform;

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Beky\Platform\Admin' ) ) {
	return;
}

class Admin {

	public const SLUG = 'beky';
	// Platform menu pages require manage_options. Destructive license operations
	// are additionally enforced in the REST layer.
	private const CAP       = 'manage_options';
	private const ADMIN_CAP = 'manage_options';

	/** Platform-built-in sections (account-wide, no plugin slug). */
	public const PLATFORM_SECTIONS = [
		'dashboard' => 'Dashboard',
		'licenses'  => 'Licenses',
		'billing'   => 'Billing',
		'logs'      => 'Logs',
	];

	private Platform $platform;

	public function __construct( Platform $platform ) {
		$this->platform = $platform;
	}

	public function register(): void {
		add_action( 'admin_init', [ $this, 'legacy_slug_redirect' ], 1 );
		add_action( 'admin_menu', [ $this, 'register_menu' ], 9 );
		// Run after every other plugin's admin_menu (default priority 10),
		// so any feature plugin that registered a submenu we missed still
		// gets the divider + section-header treatment.
		add_action( 'admin_menu', [ $this, 'finalize_submenu' ], 99 );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_global' ] );
		add_action( 'admin_head', [ $this, 'print_admin_menu_icon_safety_css' ], 99 );
		add_action( 'admin_notices', [ $this, 'notices' ] );
	}

	/**
	 * 301 redirect pre-Beky admin page slugs to the current `beky*` slugs.
	 */
	public function legacy_slug_redirect(): void {
		Legacy_Bridge::maybe_redirect_legacy_admin_page();
	}

	public function register_menu(): void {
		add_menu_page(
			__( 'Beky', 'beky-cache-pilot' ),
			__( 'Beky', 'beky-cache-pilot' ),
			self::CAP,
			self::SLUG,
			[ $this, 'render_page' ],
			$this->menu_icon(),
			59
		);

		// Override the auto-added duplicate first submenu so it reads "Dashboard".
		add_submenu_page(
			self::SLUG,
			__( 'Dashboard', 'beky-cache-pilot' ),
			__( 'Dashboard', 'beky-cache-pilot' ),
			self::CAP,
			self::SLUG,
			[ $this, 'render_page' ]
		);

		// Platform-wide sections come first, in a stable order.
		foreach ( $this->visible_platform_section_keys() as $key ) {
			if ( 'dashboard' === $key ) {
				continue;
			}
			$menu_label = $this->platform_section_menu_label( $key );
			add_submenu_page(
				self::SLUG,
				$menu_label,
				$menu_label,
				self::CAP,
				self::SLUG . '-' . $key,
				[ $this, 'render_page' ]
			);
		}

		// Feature plugins are appended LAST so they sit visually below
		// the platform's own pages — see finalize_submenu() for the
		// divider injection.
		foreach ( $this->platform->registry->all() as $feature ) {
			add_submenu_page(
				self::SLUG,
				$feature->name,
				$this->feature_submenu_label( $feature ),
				self::CAP,
				self::SLUG . '-' . $feature->slug,
				[ $this, 'render_page' ]
			);
		}
	}

	/**
	 * WP admin submenu label — icons render via admin-menu.css ::before rules.
	 */
	private function feature_submenu_label( Feature $feature ): string {
		return $feature->menu_label ?: $feature->name;
	}

	/**
	 * Platform sidebar sections visible for the current site.
	 *
	 * @return string[] Section keys in menu order (includes dashboard).
	 */
	public function visible_platform_section_keys(): array {
		$keys = [ 'dashboard', 'logs' ];
		if ( $this->platform->licenses_ui_visible() ) {
			array_splice( $keys, 1, 0, [ 'licenses' ] );
		}
		return $keys;
	}

	/** @return array<string, string> */
	public function visible_platform_sections(): array {
		$out = [];
		foreach ( $this->visible_platform_section_keys() as $key ) {
			if ( isset( self::PLATFORM_SECTIONS[ $key ] ) ) {
				$out[ $key ] = self::PLATFORM_SECTIONS[ $key ];
			}
		}
		return $out;
	}

	/** Translated label for a platform sidebar section submenu entry. */
	private function platform_section_menu_label( string $key ): string {
		switch ( $key ) {
			case 'licenses':
				return __( 'Licenses', 'beky-cache-pilot' );
			case 'billing':
				return __( 'Billing', 'beky-cache-pilot' );
			case 'logs':
				return __( 'Logs', 'beky-cache-pilot' );
			default:
				return self::PLATFORM_SECTIONS[ $key ] ?? $key;
		}
	}

	public function finalize_submenu(): void {
		if ( ! isset( $GLOBALS['submenu'][ self::SLUG ] ) ) {
			return;
		}
		$items = & $GLOBALS['submenu'][ self::SLUG ];

		$platform_pages = [ self::SLUG ];
		foreach ( $this->visible_platform_section_keys() as $key ) {
			if ( 'dashboard' !== $key ) {
				$platform_pages[] = self::SLUG . '-' . $key;
			}
		}

		// Tag every feature plugin's <li> with a CSS class. WordPress reads
		// element [4] of each submenu entry as the `class` attribute on the
		// <li>, so we use that to give the JS+CSS a target.
		foreach ( $items as $key => $entry ) {
			$page = $entry[2] ?? '';
			if ( $page && ! in_array( $page, $platform_pages, true ) && 0 === strpos( $page, self::SLUG . '-' ) ) {
				if ( ! isset( $items[ $key ][4] ) ) {
					$items[ $key ][4] = '';
				}
				$slug   = substr( $page, strlen( self::SLUG ) + 1 );
				$suffix = ' beky-feature-plugin-item';
				if ( $this->platform->registry->has( $slug ) ) {
					$feature = $this->platform->registry->get( $slug );
					$suffix .= ' beky-feature-plugin-item--' . sanitize_html_class( $slug );
					if ( $feature && '' !== $feature->menu_icon_url ) {
						$suffix .= ' beky-feature-plugin-item--has-menu-icon';
					}
				}
				$items[ $key ][4] = trim( $items[ $key ][4] . $suffix );
			}
		}

		// Find the first feature plugin entry (if any) and insert a
		// divider <li> immediately before it.
		$insert_at = null;
		foreach ( $items as $key => $entry ) {
			if ( false !== strpos( (string) ( $entry[4] ?? '' ), 'beky-feature-plugin-item' ) ) {
				$insert_at = $key;
				break;
			}
		}
		if ( null === $insert_at ) {
			return;
		}

		$divider_label =
			'<span class="beky-submenu-divider">'
			. esc_html__( 'Feature plugins', 'beky-cache-pilot' )
			. '</span>';

		$divider = [
			$divider_label,
			'do_not_allow', // renders as <span>, not <a>
			'',             // empty page slug → no menu link target
			$divider_label,
			'beky-submenu-divider-row',
		];

		array_splice( $items, $insert_at, 0, [ $divider ] );
		$items = array_values( $items );
	}

	/**
	 * Tiny stylesheet loaded on every admin page so the WP-side menu shows
	 * the "Feature plugins" divider correctly even when the user is on a
	 * non-Beky screen.
	 */
	public function enqueue_global(): void {
		$menu_css_path = BEKY_PLATFORM_DIR . 'assets/css/admin-menu.css';
		$menu_css_ver  = BEKY_PLATFORM_VERSION;
		if ( is_readable( $menu_css_path ) ) {
			$menu_css_ver .= '.' . (string) filemtime( $menu_css_path );
		}

		wp_enqueue_style(
			'beky-platform-admin-menu',
			BEKY_PLATFORM_URL . 'assets/css/admin-menu.css',
			[],
			$menu_css_ver
		);

		wp_add_inline_style( 'beky-platform-admin-menu', $this->admin_menu_icon_safety_css() );

		$icon_css = '';
		foreach ( $this->platform->registry->all() as $feature ) {
			if ( '' === $feature->menu_icon_url || 'cache-pilot' === $feature->slug ) {
				continue;
			}
			$icon_css .= sprintf(
				'#adminmenu li.beky-feature-plugin-item--%1$s > a::before {
					content: "";
					display: inline-block;
					width: 18px;
					height: 18px;
					border-radius: 4px;
					background: url("%2$s") center / contain no-repeat;
					margin-right: 6px;
					vertical-align: middle;
					box-shadow: none;
				}',
				esc_attr( sanitize_html_class( $feature->slug ) ),
				esc_url( $feature->menu_icon_url )
			);
		}
		if ( '' !== $icon_css ) {
			wp_add_inline_style( 'beky-platform-admin-menu', $icon_css );
		}
	}

	public function enqueue( string $hook ): void {
		// Beky admin screens use `toplevel_page_beky` or `beky_page_beky-*` hook suffixes.
		// Also match feature-plugin screens (e.g. cache-pilot) via screen id when the hook
		// suffix differs on some hosts.
		if ( false === strpos( $hook, self::SLUG ) && ! $this->is_platform_admin_screen() ) {
			return;
		}
		wp_enqueue_style(
			'beky-platform-admin',
			BEKY_PLATFORM_URL . 'assets/css/admin.css',
			[],
			BEKY_PLATFORM_VERSION . '.' . (string) filemtime( BEKY_PLATFORM_DIR . 'assets/css/admin.css' )
		);
		wp_enqueue_style(
			'beky-platform-admin-layout',
			BEKY_PLATFORM_URL . 'assets/css/admin-layout.css',
			[ 'beky-platform-admin' ],
			BEKY_PLATFORM_VERSION . '.' . (string) filemtime( BEKY_PLATFORM_DIR . 'assets/css/admin-layout.css' )
		);
		wp_enqueue_style(
			'beky-platform-admin-dashboard',
			BEKY_PLATFORM_URL . 'assets/css/admin-dashboard.css',
			[ 'beky-platform-admin' ],
			BEKY_PLATFORM_VERSION . '.' . (string) filemtime( BEKY_PLATFORM_DIR . 'assets/css/admin-dashboard.css' )
		);
		wp_enqueue_style(
			'beky-platform-admin-audit',
			BEKY_PLATFORM_URL . 'assets/css/admin-audit.css',
			[ 'beky-platform-admin' ],
			BEKY_PLATFORM_VERSION . '.' . (string) filemtime( BEKY_PLATFORM_DIR . 'assets/css/admin-audit.css' )
		);
		wp_enqueue_script(
			'beky-platform-admin',
			BEKY_PLATFORM_URL . 'assets/js/admin.js',
			[ 'wp-i18n' ],
			BEKY_PLATFORM_VERSION,
			true
		);
		wp_localize_script(
			'beky-platform-admin',
			'BekyPlatform',
			[
				'restUrl'   => esc_url_raw( rest_url( 'beky/v1/' ) ),
				'restNonce' => wp_create_nonce( 'wp_rest' ),
				'adminUrl'  => esc_url_raw( admin_url( 'admin.php?page=' . self::SLUG ) ),
				'apiBase'   => esc_url_raw( Platform::api_base() ),
				'siteId'    => Platform::site_id(),
				'plugins'   => $this->plugins_summary(),
				'i18n'      => [
					'credits'             => __( 'credits', 'beky-cache-pilot' ),
					'saved'               => __( 'Saved', 'beky-cache-pilot' ),
					'saveFailed'          => __( 'Could not save', 'beky-cache-pilot' ),
					'activating'          => __( 'Activating…', 'beky-cache-pilot' ),
					'releasing'           => __( 'Releasing…', 'beky-cache-pilot' ),
					'confirmRelease'      => __( 'Release this site? It will lose access to AI features and updates until reactivated.', 'beky-cache-pilot' ),
					'confirmReleaseOther' => __( 'Force-release this seat from the other site? This is audit-logged.', 'beky-cache-pilot' ),
					'confirmReleaseLicense' => __( 'Release this LICENSE entirely? This invalidates the license for every site bound to it. The action is permanent — reactivation requires a new license key.', 'beky-cache-pilot' ),
					'releasingLicense'      => __( 'Releasing…', 'beky-cache-pilot' ),
				],
			]
		);
	}

	public function notices(): void {
		if ( ! $this->is_platform_admin_screen() ) {
			return;
		}

		Multisite::maybe_show_subsite_notice();

		if ( get_transient( 'beky_platform_just_activated' ) ) {
			delete_transient( 'beky_platform_just_activated' );
			$url  = admin_url( 'admin.php?page=' . self::SLUG );
			$text = $this->platform->licenses_ui_visible()
				? __( 'Beky Platform is active. Add licenses for any installed plugins to unlock features and updates.', 'beky-cache-pilot' )
				: __( 'Beky Platform is active. Open Beky to manage your installed plugins.', 'beky-cache-pilot' );
			printf(
				'<div class="notice notice-info is-dismissible"><p>%s <a href="%s">%s</a></p></div>',
				esc_html( $text ),
				esc_url( $url ),
				esc_html__( 'Open Beky', 'beky-cache-pilot' )
			);
		}
	}

	/**
	 * Resolve the active platform section / feature plugin from the
	 * current URL and hand off to the layout view.
	 *
	 * Supports dedicated page slugs (`beky-licenses`) and legacy `&section=` query args.
	 */
	public function render_page(): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Admin menu routing only; no state change.
		$page          = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : self::SLUG;
		$section_query = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( self::SLUG . '-licenses' === $page && ! $this->platform->licenses_ui_visible() ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG ) );
			exit;
		}

		if ( in_array( $page, [ self::SLUG . '-audit', self::SLUG . '-about', self::SLUG . '-billing' ], true ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG ) );
			exit;
		}

		if ( self::SLUG . '-licenses' === $page && ! $this->platform->licenses_ui_visible() ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG ) );
			exit;
		}

		if ( in_array( $page, [ self::SLUG . '-audit', self::SLUG . '-about', self::SLUG . '-billing' ], true ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG ) );
			exit;
		}

		$plugin_slug = '';
		$section     = '';
		$visible     = $this->visible_platform_sections();

		if ( $page === self::SLUG ) {
			// Top-level page — dashboard by default; honour legacy `&section=`.
			if ( $section_query && array_key_exists( $section_query, $visible ) ) {
				$section = $section_query;
			} elseif ( 'licenses' === $section_query && ! $this->platform->licenses_ui_visible() ) {
				$section = 'dashboard';
			} else {
				$section = 'dashboard';
			}
		} else {
			$candidate = substr( $page, strlen( self::SLUG ) + 1 );

			if ( array_key_exists( $candidate, $visible ) ) {
				$section = $candidate;
			} else {
				$feature = $this->platform->registry->get( $candidate );
				if ( $feature ) {
					$plugin_slug   = $candidate;
					$section_keys  = $feature->section_keys();
					$section       = $section_query && in_array( $section_query, $section_keys, true )
						? $section_query
						: ( $section_keys[0] ?? '' );
				} else {
					$section = 'dashboard';
				}
			}
		}

		$platform        = $this->platform;
		$current_feature = $plugin_slug ? $this->platform->registry->get( $plugin_slug ) : null;
		$sidebar         = $current_feature ? $this->build_feature_sidebar( $current_feature ) : [];
		Credits_Sync::sync_all_active();
		include BEKY_PLATFORM_DIR . 'admin/views/layout.php';
	}

	/**
	 * In-page sidebar items for a single feature plugin's settings page.
	 * Platform pages render full-width — navigation lives in the WP
	 * sidebar instead.
	 */
	public function build_feature_sidebar( Feature $feature ): array {
		$items = [ [ 'type' => 'group', 'label' => $feature->name ] ];
		foreach ( $feature->sections as $key => $cfg ) {
			$items[] = [
				'type'  => 'feature',
				'slug'  => $feature->slug,
				'key'   => $key,
				'label' => $cfg['label'] ?? ucfirst( $key ),
				'href'  => self::section_url_feature( $feature->slug, $key ),
			];
		}
		return $items;
	}

	/** Platform-wide section URL (one of `dashboard`, `licenses`, etc.). */
	public static function section_url( string $section ): string {
		if ( 'dashboard' === $section ) {
			return admin_url( 'admin.php?page=' . self::SLUG );
		}
		return admin_url( 'admin.php?page=' . self::SLUG . '-' . $section );
	}

	/** Per-feature section URL. */
	public static function section_url_feature( string $slug, string $section ): string {
		return admin_url( 'admin.php?page=' . self::SLUG . '-' . rawurlencode( $slug ) . '&section=' . rawurlencode( $section ) );
	}

	/**
	 * Storefront pricing / marketing URL for a plugin slug.
	 * Falls back to `/plugins/{slug}` on the configured storefront base.
	 */
	public static function pricing_url( string $plugin_slug = '' ): string {
		$base = untrailingslashit( BEKY_PLATFORM_STOREFRONT );
		if ( '' === $plugin_slug ) {
			return $base;
		}
		return $base . '/plugins/' . rawurlencode( $plugin_slug );
	}

	/**
	 * Plugin logo URL for license cards. Returns null when no asset exists.
	 */
	public static function plugin_logo_url( string $plugin_slug ): ?string {
		if ( 'ai-blog' !== $plugin_slug ) {
			return null;
		}

		if ( defined( 'BEKY_AI_BLOG_DIR' ) && defined( 'BEKY_AI_BLOG_URL' ) ) {
			$rel  = 'assets/img/Beky-Ai-writing-Logo.png';
			$path = BEKY_AI_BLOG_DIR . $rel;
			if ( file_exists( $path ) ) {
				return BEKY_AI_BLOG_URL . $rel;
			}
		}

		$rel  = 'assets/img/Beky-Ai-writing-Logo.png';
		$path = BEKY_PLATFORM_DIR . $rel;
		if ( file_exists( $path ) ) {
			return BEKY_PLATFORM_URL . $rel;
		}

		return null;
	}

	public static function status_label( string $status ): string {
		$labels = [
			'active'          => __( 'Active', 'beky-cache-pilot' ),
			'expired'         => __( 'Expired', 'beky-cache-pilot' ),
			'cancelled'       => __( 'Cancelled', 'beky-cache-pilot' ),
			'paused'          => __( 'Paused', 'beky-cache-pilot' ),
			'released'        => __( 'Released', 'beky-cache-pilot' ),
			'past_due'        => __( 'Past due', 'beky-cache-pilot' ),
			'seats_exhausted' => __( 'No seats available', 'beky-cache-pilot' ),
			'bound_elsewhere' => __( 'In use elsewhere', 'beky-cache-pilot' ),
			'not_activated'   => __( 'Not activated', 'beky-cache-pilot' ),
			'unknown'         => __( 'Unknown', 'beky-cache-pilot' ),
		];
		return $labels[ $status ] ?? $status;
	}

	public function plugins_summary(): array {
		$out = [];
		foreach ( $this->platform->registry->all() as $f ) {
			$entry = [
				'slug'              => $f->slug,
				'name'              => $f->name,
				'requires_license'  => $f->requires_license,
				'status'            => 'ready',
			];
			if ( $f->requires_license ) {
				/** @var License $license */
				$license = $this->platform->registry->service( $f->slug, 'license' );
				if ( $license instanceof License ) {
					$entry['status'] = $license->state()['status'];
				}
			}
			$out[] = $entry;
		}
		return $out;
	}

	/**
	 * True when the current admin screen belongs to the Beky platform menu.
	 */
	private function is_platform_admin_screen(): bool {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return false;
		}

		$screen = get_current_screen();
		if ( ! $screen || ! isset( $screen->id ) ) {
			return false;
		}

		$id = (string) $screen->id;

		return false !== strpos( $id, self::SLUG )
			|| false !== strpos( $id, 'beky-cachepilot' )
			|| false !== strpos( $id, 'cache-pilot' );
	}

	/**
	 * Beky robot mascot for the WP admin sidebar menu.
	 *
	 * Full-colour PNG is rendered via CSS background-image in admin-menu.css
	 * (background-image side-steps WP's dashicon recolour filter). Inline
	 * safety CSS caps the emitted <img> so oversized PNGs cannot cover the
	 * sidebar when a stylesheet fails to load.
	 */
	private function menu_icon(): string {
		return self::main_logo_url();
	}

	/**
	 * Beky robot mascot URL for menu icons, breadcrumbs, and similar UI.
	 */
	public static function main_logo_url(): string {
		$png = BEKY_PLATFORM_DIR . 'assets/img/Beky-main-logo.png';
		if ( is_readable( $png ) ) {
			return BEKY_PLATFORM_URL . 'assets/img/Beky-main-logo.png';
		}

		$svg = BEKY_PLATFORM_DIR . 'assets/img/Beky-main-logo.svg';
		if ( is_readable( $svg ) ) {
			return BEKY_PLATFORM_URL . 'assets/img/Beky-main-logo.svg';
		}

		return 'data:image/svg+xml;base64,' . base64_encode(
			'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">'
			. '<ellipse cx="10" cy="11.2" rx="7.6" ry="7.1" fill="#9DB4E0"/>'
			. '<circle cx="3.1" cy="10.8" r="2.1" fill="#9DB4E0"/>'
			. '<circle cx="16.9" cy="10.8" r="2.1" fill="#9DB4E0"/>'
			. '<path fill="#F5B8CC" d="M5.2 8.4c0-2.2 2.1-3.8 4.8-3.8s4.8 1.6 4.8 3.8c0 2.1-1.8 3.5-4.2 3.6l-.6 1.5-.9-1.5c-2.2-.2-3.9-1.6-3.9-3.6z"/>'
			. '<ellipse cx="8.1" cy="8.5" rx="0.75" ry="1.15" fill="#1A1A1A"/>'
			. '<ellipse cx="11.9" cy="8.5" rx="0.75" ry="1.15" fill="#1A1A1A"/>'
			. '<path stroke="#9DB4E0" stroke-width="1.1" stroke-linecap="round" d="M10 4.2V1.6"/>'
			. '<circle cx="10" cy="1.1" r="1.05" fill="#9DB4E0"/>'
			. '</svg>'
		);
	}

	/** Cache Pilot submenu icon (PNG preferred). */
	public static function cache_pilot_logo_url(): string {
		$png = BEKY_PLATFORM_DIR . 'assets/img/Beky-Cache-Pilot-Logo.png';
		if ( is_readable( $png ) ) {
			return BEKY_PLATFORM_URL . 'assets/img/Beky-Cache-Pilot-Logo.png';
		}

		$svg = BEKY_PLATFORM_DIR . 'assets/img/Beky-Cache-Pilot-Logo.svg';
		if ( is_readable( $svg ) ) {
			return BEKY_PLATFORM_URL . 'assets/img/Beky-Cache-Pilot-Logo.svg';
		}

		return self::main_logo_url();
	}

	/**
	 * Critical admin-menu icon rules inlined so a missing/broken stylesheet
	 * cannot leave a 500×500 PNG covering the whole sidebar.
	 */
	private function admin_menu_icon_safety_css(): string {
		$main_logo   = esc_url( self::main_logo_url() );
		$pilot_logo  = esc_url( self::cache_pilot_logo_url() );

		return '#adminmenu #toplevel_page_beky .wp-menu-image{'
			. 'overflow:hidden;'
			. 'width:36px;'
			. 'height:34px;'
			. 'background-image:url("' . $main_logo . '")!important;'
			. 'background-repeat:no-repeat!important;'
			. 'background-position:center!important;'
			. 'background-size:22px 22px!important;'
			. 'background-color:transparent!important;'
			. 'filter:none!important;'
			. '}'
			. '#adminmenu #toplevel_page_beky .wp-menu-image>img,'
			. '#adminmenu #toplevel_page_beky .wp-menu-image img{'
			. 'opacity:0!important;'
			. 'width:20px!important;'
			. 'height:20px!important;'
			. 'max-width:20px!important;'
			. 'max-height:20px!important;'
			. 'object-fit:contain!important;'
			. '}'
			. '#adminmenu #toplevel_page_beky:hover .wp-menu-image,'
			. '#adminmenu #toplevel_page_beky.wp-has-current-submenu .wp-menu-image,'
			. '#adminmenu #toplevel_page_beky.current .wp-menu-image{'
			. 'background-image:url("' . $main_logo . '")!important;'
			. 'filter:brightness(1.08)!important;'
			. '}'
			. '#adminmenu li.beky-feature-plugin-item--cache-pilot>a::before{'
			. 'background:url("' . $pilot_logo . '") center/contain no-repeat!important;'
			. '}';
	}

	/** Same safety rules as {@see admin_menu_icon_safety_css()} for every admin screen. */
	public function print_admin_menu_icon_safety_css(): void {
		echo '<style id="beky-platform-admin-menu-safety">' . $this->admin_menu_icon_safety_css() . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped URLs in admin_menu_icon_safety_css().
	}
}
