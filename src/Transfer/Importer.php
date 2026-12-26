<?php
/**
 * Validates a rules file and saves it as test rules (SPEC F14, §6.2, §6.3, §9 component 19).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Transfer;

use InvalidArgumentException;
use Performant\ScriptManager\Log\Changes;
use Performant\ScriptManager\Rules\Pattern;
use Performant\ScriptManager\Rules\Rule;
use Performant\ScriptManager\Rules\Store;
use WP_Error;

/**
 * The file is data: it is decoded, never run, and nothing is saved unless every rule passes.
 * The caller checks the user's permission.
 */
final class Importer {

	public const MAX_BYTES = 102400;

	/**
	 * Import a file's content.
	 *
	 * @param string $json The file.
	 * @return array{added: int, skipped: int, ids: int[], message: string}|WP_Error
	 */
	public static function import( string $json ) {
		$rules = self::parse( $json );
		if ( is_wp_error( $rules ) ) {
			return $rules;
		}

		$existing = array();
		foreach ( Store::all() as $rule ) {
			$existing[ self::key( $rule ) ] = true;
		}
		$new   = array();
		$dupes = 0;
		foreach ( $rules as $rule ) {
			$key = self::key( $rule );
			if ( isset( $existing[ $key ] ) ) {
				++$dupes;
				continue;
			}
			$existing[ $key ] = true;
			$new[]            = $rule;
		}

		$total = Store::count() + count( $new );
		if ( $total > Store::CAP ) {
			return self::error(
				'perfsm_import_over_cap',
				/* translators: 1: rules the site would have, 2: how many too many */
				sprintf( __( 'Importing would make %1$d rules; the limit is 150. Remove %2$d rules from the file or the site.', 'performant-script-manager' ), $total, $total - Store::CAP )
			);
		}

		return self::save( $new, $dupes );
	}

	/**
	 * Check the file and turn it into test rules, first problem wins.
	 *
	 * @param string $json The file.
	 * @return Rule[]|WP_Error
	 */
	private static function parse( string $json ) {
		if ( strlen( $json ) > self::MAX_BYTES ) {
			return self::error( 'perfsm_import_invalid', __( 'The file is over 100 KB.', 'performant-script-manager' ) );
		}
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) || ( array() !== $data && array_keys( $data ) === range( 0, count( $data ) - 1 ) ) ) {
			return self::error( 'perfsm_import_invalid', __( 'This is not a rules file (not valid JSON).', 'performant-script-manager' ) );
		}
		$version = $data['version'] ?? null;
		if ( ( $data['format'] ?? null ) !== Exporter::FORMAT || Exporter::VERSION !== $version || ! is_array( $data['rules'] ?? null ) ) {
			/* translators: %s: the version found in the file */
			$message = sprintf( __( 'This rules file is from an unknown version (%s).', 'performant-script-manager' ), is_scalar( $version ) ? (string) $version : '?' );
			return self::error( 'perfsm_import_invalid', $message );
		}

		$rules = array();
		foreach ( array_values( $data['rules'] ) as $n => $entry ) {
			$rule = self::rule( $entry );
			if ( is_wp_error( $rule ) ) {
				/* translators: 1: position of the rule in the file, 2: what is wrong */
				return self::error( 'perfsm_import_invalid', sprintf( __( 'Rule %1$d: %2$s', 'performant-script-manager' ), $n + 1, $rule->get_error_message() ) );
			}
			$rules[] = $rule;
		}

		return $rules;
	}

	/**
	 * One entry as a test rule.
	 *
	 * @param mixed $entry The decoded entry.
	 * @return Rule|WP_Error
	 */
	private static function rule( $entry ) {
		if ( ! is_array( $entry ) ) {
			return new WP_Error( 'perfsm_import_invalid', __( 'This is not a rule.', 'performant-script-manager' ) );
		}
		$handle = is_scalar( $entry['handle'] ?? null ) ? (string) $entry['handle'] : '';
		$check  = str_contains( $handle, '*' ) ? Pattern::check_handle( $handle ) : true;
		if ( is_wp_error( $check ) ) {
			return $check;
		}

		try {
			$rule = Rule::from_array(
				array(
					'handle'  => $handle,
					'kind'    => $entry['kind'] ?? '',
					'scope'   => $entry['scope'] ?? array(),
					'device'  => $entry['device'] ?? 'all',
					'owner'   => $entry['owner'] ?? array(),
					'state'   => 'test',
					'user_id' => get_current_user_id(),
					'changed' => time(),
				)
			);
		} catch ( InvalidArgumentException $e ) {
			return new WP_Error( 'perfsm_import_invalid', $e->getMessage() );
		}
		$check = 'regex' === $rule->scope['type'] ? Pattern::check_regex( $rule->scope['regex'] ) : true;

		return is_wp_error( $check ) ? $check : $rule;
	}

	/**
	 * Save the new rules and write the one log line.
	 *
	 * @param Rule[] $rules   Rules to add.
	 * @param int    $skipped How many were left out as duplicates.
	 * @return array{added: int, skipped: int, ids: int[], message: string}|WP_Error
	 */
	private static function save( array $rules, int $skipped ) {
		$ids   = array();
		$items = array();
		foreach ( $rules as $rule ) {
			$id = Store::add( $rule );
			if ( is_wp_error( $id ) ) {
				// Nothing is saved unless every rule passes: take back the ones already added, which have no log line yet.
				foreach ( $ids as $added ) {
					Store::delete( $added );
				}
				return $id;
			}
			$ids[]   = $id;
			$items[] = array(
				'rule_id' => $id,
				'before'  => null,
				'after'   => Store::get( $id )?->to_array(),
			);
		}
		/* translators: 1: rules added, 2: rules skipped as duplicates */
		$message = sprintf( __( '%1$d added, %2$d skipped', 'performant-script-manager' ), count( $ids ), $skipped );
		Changes::record_batch( 'import', $items, $message, $skipped );

		return array(
			'added'   => count( $ids ),
			'skipped' => $skipped,
			'ids'     => $ids,
			'message' => $message,
		);
	}

	/**
	 * What makes two rules the same: handle, kind, scope and device.
	 *
	 * @param Rule $rule The rule.
	 */
	private static function key( Rule $rule ): string {
		return (string) wp_json_encode( array( $rule->handle, $rule->kind, $rule->scope, $rule->device ) );
	}

	/**
	 * A 400 error.
	 *
	 * @param string $code    Error code.
	 * @param string $message Message.
	 */
	private static function error( string $code, string $message ): WP_Error {
		return new WP_Error( $code, $message, array( 'status' => 400 ) );
	}
}
