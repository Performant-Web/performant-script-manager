<?php
/**
 * `wp script-manager`: the WP-CLI glue (SPEC F9, §9 component 12).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Cli;

use Performant\ScriptManager\Rules\State;
use WP_CLI;
use WP_CLI\Utils;

/**
 * Arguments in, Runner calls, messages out. WP-CLI runs as the site owner, which covers manage_options (SPEC §13).
 */
final class Command {

	/**
	 * Register the command; call only when WP-CLI is running.
	 */
	public static function register(): void {
		WP_CLI::add_command( 'script-manager', self::class );
	}

	/**
	 * List the rules, by id.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table, json, csv or ids. Default table.
	 *
	 * @param array<int, string>   $args  Positional arguments.
	 * @param array<string, mixed> $assoc Named arguments.
	 */
	public function rules( array $args, array $assoc ): void {
		unset( $args );
		$rows = Runner::rules();
		if ( ! $rows ) {
			WP_CLI::line( 'No rules.' );
			return;
		}
		Utils\format_items( (string) ( $assoc['format'] ?? 'table' ), $rows, array( 'id', 'handle', 'kind', 'where', 'device', 'state', 'owner', 'changed' ) );
	}

	/**
	 * Make a test rule, or every test rule, live for everyone.
	 *
	 * ## OPTIONS
	 *
	 * [<id>]
	 * : The rule to publish.
	 *
	 * [--all]
	 * : Publish every test rule.
	 *
	 * @param array<int, string>   $args  Positional arguments.
	 * @param array<string, mixed> $assoc Named arguments.
	 */
	public function publish( array $args, array $assoc ): void {
		$all = (bool) Utils\get_flag_value( $assoc, 'all', false );
		if ( isset( $args[0] ) === $all ) {
			WP_CLI::error( 'Give a rule id, or --all.' );
		}

		if ( $all ) {
			$count = Runner::publish_all();
			WP_CLI::success( sprintf( 'Published %d %s.', $count, 1 === $count ? 'rule' : 'rules' ) );
		} else {
			$result = Runner::publish( (int) $args[0] );
			if ( is_wp_error( $result ) ) {
				WP_CLI::error( $result->get_error_message() );
			}
			WP_CLI::success( sprintf( 'Published rule %d.', (int) $args[0] ) );
		}
		WP_CLI::line( 'If a page cache is on, purge it so visitors get the change.' );
	}

	/**
	 * Undo one change from the log.
	 *
	 * ## OPTIONS
	 *
	 * <log-id>
	 * : The log line to undo.
	 *
	 * @param array<int, string> $args Positional arguments.
	 */
	public function undo( array $args ): void {
		$result = Runner::undo( (int) $args[0] );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}
		WP_CLI::success( sprintf( 'Undid log line %d.', (int) $args[0] ) );
	}

	/**
	 * Turn safe mode on or off. No rule is deleted.
	 *
	 * ## OPTIONS
	 *
	 * <mode>
	 * : on or off.
	 *
	 * @param array<int, string> $args Positional arguments.
	 */
	public function safe( array $args ): void {
		$result = Runner::safe( (string) $args[0] );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}
		if ( 'constant' === State::safe_source() ) {
			WP_CLI::success( 'Safe mode is on (set in wp-config.php).' );
			return;
		}
		WP_CLI::success( State::is_safe() ? 'Safe mode is on.' : 'Safe mode is off.' );
	}

	/**
	 * Print the rules file, or write it to a file that does not exist yet.
	 *
	 * ## OPTIONS
	 *
	 * [<file>]
	 * : Where to write it. Without it the JSON is printed.
	 *
	 * @param array<int, string> $args Positional arguments.
	 */
	public function export( array $args ): void {
		$result = Runner::export( $args[0] ?? null );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}
		if ( isset( $args[0] ) ) {
			WP_CLI::success( sprintf( 'Wrote %s.', $args[0] ) );
			return;
		}
		WP_CLI::line( $result );
	}

	/**
	 * Import rules from a file. They arrive in test mode.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : The rules file.
	 *
	 * @param array<int, string> $args Positional arguments.
	 */
	public function import( array $args ): void {
		$result = Runner::import( (string) $args[0] );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}
		WP_CLI::success( sprintf( '%d added, %d skipped.', $result['added'], $result['skipped'] ) );
	}
}
