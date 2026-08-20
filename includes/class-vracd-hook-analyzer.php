<?php
/**
 * Static hook/function conflict scanner.
 *
 * @package VRACD_Conflict_Analyzer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Statically scans active plugins' PHP source for:
 *  - add_action() / add_filter() registrations (hook name + priority + plugin)
 *  - top-level function declarations (to catch "Cannot redeclare" collisions)
 *
 * This is a heuristic text scan, not a full PHP parser — it's meant to
 * surface likely suspects fast, with the AI step doing the nuanced reasoning.
 * Results are cached in a transient since scanning many plugin folders
 * on every page load would be expensive.
 */
class VRACD_Hook_Analyzer {

	const CACHE_KEY = 'vracd_hook_scan_cache';
	const CACHE_TTL = 6 * HOUR_IN_SECONDS;

	/**
	 * Run (or read cached) static scan.
	 *
	 * @param bool $force_refresh Bypass the cache.
	 * @return array
	 */
	public static function scan( $force_refresh = false ) {
		if ( ! $force_refresh ) {
			$cached = get_transient( self::CACHE_KEY );
			if ( false !== $cached ) {
				return $cached;
			}
		}

		$plugins        = VRACD_Plugin_Scanner::get_active_plugins();
		$hook_registry  = array(); // hook_name => [ [plugin, priority, callback], ... ].
		$function_names = array(); // function_name => [ plugin, ... ].

		foreach ( $plugins as $plugin ) {
			$php_files = self::get_php_files( $plugin['dir'], 40 ); // Cap files per plugin.

			foreach ( $php_files as $file ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading local plugin source for static analysis; no remote request.
				$contents = @file_get_contents( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				if ( false === $contents ) {
					continue;
				}

				self::extract_hooks( $contents, $plugin['name'], $hook_registry );
				self::extract_function_names( $contents, $plugin['name'], $function_names );
			}
		}

		$conflicts = self::detect_conflicts( $hook_registry, $function_names );

		$result = array(
			'scanned_at'    => current_time( 'mysql' ),
			'plugin_count'  => count( $plugins ),
			'conflicts'     => $conflicts,
			'hook_registry' => $hook_registry,
		);

		set_transient( self::CACHE_KEY, $result, self::CACHE_TTL );

		return $result;
	}

	/**
	 * Recursively find .php files under a directory, up to a file cap
	 * so one huge plugin doesn't blow the time/memory budget.
	 *
	 * @param string $dir Directory to scan.
	 * @param int    $cap Max files.
	 * @return array
	 */
	private static function get_php_files( $dir, $cap = 40 ) {
		$files = array();
		if ( ! is_dir( $dir ) ) {
			return $files;
		}

		try {
			$iterator = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator( $dir, RecursiveDirectoryIterator::SKIP_DOTS )
			);
			foreach ( $iterator as $file_info ) {
				if ( count( $files ) >= $cap ) {
					break;
				}
				if ( $file_info->isFile() && 'php' === strtolower( $file_info->getExtension() ) ) {
					// Skip vendor/node_modules/test dirs — noisy, rarely the culprit.
					$path = $file_info->getPathname();
					if ( preg_match( '#/(vendor|node_modules|tests?)/#i', $path ) ) {
						continue;
					}
					$files[] = $path;
				}
			}
		} catch ( Exception $e ) {
			// Directory unreadable — skip silently, not fatal to the whole scan.
			unset( $e );
		}

		return $files;
	}

	/**
	 * Regex-based extraction of add_action()/add_filter() calls.
	 * Not a full PHP parser — good enough to catch the common patterns.
	 *
	 * @param string $contents    File contents.
	 * @param string $plugin_name Plugin display name.
	 * @param array  $registry    Hook registry (by reference).
	 */
	private static function extract_hooks( $contents, $plugin_name, array &$registry ) {
		$pattern = '/add_(?:action|filter)\s*\(\s*[\'"]([a-zA-Z0-9_\-\/]+)[\'"]\s*,\s*[\'"]?([a-zA-Z0-9_:\\\\]+)?[\'"]?\s*(?:,\s*(\d+))?/';

		if ( preg_match_all( $pattern, $contents, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				$hook     = $match[1];
				$callback = isset( $match[2] ) ? $match[2] : 'closure_or_dynamic';
				$priority = isset( $match[3] ) ? (int) $match[3] : 10;

				if ( ! isset( $registry[ $hook ] ) ) {
					$registry[ $hook ] = array();
				}
				$registry[ $hook ][] = array(
					'plugin'   => $plugin_name,
					'priority' => $priority,
					'callback' => $callback,
				);
			}
		}
	}

	/**
	 * Finds top-level `function foo_bar(...)` declarations (not class methods)
	 * to catch classic "Cannot redeclare function" fatal errors between plugins
	 * that both define a loosely-namespaced helper function.
	 *
	 * @param string $contents    File contents.
	 * @param string $plugin_name Plugin display name.
	 * @param array  $registry    Function-name registry (by reference).
	 */
	private static function extract_function_names( $contents, $plugin_name, array &$registry ) {
		// Simple heuristic: line starts with optional whitespace then "function name(".
		if ( preg_match_all( '/^\s*function\s+([a-zA-Z_][a-zA-Z0-9_]*)\s*\(/m', $contents, $matches ) ) {
			foreach ( $matches[1] as $func_name ) {
				// Skip very short names that are unlikely to be genuine collisions.
				if ( strlen( $func_name ) < 4 ) {
					continue;
				}
				if ( ! isset( $registry[ $func_name ] ) ) {
					$registry[ $func_name ] = array();
				}
				if ( ! in_array( $plugin_name, $registry[ $func_name ], true ) ) {
					$registry[ $func_name ][] = $plugin_name;
				}
			}
		}
	}

	/**
	 * Cross-references both registries to flag genuine multi-plugin overlaps.
	 *
	 * @param array $hook_registry  Hook registry.
	 * @param array $function_names Function-name registry.
	 * @return array
	 */
	private static function detect_conflicts( array $hook_registry, array $function_names ) {
		$conflicts = array();

		// Function name collisions: same non-namespaced function defined by 2+ plugins = fatal error risk.
		foreach ( $function_names as $func_name => $plugins ) {
			if ( count( $plugins ) > 1 ) {
				$conflicts[] = array(
					'type'        => 'function_collision',
					'severity'    => 'high',
					/* translators: 1: function name, 2: comma-separated plugin names. */
					'description' => sprintf( __( 'Function `%1$s()` appears to be declared by multiple active plugins: %2$s. If both actually define it at the top level (not inside a class), this will cause a fatal "Cannot redeclare function" error.', 'vracd-conflict-analyzer' ), $func_name, implode( ', ', $plugins ) ),
					'plugins'     => $plugins,
					'identifier'  => $func_name,
				);
			}
		}

		// Same hook + same priority + different plugins = possible silent override/race.
		foreach ( $hook_registry as $hook_name => $entries ) {
			if ( count( $entries ) < 2 ) {
				continue;
			}
			$by_priority = array();
			foreach ( $entries as $entry ) {
				$by_priority[ $entry['priority'] ][] = $entry;
			}
			foreach ( $by_priority as $priority => $group ) {
				$plugin_names = array_unique( wp_list_pluck( $group, 'plugin' ) );
				if ( count( $plugin_names ) > 1 ) {
					$conflicts[] = array(
						'type'        => 'hook_overlap',
						'severity'    => 'medium',
						/* translators: 1: hook name, 2: priority, 3: comma-separated plugin names. */
						'description' => sprintf( __( 'Multiple active plugins hook into `%1$s` at priority %2$d: %3$s. Execution order between them is effectively arbitrary, which can cause inconsistent behavior (e.g. one plugin\'s output getting overwritten by another\'s).', 'vracd-conflict-analyzer' ), $hook_name, $priority, implode( ', ', $plugin_names ) ),
						'plugins'     => $plugin_names,
						'identifier'  => $hook_name,
					);
				}
			}
		}

		return $conflicts;
	}
}
