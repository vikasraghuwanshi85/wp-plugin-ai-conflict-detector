<?php
/**
 * Custom table storage for past scan results.
 *
 * @package VRACD_Conflict_Analyzer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles the custom DB table that stores past scan results,
 * so users can see history and track whether a fix actually helped.
 */
class VRACD_DB {

	/**
	 * Fully-qualified, prefixed table name.
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . VRACD_TABLE_SCANS;
	}

	/**
	 * Create the scan-history table on activation.
	 */
	public static function create_table() {
		global $wpdb;
		$table_name      = self::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			created_at DATETIME NOT NULL,
			summary TEXT NOT NULL,
			raw_input LONGTEXT NOT NULL,
			ai_response LONGTEXT NOT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'open',
			PRIMARY KEY  (id)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * Insert a scan record and return its ID.
	 *
	 * @param string $summary     Short human-readable summary.
	 * @param array  $raw_input   The context array sent to the AI.
	 * @param string $ai_response The AI response text.
	 * @return int
	 */
	public static function insert_scan( $summary, $raw_input, $ai_response ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; results are shown immediately in the admin and are not cacheable.
		$wpdb->insert(
			self::table_name(),
			array(
				'created_at'  => current_time( 'mysql' ),
				'summary'     => $summary,
				'raw_input'   => wp_json_encode( $raw_input ),
				'ai_response' => $ai_response,
				'status'      => 'open',
			),
			array( '%s', '%s', '%s', '%s', '%s' )
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Fetch the most recent scans.
	 *
	 * @param int $limit Max rows to return.
	 * @return array
	 */
	public static function get_recent_scans( $limit = 50 ) {
		global $wpdb;
		$table_name = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name cannot be a placeholder; the LIMIT value is prepared.
		return $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table_name} ORDER BY created_at DESC LIMIT %d", absint( $limit ) )
		);
	}

	/**
	 * Update the status of a scan row.
	 *
	 * @param int    $id     Row ID.
	 * @param string $status New status.
	 */
	public static function update_status( $id, $status ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$wpdb->update(
			self::table_name(),
			array( 'status' => sanitize_text_field( $status ) ),
			array( 'id' => absint( $id ) ),
			array( '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Delete a scan row.
	 *
	 * @param int $id Row ID.
	 */
	public static function delete_scan( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$wpdb->delete( self::table_name(), array( 'id' => absint( $id ) ), array( '%d' ) );
	}
}
