<?php
/**
 * Account-wide billing — one Stripe Customer Portal for the whole account,
 * plan grids per registered feature plugin (loaded via REST).
 *
 * @package Beky_Platform
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View template variables.

use Beky\Platform\Admin;
use Beky\Platform\License;

$features = $platform->registry->all();
?>
<section class="oab-section">
	<?php /* Page H1 + description moved to the platform header (wordmark + info tooltip). */ ?>

	<?php foreach ( $features as $f ) :
		if ( ! $f->requires_license ) {
			continue;
		}
		/** @var License $license */
		$license   = $platform->registry->service( $f->slug, 'license' );
		if ( ! $license instanceof License ) {
			continue;
		}
		$state     = $license->state();
		$is_active = $license->is_active();
		?>
		<div class="oab-card">
			<?php /* translators: %s: plugin name */ ?>
			<h2><?php echo esc_html( sprintf( __( '%s plans', 'beky-cache-pilot' ), $f->name ) ); ?></h2>
			<p class="oab-muted"><?php esc_html_e( 'Choose a plan to purchase a new license on your account. Each purchase creates a separate license key — your existing licenses stay active.', 'beky-cache-pilot' ); ?></p>

			<div class="oab-plans">
				<?php
				// Seed values for the v1 catalogue; the server's /billing/plans
				// endpoint is authoritative once wired up.
				$plans = [
					[ 'id' => 'starter',  'name' => 'Starter',  'price_m' => 19,  'price_y' => 190,  'seats' => 1,  'features' => [ 'All AI operations', '5 000 monthly credits', '1 site' ] ],
					[ 'id' => 'pro',      'name' => 'Pro',      'price_m' => 49,  'price_y' => 490,  'seats' => 5,  'features' => [ '25 000 monthly credits', '5 sites', 'Carry-over 1 month' ], 'popular' => true ],
					[ 'id' => 'business', 'name' => 'Business', 'price_m' => 99,  'price_y' => 990,  'seats' => 10, 'features' => [ '60 000 monthly credits', '10 sites', 'Priority routing' ] ],
					[ 'id' => 'agency',   'name' => 'Agency',   'price_m' => 249, 'price_y' => 2490, 'seats' => 30, 'features' => [ '200 000 monthly credits', '30 sites', 'Priority support' ] ],
				];
				foreach ( $plans as $p ) :
					$on_this_site = $is_active && $state['plan'] === $p['id'];
					$popular      = ! empty( $p['popular'] ) && ! $on_this_site;
					?>
					<div class="oab-plan <?php echo $on_this_site ? 'is-current' : ''; ?>">
						<?php if ( $on_this_site ) : ?>
							<span class="oab-plan-badge"><?php esc_html_e( 'Active on this site', 'beky-cache-pilot' ); ?></span>
						<?php elseif ( $popular ) : ?>
							<span class="oab-plan-badge"><?php esc_html_e( 'Most popular', 'beky-cache-pilot' ); ?></span>
						<?php endif; ?>
						<h3><?php echo esc_html( $p['name'] ); ?></h3>
						<div class="oab-price">
							<span class="oab-currency">$</span><span class="oab-amount"><?php echo esc_html( (string) $p['price_m'] ); ?></span><span class="oab-per">/mo</span>
						</div>
						<div class="oab-price-y"><?php
						/* translators: %d: annual price in US dollars */
						echo esc_html( sprintf( __( 'or $%d billed annually', 'beky-cache-pilot' ), (int) $p['price_y'] ) );
						?></div>
						<ul class="oab-feature-list">
							<?php foreach ( $p['features'] as $feature_text ) : ?>
								<li><?php echo esc_html( $feature_text ); ?></li>
							<?php endforeach; ?>
						</ul>
						<button class="oab-btn oab-btn-primary"
							data-plugin-slug="<?php echo esc_attr( $f->slug ); ?>"
							data-plan-id="<?php echo esc_attr( $p['id'] ); ?>"
							data-checkout="month">
							<?php echo $on_this_site ? esc_html__( 'Buy another license', 'beky-cache-pilot' ) : esc_html__( 'Choose plan', 'beky-cache-pilot' ); ?>
						</button>
					</div>
				<?php endforeach; ?>
			</div>
		</div>

		<?php
		$topup_res = $platform->billing->topups( $f->slug );
		$topups    = is_array( $topup_res['data']['topups'] ?? null ) ? $topup_res['data']['topups'] : [];
		if ( ! empty( $topups ) ) :
		?>
		<div class="oab-card oab-topups-container">
			<h2><?php esc_html_e( 'One-time Credit Packs', 'beky-cache-pilot' ); ?></h2>
			<p class="oab-muted"><?php esc_html_e( 'Instantly add non-expiring credits to your wallet. These credits never expire and roll over indefinitely.', 'beky-cache-pilot' ); ?></p>
			
			<div class="oab-topups">
				<?php foreach ( $topups as $pack ) : ?>
					<div class="oab-topup-pack">
						<h3><?php echo esc_html( $pack['name'] ); ?></h3>
						<div class="oab-price">
							<span class="oab-currency">$</span><span class="oab-amount"><?php echo esc_html( (string) ( $pack['price_cents'] / 100 ) ); ?></span>
						</div>
						<div class="oab-topup-credits">
							<span class="dashicons dashicons-database"></span>
							<strong><?php echo esc_html( number_format_i18n( $pack['credits'] ) ); ?></strong> <?php esc_html_e( 'credits', 'beky-cache-pilot' ); ?>
						</div>
						<button class="oab-btn oab-btn-primary oab-topup-btn"
							data-plugin-slug="<?php echo esc_attr( $f->slug ); ?>"
							data-pack-id="<?php echo esc_attr( $pack['id'] ); ?>"
							data-topup="true">
							<?php esc_html_e( 'Buy credits', 'beky-cache-pilot' ); ?>
						</button>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
		<?php endif; ?>
	<?php endforeach; ?>
</section>
