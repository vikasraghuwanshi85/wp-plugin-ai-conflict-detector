<?php
/**
 * Dashboard view.
 *
 * @package VRACD_Conflict_Analyzer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$vracd_settings    = get_option( 'vracd_settings', array() );
$vracd_has_api_key = ! empty( $vracd_settings['api_key'] );
?>
<div class="wrap vracd-wrap">
	<h1><span class="dashicons dashicons-shield"></span> <?php esc_html_e( 'TechieWorld Conflict Analyzer', 'vracd-conflict-analyzer' ); ?></h1>
	<p class="vracd-subtitle"><?php esc_html_e( 'Scan your active plugins for likely conflicts, then get a plain-English diagnosis from AI.', 'vracd-conflict-analyzer' ); ?></p>

	<?php if ( ! $vracd_has_api_key ) : ?>
		<div class="notice notice-warning">
			<p>
				<?php esc_html_e( 'No AI API key configured yet. You can still run the static scan (hook/function overlap detection) without one, but the "Analyze with AI" step needs a key.', 'vracd-conflict-analyzer' ); ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=vracd-conflict-analyzer-settings' ) ); ?>"><?php esc_html_e( 'Add one in Settings →', 'vracd-conflict-analyzer' ); ?></a>
			</p>
		</div>
	<?php endif; ?>

	<div class="vracd-card vracd-actions">
		<button id="vracd-run-scan" class="button button-primary button-hero">
			<span class="dashicons dashicons-search"></span> <?php esc_html_e( 'Run Scan', 'vracd-conflict-analyzer' ); ?>
		</button>
		<button id="vracd-analyze-btn" class="button button-hero" disabled>
			<span class="dashicons dashicons-admin-generic"></span> <?php esc_html_e( 'Analyze with AI', 'vracd-conflict-analyzer' ); ?>
		</button>
		<span id="vracd-scan-spinner" class="spinner"></span>
	</div>

	<div id="vracd-results" class="vracd-results" style="display:none;">

		<div class="vracd-card">
			<h2><?php esc_html_e( 'Environment', 'vracd-conflict-analyzer' ); ?></h2>
			<table class="widefat vracd-table" id="vracd-env-table"><tbody></tbody></table>
		</div>

		<div class="vracd-card">
			<h2><?php esc_html_e( 'Active Plugins', 'vracd-conflict-analyzer' ); ?> <span id="vracd-plugin-count" class="vracd-badge"></span></h2>
			<ul id="vracd-plugin-list" class="vracd-plugin-list"></ul>
		</div>

		<div class="vracd-card">
			<h2><?php esc_html_e( 'Static Analysis — Detected Conflicts', 'vracd-conflict-analyzer' ); ?> <span id="vracd-conflict-count" class="vracd-badge"></span></h2>
			<div id="vracd-conflicts-list"></div>
		</div>

		<div class="vracd-card">
			<h2><?php esc_html_e( 'Recent PHP Errors', 'vracd-conflict-analyzer' ); ?></h2>
			<div id="vracd-log-status"></div>
			<pre id="vracd-log-lines" class="vracd-log-box"></pre>
		</div>

		<div id="vracd-ai-section" class="vracd-card vracd-ai-section" style="display:none;">
			<h2><span class="dashicons dashicons-admin-generic"></span> <?php esc_html_e( 'AI Diagnosis', 'vracd-conflict-analyzer' ); ?></h2>
			<div id="vracd-ai-loading" style="display:none;">
				<span class="spinner is-active"></span> <?php esc_html_e( 'Analyzing with AI… this can take 10-20 seconds.', 'vracd-conflict-analyzer' ); ?>
			</div>
			<div id="vracd-ai-response" class="vracd-ai-response"></div>
		</div>

	</div>
</div>
