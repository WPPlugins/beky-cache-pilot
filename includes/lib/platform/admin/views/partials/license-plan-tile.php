<?php
/**
 * Plan stat tile for license cards.
 *
 * @package Beky_Platform
 *
 * @var array{class: string, label: string, value: string, meter?: int} $tile
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View template variables.
?>
<div class="opl-plan-tile <?php echo esc_attr( $tile['class'] ); ?>">
	<span class="opl-plan-tile-label"><?php echo esc_html( $tile['label'] ); ?></span>
	<strong class="opl-plan-tile-value"><?php echo esc_html( $tile['value'] ); ?></strong>
	<?php if ( isset( $tile['meter'] ) ) : ?>
		<div class="opl-plan-meter" role="presentation">
			<div class="opl-plan-meter-fill" style="width: <?php echo esc_attr( (string) $tile['meter'] ); ?>%"></div>
		</div>
	<?php endif; ?>
</div>
