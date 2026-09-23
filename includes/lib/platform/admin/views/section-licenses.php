<?php
/**
 * Licenses tab — per-plugin activation and subscription management.
 *
 * @package Beky_Platform
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View template variables.

use Beky\Platform\Admin;
use Beky\Platform\License;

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
					continue;
				}

				$slug    = (string) ( $p['slug'] ?? '' );
				$license = $slug ? $platform->license_for( $slug ) : null;
				if ( ! $license ) {
					continue;
				}

				$state     = $license->state();
				$status    = (string) ( $state['status'] ?? 'not_activated' );
				$is_active = 'active' === $status;
				$key       = $license->key();
				$marketing = (string) ( $p['marketing_url'] ?? '' );
				if ( '' === $marketing && method_exists( Admin::class, 'pricing_url' ) ) {
					$marketing = Admin::pricing_url( $slug );
				}
				if ( '' === $marketing ) {
					$marketing = 'https://beky.io/plugins/' . rawurlencode( $slug );
				}
				?>
				<div class="oab-card opl-license-card opl-tone-is-warn" data-license-card="<?php echo esc_attr( $slug ); ?>">
					<div class="opl-license-head">
						<div class="opl-license-identity">
							<span class="opl-license-badge" aria-hidden="true"><?php echo esc_html( strtoupper( substr( (string) ( $p['name'] ?? $slug ), 0, 1 ) ) ); ?></span>
							<div class="opl-license-meta-head">
								<h2 class="opl-license-title">
									<?php echo esc_html( (string) ( $p['name'] ?? $slug ) ); ?>
									<?php if ( ! empty( $p['version'] ) ) : ?>
										<span class="oab-muted oab-text-xs">v<?php echo esc_html( (string) $p['version'] ); ?></span>
									<?php endif; ?>
								</h2>
							</div>
						</div>
						<div class="oab-pill <?php echo $is_active ? 'is-ok' : 'is-warn'; ?>">
							<span class="oab-dot"></span><?php echo esc_html( Admin::status_label( $status ) ); ?>
						</div>
					</div>
					<div class="opl-license-toolbar">
						<input
							type="text"
							class="opl-license-key-input"
							data-license-input="<?php echo esc_attr( $slug ); ?>"
							placeholder="OAB-XXXX-XXXX-XXXX"
							value="<?php echo esc_attr( $is_active ? License::mask_key( $key ) : $key ); ?>"
							<?php echo $is_active ? 'disabled readonly' : ''; ?>
							autocomplete="off"
							spellcheck="false"
						>
						<div class="opl-license-actions">
							<?php if ( ! $is_active ) : ?>
								<button type="button" class="oab-btn oab-btn-primary" data-license-activate="<?php echo esc_attr( $slug ); ?>">
									<?php esc_html_e( 'Activate', 'beky-cache-pilot' ); ?>
								</button>
							<?php endif; ?>
							<a class="oab-btn" href="<?php echo esc_url( $marketing ); ?>" target="_blank" rel="noopener noreferrer">
								<?php esc_html_e( 'Get license', 'beky-cache-pilot' ); ?>
							</a>
						</div>
					</div>
				</div>
				<?php
			}
			?>
		</div>
	<?php endif; ?>
</section>
