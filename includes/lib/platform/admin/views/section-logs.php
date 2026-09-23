<?php
defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- View template variables.

$logs = $platform->logger->all();
$logs = array_reverse( $logs );

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only log-list filter; value is sanitised and drives no state change.
$filter_source = isset( $_GET['log_source'] ) ? sanitize_key( (string) wp_unslash( $_GET['log_source'] ) ) : '';
if ( $filter_source ) {
	$logs = array_values(
		array_filter(
			$logs,
			static function ( array $row ) use ( $filter_source ): bool {
				$ctx = is_array( $row['context'] ?? null ) ? $row['context'] : [];
				return (string) ( $ctx['source'] ?? '' ) === $filter_source;
			}
		)
	);
}

$logs_base_url = admin_url( 'admin.php?page=beky-logs' );
?>
<section class="oab-section">
	<?php /* Page H1 + description moved to the platform header (wordmark + info tooltip). */ ?>

	<div class="oab-card">
		<div class="oab-card-actions">
			<label class="oab-muted oab-text-xs" for="oab-log-source-filter">
				<?php esc_html_e( 'Filter', 'beky-cache-pilot' ); ?>
			</label>
			<select id="oab-log-source-filter" class="oab-input oab-input-sm" onchange="if (this.value) { window.location = this.value; }">
				<option value="<?php echo esc_url( $logs_base_url ); ?>" <?php selected( $filter_source, '' ); ?>>
					<?php esc_html_e( 'All plugins', 'beky-cache-pilot' ); ?>
				</option>
				<option value="<?php echo esc_url( add_query_arg( 'log_source', 'ai-blog', $logs_base_url ) ); ?>" <?php selected( $filter_source, 'ai-blog' ); ?>>
					<?php esc_html_e( 'AI Blog only', 'beky-cache-pilot' ); ?>
				</option>
			</select>
			<button class="oab-btn oab-btn-sm" id="oab-logs-refresh"><?php esc_html_e( 'Refresh', 'beky-cache-pilot' ); ?></button>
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
