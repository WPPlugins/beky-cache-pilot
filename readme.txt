=== Beky Cache Pilot ===
Contributors: bekyplugins
Tags: performance, optimization, cache, preload, compatibility
Requires at least: 6.3
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.2.2
License: GPLv2+
License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html

Compatibility-first WordPress performance for Elementor, Divi, Bricks, Beaver Builder, and WooCommerce — fast sites that do not break your builder.

== Affiliation ==

Beky Cache Pilot is a product of [Beky](https://beky.io/). Official site: [beky.io](https://beky.io/). Documentation: [beky.io/docs](https://beky.io/docs). Support: support@beky.io

== Description ==

https://vimeo.com/1229513794/2bfc509d0c

Beky Cache Pilot is built for compatibility first: Safe Mode is enabled by default, builder detection runs before caching, and each module can be enabled independently — so you get Core Web Vitals gains without breaking editors, dynamic widgets, or checkout flows.

Works on any hosting. No server lock-in. No aggressive defaults.

= What's new =

* **Elementor pages with static dynamic tags are now cached** — Buttons and links using Elementor's "Internal URL" (and other tags that are the same for every visitor, such as site and post titles, URLs, and the site logo) no longer force a page to skip the cache. Tags that change per visitor or over time still bypass it.
* **Full page cache works on more themes** — Pages on block themes and lightweight classic themes are now cached, not only page-builder pages.
* **Optimization Intelligence** — Measure real LCP, CLS, INP, FCP, and TTFB and apply one-click, reversible fixes for layout shifts and slow LCP.
* **Static asset cache** — Optionally serve CSS, JavaScript, fonts, and images from a local cache with long-lived browser cache headers.
* **Lighter pages** — The theme stylesheet is no longer downloaded twice, and no broken Google Fonts request is added to sites that don't use Google Fonts.

= Why Beky Cache Pilot? =

* **Builder-safe full page cache** — Detects Elementor, Divi, Bricks, Beaver Builder, and WP Bakery. Scans Elementor pages for real dynamic triggers (menus, carts, forms) and only bypasses cache when needed. Static builder pages can be cached when safe.
* **Safe Mode on by default** — Conservative optimizations until you explicitly opt in.
* **WooCommerce that actually works** — Automatic bypass on cart, checkout, account, and dynamic product queries. Personalized cart markup is stripped from stored HTML. Shop assets load only where needed.
* **Smart conditional asset unloading** — One-click presets for Contact Form 7, WooCommerce, Elementor core, Elementor Swiper (carousel only), Elementor gallery, WP Bakery, Beaver Builder, and SiteOrigin Page Builder.
* **Site-aware LCP optimization** — Hero detection understands Elementor backgrounds, Divi, Bricks, WooCommerce product galleries, and WordPress core blocks.
* **Built-in performance audit** — Detects oversized images, third-party scripts, unused plugin CSS, and render-blocking resources — with actionable recommendations linked to settings.
* **Logged-in caching without duplicate pools** — One optimized guest HTML pool per URL. Logged-in visitors receive personalization on cache HIT (admin bar and user tokens restored live).
* **Modern React dashboard** — Clear modules for cache, optimization, asset unloading, preload, compatibility, performance audit, and tools. REST API–backed settings.
* **Optimization Intelligence** — A lightweight probe measures real LCP, CLS, INP, FCP, and TTFB, pinpoints the elements causing layout shifts or slow LCP, and offers one-click, reversible fixes. Real-visitor measurement (RUM) is off by default.
* **Static asset cache** — Optionally serves theme, plugin, upload, and third-party CSS/JS/fonts/images from a local cache with long-lived browser cache headers.
* **Modular by design** — Enable only what you need. Page cache, LCP/FCP optimizations, and asset unloading work independently.

= How it works =

Beky Cache Pilot detects your active page builder, scans for truly dynamic content, and only caches what is safe. You get full page cache, smart asset unloading, LCP/FCP optimization, and a built-in performance audit on standard WordPress hosting (Apache, nginx, or managed hosts).

= Full page cache =

* Static HTML cache with mobile and desktop variants
* Cache warming on publish
* Configurable cache lifetime and query-parameter exclusions
* Builder query vars excluded by default (Visual Composer, Beaver Builder previews, and more)
* Debug-friendly cache status for front-end requests

= Asset optimization =

* CSS minification and JavaScript defer
* Lazy loading and responsive image optimization (srcset/sizes)
* Third-party script delay (Google Analytics, GTM, Facebook, Hotjar, HubSpot, Clarity, and custom patterns)
* FCP / Speed Index optimization for render-blocking resources
* Critical resource preloading and resource hints
* TTFB link preload for LCP candidates
* CLS protection: reserved space for images, embeds, and Elementor background videos, plus font-display: swap

= Builder and e-commerce compatibility =

Beky Cache Pilot ships dedicated compatibility adapters for:

* Elementor (dynamic content scanner and safe cache policy)
* Divi Builder
* Bricks
* Beaver Builder and WP Bakery (standard builder adapter)
* WooCommerce (shop, product, cart, checkout, and account routes)

The compatibility tab in the dashboard shows detected builders and active adapters.

= Who is Beky Cache Pilot for? =

* **Agencies** — Deploy once across Elementor, Divi, Bricks, and WooCommerce sites.
* **Elementor users** — Cache static Elementor pages without breaking dynamic widgets.
* **WooCommerce stores** — Faster shop pages with a safe checkout.
* **Site owners who want a cautious rollout** — Safe Mode first. Speed second.
* **Developers** — REST API settings, WordPress filters throughout, and a modular PHP architecture.

== Installation ==

1. Upload the `beky-cache-pilot` folder to the `/wp-content/plugins/` directory, or install through the WordPress Plugins screen.
2. Activate the plugin through the **Plugins** screen in WordPress.
3. Go to **Beky → Cache Pilot** in the admin menu to open the dashboard.
4. Enable **Full page cache** on the Cache tab when you are ready.
5. Review the **Compatibility** tab to confirm your builder was detected.
6. Run a **Performance audit** to see recommended optimizations.

== Source Code ==

The React admin dashboard source is in `src/dashboard/`. Build with:

  npm install
  npm run build

Requires Node.js 18+. Uses @wordpress/scripts (webpack). Compiled assets are shipped in `assets/build/` for production installs.

== External services ==

= Beky API (api.beky.io) =

When the Beky Platform companion is active, the plugin may connect to `https://api.beky.io/api/v1` for license validation, settings sync, and plugin update checks. Data sent includes your site URL, plugin version, and license key (when you activate a license). Terms: https://beky.io/terms — Privacy: https://beky.io/privacy

= Beky storefront (beky.io) =

License purchase and account management links may open [beky.io](https://beky.io/). No data is sent until you visit those pages in your browser. Sales inquiries: sales@beky.io

= Stripe =

Subscription checkout and the customer billing portal (when licensed features use billing) are handled on Stripe-hosted pages. Billing is initiated only by a site administrator. Privacy: https://stripe.com/privacy — Terms: https://stripe.com/legal

= Static asset cache: external assets (optional) =

When the static asset cache is enabled and "mirror external assets" is on, your server downloads the CSS, JavaScript, font, and image files that your pages already load from third-party hosts (for example Google Fonts or a CDN) and serves local copies. Only the public file URL is requested; no visitor or site data is sent. You can exclude hosts or turn external mirroring off in the Cache tab. Each host's own privacy policy applies to those requests.

= Optimization Intelligence (local only) =

The performance probe reports page-speed metrics and the page element involved (tag, CSS selector, media URL) to your own site's REST API. Real-visitor measurement is off by default and sampled when enabled. The data is stored in your WordPress database only and is never sent to Beky or any third party.

= Third-party scripts (optional delay feature) =

When you enable third-party script delay, the plugin defers loading of scripts matching patterns you configure (defaults include Google Analytics, Google Tag Manager, Facebook, Hotjar, HubSpot, and Microsoft Clarity). Those services load in the visitor's browser per your site configuration; the plugin does not send visitor data to those providers from your server. See each provider's privacy policy for details.

== Frequently Asked Questions ==

= Will Beky Cache Pilot break my Elementor or Divi layouts? =

Beky Cache Pilot is designed for compatibility first. Safe Mode is enabled by default, and the plugin scans Elementor pages for dynamic widgets before deciding whether to cache. Editor, preview, and builder query requests are always bypassed.

= Does it work with WooCommerce cart and checkout? =

Yes. Cart, checkout, my account, and dynamic product listing queries bypass the cache automatically. WooCommerce mini-cart markup is neutralized in stored HTML so cached pages do not serve stale cart state.

= Do I need LiteSpeed or a specific host? =

No. Beky Cache Pilot works on shared hosting, nginx, Apache, Cloudways, Kinsta, and other common WordPress environments.

= Can I use page cache without aggressive asset optimization? =

Yes. Modules are independent. You can enable full page cache alone, or combine it with LCP optimization, asset unloading, and other features as needed.

= Does it cache logged-in users? =

Optionally. When enabled, logged-in visitors can receive cache HITs with live personalization (admin bar and user-specific tokens injected on serve) from a single guest HTML pool per URL.

= What page builders are supported? =

Elementor, Divi, Bricks, Beaver Builder, WP Bakery (Visual Composer), and SiteOrigin Page Builder, with WooCommerce compatibility for shop sites.

== Screenshots ==

1. Dashboard overview — cache status, asset optimization, Safe Mode, and detected builder at a glance.
2. Cache settings — full page cache, lifetime, warming, and exclusions.
3. Optimization settings — CSS, JS, images, LCP, FCP, and third-party script delay.
4. Asset unloading — smart presets for common plugins and page builders.
5. Performance audit — diagnostics with actionable recommendations.
6. Compatibility — builder detection and active adapters.

== Changelog ==

= 1.2.2 =
* Fixed: With "Serve cache to logged-in users" on, a page first opened by a logged-in user could be cached with content only logged-in users may see (members-only sections, page-builder visibility rules, "Logged in as", edit links) and shown to visitors; only the admin bar was removed. Pages rendered for a logged-in user are no longer stored; logged-in users still get pages cached from visitors' views, with their admin bar added. Pages already stored this way are cleared when the plugin updates.

= 1.2.1 =
* Fixed: Sitemap preload also queued the images and files listed in a sitemap (SEOPress, Yoast and others list page images inside it) as pages to warm. It now takes only pages, and also looks for SEOPress's /sitemaps.xml.
* Fixed: Changing Instant navigation did not clear cached pages, so they kept the previous setting until they expired.
* Fixed: "Mirror external assets" also copied other sites' scripts (for example a JotForm, payment or analytics embed). A copy goes stale when the provider updates it, and one without a file extension was stored as .bin and sent as application/octet-stream, which browsers can refuse to run. Other sites' scripts now always load from their provider; stylesheets, fonts and images are still copied, and files without an extension are typed from their content (or left alone).

= 1.2.0 =
* New: Serve cached pages before WordPress loads. A small advanced-cache.php drop-in (with WP_CACHE added to wp-config.php) answers cached pages in a few milliseconds instead of loading WordPress, every plugin and the theme first. It stays off on hosts with their own page cache (WP Engine, Kinsta, Pantheon, Flywheel, WordPress.com), never replaces another plugin's drop-in, and is removed when turned off or when the plugin is deactivated.
* New: Pre-compressed (gzip) copies of cached pages, sent several times smaller, plus Last-Modified / 304 Not Modified responses.
* New: Saving a post also purges its category, tag and other term archives (and parent terms), author and date archives, the home and blog pages with their next listing pages, and feeds.
* New: Preload from the XML sitemap (WordPress, Yoast, Rank Math or a custom address): cache warming walks the whole site in batches, and starts a new pass after each full purge.
* New: Instant navigation with the Speculation Rules API: the next page is prefetched (or prerendered) while the visitor hovers its link. Cart, checkout, account and logout links are never loaded ahead.
* New: Database cleanup (old revisions, auto-drafts, trash, spam, expired transients, leftover post data, optional table optimization), on demand, weekly or monthly, and with `wp cache-pilot db`.
* New: CDN address rewrite for theme, plugin and WordPress files.
* New: Settings export and import (dashboard and `wp cache-pilot settings export|import`); secrets are never exported.
* New: Multisite support: separate page cache per site, network-wide activation, `wp cache-pilot purge --network`, network uninstall.
* New: X-Beky-Cache response header (HIT, MISS, BYPASS), 7-day hit rate on the dashboard, and a warning (also in Site Health) when scheduled tasks are not running.
* Note: on sites updating from an earlier version, early serving, link prefetching and sitemap preload start switched off, so the update does not change what visitors get. Switch them on under Cache → Speed. New installs have them on.
* Early serving sends the same response headers as WordPress (security headers included). It leaves to WordPress any page that set a cookie, that another plugin's output filter rewrites (LiteSpeed Cache, http-to-https fixers, minifiers), or whose file is not exactly as written.
* Fixed: Pages rendered for one visitor were cached and could be shown to everyone: an unlocked password-protected post, a WooCommerce or Easy Digital Downloads cart, or a commenter's saved name and email. These visitors now always get a fresh page, password-protected posts are never cached, and pages already cached this way are cleared when the plugin updates.
* Fixed: Unpublishing, trashing, deleting or changing the address of a post left its old address cached.
* Fixed: A cache file could be stored incomplete when the disk was full.
* Fixed: A PHP fatal error could occur while the plugin itself was being updated, if a page builder cleared its CSS during the update.
* Fixed: PHP 8.5 deprecation notice in the static asset cache.
* Fixed: Activating with WP-CLI skipped the plugin's setup.
* Developers: unit test suite (PHPUnit) run in CI on PHP 7.4 and 8.3.

= 1.1.1 =
* New: cPanel NGINX cache support. On cPanel servers that run NGINX in front of Apache (ea-nginx), Cache Pilot now finds the NGINX cache and clears it through cPanel's own API with every purge. No setup needed.
* Fixed: The "Request /purge/<url>" Nginx method reported success on servers without a purge module, where the request was answered by WordPress itself. It now reports that no purge handler is installed.

= 1.1.0 =
* New: Server & CDN cache. Every purge now also clears the host's page cache (WP Engine, Kinsta, SiteGround, Cloudways Breeze, Pantheon, Nginx Helper), an Nginx FastCGI or Varnish proxy cache (by deleting cache files or sending purge requests), and Cloudflare (API token; the zone is found from the site's domain). Saving a post purges only that post's URLs.
* New: "Purge everything" button: also regenerates Elementor and Beaver Builder CSS and flushes the object cache; can reset PHP OPcache.
* Fixed: After a Tailwind build or theme deploy changed a CSS file without changing its version, the static asset cache kept serving the old file, so pages looked broken. Mirrored files now follow the file on disk.
* New: Theme and plugin CSS/JS URLs carry the file's modification time in ?ver=, so browsers and CDNs load a rebuilt file right away.
* New: Caches are purged when the active theme's CSS/JS changes on disk and after plugin, theme or core updates.
* New: "Cache Pilot" admin bar menu: clear this page, clear all cache, or purge everything, with the result shown in the menu.
* New: WP-CLI command: `wp cache-pilot purge [<url>...] [--post=<id>] [--everything] [--local-only]`, `wp cache-pilot warm`, `wp cache-pilot status`, `wp cache-pilot check-assets`, and `wp cache-pilot cloudflare test|set-token` (token read from STDIN).
* Fixed: Inside the Beky menu, reloading the dashboard, using Back, or opening a shared link always showed the Cache tab. Each tab now has its own address.
* Fixed: Deactivating the plugin with WP-CLI left its scheduled tasks and .htaccess rules behind.

= 1.0.7 =
* Fixed: Other plugins' admin pages whose address starts with "orthoplex-" (for example Tools → Orthoplex Agent) were redirected to a Beky page that does not exist and showed "Sorry, you are not allowed to access this page." Old Orthoplex bookmarks are now redirected only when a matching Beky page exists, and registered pages are never redirected.
* Updated the bundled Beky Platform library.

= 1.0.6 =
* Fixed: Requests made by the cache warmer are now recognised with a secret, site-specific token, so a visitor can no longer fake a warmer request to stop the cache from being purged.
* Fixed: A background warm that finds another warm already running is retried later instead of being dropped.
* Fixed: A pending background warm is kept if it cannot be moved to an earlier time.
* Fixed: Two WP-Cron workers picking up the same queued warm no longer run it twice in a row.
* Fixed: PHP warnings when cache folders are removed while a purge is running.

= 1.0.5 =
* Fixed: Cache warming could tie up a PHP worker for many minutes and, on Elementor sites, restart itself in a loop. Warming after a style change, a page save, or "Warm cache now" now runs in the background through WP-Cron instead of inside the request that triggered it.
* Fixed: Only one warm run can happen at a time on a site, and a run stops after 2 minutes. Each page request times out after 10 seconds (was 45).
* Fixed: Requests made by the cache warmer no longer purge the cache or start another warm run.
* Improved: Several saves or builder cache clears in a row now produce a single warm run about 2 minutes later.

= 1.0.4 =
* Fixed: A PHP fatal error (ArgumentCountError in HookCompat) when WP-Cron ran the scheduled cache warm and cache expiration cleanup jobs. These background jobs now run normally again.

= 1.0.3 =
* Added a product video and a "What's new" section to the plugin description. No code changes.

= 1.0.2 =
* New: Optimization Intelligence — measures LCP, CLS, INP, FCP, and TTFB, attributes layout shifts and slow LCP elements, and offers one-click, reversible fixes.
* New: Static asset cache with local mirroring and long-lived browser cache headers (off by default).
* New: CLS layout optimizer — reserves space for images, embeds, and Elementor background videos; font-display: swap.
* Improved: LCP detection and preloading, asset unloading presets and conditions, and cache invalidation.
* Improved: Dashboard text fields now save when you leave the field.
* Improved: Cache Pilot notices now render only inside Cache Pilot screens (never on the global admin notice area), and every PHP file has a direct-access guard.
* Security: the public performance beacon is rate limited, validates and clips all input, and only accepts media from your own site; the lab probe only runs against your own site; external asset downloads refuse private network addresses.
* Updated the bundled Beky Platform library.
* Fixed: Full page cache now stores pages on block themes and lightweight classic themes (previously only builder-heavy pages with 5+ stylesheets were cached).
* Fixed: The static asset cache now mirrors CSS and JavaScript files (they were rejected as text/plain).
* Fixed: The preconnect hint to fonts.googleapis.com is no longer turned into a broken font stylesheet request.
* Fixed: JavaScript files get long-lived browser cache headers on Apache servers that send them as text/javascript.
* Fixed: Cache Pilot status notices now show on the Cache Pilot screen when running inside the Beky menu.
* Fixed: "Translation loading triggered too early" notice on WordPress 6.7+.
* Fixed: Uninstalling from WP-CLI now removes all plugin data, and uninstall removes the .htaccess files Cache Pilot created.
* Fixed: Elementor pages whose only dynamic tags are static (for example buttons using the "Internal URL" option) are now cached; tags that change per visitor or over time still bypass the cache. Pages scanned by an earlier version are re-scanned automatically.
* Fixed: The critical stylesheet preload now uses the exact enqueued URL (including ?ver=), so the theme stylesheet is no longer downloaded twice, and nothing is preloaded when the theme does not load style.css.
* Fixed: Classic-theme pages that were not built with a page builder are cached even when a page builder plugin is active.

= 1.0.1 =
* Declared compatibility with WordPress 7.1.

= 1.0.0 =
* Initial release: full page cache, asset optimization, conditional asset unloading, LCP/FCP optimization, performance audit, and builder compatibility layer.

== Upgrade Notice ==

= 1.0.7 =
Fixes "Sorry, you are not allowed to access this page" on other plugins' admin pages whose address starts with "orthoplex-". Recommended for all sites.

= 1.0.6 =
Hardens the cache warming fix from 1.0.5: warmer requests can no longer be faked, and queued warms are no longer dropped or doubled. Recommended for all sites.

= 1.0.5 =
Important fix: stops cache warming from holding server workers for minutes and from looping on Elementor sites. Recommended for all sites.

= 1.0.4 =
Bug fix: stops a PHP fatal error during scheduled cache warming and cache cleanup. Recommended for all sites.

= 1.0.3 =
Documentation-only update (plugin description and video). No code changes from 1.0.2.

= 1.0.2 =
Adds Optimization Intelligence, a static asset cache, and CLS fixes. The static asset cache and real-visitor measurement are off by default; review the new Cache and Optimization tab settings after updating.

= 1.0.1 =
Compatibility update for WordPress 7.1. No functional changes from 1.0.0.

= 1.0.0 =
Initial release of Beky Cache Pilot. Enable Safe Mode and review compatibility detection before turning on full page cache on production sites.
