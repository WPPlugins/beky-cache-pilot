<?php
/**
 * Admin shell.
 *
 * Top-level WP menu "Beky" with one submenu entry per platform
 * section and one per registered feature plugin.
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
	// All Beky menu pages are accessible to anyone who can edit
	// posts (editors, authors, contributors). The destructive license
	// operations — deactivate, release-other — still require
	// `manage_options` and are gated in the REST layer, not by hiding
	// menu items. Non-admin users see the same menu as admins but the
	// Licenses tab renders a simplified view (see section-licenses.php).
	private const CAP       = 'edit_posts';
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
		// Redirect bookmarked pre-rebrand orthoplex* admin pages to beky*.
		// Runs only when core is about to deny the page (unregistered slug),
		// never on admin_init, so it can't hijack other plugins' registered
		// orthoplex-* pages such as Orthoplex Agent's tools.php?page=orthoplex-agent.
		add_action( 'admin_page_access_denied', [ $this, 'legacy_slug_redirect' ] );
		add_action( 'admin_menu', [ $this, 'register_menu' ], 9 );
		// Run after every other plugin's admin_menu (default priority 10),
		// so any feature plugin that registered a submenu we missed still
		// gets the divider + section-header treatment.
		add_action( 'admin_menu', [ $this, 'finalize_submenu' ], 99 );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_global' ] );
		// Guideline 11: platform banners are rendered from render_page()
		// via render_notices() — never registered on the global WP notice
		// hook — so they cannot appear on core or third-party screens.
	}

	/**
	 * Redirect legacy orthoplex* admin page slugs to their beky* equivalents.
	 */
	public function legacy_slug_redirect(): void {
		Legacy_Bridge::maybe_redirect_legacy_admin_page();
	}

	/**
	 * Build the WP admin sidebar:
	 *
	 *   Beky (top-level)
	 *     └─ Dashboard
	 *     └─ Licenses (when a licensed plugin is installed)
	 *     └─ Billing
	 *     └─ [Feature plugin]   ×N — each its own page
	 *     └─ Logs
	 */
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
		return Feature::resolve_label( $feature->menu_label ) ?: $feature->name;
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
		wp_enqueue_style(
			'beky-platform-admin-menu',
			BEKY_PLATFORM_URL . 'assets/css/admin-menu.css',
			[],
			BEKY_PLATFORM_VERSION
		);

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
		// All Beky hook names start with `toplevel_page_beky` or
		// `beky_page_beky-foo` (the WP admin page slug is
		// retained for backward compatibility with bookmarked URLs and
		// existing redirect rules — see SLUG constant). The shared
		// substring is `beky`.
		if ( false === strpos( $hook, self::SLUG ) ) {
			return;
		}
		wp_enqueue_style(
			'beky-platform-admin',
			BEKY_PLATFORM_URL . 'assets/css/admin.css',
			[],
			BEKY_PLATFORM_VERSION . '.' . (string) filemtime( BEKY_PLATFORM_DIR . 'assets/css/admin.css' )
		);
		wp_register_script( 'beky-platform-config', false, [], BEKY_PLATFORM_VERSION, true );
		wp_localize_script(
			'beky-platform-config',
			'BekyPlatform',
			[
				'restUrl'   => esc_url_raw( rest_url( 'beky/v1/' ) ),
				'restNonce' => wp_create_nonce( 'wp_rest' ),
				'adminUrl'  => esc_url_raw( admin_url( 'admin.php?page=' . self::SLUG ) ),
				'apiBase'   => esc_url_raw( Platform::api_base() ),
				'siteId'    => Platform::site_id(),
				'plugins'   => $this->plugins_summary(),
				'i18n'      => [
					'credits'             => __( 'credits used', 'beky-cache-pilot' ),
					/* translators: 1: credits remaining for this site, 2: this site's credit limit. */
					'creditsLeft'         => __( '%1$s of %2$s credits left', 'beky-cache-pilot' ),
					'requestFailed'       => __( 'Request failed', 'beky-cache-pilot' ),
					'seatExhausted'       => __( 'This site has used its credit allocation for this period. Ask your account owner to raise it.', 'beky-cache-pilot' ),
					'poolExhausted'       => __( 'This plan is out of credits for this period.', 'beky-cache-pilot' ),
					'saved'               => __( 'Saved', 'beky-cache-pilot' ),
					'saveFailed'          => __( 'Could not save', 'beky-cache-pilot' ),
					'networkError'        => __( 'Could not reach the server. Check your connection and try again.', 'beky-cache-pilot' ),
					'noPermission'        => __( 'You do not have permission to change these settings. Ask a site administrator.', 'beky-cache-pilot' ),
					'sessionExpired'      => __( 'Your session expired. Reload the page and try again.', 'beky-cache-pilot' ),
					'unsavedChanges'      => __( 'Unsaved changes', 'beky-cache-pilot' ),
					'discardConfirm'      => __( 'Discard your unsaved changes?', 'beky-cache-pilot' ),
					'activating'          => __( 'Activating…', 'beky-cache-pilot' ),
					'releasing'           => __( 'Releasing…', 'beky-cache-pilot' ),
					'confirmRelease'      => __( 'Release this site? It will lose access to AI features and updates until reactivated.', 'beky-cache-pilot' ),
					'confirmDeactivate'   => __( 'Remove the license from this site? It will lose access to AI features and updates until you activate a license key again.', 'beky-cache-pilot' ),
					'confirmReleaseOther' => __( 'Force-release this seat from the other site? This is audit-logged.', 'beky-cache-pilot' ),
					'confirmReleaseLicense' => __( 'Release this LICENSE entirely? This invalidates the license for every site bound to it. Afterwards this site keeps a read-only usage record that you can remove to enter a new license key.', 'beky-cache-pilot' ),
					'releasingLicense'      => __( 'Removing…', 'beky-cache-pilot' ),
					'confirmRemoveLicense'  => __( 'Remove this released license record? This clears the local entry so you can enter a new license key.', 'beky-cache-pilot' ),
					'removing'              => __( 'Removing…', 'beky-cache-pilot' ),
				],
			]
		);
		wp_add_inline_script(
			'beky-platform-config',
			'window.OrthoplexPlatform = Object.assign( {}, window.BekyPlatform || {}, {
				restUrl: ( window.BekyPlatform && window.BekyPlatform.restUrl ) ? window.BekyPlatform.restUrl.replace( "/beky/v1/", "/orthoplex/v1/" ) : ""
			} );'
		);
		wp_enqueue_script( 'beky-platform-config' );

		wp_enqueue_script(
			'beky-platform-admin',
			BEKY_PLATFORM_URL . 'assets/js/admin.js',
			[ 'wp-i18n', 'beky-platform-config' ],
			BEKY_PLATFORM_VERSION,
			true
		);
	}

	/**
	 * Platform banners, rendered from inside our own page.
	 *
	 * Guideline 11: not registered on the global WP notice hook.
	 * render_page() is the callback for every screen this platform owns
	 * (top-level menu, each platform submenu, every feature plugin page —
	 * see register_menu()), so calling this from there reaches exactly
	 * those screens and nowhere else. Both banners below remain
	 * dismissible and persist dismissal per user.
	 */
	private function render_notices(): void {
		Multisite::maybe_show_subsite_notice();
		self::maybe_show_activation_notice( $this->platform );
	}

	/**
	 * One-time "Beky Platform is active" welcome banner.
	 *
	 * Only ever eligible to show inside the 60-second window set by
	 * Activator::activate() (set_transient( 'beky_platform_just_activated', 1, 60 )),
	 * and — like Multisite::maybe_show_subsite_notice() below — dismissal
	 * is persisted per-user via update_user_meta() so a click never
	 * resurfaces it for that admin again, even if another admin re-triggers
	 * the transient by reactivating the plugin later. WordPress core's own
	 * `is-dismissible` class only hides the notice in the current page's
	 * DOM (no server-side memory of the click), so the actual persistence
	 * is the nonce-verified "Dismiss" link below, exactly mirroring the
	 * subsite notice's existing pattern.
	 */
	private static function maybe_show_activation_notice( Platform $platform ): void {
		if ( ! get_transient( 'beky_platform_just_activated' ) ) {
			return;
		}

		$user_id = get_current_user_id();
		if ( $user_id && get_user_meta( $user_id, 'beky_dismiss_activation_notice', true ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified immediately below when present.
		if (
			$user_id
			&& isset( $_GET['beky_dismiss_activation_notice'], $_GET['_wpnonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'beky_dismiss_activation_notice' )
		) {
			update_user_meta( $user_id, 'beky_dismiss_activation_notice', '1' );
			return;
		}

		$url  = admin_url( 'admin.php?page=' . self::SLUG );
		$text = $platform->licenses_ui_visible()
			? __( 'Beky Platform is active. Add licenses for any installed plugins to unlock features and updates.', 'beky-cache-pilot' )
			: __( 'Beky Platform is active. Open Beky to manage your installed plugins.', 'beky-cache-pilot' );
		$dismiss_url = wp_nonce_url(
			add_query_arg( 'beky_dismiss_activation_notice', '1' ),
			'beky_dismiss_activation_notice'
		);
		printf(
			'<div class="notice notice-info is-dismissible"><p>%s <a href="%s">%s</a> &middot; <a href="%s">%s</a></p></div>',
			esc_html( $text ),
			esc_url( $url ),
			esc_html__( 'Open Beky', 'beky-cache-pilot' ),
			esc_url( $dismiss_url ),
			esc_html__( 'Dismiss', 'beky-cache-pilot' )
		);
	}

	/**
	 * Resolve the active platform section / feature plugin from the
	 * current URL and hand off to the layout view.
	 *
	 * Supports both the new dedicated page slugs (`beky-licenses`)
	 * and the legacy `?page=beky&section=licenses` query string.
	 */
	public function render_page(): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}

		// Handoff from the storefront's "Connect to WordPress" button: the
		// user arrives at admin.php?page=beky&beky_install=<jwt>
		// &beky_plugin=<slug>. Only users who can install plugins are
		// allowed to complete the install — admins / Editor+install_plugins
		// caps. End users without that cap just see the dashboard.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only admin routing; install JWT is verified server-side.
		$install_token  = isset( $_GET['beky_install'] ) ? sanitize_text_field( wp_unslash( $_GET['beky_install'] ) ) : '';
		$install_plugin = isset( $_GET['beky_plugin'] ) ? sanitize_key( wp_unslash( $_GET['beky_plugin'] ) ) : '';
		if ( '' !== $install_token && '' !== $install_plugin && current_user_can( 'install_plugins' ) ) {
			$this->handle_install( $install_token, $install_plugin );
			return;
		}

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
			$candidate = substr( $page, strlen( self::SLUG ) + 1 ); // strip "beky-"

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
		$this->render_notices();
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
				'label' => Feature::resolve_label( $cfg['label'] ?? ucfirst( $key ) ),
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
	 * Storefront one-click install is disabled for WordPress.org compliance
	 * (plugins must not install/update other plugins from third-party servers).
	 * Users should install Beky plugins from the WordPress Plugin Directory
	 * or upload a ZIP via Plugins → Add New.
	 */
	private function handle_install( string $token, string $plugin_slug ): void {
		unset( $token, $plugin_slug );
		echo '<div class="wrap"><h1>' . esc_html__( 'Beky — Install', 'beky-cache-pilot' ) . '</h1>';
		echo '<div class="notice notice-info"><p>'
			. esc_html__( 'Remote plugin install is not available. Install Beky plugins from the WordPress Plugin Directory or upload a ZIP via Plugins → Add New.', 'beky-cache-pilot' )
			. '</p></div>';
		printf(
			'<p><a class="button" href="%s">%s</a> <a class="button" href="%s">%s</a></p></div>',
			esc_url( admin_url( 'plugin-install.php' ) ),
			esc_html__( 'Add plugins', 'beky-cache-pilot' ),
			esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ),
			esc_html__( 'Back to Beky', 'beky-cache-pilot' )
		);
	}

	/**
	 * Beky robot mascot for the WP admin sidebar menu.
	 *
	 * Full-colour PNG is rendered via CSS background-image in admin-menu.css
	 * (background-image side-steps WP's dashicon recolour filter). The URL
	 * here satisfies add_menu_page's icon slot; admin-menu.css hides the
	 * emitted <img> and paints the transparent mascot instead.
	 */
	private function menu_icon(): string {
		return BEKY_PLATFORM_URL . 'assets/img/Beky-main-logo.png';
	}
}
