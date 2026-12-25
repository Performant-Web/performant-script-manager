<?php
/**
 * The few WP-CLI functions Cli\Command calls, so PHPStan can read them (WP-CLI is not a dependency).
 *
 * @package Performant\ScriptManager
 */

namespace {
	/**
	 * WP-CLI's main class.
	 */
	class WP_CLI {
		/**
		 * @param string $name Command name.
		 * @param mixed  $callable Class or callable.
		 */
		public static function add_command( $name, $callable ) {}

		/**
		 * @param string $message Text.
		 */
		public static function line( $message = '' ) {}

		/**
		 * @param string $message Text.
		 */
		public static function success( $message ) {}

		/**
		 * @param string $message Text.
		 * @return never
		 */
		public static function error( $message ) {}
	}
}

namespace WP_CLI\Utils {
	/**
	 * @param string                           $format Output format.
	 * @param array<int, array<string, mixed>> $items  Rows.
	 * @param array<int, string>               $fields Columns.
	 */
	function format_items( $format, $items, $fields ) {}

	/**
	 * @param array<string, mixed> $assoc_args Named arguments.
	 * @param string               $flag       Flag name.
	 * @param mixed                $default    Fallback.
	 * @return mixed
	 */
	function get_flag_value( $assoc_args, $flag, $default = null ) {}
}
