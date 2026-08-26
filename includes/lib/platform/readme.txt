=== Beky Platform ===
Contributors: beky
Tags: license, subscription, stripe, framework, companion
Requires at least: 6.2
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.0.8
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Companion plugin for the Beky catalogue. Manages licenses, subscriptions, credits and updates from a single dashboard.

== Description ==

Beky Platform is a free companion plugin required by every Beky feature plugin (AI Blog, future SEO Toolkit, etc.). It provides:

* A unified **Settings → Beky** dashboard for every installed plugin
* License activation / deactivation / multi-site seat management
* Stripe Customer Portal access for plan changes, invoices and refunds
* Per-plugin credit ledger surfacing (credits are debited server-side)
* Update gating — feature plugins only see updates while their subscription is active
* Per-plugin settings sync (last-write-wins) so reinstalls restore instantly
* Platform-wide diagnostic log (secrets redacted)

The platform itself is free. Feature plugins ship separately and require an active subscription for AI calls and updates. Plans start at $19/month with a 30-day money-back guarantee.

== Installation ==

1. Install and activate Beky Platform.
2. Install and activate any Beky feature plugin (e.g. Beky AI Blog).
3. Visit *Beky → Licenses* and paste your license key for that plugin.

== Changelog ==

= 1.0.0 =
* Initial release.

== Privacy ==

The platform makes outbound HTTPS requests to https://api.beky.io for license validation, settings sync, plugin updates, and AI proxying. See https://beky.io/privacy.
