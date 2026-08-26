<?php
/**
 * Audit log viewer. Calls the platform's /audit REST proxy on load,
 * which forwards to the central server's /me/audit. Read-only view.
 *
 * @package Beky_Platform
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View template variables.
?>
<section class="oab-section">
	<?php /* Page H1 + description moved to the platform header (wordmark + info tooltip). */ ?>

	<div class="oab-card">
		<div class="oab-card-actions">
			<button class="oab-btn oab-btn-sm" id="oab-audit-refresh"><?php esc_html_e( 'Refresh', 'beky-cache-pilot' ); ?></button>
			<select id="oab-audit-filter" class="oab-btn oab-btn-sm oab-audit-filter">
				<option value=""><?php esc_html_e( 'All actors', 'beky-cache-pilot' ); ?></option>
				<option value="user"><?php esc_html_e( 'User', 'beky-cache-pilot' ); ?></option>
				<option value="plugin"><?php esc_html_e( 'Plugin', 'beky-cache-pilot' ); ?></option>
				<option value="stripe"><?php esc_html_e( 'Stripe', 'beky-cache-pilot' ); ?></option>
				<option value="cron"><?php esc_html_e( 'Cron', 'beky-cache-pilot' ); ?></option>
				<option value="system"><?php esc_html_e( 'System', 'beky-cache-pilot' ); ?></option>
			</select>
		</div>

		<div id="oab-audit-status" class="oab-muted oab-mt oab-text-sm">
			<?php esc_html_e( 'Loading…', 'beky-cache-pilot' ); ?>
		</div>

		<table class="oab-table oab-mt oab-audit-table" id="oab-audit-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Time', 'beky-cache-pilot' ); ?></th>
					<th><?php esc_html_e( 'Actor', 'beky-cache-pilot' ); ?></th>
					<th><?php esc_html_e( 'Action', 'beky-cache-pilot' ); ?></th>
					<th><?php esc_html_e( 'Outcome', 'beky-cache-pilot' ); ?></th>
					<th><?php esc_html_e( 'Details', 'beky-cache-pilot' ); ?></th>
				</tr>
			</thead>
			<tbody id="oab-audit-tbody"></tbody>
		</table>
	</div>
</section>
