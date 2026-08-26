<?php
/**
 * Account-wide dashboard — aggregates state across every registered plugin.
 *
 * Available vars: $platform.
 *
 * @package Beky_Platform
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View template variables.

use Beky\Platform\Admin;
use Beky\Platform\License;
use Beky\Platform\Credits;

$features          = $platform->registry->all();
$licenses_visible  = $platform->licenses_ui_visible();
$licensed_features = $platform->licensed_features();

$plugin_total = count( $features );
$plugin_ready = 0;
foreach ( $features as $f ) {
	if ( $platform->feature_is_ready( $f ) ) {
		$plugin_ready++;
	}
}

$licensed_total  = count( $licensed_features );
$licensed_active = 0;
$any_pending     = false;
foreach ( $licensed_features as $f ) {
	$license = $platform->registry->service( $f->slug, 'license' );
	if ( $license instanceof License ) {
		$state = $license->state();
		if ( 'active' === ( $state['status'] ?? '' ) ) {
			$licensed_active++;
		} elseif ( in_array( $state['status'] ?? '', [ 'pending', 'trial', 'grace' ], true ) ) {
			$any_pending = true;
		}
	}
}

$license_label = '';
$license_tone  = 'is-muted';
if ( $licenses_visible ) {
	if ( 0 === $licensed_total ) {
		$license_label = __( 'No licensed plugins', 'beky-cache-pilot' );
		$license_tone  = 'is-muted';
	} elseif ( $licensed_active === $licensed_total ) {
		$license_label = __( 'Activated', 'beky-cache-pilot' );
		$license_tone  = 'is-ok';
	} elseif ( $licensed_active > 0 ) {
		$license_label = __( 'Partial', 'beky-cache-pilot' );
		$license_tone  = 'is-warn';
	} elseif ( $any_pending ) {
		$license_label = __( 'Pending', 'beky-cache-pilot' );
		$license_tone  = 'is-warn';
	} else {
		$license_label = __( 'Not activated', 'beky-cache-pilot' );
		$license_tone  = 'is-bad';
	}
}

$kpi_columns = $licenses_visible ? 2 : 1;

/**
 * Resolve a plugin card description from the feature config or plugin header.
 */
$feature_card_description = static function ( $feature ): string {
	if ( '' !== $feature->description ) {
		return $feature->description;
	}
	if ( ! $feature->file || ! is_readable( $feature->file ) ) {
		return '';
	}
	if ( ! function_exists( 'get_plugin_data' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$data = get_plugin_data( $feature->file, false, false );
	return (string) ( $data['Description'] ?? '' );
};
?>
<section class="oab-section opd-dashboard">
	<?php if ( ! empty( $features ) ) : ?>
		<div class="opd-kpi-row opd-kpi-row--<?php echo (int) $kpi_columns; ?>">
			<div class="opd-kpi">
				<div class="oab-stat-label"><?php esc_html_e( 'Installed plugins', 'beky-cache-pilot' ); ?></div>
				<div class="oab-stat-value"><?php echo (int) $plugin_total; ?></div>
				<div class="oab-stat-sub">
					<?php
					/* translators: %d is the number of ready plugins. */
					printf( esc_html__( '%d ready to use', 'beky-cache-pilot' ), (int) $plugin_ready );
					?>
				</div>
			</div>

			<?php if ( $licenses_visible ) : ?>
				<div class="opd-kpi opd-tone-<?php echo esc_attr( $license_tone ); ?>">
					<div class="oab-stat-label"><?php esc_html_e( 'License status', 'beky-cache-pilot' ); ?></div>
					<div class="oab-stat-value opd-kpi-status"><?php echo esc_html( $license_label ); ?></div>
					<div class="oab-stat-sub">
						<?php
						if ( 'is-ok' === $license_tone ) {
							esc_html_e( 'All licensed plugins active', 'beky-cache-pilot' );
						} elseif ( 'is-warn' === $license_tone && $licensed_active > 0 ) {
							printf(
								/* translators: 1: active licensed plugins, 2: total licensed plugins */
								esc_html__( '%1$d of %2$d active', 'beky-cache-pilot' ),
								(int) $licensed_active,
								(int) $licensed_total
							);
						} elseif ( 'is-warn' === $license_tone ) {
							esc_html_e( 'Awaiting confirmation', 'beky-cache-pilot' );
						} elseif ( 'is-bad' === $license_tone ) {
							esc_html_e( 'Activate to unlock features', 'beky-cache-pilot' );
						}
						?>
					</div>
				</div>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<?php if ( empty( $features ) ) : ?>
		<div class="oab-card oab-card--tinted">
			<div class="oab-row-between">
				<div>
					<h2 style="margin: 0;"><?php esc_html_e( 'No feature plugins installed yet', 'beky-cache-pilot' ); ?></h2>
					<p class="oab-muted oab-mt-sm" style="margin-bottom: 0;">
						<?php esc_html_e( 'Install a Beky feature plugin (such as Cache Pilot or AI Blog) to see it here.', 'beky-cache-pilot' ); ?>
					</p>
				</div>
				<?php if ( $licenses_visible ) : ?>
					<a class="oab-btn oab-btn-primary" href="<?php echo esc_url( Admin::section_url( 'licenses' ) ); ?>">
						<?php esc_html_e( 'Browse catalogue', 'beky-cache-pilot' ); ?>
					</a>
				<?php else : ?>
					<a class="oab-btn oab-btn-primary" href="<?php echo esc_url( admin_url( 'plugin-install.php?s=beky&tab=search' ) ); ?>">
						<?php esc_html_e( 'Add plugins', 'beky-cache-pilot' ); ?>
					</a>
				<?php endif; ?>
			</div>
		</div>

	<?php else : ?>
		<div class="opd-plugin-grid">
			<?php foreach ( $features as $f ) :
				$first_section = $f->section_keys()[0] ?? '';
				$open_url      = $first_section ? Admin::section_url_feature( $f->slug, $first_section ) : '';
				$is_free       = ! $f->requires_license;
				$card_desc     = $feature_card_description( $f );
				?>
				<div class="oab-card opd-plugin-card<?php echo '' !== $card_desc ? ' opd-plugin-card--has-desc' : ''; ?>">
					<div class="oab-row-between opd-plugin-card__head">
						<div>
							<h2><?php echo esc_html( $f->name ); ?></h2>
							<div class="oab-muted oab-text-xs">v<?php echo esc_html( $f->version ); ?></div>
						</div>
						<?php if ( $is_free ) : ?>
							<div class="oab-pill is-ok">
								<span class="oab-dot"></span><?php esc_html_e( 'Ready', 'beky-cache-pilot' ); ?>
							</div>
						<?php else :
							/** @var License|null $license */
							$license = $platform->registry->service( $f->slug, 'license' );
							$status  = $license instanceof License ? $license->state()['status'] : 'not_activated';
							?>
							<div class="oab-pill <?php echo 'active' === $status ? 'is-ok' : 'is-muted'; ?>">
								<span class="oab-dot"></span><?php echo esc_html( Admin::status_label( $status ) ); ?>
							</div>
						<?php endif; ?>
					</div>

					<?php if ( '' !== $card_desc ) : ?>
						<p class="opd-plugin-card__desc"><?php echo esc_html( $card_desc ); ?></p>
					<?php endif; ?>

					<?php if ( ! $is_free && $license instanceof License ) :
						/** @var Credits|null $credits */
						$credits = $platform->registry->service( $f->slug, 'credits' );
						$state   = $license->state();
						$summary = $credits instanceof Credits ? $credits->summary() : [ 'total' => 0, 'remaining' => 0, 'percent_used' => 0 ];
						?>
						<ul class="oab-meta-list oab-mt">
							<?php if ( $state['plan'] ) : ?>
								<li><span><?php esc_html_e( 'Plan', 'beky-cache-pilot' ); ?></span><strong><?php echo esc_html( ucfirst( $state['plan'] ) ); ?></strong></li>
							<?php endif; ?>
							<?php if ( $state['seats'] ) : ?>
								<li><span><?php esc_html_e( 'Seats', 'beky-cache-pilot' ); ?></span><strong><?php echo esc_html( sprintf( '%d / %d', (int) $state['seats_used'], (int) $state['seats'] ) ); ?></strong></li>
							<?php endif; ?>
							<?php if ( $summary['total'] > 0 ) : ?>
								<li>
									<span><?php esc_html_e( 'Credits remaining', 'beky-cache-pilot' ); ?></span>
									<strong><?php echo esc_html( number_format_i18n( $summary['remaining'] ) ); ?></strong>
								</li>
							<?php endif; ?>
							<?php if ( $state['renewal_at'] ) : ?>
								<li><span><?php esc_html_e( 'Renews', 'beky-cache-pilot' ); ?></span><strong><?php echo esc_html( wp_date( get_option( 'date_format' ), (int) $state['renewal_at'] ) ); ?></strong></li>
							<?php endif; ?>
						</ul>

						<?php if ( $summary['total'] > 0 ) : ?>
							<div class="oab-bar oab-bar-lg"><div class="oab-bar-fill" style="width: <?php echo esc_attr( (int) $summary['percent_used'] ); ?>%"></div></div>
						<?php endif; ?>
					<?php endif; ?>

					<div class="oab-actions">
						<?php if ( $open_url ) : ?>
							<a class="oab-btn oab-btn-primary" href="<?php echo esc_url( $open_url ); ?>">
								<?php echo $is_free ? esc_html__( 'Open', 'beky-cache-pilot' ) : esc_html__( 'Open settings', 'beky-cache-pilot' ); ?>
							</a>
						<?php endif; ?>
						<?php if ( ! $is_free && $licenses_visible && $license instanceof License ) : ?>
							<a class="oab-btn" href="<?php echo esc_url( Admin::section_url( 'licenses' ) ); ?>">
								<?php echo 'active' === $status ? esc_html__( 'Manage license', 'beky-cache-pilot' ) : esc_html__( 'Activate license', 'beky-cache-pilot' ); ?>
							</a>
						<?php endif; ?>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
</section>
