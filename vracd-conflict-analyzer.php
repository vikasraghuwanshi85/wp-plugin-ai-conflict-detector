<?php
/**
 * Plugin Name:       TechieWorld Conflict Analyzer
 * Plugin URI:        https://techieworld.blog/
 * Description:       Scans your active plugins and error logs, detects likely plugin conflicts (duplicate hooks, function collisions, fatal errors), and can use an AI provider you configure to explain what's wrong in plain English with suggested fixes.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Tested up to:      7.0
 * Requires PHP:      7.4
 * Author:            Vikas Raghuwanshi
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       vracd-conflict-analyzer
 *
 * @package VRACD_Conflict_Analyzer
 */

// Block direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'VRACD_VERSION', '1.0.0' );
define( 'VRACD_PLUGIN_FILE', __FILE__ );
define( 'VRACD_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'VRACD_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'VRACD_TABLE_SCANS', 'vracd_scans' );

/**
 * Load required class files.
 */
require_once VRACD_PLUGIN_DIR . 'includes/class-vracd-plugin-scanner.php';
require_once VRACD_PLUGIN_DIR . 'includes/class-vracd-error-log-reader.php';
require_once VRACD_PLUGIN_DIR . 'includes/class-vracd-hook-analyzer.php';
require_once VRACD_PLUGIN_DIR . 'includes/class-vracd-ai-analyzer.php';
require_once VRACD_PLUGIN_DIR . 'includes/class-vracd-db.php';
require_once VRACD_PLUGIN_DIR . 'admin/class-vracd-admin-page.php';

/**
 * Activation: create DB table for scan history and seed default settings.
 */
function vracd_activate() {
	VRACD_DB::create_table();
	if ( false === get_option( 'vracd_settings' ) ) {
		add_option(
			'vracd_settings',
			array(
				'ai_provider'    => 'anthropic', // 'anthropic' or 'openai'.
				'api_key'        => '',
				'log_line_limit' => 200,
			)
		);
	}
}
register_activation_hook( __FILE__, 'vracd_activate' );

/**
 * Deactivation: nothing destructive — keep data in case the plugin is reactivated.
 */
function vracd_deactivate() {
	// Intentionally left blank.
}
register_deactivation_hook( __FILE__, 'vracd_deactivate' );

/**
 * Boot the plugin.
 */
function vracd_init() {
	if ( is_admin() ) {
		new VRACD_Admin_Page();
	}
}
add_action( 'plugins_loaded', 'vracd_init' );
