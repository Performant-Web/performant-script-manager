<?php
/**
 * Counts database queries, for the query budgets (SPEC §10).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Tests\Lab;

/**
 * Measures $wpdb->num_queries around a callable.
 */
class QueryCounter {

	/**
	 * The number of queries $callback ran.
	 *
	 * @param callable $callback What to measure.
	 */
	public static function during( callable $callback ): int {
		global $wpdb;
		$before = $wpdb->num_queries;
		$callback();
		return $wpdb->num_queries - $before;
	}
}
