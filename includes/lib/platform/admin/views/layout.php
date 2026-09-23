<?php
/**
 * Admin layout shell.
 *
 * Available vars:
 *   $platform        — Platform instance.
 *   $sidebar         — in-page sidebar items (only on feature pages).
 *   $plugin_slug     — feature plugin slug, '' on platform pages.
 *   $section         — active section key.
 *   $current_feature — Feature instance or null.
 *
 * @package Beky_Platform
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View template variables.

use Beky\Platform\Admin;
use Beky\Platform\Feature;
use Beky\Platform\Platform;
use Beky\Platform\License;
use Beky\Platform\Credits;

$is_feature_section  = (bool) $plugin_slug;
$active_feature_slug = $is_feature_section ? $plugin_slug : '';
$has_in_page_sidebar = $is_feature_section && ! empty( $sidebar );

// Split the feature sidebar items into: the optional group label, a "settings"
// item that gets pinned to the top-right of the topbar (next to the credits
// pill) instead of sitting inline with the other tabs, and the remaining tabs
// rendered in the normal .oab-tabnav loop. The lift only happens on feature
// pages with a `settings` section registered; on the platform Dashboard /
// Licenses screens both arrays stay empty and the topbar shows only Docs.
$nav_items     = [];
$nav_label     = '';
$settings_item = null;
if ( $has_in_page_sidebar ) {
	foreach ( $sidebar as $item ) {
		if ( ( $item['type'] ?? '' ) === 'group' ) {
			$nav_label = (string) ( $item['label'] ?? '' );
			continue;
		}
		if ( ( $item['key'] ?? '' ) === 'settings' ) {
			$settings_item = $item;
			continue;
		}
		$nav_items[] = $item;
	}
}
$settings_is_active = $settings_item
	&& ( $settings_item['slug'] ?? '' ) === $active_feature_slug
	&& ( $settings_item['key']  ?? '' ) === $section;
$hide_feature_tabnav = $current_feature && 'cache-pilot' === $current_feature->slug;

// Topbar settings control toggles between Customize → settings and Back to main →
// first feature section when the settings view is already open.
$topbar_settings_label = '';
$topbar_settings_href  = '';
$topbar_settings_class = 'oab-tab oab-tab--topbar';
if ( $settings_item ) {
	if ( $settings_is_active && $current_feature ) {
		$first_key = '';
		if ( method_exists( $current_feature, 'section_keys' ) ) {
			$keys      = (array) $current_feature->section_keys();
			$first_key = $keys ? (string) $keys[0] : '';
		}
		$topbar_settings_label = __( 'Back to main', 'beky-cache-pilot' );
		$topbar_settings_href  = $first_key
			? Admin::section_url_feature( $current_feature->slug, $first_key )
			: (string) ( $settings_item['href'] ?? '' );
		$topbar_settings_class .= ' is-active oab-tab--back';
	} else {
		$topbar_settings_label = (string) ( $settings_item['label'] ?? '' );
		$topbar_settings_href  = (string) ( $settings_item['href'] ?? '' );
	}
}

// Docs link in the topbar is reserved for the platform Dashboard so it does
// not clutter every feature page; per the latest UX brief, only the Dashboard
// surfaces the global Docs entry point.
$show_docs_link = ! $is_feature_section && 'dashboard' === $section;

// Aggregated header state across all registered features.
$ready_count     = 0;
$active_licenses = 0;
$seat_summaries  = [];
foreach ( $platform->registry->all() as $f ) {
	if ( ! $platform->feature_is_ready( $f ) ) {
		continue;
	}
	$ready_count++;
	if ( ! $f->requires_license ) {
		continue;
	}
	/** @var License|null $license */
	$license = $platform->registry->service( $f->slug, 'license' );
	if ( $license instanceof License && $license->is_active() ) {
		$active_licenses++;
		$credits_svc = $platform->registry->service( $f->slug, 'credits' );
		if ( $credits_svc instanceof Credits ) {
			$seat_summaries[ $f->slug ] = $credits_svc->seat_summary();
		}
	}
}

/*
 * Topbar credit pill.
 *
 * Every licence has its own credit pool, so summing across them — which is
 * what this used to do — produced a headline number belonging to no licence.
 * Show the plugin currently being viewed; failing that, the only active
 * licence when there is exactly one; otherwise show nothing, since the
 * dashboard already lists each plugin's own figures.
 */
$topbar_seat = null;
if ( $current_feature && isset( $seat_summaries[ $current_feature->slug ] ) ) {
	$topbar_seat = $seat_summaries[ $current_feature->slug ];
} elseif ( 1 === count( $seat_summaries ) ) {
	$topbar_seat = reset( $seat_summaries );
}

/* -------------------------------------------------------------------------
 * Breadcrumb + page description derivation (presentational only).
 *
 * Replaces the previous static "Platform" + tagline pair under the wordmark
 * with a contextual breadcrumb that mirrors the active page:
 *
 *   Platform page → Beky › {Section Label}
 *   Feature page  → Beky › {Feature Name} › {Section Label}
 *
 * The crumb labels are read from existing state — Admin::PLATFORM_SECTIONS
 * (the canonical platform-section map) for platform pages, and $sidebar /
 * $nav_items / $settings_item (the same arrays the tabnav loops over) for
 * feature pages. No new data sources, no save logic, no hooks changed.
 * ---------------------------------------------------------------------- */
$crumbs           = [];
$page_description = '';
$dashboard_url    = Admin::section_url( 'dashboard' );

if ( $is_feature_section && $current_feature ) {
	$feature_label = Feature::resolve_label( $current_feature->menu_label ) ?: $current_feature->name;

	// Active section label — search the same $sidebar arrays the tabnav uses
	// so the crumb text always matches the highlighted tab.
	$section_label = '';
	if ( $settings_item && $settings_is_active ) {
		$section_label = (string) ( $settings_item['label'] ?? '' );
	} else {
		foreach ( $nav_items as $nav_item ) {
			if ( ( $nav_item['slug'] ?? '' ) === $active_feature_slug
				&& ( $nav_item['key'] ?? '' ) === $section ) {
				$section_label = (string) ( $nav_item['label'] ?? '' );
				break;
			}
		}
	}

	// Single-section plugins (or section label matches the feature name) get
	// one breadcrumb segment — avoid "Cache Pilot › Cache Pilot" redundancy.
	$same_as_feature = ( '' === $section_label )
		|| ( 0 === strcasecmp( $section_label, $feature_label ) );

	if ( $same_as_feature ) {
		$crumbs[] = [ 'label' => $feature_label, 'href' => '' ];
	} else {
		$first_key = '';
		if ( method_exists( $current_feature, 'section_keys' ) ) {
			$keys      = (array) $current_feature->section_keys();
			$first_key = $keys ? (string) $keys[0] : '';
		}
		$crumbs[] = [
			'label' => $feature_label,
			'href'  => $first_key ? Admin::section_url_feature( $current_feature->slug, $first_key ) : '',
		];
		$crumbs[] = [ 'label' => $section_label, 'href' => '' ];
	}
} else {
	// Platform sections — map slug to its localized label. The switch is
	// intentionally explicit (rather than a dynamic __() on the const value)
	// so the gettext extractor picks every string up statically.
	switch ( (string) $section ) {
		case 'dashboard':
			$platform_label = __( 'Dashboard', 'beky-cache-pilot' );
			break;
		case 'licenses':
			$platform_label = __( 'Licenses', 'beky-cache-pilot' );
			break;
		case 'billing':
			$platform_label = __( 'Billing', 'beky-cache-pilot' );
			break;
		case 'audit':
			$platform_label = __( 'Audit', 'beky-cache-pilot' );
			break;
		case 'logs':
			$platform_label = __( 'Logs', 'beky-cache-pilot' );
			break;
		case 'about':
			$platform_label = __( 'About', 'beky-cache-pilot' );
			break;
		default:
			// Humanize anything we don't know explicitly (future-proofing).
			$platform_label = ucfirst( str_replace( '-', ' ', (string) $section ) );
	}
	$crumbs[] = [ 'label' => $platform_label, 'href' => '' ];

	// One-line contextual description per platform section. Feature pages
	// do not get a description here — their own section views already
	// render an in-page H1 + description in `.oab-section-head`.
	switch ( (string) $section ) {
		case 'dashboard':
			$page_description = __( 'Your Beky plugins and subscriptions at a glance.', 'beky-cache-pilot' );
			break;
		case 'licenses':
			$page_description = __( 'Activate plugins with the license key you were given.', 'beky-cache-pilot' );
			break;
		case 'billing':
			$page_description = __( 'Subscriptions, renewals, invoices and credit top-ups.', 'beky-cache-pilot' );
			break;
		case 'audit':
			$page_description = __( 'Security-relevant events across your account.', 'beky-cache-pilot' );
			break;
		case 'logs':
			$page_description = __( 'Recent diagnostic events. Secrets are redacted.', 'beky-cache-pilot' );
			break;
		case 'about':
			$page_description = __( 'Platform and environment information.', 'beky-cache-pilot' );
			break;
	}
}

/* -------------------------------------------------------------------------
 * Wordmark label — the big purple title at the top of the header now
 * shows the active page name instead of the static "Beky" wordmark.
 *
 * Derived from the same $crumbs array that drives the breadcrumb row, so
 * the wordmark and the last breadcrumb segment can never drift apart. On
 * platform pages this is the section label (e.g. "Dashboard", "Licenses").
 * On feature pages it is the active section label inside that feature
 * (e.g. "Blog posts", "Settings"), falling back to the feature name. The
 * "Beky" fallback only fires if some future code path hands us an empty
 * $crumbs array.
 * ---------------------------------------------------------------------- */
$wordmark_label = '';
if ( ! empty( $crumbs ) ) {
	$last_crumb     = end( $crumbs );
	$wordmark_label = (string) ( $last_crumb['label'] ?? '' );
	reset( $crumbs );
}
if ( '' === $wordmark_label ) {
	$wordmark_label = __( 'Beky', 'beky-cache-pilot' );
}

$wordmark_icon_url = ( $is_feature_section && $current_feature && '' !== $current_feature->menu_icon_url )
	? $current_feature->menu_icon_url
	: '';
?>
<div class="oab" data-section="<?php echo esc_attr( $section ); ?>" data-plugin="<?php echo esc_attr( $active_feature_slug ); ?>">
	<header class="oab-topbar">
		<div class="oab-brand">
			<!--
				Headline row: big purple page-name wordmark + (optional)
				hover-only info icon that surfaces the page description as
				a tooltip. The wordmark text is dynamic — same value as
				the last breadcrumb segment below — so swapping tabs swaps
				the title without ever desyncing from the breadcrumb. The
				info icon is rendered only when there is a description to
				show, so feature pages (which don't define one here) get a
				clean headline without an empty (i) trigger.
			-->
			<div class="oab-brand-headline">
				<?php if ( '' !== $wordmark_icon_url ) : ?>
					<img
						class="oab-wordmark__icon"
						src="<?php echo esc_url( $wordmark_icon_url ); ?>"
						alt=""
						aria-hidden="true"
						width="36"
						height="36"
					/>
				<?php endif; ?>
				<span class="oab-wordmark" aria-label="<?php echo esc_attr( $wordmark_label ); ?>"><?php echo esc_html( $wordmark_label ); ?></span>
				<?php if ( '' !== $page_description ) : ?>
					<span class="oab-info-icon oab-info-icon--hover"
					      tabindex="0"
					      role="img"
					      aria-label="<?php
							/* The tooltip body doubles as the icon's accessible
							   name so screen readers announce the same copy that
							   sighted users see on hover/focus. */
							echo esc_attr( $page_description );
					      ?>"
					      data-tooltip="<?php echo esc_attr( $page_description ); ?>">i</span>
				<?php endif; ?>
			</div>
			<div class="oab-brand-meta">
				<!--
					Breadcrumb keeps the wayfinding even though the wordmark
					already shows the current page name — the breadcrumb's
					root "Beky" stays clickable as the nav anchor back to
					Dashboard, and the last segment carries aria-current.
				-->
				<nav class="oab-breadcrumb" aria-label="<?php esc_attr_e( 'Breadcrumb', 'beky-cache-pilot' ); ?>">
					<a class="oab-breadcrumb__root" href="<?php echo esc_url( $dashboard_url ); ?>">
						<img
							class="oab-breadcrumb__mascot"
							src="<?php echo esc_url( BEKY_PLATFORM_URL . 'assets/img/Beky-main-logo.png' ); ?>"
							alt=""
							aria-hidden="true"
							width="18"
							height="18"
						/>
						<?php esc_html_e( 'Beky', 'beky-cache-pilot' ); ?>
					</a>
					<?php
					$last_idx = count( $crumbs ) - 1;
					foreach ( $crumbs as $idx => $crumb ) :
						$is_last = ( $idx === $last_idx );
					?>
						<span class="oab-breadcrumb__sep" aria-hidden="true">&rsaquo;</span>
						<?php if ( $is_last || empty( $crumb['href'] ) ) : ?>
							<span class="oab-breadcrumb__current"<?php echo $is_last ? ' aria-current="page"' : ''; ?>>
								<?php echo esc_html( (string) $crumb['label'] ); ?>
							</span>
						<?php else : ?>
							<a class="oab-breadcrumb__link" href="<?php echo esc_url( (string) $crumb['href'] ); ?>">
								<?php echo esc_html( (string) $crumb['label'] ); ?>
							</a>
						<?php endif; ?>
					<?php endforeach; ?>
				</nav>
			</div>
		</div>
		<div class="oab-topbar-meta">
			<?php if ( $topbar_seat ) : ?>
			<div class="oab-pill <?php echo esc_attr( (int) $topbar_seat['remaining'] > 0 ? 'is-ok' : 'is-warn' ); ?>">
				<span id="oab-topbar-credits"
					data-credits="<?php echo esc_attr( (string) (int) $topbar_seat['remaining'] ); ?>"
					data-limit="<?php echo esc_attr( (string) (int) $topbar_seat['total'] ); ?>"
					data-slug="<?php echo esc_attr( $current_feature && isset( $seat_summaries[ $current_feature->slug ] ) ? $current_feature->slug : (string) array_key_first( $seat_summaries ) ); ?>"><?php
					printf(
						/* translators: 1: credits remaining for this site, 2: this site's credit limit. */
						esc_html__( '%1$s of %2$s credits left', 'beky-cache-pilot' ),
						esc_html( number_format_i18n( (int) $topbar_seat['remaining'] ) ),
						esc_html( number_format_i18n( (int) $topbar_seat['total'] ) )
					);
				?></span>
			</div>
			<?php endif; ?>
			<?php if ( $settings_item ) : ?>
				<a class="<?php echo esc_attr( $topbar_settings_class ); ?>"
				   href="<?php echo esc_url( $topbar_settings_href ); ?>">
					<span class="oab-tab-icon" aria-hidden="true"><?php echo esc_html( strtoupper( substr( $topbar_settings_label, 0, 1 ) ) ); ?></span>
					<span class="oab-tab-label"><?php echo esc_html( $topbar_settings_label ); ?></span>
				</a>
			<?php endif; ?>
			<?php if ( $show_docs_link ) : ?>
				<a class="oab-link" href="https://beky.io/docs" target="_blank" rel="noopener">
					<?php esc_html_e( 'Docs', 'beky-cache-pilot' ); ?> ↗
				</a>
			<?php endif; ?>
		</div>
	</header>

	<div class="oab-shell">
		<main class="oab-main">
			<?php if ( $has_in_page_sidebar && ! empty( $nav_items ) && ! $hide_feature_tabnav ) : ?>
				<nav class="oab-tabnav" aria-label="<?php esc_attr_e( 'Settings sections', 'beky-cache-pilot' ); ?>">
					<?php if ( $nav_label ) : ?>
						<span class="oab-tabnav-label"><?php echo esc_html( $nav_label ); ?></span>
					<?php endif; ?>
					<?php foreach ( $nav_items as $item ) :
						$is_active = ( $item['slug'] === $active_feature_slug && $item['key'] === $section );
						?>
						<a class="oab-tab <?php echo $is_active ? 'is-active' : ''; ?>" href="<?php echo esc_url( $item['href'] ); ?>">
							<span class="oab-tab-icon" aria-hidden="true"><?php echo esc_html( strtoupper( substr( $item['label'], 0, 1 ) ) ); ?></span>
							<span class="oab-tab-label"><?php echo esc_html( $item['label'] ); ?></span>
						</a>
					<?php endforeach; ?>
				</nav>
			<?php endif; ?>

			<?php
			if ( $is_feature_section && $current_feature && isset( $current_feature->sections[ $section ]['view'] ) ) {
				$view_path = (string) $current_feature->sections[ $section ]['view'];
				if ( file_exists( $view_path ) ) {
					$feature  = $current_feature;
					$settings = $platform->registry->service( $current_feature->slug, 'settings' );
					$settings = $settings ? $settings->get() : [];
					if ( $current_feature->requires_license ) {
						$license_svc = $platform->registry->service( $current_feature->slug, 'license' );
						$credits_svc = $platform->registry->service( $current_feature->slug, 'credits' );
						$state       = $license_svc instanceof License ? $license_svc->state() : [];
						$credits     = $credits_svc instanceof Credits ? $credits_svc->summary() : [];
					} else {
						$state   = [ 'status' => 'ready' ];
						$credits = [];
					}
					include $view_path;
				} else {
					echo '<div class="oab-card"><p>' . esc_html__( 'Section view not found.', 'beky-cache-pilot' ) . '</p></div>';
				}
			} else {
				$partial = BEKY_PLATFORM_DIR . 'admin/views/section-' . $section . '.php';
				if ( file_exists( $partial ) ) {
					include $partial;
				} else {
					echo '<div class="oab-card"><p>' . esc_html__( 'Section not found.', 'beky-cache-pilot' ) . '</p></div>';
				}
			}
			?>
		</main>
	</div>

	<div id="oab-toast" class="oab-toast" role="status" aria-live="polite"></div>
</div>

