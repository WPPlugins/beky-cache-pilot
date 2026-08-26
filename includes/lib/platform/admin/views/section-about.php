<?php
/**
 * About section — platform-wide environment + registered plugins.
 *
 * @package Beky_Platform
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View template variables.

use Beky\Platform\Platform;
?>
<section class="oab-section">
	<?php /* Page H1 + description moved to the platform header (wordmark + info tooltip). */ ?>

	<div class="oab-grid oab-grid-2">
		<div class="oab-card">
			<h2><?php esc_html_e( 'System status', 'beky-cache-pilot' ); ?></h2>
			<ul class="oab-meta-list">
				<li><span><?php esc_html_e( 'Version', 'beky-cache-pilot' ); ?></span><strong><?php echo esc_html( BEKY_PLATFORM_VERSION ); ?></strong></li>
				<li><span><?php esc_html_e( 'API base', 'beky-cache-pilot' ); ?></span><strong><code><?php echo esc_html( Platform::api_base() ); ?></code></strong></li>
				<li><span><?php esc_html_e( 'Site ID', 'beky-cache-pilot' ); ?></span><strong><code><?php echo esc_html( Platform::site_id() ); ?></code></strong></li>
			</ul>
		</div>
		<div class="oab-card">
			<h2><?php esc_html_e( 'Environment', 'beky-cache-pilot' ); ?></h2>
			<ul class="oab-meta-list">
				<li><span>WordPress</span><strong><?php echo esc_html( get_bloginfo( 'version' ) ); ?></strong></li>
				<li><span>PHP</span><strong><?php echo esc_html( PHP_VERSION ); ?></strong></li>
				<li><span>Site URL</span><strong><?php echo esc_html( home_url( '/' ) ); ?></strong></li>
			</ul>
		</div>
	</div>

	<div class="oab-card oab-mt">
		<h2><?php esc_html_e( 'Registered plugins', 'beky-cache-pilot' ); ?></h2>
		<?php if ( $platform->registry->all() ) : ?>
			<table class="oab-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Plugin', 'beky-cache-pilot' ); ?></th>
						<th><?php esc_html_e( 'Slug', 'beky-cache-pilot' ); ?></th>
						<th><?php esc_html_e( 'Version', 'beky-cache-pilot' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $platform->registry->all() as $f ) : ?>
						<tr>
							<td><?php echo esc_html( $f->name ); ?></td>
							<td><code><?php echo esc_html( $f->slug ); ?></code></td>
							<td><?php echo esc_html( $f->version ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php else : ?>
			<p class="oab-muted"><?php esc_html_e( 'No feature plugins registered yet.', 'beky-cache-pilot' ); ?></p>
		<?php endif; ?>
	</div>
</section>
