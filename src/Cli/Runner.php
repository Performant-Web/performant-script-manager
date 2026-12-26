<?php
/**
 * The work behind `wp script-manager`: rows, counts and errors, no WP-CLI calls (SPEC F9, §9 component 12).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Cli;

use Performant\ScriptManager\Admin\Wording;
use Performant\ScriptManager\Log\Changes;
use Performant\ScriptManager\Rules\Rule;
use Performant\ScriptManager\Rules\State;
use Performant\ScriptManager\Rules\Store;
use Performant\ScriptManager\Transfer\Exporter;
use Performant\ScriptManager\Transfer\Importer;
use WP_Error;

/**
 * Logs each change as the REST routes do, so the screen shows what the shell did.
 */
final class Runner {

	/**
	 * One row per rule, by id ascending.
	 *
	 * @return array<int, array<string, string|int>>
	 */
	public static function rules(): array {
		$rules = Store::all();
		usort( $rules, static fn( Rule $a, Rule $b ): int => $a->id <=> $b->id );

		return array_map(
			static fn( Rule $rule ): array => array(
				'id'      => $rule->id,
				'handle'  => $rule->handle, // The stored value, as v0.1 printed it; the wording is for people, not scripts.
				'kind'    => $rule->kind,
				'where'   => self::where( $rule->scope ),
				'device'  => $rule->device,
				'state'   => 'live' === $rule->state ? 'published' : 'test',
				'owner'   => '' !== $rule->owner['name'] ? $rule->owner['name'] : $rule->owner['type'],
				'changed' => (string) wp_date( 'c', $rule->changed ),
			),
			$rules
		);
	}

	/**
	 * Make one test rule live. An already-live rule changes nothing and logs nothing.
	 *
	 * @param int $id Rule id.
	 * @return true|WP_Error
	 */
	public static function publish( int $id ) {
		$before = Store::get( $id );
		if ( null === $before ) {
			/* translators: %d: rule id */
			return new WP_Error( 'perfsm_not_found', sprintf( __( 'No rule with id %d.', 'performant-script-manager' ), $id ) );
		}
		if ( 'test' === $before->state && State::publish( $id ) ) {
			Changes::record( 'publish', $before, Store::get( $id ) );
		}

		return true;
	}

	/**
	 * Make every test rule live, one log line each. Returns how many changed.
	 */
	public static function publish_all(): int {
		$published = 0;
		foreach ( Store::all() as $before ) {
			if ( 'test' === $before->state && State::publish( $before->id ) ) {
				Changes::record( 'publish', $before, Store::get( $before->id ) );
				++$published;
			}
		}

		return $published;
	}

	/**
	 * Undo one log line.
	 *
	 * @param int $log_id Log line id.
	 * @return true|WP_Error
	 */
	public static function undo( int $log_id ) {
		return Changes::undo( $log_id );
	}

	/**
	 * Turn safe mode on or off, and log it.
	 *
	 * @param string $mode on or off.
	 * @return true|WP_Error
	 */
	public static function safe( string $mode ) {
		if ( ! in_array( $mode, array( 'on', 'off' ), true ) ) {
			return new WP_Error( 'perfsm_invalid', __( 'Use "on" or "off".', 'performant-script-manager' ) );
		}
		State::set_safe( 'on' === $mode );
		Changes::record( 'safe', null, null, $mode );

		return true;
	}

	/**
	 * The rules file as JSON, or written to a file that does not exist yet.
	 *
	 * @param string|null $file Path to write, or null to return the JSON.
	 * @return string|WP_Error The JSON when no file is given, else the path written.
	 */
	public static function export( ?string $file = null ) {
		$json = Exporter::json();
		if ( null === $file ) {
			return $json;
		}
		if ( file_exists( $file ) ) {
			/* translators: %s: file path */
			return new WP_Error( 'perfsm_file_exists', sprintf( __( 'File exists: %s.', 'performant-script-manager' ), $file ) );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.PHP.NoSilencedErrors.Discouraged -- A CLI path the owner chose; the WP_Filesystem API is for the web.
		if ( false === @file_put_contents( $file, $json . "\n", LOCK_EX ) ) {
			/* translators: %s: file path */
			return new WP_Error( 'perfsm_file_unwritable', sprintf( __( 'Could not write %s.', 'performant-script-manager' ), $file ) );
		}

		return $file;
	}

	/**
	 * Import a rules file.
	 *
	 * @param string $file Path to read.
	 * @return array{added: int, skipped: int, ids: int[], message: string}|WP_Error
	 */
	public static function import( string $file ) {
		$json = is_file( $file ) && is_readable( $file ) ? file_get_contents( $file ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local CLI path.
		if ( false === $json ) {
			/* translators: %s: file path */
			return new WP_Error( 'perfsm_file_unreadable', sprintf( __( 'Could not read %s.', 'performant-script-manager' ), $file ) );
		}

		return Importer::import( $json );
	}

	/**
	 * The scope in the screen's words.
	 *
	 * @param array<string, mixed> $scope A rule's scope.
	 */
	public static function where( array $scope ): string {
		switch ( $scope['type'] ) {
			case 'page':
				/* translators: %s: page path */
				return sprintf( __( 'This page (%s)', 'performant-script-manager' ), $scope['path'] );
			case 'pattern':
				/* translators: %s: URL pattern */
				return sprintf( __( 'Pages matching %s', 'performant-script-manager' ), $scope['pattern'] );
			case 'post_type':
				/* translators: %s: post type name */
				return sprintf( __( 'Every %s', 'performant-script-manager' ), $scope['post_type'] );
			case 'regex':
				return Wording::where( $scope ); // New in v0.2: one string for the screen and the shell.
			default:
				/* translators: %s: comma-separated page paths */
				return sprintf( __( 'Everywhere except %s', 'performant-script-manager' ), implode( ', ', $scope['paths'] ) );
		}
	}
}
