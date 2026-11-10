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
		// Seat figures — what THIS site may spend, which on a multi-site
		// licence is a share of the pool rather than all of it.
		$summary = $credits_service->seat_summary();
	}
}

// Credits this site consumed while the (now released) license was active.
// The release() call retains this snapshot so the admin can review usage
// before removing the read-only record.
$released_credits_used = 0;
if ( $is_released ) {
	$rc                    = is_array( $state['credits'] ?? null ) ? $state['credits'] : [];
	$released_credits_used = (int) ( $rc['used'] ?? 0 );
}

$has_stats     = $is_active && ( $state['plan'] || $summary['total'] > 0 || $state['renewal_at'] || $state['expires_at'] );
$pill          = $is_active ? 'is-ok' : ( $is_released ? 'is-muted' : 'is-warn' );
$display_value = ( $is_active || $is_released ) ? License::mask_key( $key ) : $key;
$initial       = strtoupper( substr( (string) $p['name'], 0, 1 ) );
$tone          = $is_active ? 'is-ok' : ( $is_released ? 'is-muted' : 'is-warn' );
$logo_url      = method_exists( Admin::class, 'plugin_logo_url' ) ? Admin::plugin_logo_url( $slug ) : null;

$marketing_url = (string) ( $p['marketing_url'] ?? '' );
if ( '' === $marketing_url && method_exists( Admin::class, 'pricing_url' ) ) {
	$marketing_url = Admin::pricing_url( $slug );
}
if ( '' === $marketing_url ) {
	$marketing_url = 'https://beky.io/plugins/' . rawurlencode( $slug );
}

$plan_tiles = [];
if ( $has_stats ) {
	if ( $state['plan'] ) {
		$plan_tiles[] = [
			'class' => 'opl-plan-tile--plan',
			'label' => __( 'Plan', 'beky-cache-pilot' ),
			'value' => ucfirst( (string) $state['plan'] ),
		];
	}
	if ( $summary['total'] > 0 ) {
		$plan_tiles[] = [
			'class' => 'opl-plan-tile--credits',
			'label' => ( $summary['is_seat'] ?? false ) && 'manual' === ( $summary['allocation_mode'] ?? 'even' )
				? __( 'Credits left (allocated to this site)', 'beky-cache-pilot' )
				: __( 'Credits left', 'beky-cache-pilot' ),
			'value' => sprintf(
				/* translators: 1: credits remaining for this site, 2: this site's credit limit. */
				__( '%1$s of %2$s', 'beky-cache-pilot' ),
				number_format_i18n( (int) $summary['remaining'] ),
				number_format_i18n( (int) $summary['total'] )
			),
			// Share of credits used, so a full allowance renders an empty bar.
			'meter' => max( 0, min( 100, (int) $summary['percent_used'] ) ),
		];
	}
	if ( $state['renewal_at'] ) {
		$plan_tiles[] = [
			'class' => 'opl-plan-tile--renew',
			'label' => __( 'Renews', 'beky-cache-pilot' ),
			'value' => wp_date( get_option( 'date_format' ), (int) $state['renewal_at'] ),
		];
	}
	// Licenses issued by Orthoplex carry a hard end date instead of a renewal.
	// The server sends the instant after the last usable day (UTC), so step
	// back one second to show the day the license actually works through.
	if ( $state['expires_at'] ) {
		$plan_tiles[] = [
			'class' => 'opl-plan-tile--renew',
			'label' => __( 'Valid until', 'beky-cache-pilot' ),
			'value' => date_i18n( get_option( 'date_format' ), (int) $state['expires_at'] - 1, true ),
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

	<?php if ( $is_released ) : ?>
		<div class="oab-alert is-muted opl-license-alert">
			<p>
				<strong><?php esc_html_e( 'This website has been released from the license.', 'beky-cache-pilot' ); ?></strong>
			</p>
			<p>
				<?php
				if ( $released_credits_used > 0 ) {
					printf(
						/* translators: %s: number of credits this site used. */
						esc_html__( 'It used %s credits while active.', 'beky-cache-pilot' ),
						'<strong>' . esc_html( number_format_i18n( $released_credits_used ) ) . '</strong>'
					);
					echo ' ';
				}
				esc_html_e( 'The details below are read-only — you can only remove this record. Removing it lets you enter a new license key.', 'beky-cache-pilot' );
				?>
			</p>
		</div>
	<?php elseif ( $state['last_message'] && ! $is_active ) : ?>
		<div class="oab-alert is-warn opl-license-alert"><?php echo esc_html( $state['last_message'] ); ?></div>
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
				<a class="oab-btn" href="<?php echo esc_url( $marketing_url ); ?>" target="_blank" rel="noopener noreferrer">
					<?php esc_html_e( 'Get license', 'beky-cache-pilot' ); ?>
				</a>
			<?php elseif ( $is_active ) : ?>
				<?php if ( $feature instanceof Feature && $first_section ) : ?>
					<a class="oab-btn" href="<?php echo esc_url( Admin::section_url_feature( $slug, $first_section ) ); ?>">
						<?php esc_html_e( 'Open', 'beky-cache-pilot' ); ?>
					</a>
				<?php endif; ?>
				<?php if ( $is_admin ) : ?>
					<?php
					// Licenses issued by Orthoplex can only be released by Orthoplex, so for those
					// the button just unbinds this site (frees the seat); the license itself stays valid.
					$remove_attr = $license->can_self_release() ? 'data-license-release' : 'data-license-deactivate';
					?>
					<button type="button" class="oab-btn oab-btn-danger" <?php echo esc_attr( $remove_attr ); ?>="<?php echo esc_attr( $slug ); ?>">
						<?php esc_html_e( 'Remove License', 'beky-cache-pilot' ); ?>
					</button>
				<?php endif; ?>
			<?php elseif ( $is_released ) : ?>
				<?php if ( $is_admin ) : ?>
					<button type="button" class="oab-btn oab-btn-danger" data-license-remove="<?php echo esc_attr( $slug ); ?>">
						<?php esc_html_e( 'Remove', 'beky-cache-pilot' ); ?>
					</button>
				<?php endif; ?>
			<?php else : ?>
				<a class="oab-btn" href="<?php echo esc_url( $marketing_url ); ?>" target="_blank" rel="noopener noreferrer">
					<?php esc_html_e( 'Get license', 'beky-cache-pilot' ); ?>
				</a>
			<?php endif; ?>
		</div>
	</div>
</article>
