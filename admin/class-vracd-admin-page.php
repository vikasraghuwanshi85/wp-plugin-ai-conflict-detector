<?php
/**
 * Admin UI, menu registration, and AJAX handlers.
 *
 * @package VRACD_Conflict_Analyzer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the admin menu, enqueues assets, and handles all AJAX requests.
 */
class VRACD_Admin_Page {

	/**
	 * Maximum scan-history rows shown.
	 */
	const HISTORY_LIMIT = 200;

	/**
	 * Hook everything up.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_vracd_run_scan', array( $this, 'ajax_run_scan' ) );
		add_action( 'wp_ajax_vracd_analyze', array( $this, 'ajax_analyze' ) );
		add_action( 'wp_ajax_vracd_save_settings', array( $this, 'ajax_save_settings' ) );
		add_action( 'wp_ajax_vracd_dismiss_scan', array( $this, 'ajax_dismiss_scan' ) );
	}

	/**
	 * Register the top-level menu and sub-pages.
	 */
	public function register_menu() {
		add_menu_page(
			__( 'Conflict Analyzer', 'vracd-conflict-analyzer' ),
			__( 'Conflict Analyzer', 'vracd-conflict-analyzer' ),
			'manage_options',
			'vracd-conflict-analyzer',
			array( $this, 'render_dashboard' ),
			'dashicons-shield',
			80
		);

		add_submenu_page(
			'vracd-conflict-analyzer',
			__( 'Dashboard', 'vracd-conflict-analyzer' ),
			__( 'Dashboard', 'vracd-conflict-analyzer' ),
			'manage_options',
			'vracd-conflict-analyzer',
			array( $this, 'render_dashboard' )
		);

		add_submenu_page(
			'vracd-conflict-analyzer',
			__( 'Scan History', 'vracd-conflict-analyzer' ),
			__( 'Scan History', 'vracd-conflict-analyzer' ),
			'manage_options',
			'vracd-conflict-analyzer-history',
			array( $this, 'render_history' )
		);

		add_submenu_page(
			'vracd-conflict-analyzer',
			__( 'Settings', 'vracd-conflict-analyzer' ),
			__( 'Settings', 'vracd-conflict-analyzer' ),
			'manage_options',
			'vracd-conflict-analyzer-settings',
			array( $this, 'render_settings' )
		);
	}

	/**
	 * Enqueue admin CSS/JS only on this plugin's screens.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_assets( $hook ) {
		if ( strpos( $hook, 'vracd-conflict-analyzer' ) === false ) {
			return;
		}

		wp_enqueue_style( 'vracd-admin-css', VRACD_PLUGIN_URL . 'admin/css/admin.css', array(), VRACD_VERSION );
		wp_enqueue_script( 'vracd-admin-js', VRACD_PLUGIN_URL . 'admin/js/admin.js', array( 'jquery' ), VRACD_VERSION, true );

		wp_localize_script(
			'vracd-admin-js',
			'vracdData',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'vracd_nonce' ),
			)
		);
	}

	/**
	 * Verifies the AJAX nonce + capability on every handler.
	 */
	private function verify_request() {
		check_ajax_referer( 'vracd_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'vracd-conflict-analyzer' ) ), 403 );
		}
	}

	/**
	 * Step 1: run the static scan (plugins + hooks + error log) and
	 * return it to the browser WITHOUT calling the AI yet — keeps this
	 * fast, the AI call happens only when the user clicks "Analyze".
	 */
	public function ajax_run_scan() {
		$this->verify_request();

		// Nonce and capability verified in verify_request().
		$force_refresh = isset( $_POST['force_refresh'] ) ? (bool) absint( wp_unslash( $_POST['force_refresh'] ) ) : false; // phpcs:ignore WordPress.Security.NonceVerification.Missing

		$plugins     = VRACD_Plugin_Scanner::get_active_plugins();
		$environment = VRACD_Plugin_Scanner::get_environment_info();
		$hook_scan   = VRACD_Hook_Analyzer::scan( $force_refresh );

		$settings   = get_option( 'vracd_settings', array() );
		$log_limit  = isset( $settings['log_line_limit'] ) ? absint( $settings['log_line_limit'] ) : 200;
		$log_result = VRACD_Error_Log_Reader::get_recent_errors( $log_limit );
		$classified = VRACD_Error_Log_Reader::classify_lines( $log_result['lines'] );

		wp_send_json_success(
			array(
				'plugins'       => $plugins,
				'environment'   => $environment,
				'conflicts'     => $hook_scan['conflicts'],
				'plugin_count'  => $hook_scan['plugin_count'],
				'log_available' => $log_result['available'],
				'log_message'   => $log_result['message'],
				'log_lines'     => $classified,
			)
		);
	}

	/**
	 * Step 2: user clicked "Analyze with AI" — send the already-gathered
	 * context to the configured AI provider and store the result.
	 */
	public function ajax_analyze() {
		$this->verify_request();

		// Nonce and capability verified in verify_request(). The JSON blob is decoded and then
		// each field is sanitized in sanitize_context() before use/storage.
		$raw     = isset( $_POST['context'] ) ? sanitize_textarea_field( wp_unslash( $_POST['context'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$decoded = json_decode( $raw, true );

		if ( empty( $decoded ) || ! is_array( $decoded ) ) {
			wp_send_json_error( array( 'message' => __( 'Missing scan context — run a scan first.', 'vracd-conflict-analyzer' ) ) );
		}

		$clean_context = $this->sanitize_context( $decoded );

		$result = VRACD_AI_Analyzer::analyze( $clean_context );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		$conflict_count = count( $clean_context['conflicts'] );
		if ( $conflict_count > 0 ) {
			$first_plugin = isset( $clean_context['plugins'][0]['name'] ) ? $clean_context['plugins'][0]['name'] : __( 'active plugins', 'vracd-conflict-analyzer' );
			/* translators: 1: number of conflicts, 2: a plugin name. */
			$summary = sprintf( _n( '%1$d potential conflict detected across %2$s and others', '%1$d potential conflicts detected across %2$s and others', $conflict_count, 'vracd-conflict-analyzer' ), $conflict_count, $first_plugin );
		} else {
			$summary = __( 'AI analysis run — see details', 'vracd-conflict-analyzer' );
		}

		$scan_id = VRACD_DB::insert_scan( $summary, $clean_context, $result );

		wp_send_json_success(
			array(
				'ai_response' => $result,
				'scan_id'     => $scan_id,
			)
		);
	}

	/**
	 * Rebuild a clean context array server-side, sanitizing every scalar,
	 * rather than trusting the raw client blob.
	 *
	 * @param array $context Decoded client context.
	 * @return array
	 */
	private function sanitize_context( array $context ) {
		$clean = array(
			'plugins'     => array(),
			'conflicts'   => array(),
			'errors'      => array(),
			'environment' => array(),
		);

		if ( ! empty( $context['plugins'] ) && is_array( $context['plugins'] ) ) {
			foreach ( $context['plugins'] as $p ) {
				if ( ! is_array( $p ) ) {
					continue;
				}
				$clean['plugins'][] = array(
					'name'    => isset( $p['name'] ) ? sanitize_text_field( $p['name'] ) : '',
					'version' => isset( $p['version'] ) ? sanitize_text_field( $p['version'] ) : '',
				);
			}
		}

		if ( ! empty( $context['conflicts'] ) && is_array( $context['conflicts'] ) ) {
			foreach ( $context['conflicts'] as $c ) {
				if ( ! is_array( $c ) ) {
					continue;
				}
				$clean['conflicts'][] = array(
					'type'        => isset( $c['type'] ) ? sanitize_text_field( $c['type'] ) : '',
					'severity'    => isset( $c['severity'] ) ? sanitize_text_field( $c['severity'] ) : '',
					'description' => isset( $c['description'] ) ? sanitize_text_field( $c['description'] ) : '',
				);
			}
		}

		if ( ! empty( $context['log_lines'] ) && is_array( $context['log_lines'] ) ) {
			foreach ( $context['log_lines'] as $line ) {
				if ( is_array( $line ) && isset( $line['text'] ) ) {
					$clean['errors'][] = sanitize_text_field( $line['text'] );
				} elseif ( is_string( $line ) ) {
					$clean['errors'][] = sanitize_text_field( $line );
				}
			}
		}

		if ( ! empty( $context['environment'] ) && is_array( $context['environment'] ) ) {
			foreach ( $context['environment'] as $key => $value ) {
				if ( is_scalar( $value ) ) {
					$clean['environment'][ sanitize_key( $key ) ] = sanitize_text_field( (string) $value );
				}
			}
		}

		return $clean;
	}

	/**
	 * Save the plugin settings.
	 */
	public function ajax_save_settings() {
		$this->verify_request();

		// Nonce and capability verified in verify_request().
		$provider  = isset( $_POST['ai_provider'] ) ? sanitize_text_field( wp_unslash( $_POST['ai_provider'] ) ) : 'anthropic'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$api_key   = isset( $_POST['api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$log_limit = isset( $_POST['log_line_limit'] ) ? absint( wp_unslash( $_POST['log_line_limit'] ) ) : 200; // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( ! in_array( $provider, array( 'anthropic', 'openai' ), true ) ) {
			$provider = 'anthropic';
		}

		update_option(
			'vracd_settings',
			array(
				'ai_provider'    => $provider,
				'api_key'        => $api_key,
				'log_line_limit' => max( 50, min( 1000, $log_limit ) ),
			)
		);

		wp_send_json_success( array( 'message' => __( 'Settings saved.', 'vracd-conflict-analyzer' ) ) );
	}

	/**
	 * Mark a scan row as resolved.
	 */
	public function ajax_dismiss_scan() {
		$this->verify_request();
		// Nonce and capability verified in verify_request().
		$id = isset( $_POST['scan_id'] ) ? absint( wp_unslash( $_POST['scan_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( $id ) {
			VRACD_DB::update_status( $id, 'resolved' );
		}
		wp_send_json_success();
	}

	/**
	 * Render the dashboard view.
	 */
	public function render_dashboard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		include VRACD_PLUGIN_DIR . 'admin/views/dashboard.php';
	}

	/**
	 * Render the scan-history view.
	 */
	public function render_history() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$scans = VRACD_DB::get_recent_scans( self::HISTORY_LIMIT );
		include VRACD_PLUGIN_DIR . 'admin/views/history.php';
	}

	/**
	 * Render the settings view.
	 */
	public function render_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = get_option( 'vracd_settings', array() );
		include VRACD_PLUGIN_DIR . 'admin/views/settings.php';
	}
}
