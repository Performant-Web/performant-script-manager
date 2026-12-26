<?php
/**
 * The change log and Undo (SPEC F5, §9 component 10).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Log;

use Performant\ScriptManager\Rules\Rule;
use Performant\ScriptManager\Rules\Store;
use WP_Error;

/**
 * One option, perfsm_log = { next_id, lines: { id: line } }, never autoloaded, capped at 200 lines.
 * Callers (REST, CLI) record after each change; Store and State stay storage-only.
 */
final class Changes {

	public const OPTION = 'perfsm_log';
	public const CAP    = 200;

	/**
	 * Add a line and drop the oldest beyond the cap.
	 *
	 * @param string    $action save, publish, delete, undo or safe.
	 * @param Rule|null $before The rule before the change, null when it did not exist.
	 * @param Rule|null $after  The rule after the change, null when it no longer exists.
	 * @param string    $note   A confirmed warning, for example "needed by fx-a".
	 * @return int The new line's id.
	 */
	public static function record( string $action, ?Rule $before, ?Rule $after, string $note = '' ): int {
		$stored = self::read();
		$id     = $stored['next_id'];

		$stored['next_id']      = $id + 1;
		$stored['lines'][ $id ] = array(
			'id'      => $id,
			'time'    => time(),
			'user_id' => get_current_user_id(),
			'action'  => $action,
			'rule_id' => $after->id ?? $before->id ?? 0,
			'before'  => $before?->to_array(),
			'after'   => $after?->to_array(),
			'note'    => $note,
		);

		ksort( $stored['lines'] );
		$stored['lines'] = array_slice( $stored['lines'], -self::CAP, null, true );
		self::write( $stored );

		return $id;
	}

	/**
	 * Add one line for a change to several rules, so Undo on it reverses them all (F14).
	 *
	 * @param string                           $action import or undo.
	 * @param array<int, array<string, mixed>> $items  One entry per rule: rule_id, before, after.
	 * @param string                           $note    For example "3 added, 1 skipped"; words only, never parsed.
	 * @param int                              $skipped How many were left out, read by Wording as data in any locale.
	 * @return int The new line's id, 0 when there were no items.
	 */
	public static function record_batch( string $action, array $items, string $note = '', int $skipped = 0 ): int {
		if ( ! $items ) {
			return 0;
		}
		$stored = self::read();
		$id     = $stored['next_id'];

		$stored['next_id']      = $id + 1;
		$stored['lines'][ $id ] = array(
			'id'      => $id,
			'time'    => time(),
			'user_id' => get_current_user_id(),
			'action'  => $action,
			'rule_id' => 0,
			'before'  => null,
			'after'   => null,
			'items'   => array_values( $items ),
			'skipped' => $skipped,
			'note'    => $note,
		);

		ksort( $stored['lines'] );
		$stored['lines'] = array_slice( $stored['lines'], -self::CAP, null, true );
		self::write( $stored );

		return $id;
	}

	/**
	 * The newest lines first.
	 *
	 * @param int $limit How many at most.
	 * @return array<int, array<string, mixed>>
	 */
	public static function lines( int $limit = self::CAP ): array {
		$lines = array_values( self::read()['lines'] );
		usort( $lines, static fn( array $a, array $b ): int => $b['id'] <=> $a['id'] );

		return array_slice( $lines, 0, max( 0, $limit ) );
	}

	/**
	 * Restore the state before a line's change, and log the undo.
	 *
	 * @param int $line_id The line to undo.
	 * @return true|WP_Error perfsm_undo_stale when the rule changed after that line.
	 */
	public static function undo( int $line_id ) {
		$lines = self::read()['lines'];
		$line  = $lines[ $line_id ] ?? null;
		if ( ! $line ) {
			return new WP_Error( 'perfsm_undo_missing', __( 'That log line no longer exists.', 'performant-script-manager' ), array( 'status' => 404 ) );
		}
		if ( 'safe' === $line['action'] ) {
			return new WP_Error( 'perfsm_undo_safe', __( 'Safe mode is undone with its own switch.', 'performant-script-manager' ), array( 'status' => 400 ) );
		}

		if ( ! empty( $line['items'] ) ) {
			return self::undo_batch( $line, $lines );
		}

		$rule_id = (int) $line['rule_id'];
		foreach ( $lines as $later ) {
			if ( $later['id'] > $line_id && in_array( $rule_id, self::rule_ids( $later ), true ) ) {
				return self::stale( (int) $later['id'] );
			}
		}

		$before  = is_array( $line['before'] ) ? Rule::from_array( $line['before'] ) : null;
		$current = Store::get( $rule_id );
		$result  = self::apply( $rule_id, $before, $current );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		self::record( 'undo', $current, $before );

		return true;
	}

	/**
	 * Undo a batch line: restore every item's before, then log that as a batch line of its own.
	 *
	 * @param array<string, mixed>             $line  The batch line.
	 * @param array<int, array<string, mixed>> $lines All lines.
	 * @return true|WP_Error
	 */
	private static function undo_batch( array $line, array $lines ) {
		$ids = self::rule_ids( $line );
		foreach ( $lines as $later ) {
			if ( $later['id'] > $line['id'] && array_intersect( $ids, self::rule_ids( $later ) ) ) {
				return self::stale( (int) $later['id'] );
			}
		}

		$undone = array();
		foreach ( $line['items'] as $item ) {
			$rule_id = (int) $item['rule_id'];
			$target  = is_array( $item['before'] ) ? Rule::from_array( $item['before'] ) : null;
			$current = Store::get( $rule_id );
			$result  = self::apply( $rule_id, $target, $current );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$undone[] = array(
				'rule_id' => $rule_id,
				'before'  => $current?->to_array(),
				'after'   => $target?->to_array(),
			);
		}
		self::record_batch( 'undo', $undone );

		return true;
	}

	/**
	 * The rule ids a line touched.
	 *
	 * @param array<string, mixed> $line A log line.
	 * @return int[]
	 */
	private static function rule_ids( array $line ): array {
		if ( ! empty( $line['items'] ) ) {
			return array_map( static fn( array $item ): int => (int) $item['rule_id'], $line['items'] );
		}

		return array( (int) $line['rule_id'] );
	}

	/**
	 * The perfsm_undo_stale error naming the later line.
	 *
	 * @param int $later_id The line that changed the rule again.
	 */
	private static function stale( int $later_id ): WP_Error {
		return new WP_Error(
			'perfsm_undo_stale',
			/* translators: %d: log line number */
			sprintf( __( 'This rule changed again in log line %d. Undo that change first.', 'performant-script-manager' ), $later_id ),
			array(
				'status'   => 409,
				'later_id' => $later_id,
			)
		);
	}

	/**
	 * Make the store hold $target for the rule.
	 *
	 * @param int       $rule_id Rule id.
	 * @param Rule|null $target  The wanted state, null for gone.
	 * @param Rule|null $current What is saved now.
	 * @return true|WP_Error
	 */
	private static function apply( int $rule_id, ?Rule $target, ?Rule $current ) {
		if ( null === $target ) {
			if ( $current ) {
				Store::delete( $rule_id );
			}
			return true;
		}
		if ( $current ) {
			Store::update( $target );
			return true;
		}

		return Store::restore( $target );
	}

	/**
	 * Read from the database, not the object cache, so a write never builds on a stale copy.
	 *
	 * @return array{next_id: int, lines: array<int, array<string, mixed>>}
	 */
	private static function read(): array {
		wp_cache_delete( self::OPTION, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$lines  = is_array( $stored['lines'] ?? null ) ? $stored['lines'] : array();
		$max    = $lines ? max( array_map( 'intval', array_keys( $lines ) ) ) : 0;

		// next_id never drops below the highest stored id, so an id is not reused.
		return array(
			'next_id' => max( (int) ( $stored['next_id'] ?? 1 ), $max + 1, 1 ),
			'lines'   => $lines,
		);
	}

	/**
	 * Save the option, autoload off (update_option() ignores the flag for a new option).
	 *
	 * @param array{next_id: int, lines: array<int, array<string, mixed>>} $stored What to keep.
	 */
	private static function write( array $stored ): void {
		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, $stored, '', false );
		} else {
			update_option( self::OPTION, $stored, false );
		}
	}
}
