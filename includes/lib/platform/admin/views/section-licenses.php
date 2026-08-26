<?php
/**
 * Licenses tab — per-plugin activation and subscription management.
 *
 * @package Beky_Platform
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View template variables.

$plugins    = $platform->licenses_page_plugins();
$any_active = false;

foreach ( $plugins as $p ) {
	$license = $platform->license_for( $p['slug'] );
	if ( $license && $license->is_active() ) {
		$any_active = true;
		break;
	}
}

$card_partial = BEKY_PLATFORM_DIR . 'admin/views/partials/license-card.php';
?>
<section class="oab-section opl-licenses">
	<?php if ( empty( $plugins ) ) : ?>
		<div class="oab-card">
			<p class="oab-muted">
				<?php esc_html_e( 'No Beky plugins are available right now. Check back later or contact support.', 'beky-cache-pilot' ); ?>
			</p>
		</div>
	<?php else : ?>
		<div class="oab-card oab-card--tinted opl-licenses-intro">
			<p class="oab-muted opl-licenses-intro-text">
				<?php esc_html_e( 'Each WordPress site uses one license key. Paste the key you want for this site — other licenses on your account are not affected.', 'beky-cache-pilot' ); ?>
			</p>
		</div>

		<?php if ( $any_active ) : ?>
			<div class="oab-card oab-card--gradient opl-billing-card">
				<div class="opl-billing-copy">
					<h2><?php esc_html_e( 'Billing & subscriptions', 'beky-cache-pilot' ); ?></h2>
					<p class="oab-muted">
						<?php esc_html_e( 'Update payment methods, change plans, view invoices, or manage renewals in the Stripe Customer Portal.', 'beky-cache-pilot' ); ?>
					</p>
				</div>
				<button type="button" class="oab-btn oab-btn-primary" id="oab-billing-portal">
					<?php esc_html_e( 'Open billing portal', 'beky-cache-pilot' ); ?>
				</button>
			</div>
		<?php endif; ?>

		<div class="opl-license-stack">
			<?php
			foreach ( $plugins as $p ) {
				if ( is_readable( $card_partial ) ) {
					include $card_partial;
				}
			}
			?>
		</div>
	<?php endif; ?>
</section>
