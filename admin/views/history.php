<?php
/**
 * Scan-history view.
 *
 * @package VRACD_Conflict_Analyzer
 *
 * @var array $scans Scan rows passed in from VRACD_Admin_Page::render_history().
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap vracd-wrap">
	<h1><?php esc_html_e( 'Scan History', 'vracd-conflict-analyzer' ); ?></h1>
	<p><?php esc_html_e( "Past AI analyses, so you can see what's been flagged before and whether it was resolved.", 'vracd-conflict-analyzer' ); ?></p>

	<?php if ( empty( $scans ) ) : ?>
		<div class="vracd-card">
			<p>
				<?php
				printf(
					/* translators: %s: link to the dashboard. */
					esc_html__( 'No scans yet. Head to the %s to run your first one.', 'vracd-conflict-analyzer' ),
					'<a href="' . esc_url( admin_url( 'admin.php?page=vracd-conflict-analyzer' ) ) . '">' . esc_html__( 'Dashboard', 'vracd-conflict-analyzer' ) . '</a>'
				);
				?>
			</p>
		</div>
	<?php else : ?>
		<table class="widefat striped">
			<thead>
				<tr>
					<th style="width:160px;"><?php esc_html_e( 'Date', 'vracd-conflict-analyzer' ); ?></th>
					<th><?php esc_html_e( 'Summary', 'vracd-conflict-analyzer' ); ?></th>
					<th style="width:100px;"><?php esc_html_e( 'Status', 'vracd-conflict-analyzer' ); ?></th>
					<th style="width:100px;"><?php esc_html_e( 'Action', 'vracd-conflict-analyzer' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $scans as $scan ) : ?>
				<tr>
					<td><?php echo esc_html( $scan->created_at ); ?></td>
					<td>
						<strong><?php echo esc_html( $scan->summary ); ?></strong>
						<div class="vracd-history-detail">
							<pre><?php echo esc_html( wp_trim_words( $scan->ai_response, 60 ) ); ?></pre>
						</div>
					</td>
					<td>
						<span class="vracd-status vracd-status-<?php echo esc_attr( $scan->status ); ?>">
							<?php echo esc_html( ucfirst( $scan->status ) ); ?>
						</span>
					</td>
					<td>
						<?php if ( 'open' === $scan->status ) : ?>
							<button class="button vracd-resolve-btn" data-scan-id="<?php echo esc_attr( $scan->id ); ?>"><?php esc_html_e( 'Mark Resolved', 'vracd-conflict-analyzer' ); ?></button>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</div>
