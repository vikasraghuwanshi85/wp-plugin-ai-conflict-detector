<?php
/**
 * Safe tail reader for the WordPress debug log.
 *
 * @package VRACD_Conflict_Analyzer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Safely reads the tail end of wp-content/debug.log without
 * loading the whole file into memory (logs can get large).
 */
class VRACD_Error_Log_Reader {

	/**
	 * Returns the last $lines lines of the debug log, or a helpful
	 * message if logging isn't enabled / the file doesn't exist.
	 *
	 * @param int $lines Number of trailing lines to return.
	 * @return array
	 */
	public static function get_recent_errors( $lines = 200 ) {
		$log_path = WP_CONTENT_DIR . '/debug.log';

		if ( ! defined( 'WP_DEBUG_LOG' ) || ! WP_DEBUG_LOG ) {
			return array(
				'available' => false,
				'message'   => __( 'WP_DEBUG_LOG is not enabled. Add define( \'WP_DEBUG\', true ); and define( \'WP_DEBUG_LOG\', true ); to wp-config.php to capture PHP errors for analysis.', 'vracd-conflict-analyzer' ),
				'lines'     => array(),
			);
		}

		if ( ! file_exists( $log_path ) || ! is_readable( $log_path ) ) {
			return array(
				'available' => false,
				/* translators: %s: absolute path to the debug.log file. */
				'message'   => sprintf( __( 'No debug.log file found yet at %s. It will appear once an error is logged.', 'vracd-conflict-analyzer' ), $log_path ),
				'lines'     => array(),
			);
		}

		$file_size = filesize( $log_path );
		// Cap how much we ever read from disk, regardless of requested line count.
		$max_bytes = 512 * 1024; // 512KB safety cap.

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Reading only the tail of a potentially large log file; WP_Filesystem offers no partial/seek read.
		$handle = fopen( $log_path, 'r' );
		if ( ! $handle ) {
			return array(
				'available' => false,
				'message'   => __( 'Could not open debug.log for reading.', 'vracd-conflict-analyzer' ),
				'lines'     => array(),
			);
		}

		$seek_to = max( 0, $file_size - $max_bytes );
		fseek( $handle, $seek_to );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Partial read of the log tail.
		$contents = fread( $handle, $file_size - $seek_to );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Matching close for the fopen above.
		fclose( $handle );

		$all_lines    = explode( "\n", trim( $contents ) );
		$recent_lines = array_slice( $all_lines, -1 * absint( $lines ) );

		return array(
			'available' => true,
			'message'   => '',
			'lines'     => $recent_lines,
		);
	}

	/**
	 * Very light classification pass — flags lines that look like
	 * fatal errors, warnings, or deprecation notices so the AI prompt
	 * and UI can highlight severity without an extra API round trip.
	 *
	 * @param array $lines Raw log lines.
	 * @return array
	 */
	public static function classify_lines( $lines ) {
		$classified = array();
		foreach ( $lines as $line ) {
			$severity = 'notice';
			if ( stripos( $line, 'fatal error' ) !== false ) {
				$severity = 'fatal';
			} elseif ( stripos( $line, 'warning' ) !== false ) {
				$severity = 'warning';
			} elseif ( stripos( $line, 'deprecated' ) !== false ) {
				$severity = 'deprecated';
			}

			$classified[] = array(
				'text'     => $line,
				'severity' => $severity,
			);
		}
		return $classified;
	}
}
