<?php
/**
 * Onboarding card partial for the dashboard.
 *
 * Expects: $onboarding_steps, $onboard_done, $onboard_total, $onboard_percent.
 *
 * @package Beky_Platform
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View template variables.
?>
<div class="oab-card oab-card--gradient opd-onboard">
	<div class="opd-onboard-head">
		<div>
			<h2><?php esc_html_e( 'Getting started', 'beky-cache-pilot' ); ?></h2>
			<p class="oab-muted oab-mt-sm"><?php esc_html_e( 'A few quick steps and you are off to the races.', 'beky-cache-pilot' ); ?></p>
		</div>
		<div class="opd-onboard-meta">
			<div class="opd-onboard-count">
				<strong><?php echo (int) $onboard_done; ?></strong>
				<?php
				/* translators: %d: total onboarding steps */
				printf( esc_html__( 'of %d done', 'beky-cache-pilot' ), (int) $onboard_total );
				?>
			</div>
			<button class="oab-btn oab-btn-sm" id="oab-onboarding-dismiss" type="button"><?php esc_html_e( 'Dismiss', 'beky-cache-pilot' ); ?></button>
		</div>
	</div>
	<div class="oab-bar oab-bar-sm opd-onboard-bar"><div class="oab-bar-fill" style="width: <?php echo esc_attr( (string) $onboard_percent ); ?>%"></div></div>
	<ol class="oab-onboard-steps opd-onboard-steps">
		<?php $idx = 0; foreach ( $onboarding_steps as $step ) : $idx++; ?>
			<li class="oab-onboard-step <?php echo ! empty( $step['done'] ) ? 'is-done' : ''; ?>">
				<span class="oab-onboard-step__icon"><?php echo ! empty( $step['done'] ) ? '&#10003;' : (int) $idx; ?></span>
				<span class="oab-onboard-step__label"><?php echo esc_html( $step['label'] ); ?></span>
				<?php if ( empty( $step['done'] ) && ! empty( $step['href'] ) ) : ?>
					<a class="oab-btn oab-btn-sm" href="<?php echo esc_url( $step['href'] ); ?>"><?php esc_html_e( 'Go', 'beky-cache-pilot' ); ?></a>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ol>
</div>
