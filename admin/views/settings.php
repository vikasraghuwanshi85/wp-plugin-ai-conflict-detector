<?php
/**
 * Settings view.
 *
 * @package VRACD_Conflict_Analyzer
 *
 * @var array $settings Plugin settings passed in from VRACD_Admin_Page::render_settings().
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$vracd_provider  = isset( $settings['ai_provider'] ) ? $settings['ai_provider'] : 'anthropic';
$vracd_api_key   = isset( $settings['api_key'] ) ? $settings['api_key'] : '';
$vracd_log_limit = isset( $settings['log_line_limit'] ) ? $settings['log_line_limit'] : 200;
?>
<div class="wrap vracd-wrap">
	<h1><?php esc_html_e( 'Settings', 'vracd-conflict-analyzer' ); ?></h1>

	<div class="vracd-card">
		<table class="form-table">
			<tr>
				<th><label for="vracd-provider"><?php esc_html_e( 'AI Provider', 'vracd-conflict-analyzer' ); ?></label></th>
				<td>
					<select id="vracd-provider">
						<option value="anthropic" <?php selected( $vracd_provider, 'anthropic' ); ?>><?php esc_html_e( 'Anthropic (Claude)', 'vracd-conflict-analyzer' ); ?></option>
						<option value="openai" <?php selected( $vracd_provider, 'openai' ); ?>><?php esc_html_e( 'OpenAI (GPT)', 'vracd-conflict-analyzer' ); ?></option>
					</select>
				</td>
			</tr>
			<tr>
				<th><label for="vracd-api-key"><?php esc_html_e( 'API Key', 'vracd-conflict-analyzer' ); ?></label></th>
				<td>
					<input type="password" id="vracd-api-key" class="regular-text" value="<?php echo esc_attr( $vracd_api_key ); ?>" autocomplete="off" />
					<p class="description">
						<?php esc_html_e( "Your key is stored in this site's database (wp_options) and is only ever sent directly to the provider you select above. It is never sent anywhere else.", 'vracd-conflict-analyzer' ); ?>
						<?php
						printf(
							/* translators: 1: Anthropic console link, 2: OpenAI keys link. */
							esc_html__( 'Get a key from %1$s or %2$s.', 'vracd-conflict-analyzer' ),
							'<a href="https://console.anthropic.com/" target="_blank" rel="noopener">console.anthropic.com</a>',
							'<a href="https://platform.openai.com/api-keys" target="_blank" rel="noopener">platform.openai.com</a>'
						);
						?>
					</p>
				</td>
			</tr>
			<tr>
				<th><label for="vracd-log-limit"><?php esc_html_e( 'Log lines to analyze', 'vracd-conflict-analyzer' ); ?></label></th>
				<td>
					<input type="number" id="vracd-log-limit" min="50" max="1000" step="50" value="<?php echo esc_attr( $vracd_log_limit ); ?>" />
					<p class="description"><?php esc_html_e( 'How many recent lines of debug.log to pull in for analysis (50–1000). Higher = more context, slower/costlier AI calls.', 'vracd-conflict-analyzer' ); ?></p>
				</td>
			</tr>
		</table>
		<button id="vracd-save-settings" class="button button-primary"><?php esc_html_e( 'Save Settings', 'vracd-conflict-analyzer' ); ?></button>
		<span id="vracd-settings-status"></span>
	</div>

	<div class="vracd-card">
		<h2><?php esc_html_e( 'Enable Error Logging (recommended)', 'vracd-conflict-analyzer' ); ?></h2>
		<p>
			<?php
			printf(
				/* translators: %s: wp-config.php filename in a <code> tag. */
				esc_html__( 'To capture PHP errors for analysis, add these lines to %s (above the "That\'s all, stop editing!" line):', 'vracd-conflict-analyzer' ),
				'<code>wp-config.php</code>'
			);
			?>
		</p>
		<pre class="vracd-log-box">define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', true );
define( 'WP_DEBUG_DISPLAY', false );</pre>
		<p class="description"><?php esc_html_e( 'This logs errors to a file instead of displaying them to site visitors — safe for production.', 'vracd-conflict-analyzer' ); ?></p>
	</div>
</div>
