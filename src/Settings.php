<?php
/**
 * The one settings option: admin-bar link, safe-mode flag, keep-data choice (SPEC §9 Data).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager;

/**
 * Reads and writes perfsm_settings. Stored with autoload off so it never loads on a visitor's page.
 */
final class Settings {

	public const OPTION = 'perfsm_settings';

	private const DEFAULTS = array(
		'admin_bar_link' => true,
		'safe_mode'      => false,
		'keep_data'      => false,
	);

	/**
	 * The settings, with defaults filled in for any key not stored.
	 *
	 * @return array<string, bool>
	 */
	public static function get(): array {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		return array_merge( self::DEFAULTS, array_intersect_key( $stored, self::DEFAULTS ) );
	}

	/**
	 * Change some settings. Unknown keys are ignored; nothing is written when nothing changes.
	 *
	 * @param array<string, mixed> $changes Key => new value.
	 */
	public static function update( array $changes ): void {
		$before = self::get();
		$after  = $before;
		foreach ( array_intersect_key( $changes, self::DEFAULTS ) as $key => $value ) {
			$after[ $key ] = (bool) $value;
		}

		if ( $after === $before ) {
			return;
		}

		// Autoload off, so it stays out of every page's alloptions. update_option() ignores the flag for a new option.
		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, $after, '', false );
			return;
		}
		update_option( self::OPTION, $after, false );
	}
}
