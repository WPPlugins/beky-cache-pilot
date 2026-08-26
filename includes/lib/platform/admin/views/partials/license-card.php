<?php
/**
 * Single plugin license card.
 *
 * @package Beky_Platform
 *
 * @var array{slug: string, name: string, version: string, installed: bool, tagline: string, marketing_url: string} $p
 * @var \Beky\Platform\Platform $platform
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View template variables.

use Beky\Platform\Admin;
use Beky\Platform\Credits;
use Beky\Platform\Feature;
use Beky\Platform\License;

$slug    = $p['slug'];
$license = $platform->license_for( $slug );
if ( ! $license ) {
	return;
}

$state       = $license->state();
$status      = $state['status'];
$is_active   = 'active' === $status;
$is_released = 'released' === $status;
$key         = $license->key();
$is_admin    = current_user_can( 'manage_options' );

$feature       = $platform->registry->get( $slug );
$first_section = $feature ? ( $feature->section_keys()[0] ?? '' ) : '';
$summary       = [ 'total' => 0, 'remaining' => 0, 'percent_used' => 0 ];

if ( $feature && $is_active ) {
	$credits_service = $platform->registry->service( $slug, 'credits' );
	if ( $credits_service instanceof Credits ) {
		$summary = $credits_service->summary();
	}
}

$has_stats     = $is_active && ( $state['plan'] || $state['seats'] || $summary['total'] > 0 || $state['renewal_at'] );
$pill          = $is_active ? 'is-ok' : 'is-muted';
$display_value = ( $is_active || $is_released ) ? License::mask_key( $key ) : $key;
$initial       = strtoupper( substr( $p['name'], 0, 1 ) );
$tone          = $is_active ? 'is-ok' : ( $is_released ? 'is-muted' : 'is-warn' );
$logo_url      = Admin::plugin_logo_url( $slug );

$plan_tiles = [];
if ( $has_stats ) {
	if ( $state['plan'] ) {
		$plan_tiles[] = [
			'class' => 'opl-plan-tile--plan',
			'label' => __( 'Plan', 'beky-cache-pilot' ),
			'value' => ucfirst( (string) $state['plan'] ),
		];
	}
	if ( $state['seats'] ) {
		$plan_tiles[] = [
			'class' => 'opl-plan-tile--seats',
			'label' => __( 'Seats', 'beky-cache-pilot' ),
			'value' => sprintf( '%d / %d', (int) $state['seats_used'], (int) $state['seats'] ),
		];
	}
	if ( $summary['total'] > 0 ) {
		$plan_tiles[] = [
			'class' => 'opl-plan-tile--credits',
			'label' => __( 'Credits left', 'beky-cache-pilot' ),
			'value' => number_format_i18n( $summary['remaining'] ),
			'meter' => max( 4, 100 - (int) $summary['percent_used'] ),
		];
	}
	if ( $state['renewal_at'] ) {
		$plan_tiles[] = [
			'class' => 'opl-plan-tile--renew',
			'label' => __( 'Renews', 'beky-cache-pilot' ),
			'value' => wp_date( get_option( 'date_format' ), (int) $state['renewal_at'] ),
		];
	}
}

$left_tiles   = array_slice( $plan_tiles, 0, 2 );
$center_tiles = array_slice( $plan_tiles, 2, 2 );
?>
<article
	class="oab-card opl-license-card opl-tone-<?php echo esc_attr( $tone ); ?><?php echo $is_released ? ' is-released' : ''; ?>"
	data-license-card="<?php echo esc_attr( $slug ); ?>"
>
	<header class="opl-license-head">
		<div class="opl-license-identity">
			<?php if ( $logo_url ) : ?>
				<img class="opl-license-logo" src="<?php echo esc_url( $logo_url ); ?>" alt="" width="40" height="40" />
			<?php else : ?>
				<span class="opl-license-badge" aria-hidden="true"><?php echo esc_html( $initial ); ?></span>
			<?php endif; ?>
			<div class="opl-license-meta-head">
				<h2 class="opl-license-title">
					<?php echo esc_html( $p['name'] ); ?>
					<?php if ( $p['version'] ) : ?>
						<span class="oab-muted oab-text-xs">v<?php echo esc_html( $p['version'] ); ?></span>
					<?php endif; ?>
				</h2>
				<?php if ( ! empty( $p['tagline'] ) ) : ?>
					<p class="opl-license-tagline"><?php echo esc_html( $p['tagline'] ); ?></p>
				<?php endif; ?>
			</div>
		</div>
		<div class="oab-pill <?php echo esc_attr( $pill ); ?>">
			<span class="oab-dot"></span><?php echo esc_html( Admin::status_label( $status ) ); ?>
		</div>
	</header>

	<?php if ( $has_stats ) : ?>
		<div class="opl-plan-strip" aria-label="<?php esc_attr_e( 'Subscription details', 'beky-cache-pilot' ); ?>">
			<div class="opl-plan-col opl-plan-col--left">
				<?php foreach ( $left_tiles as $tile ) : ?>
					<?php include BEKY_PLATFORM_DIR . 'admin/views/partials/license-plan-tile.php'; ?>
				<?php endforeach; ?>
			</div>
			<?php if ( $center_tiles ) : ?>
				<div class="opl-plan-col opl-plan-col--center">
					<?php foreach ( $center_tiles as $tile ) : ?>
						<?php include BEKY_PLATFORM_DIR . 'admin/views/partials/license-plan-tile.php'; ?>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<?php if ( $state['last_message'] && ! $is_active ) : ?>
		<div class="oab-alert is-warn opl-license-alert"><?php echo esc_html( $state['last_message'] ); ?></div>
	<?php elseif ( $is_released ) : ?>
		<p class="opl-license-footnote oab-muted oab-text-sm">
			<?php esc_html_e( 'This license was released and is no longer valid. Contact Beky support for a replacement key.', 'beky-cache-pilot' ); ?>
		</p>
	<?php endif; ?>

	<div class="opl-license-toolbar">
		<input
			id="opl-license-<?php echo esc_attr( $slug ); ?>"
			type="text"
			class="opl-license-key-input"
			data-license-input="<?php echo esc_attr( $slug ); ?>"
			placeholder="OAB-XXXX-XXXX-XXXX"
			value="<?php echo esc_attr( $display_value ); ?>"
			<?php echo ( $is_active || $is_released ) ? 'disabled readonly' : ''; ?>
			autocomplete="off"
			spellcheck="false"
			<?php /* translators: %s: plugin name */ ?>
			aria-label="<?php echo esc_attr( sprintf( __( 'License key for %s', 'beky-cache-pilot' ), $p['name'] ) ); ?>"
		>
		<div class="opl-license-actions">
			<?php if ( ! $is_active && ! $is_released ) : ?>
				<button type="button" class="oab-btn oab-btn-primary" data-license-activate="<?php echo esc_attr( $slug ); ?>">
					<?php esc_html_e( 'Activate', 'beky-cache-pilot' ); ?>
				</button>
				<a class="oab-btn" href="<?php echo esc_url( $p['marketing_url'] ); ?>" target="_blank" rel="noopener noreferrer">
					<?php esc_html_e( 'Get license', 'beky-cache-pilot' ); ?>
				</a>
			<?php elseif ( $is_active ) : ?>
				<?php if ( $feature instanceof Feature && $first_section ) : ?>
					<a class="oab-btn" href="<?php echo esc_url( Admin::section_url_feature( $slug, $first_section ) ); ?>">
						<?php esc_html_e( 'Open', 'beky-cache-pilot' ); ?>
					</a>
				<?php endif; ?>
				<?php if ( $is_admin ) : ?>
					<button type="button" class="oab-btn oab-btn-danger" data-license-release="<?php echo esc_attr( $slug ); ?>">
						<?php esc_html_e( 'Release', 'beky-cache-pilot' ); ?>
					</button>
				<?php endif; ?>
			<?php else : ?>
				<a class="oab-btn" href="<?php echo esc_url( $p['marketing_url'] ); ?>" target="_blank" rel="noopener noreferrer">
					<?php esc_html_e( 'Get license', 'beky-cache-pilot' ); ?>
				</a>
			<?php endif; ?>
		</div>
	</div>
</article>
