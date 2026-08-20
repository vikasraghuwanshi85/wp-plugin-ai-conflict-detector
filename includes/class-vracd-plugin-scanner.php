<?php
/**
 * Active-plugin and environment metadata gathering.
 *
 * @package VRACD_Conflict_Analyzer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gathers metadata about the active plugins on this site:
 * name, version, main file path, and folder path — used as
 * context for both the hook analyzer and the AI prompt.
 */
class VRACD_Plugin_Scanner {

	/**
	 * Returns an array of active plugins with metadata.
	 * Each item: [ 'name' => ..., 'version' => ..., 'file' => ..., 'dir' => ..., 'slug' => ... ]
	 *
	 * @return array
	 */
	public static function get_active_plugins() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$all_plugins    = get_plugins();
		$active_plugins = (array) get_option( 'active_plugins', array() );
		$results        = array();

		foreach ( $active_plugins as $plugin_file ) {
			if ( ! isset( $all_plugins[ $plugin_file ] ) ) {
				continue;
			}
			$data       = $all_plugins[ $plugin_file ];
			$plugin_dir = WP_PLUGIN_DIR . '/' . dirname( $plugin_file );

			$results[] = array(
				'name'    => $data['Name'],
				'version' => $data['Version'],
				'file'    => WP_PLUGIN_DIR . '/' . $plugin_file,
				'dir'     => $plugin_dir,
				'slug'    => dirname( $plugin_file ),
			);
		}

		return $results;
	}

	/**
	 * Returns basic environment info useful for AI context:
	 * WP version, PHP version, active theme.
	 *
	 * @return array
	 */
	public static function get_environment_info() {
		global $wp_version;
		$theme = wp_get_theme();

		return array(
			'wp_version'    => $wp_version,
			'php_version'   => phpversion(),
			'theme'         => $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
			'multisite'     => is_multisite() ? 'yes' : 'no',
			'debug_enabled' => defined( 'WP_DEBUG' ) && WP_DEBUG ? 'yes' : 'no',
		);
	}
}
