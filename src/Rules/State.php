<?php
/**
 * Who a rule applies to, and safe mode (SPEC F4, F6, §6.3, §6.7, §9 component 6).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Rules;

use Performant\ScriptManager\Settings;

/**
 * Permissions are not checked here: the REST routes and the CLI check manage_options before they call in.
 */
final class State {

	public const CONSTANT = 'PERFORMANT_SCRIPT_MANAGER_OFF';

	/**
	 * Whether safe mode stops every rule. The constant wins; the index flag is what the screen sets.
	 */
	public static function is_safe(): bool {
		return null !== self::safe_source();
	}

	/**
	 * Where safe mode came from, for the screen's wording: 'constant', 'flag', or null when it is off.
	 */
	public static function safe_source(): ?string {
		if ( defined( self::CONSTANT ) && constant( self::CONSTANT ) ) {
			return 'constant';
		}

		return Index::read()['safe'] ? 'flag' : null;
	}

	/**
	 * Turn safe mode on or off. Deletes no rule; with the constant on, the flag is still kept for when the constant goes.
	 *
	 * @param bool $on Whether safe mode is on.
	 */
	public static function set_safe( bool $on ): void {
		Settings::update( array( 'safe_mode' => $on ) );
		Index::set_flag( 'safe', $on );
	}

	/**
	 * Whether a saved rule applies to the current user on this request.
	 *
	 * @param Rule $rule The rule.
	 */
	public static function applies( Rule $rule ): bool {
		if ( self::is_safe() ) {
			return false;
		}

		if ( 'live' === $rule->state ) {
			return true;
		}

		return current_user_can( 'manage_options' );
	}

	/**
	 * Make a test rule live for everyone. False when it does not exist or is already live.
	 *
	 * @param int $id Rule id.
	 */
	public static function publish( int $id ): bool {
		$rule = Store::get( $id );
		if ( null === $rule || 'live' === $rule->state ) {
			return false;
		}

		return Store::update( $rule->with( array( 'state' => 'live' ) ) );
	}

	/**
	 * Make every test rule live. Returns how many changed.
	 */
	public static function publish_all(): int {
		$changed = 0;
		foreach ( Store::all() as $rule ) {
			if ( self::publish( $rule->id ) ) {
				++$changed;
			}
		}

		return $changed;
	}
}
