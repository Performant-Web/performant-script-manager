<?php
/**
 * Reads and writes the saved rules (SPEC F2, F5, §9 component 2).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Rules;

use WP_Error;

/**
 * One option, perfsm_rules = { next_id, rules: { id: array } }, never autoloaded.
 * Every write re-reads the option first, so a second admin's save is not lost to a stale copy.
 */
final class Store {

	public const OPTION = 'perfsm_rules';
	public const CAP    = 150;

	/**
	 * All rules, oldest id first.
	 *
	 * @param bool $fresh False on a visitor's request: the object cache may answer, and other options' misses stay cached.
	 * @return Rule[]
	 */
	public static function all( bool $fresh = true ): array {
		$rules = array();
		foreach ( self::read( $fresh )['rules'] as $data ) {
			$rule = self::hydrate( $data );
			if ( $rule ) {
				$rules[] = $rule;
			}
		}
		usort( $rules, static fn( Rule $a, Rule $b ): int => $a->id <=> $b->id );

		return $rules;
	}

	/**
	 * One rule by id.
	 *
	 * @param int $id Rule id.
	 */
	public static function get( int $id ): ?Rule {
		$data = self::read()['rules'][ $id ] ?? null;

		return is_array( $data ) ? self::hydrate( $data ) : null;
	}

	/**
	 * How many rules are saved.
	 */
	public static function count(): int {
		return count( self::read()['rules'] );
	}

	/**
	 * Save a new rule; the id on the given rule is ignored.
	 *
	 * @param Rule $rule The rule to add.
	 * @return int|WP_Error The new id, or perfsm_cap when the site is at the cap.
	 */
	public static function add( Rule $rule ) {
		$stored = self::read();
		if ( count( $stored['rules'] ) >= self::CAP ) {
			return self::cap_error();
		}

		$id                     = $stored['next_id'];
		$stored['next_id']      = $id + 1;
		$stored['rules'][ $id ] = $rule->with( array( 'id' => $id ) )->to_array();
		self::write( $stored );

		return $id;
	}

	/**
	 * Replace a saved rule. False when it no longer exists.
	 *
	 * @param Rule $rule The rule with its id.
	 */
	public static function update( Rule $rule ): bool {
		$stored = self::read();
		if ( ! isset( $stored['rules'][ $rule->id ] ) ) {
			return false;
		}

		$stored['rules'][ $rule->id ] = $rule->to_array();
		self::write( $stored );

		return true;
	}

	/**
	 * The perfsm_cap error, for the store and for callers that check before adding several rules.
	 */
	public static function cap_error(): WP_Error {
		return new WP_Error(
			'perfsm_cap',
			__( 'This site already has 150 rules, the most it can keep. Delete one before adding another.', 'performant-script-manager' ),
			array( 'status' => 409 )
		);
	}

	/**
	 * Put a rule back under its own id, for Undo of a delete. Keeps next_id ahead of it; the cap still applies.
	 *
	 * @param Rule $rule The rule, with the id it had.
	 * @return true|WP_Error perfsm_cap at the cap, perfsm_exists when the id is taken.
	 */
	public static function restore( Rule $rule ) {
		$stored = self::read();
		if ( isset( $stored['rules'][ $rule->id ] ) ) {
			return new WP_Error( 'perfsm_exists', __( 'That rule already exists.', 'performant-script-manager' ), array( 'status' => 409 ) );
		}
		if ( count( $stored['rules'] ) >= self::CAP ) {
			return self::cap_error();
		}

		$stored['rules'][ $rule->id ] = $rule->to_array();
		$stored['next_id']            = max( $stored['next_id'], $rule->id + 1 );
		self::write( $stored );

		return true;
	}

	/**
	 * Remove a rule and hand it back for the log. Null when it does not exist.
	 *
	 * @param int $id Rule id.
	 */
	public static function delete( int $id ): ?Rule {
		$stored = self::read();
		if ( ! isset( $stored['rules'][ $id ] ) ) {
			return null;
		}
		$rule = self::hydrate( $stored['rules'][ $id ] );

		unset( $stored['rules'][ $id ] );
		self::write( $stored );

		return $rule;
	}

	/**
	 * Read straight from the database, bypassing the object cache, so a write never builds on a stale copy.
	 *
	 * @param bool $fresh Whether to bypass the cache; false only for a read that never writes.
	 * @return array{next_id: int, rules: array<int, array<string, mixed>>}
	 */
	private static function read( bool $fresh = true ): array {
		if ( $fresh ) {
			wp_cache_delete( self::OPTION, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$rules  = is_array( $stored['rules'] ?? null ) ? $stored['rules'] : array();

		$max = $rules ? max( array_map( 'intval', array_keys( $rules ) ) ) : 0;

		// next_id never drops below the highest stored id, so an id is not reused.
		return array(
			'next_id' => max( (int) ( $stored['next_id'] ?? 1 ), $max + 1, 1 ),
			'rules'   => $rules,
		);
	}

	/**
	 * Save the option and tell the index.
	 *
	 * @param array{next_id: int, rules: array<int, array<string, mixed>>} $stored What to keep.
	 */
	private static function write( array $stored ): void {
		// Autoload off, so it stays out of every page's alloptions. update_option() ignores the flag for a new option.
		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, $stored, '', false );
		} else {
			update_option( self::OPTION, $stored, false );
		}

		do_action( 'perfsm_rules_changed' );
	}

	/**
	 * A stored entry as a Rule, or null when it is damaged.
	 *
	 * @param mixed $data One stored rule.
	 */
	private static function hydrate( $data ): ?Rule {
		try {
			return is_array( $data ) ? Rule::from_array( $data ) : null;
		} catch ( \InvalidArgumentException $e ) {
			return null; // A damaged entry is skipped, not fatal for the page.
		}
	}
}
