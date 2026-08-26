<?php
defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View template variables.

$logs = $platform->logger->all();
$logs = array_reverse( $logs );
?>
<section class="oab-section">
	<?php /* Page H1 + description moved to the platform header (wordmark + info tooltip). */ ?>

	<div class="oab-card">
		<div class="oab-card-actions">
			<button class="oab-btn oab-btn-sm" id="oab-logs-refresh"><?php esc_html_e( 'Refresh', 'beky-cache-pilot' ); ?></button>
			<button class="oab-btn oab-btn-sm oab-btn-danger" id="oab-logs-clear"><?php esc_html_e( 'Clear logs', 'beky-cache-pilot' ); ?></button>
		</div>

		<?php if ( empty( $logs ) ) : ?>
			<p class="oab-muted oab-mt"><?php esc_html_e( 'No log entries yet.', 'beky-cache-pilot' ); ?></p>
		<?php else : ?>
			<table class="oab-table oab-mt">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Time', 'beky-cache-pilot' ); ?></th>
						<th><?php esc_html_e( 'Level', 'beky-cache-pilot' ); ?></th>
						<th><?php esc_html_e( 'Message', 'beky-cache-pilot' ); ?></th>
						<th><?php esc_html_e( 'Context', 'beky-cache-pilot' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $logs as $row ) : ?>
						<tr class="oab-log-<?php echo esc_attr( $row['level'] ); ?>">
							<td><?php echo esc_html( wp_date( 'Y-m-d H:i:s', (int) $row['ts'] ) ); ?></td>
							<td><span class="oab-tag oab-tag-<?php echo esc_attr( $row['level'] ); ?>"><?php echo esc_html( strtoupper( $row['level'] ) ); ?></span></td>
							<td><?php echo esc_html( $row['message'] ); ?></td>
							<td><code><?php echo esc_html( wp_json_encode( $row['context'] ) ); ?></code></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</div>
</section>
