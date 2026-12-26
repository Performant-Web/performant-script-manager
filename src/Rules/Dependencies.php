<?php
/**
 * Reads WP_Dependencies to say what needs what, and which switched-off items would break a loaded one (SPEC F3, §9 component 5).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Rules;

use WP_Dependencies;

/**
 * Pure functions over the registry they are given. Scripts and styles are separate registries,
 * so the caller passes wp_scripts() or wp_styles() and the two never affect each other.
 */
final class Dependencies {

	/**
	 * Every handle that $handle needs, directly or through others, each once.
	 *
	 * Unregistered dependencies are skipped. A walk that already saw a handle does not go round again,
	 * so a cycle in the registrations ends instead of looping.
	 *
	 * @param WP_Dependencies $deps   Registry to read: wp_scripts() or wp_styles().
	 * @param string          $handle Handle whose needs are wanted.
	 * @return string[] Needed handles, in the order they were found.
	 */
	public static function requires( WP_Dependencies $deps, string $handle ): array {
		$seen   = array( $handle => true );
		$stack  = array( $handle );
		$result = array();

		while ( array() !== $stack ) {
			$current = array_pop( $stack );

			foreach ( self::direct_deps( $deps, $current ) as $dep ) {
				if ( isset( $seen[ $dep ] ) ) {
					continue;
				}
				$seen[ $dep ] = true;
				$result[]     = $dep;
				$stack[]      = $dep;
			}
		}

		return $result;
	}

	/**
	 * The handles in $loaded that need $handle, directly or through others.
	 *
	 * @param WP_Dependencies $deps   Registry to read.
	 * @param string          $handle Handle that might be switched off.
	 * @param string[]        $loaded Handles that stay loaded.
	 * @return string[] Dependent handles, sorted alphabetically.
	 */
	public static function needed_by( WP_Dependencies $deps, string $handle, array $loaded ): array {
		$dependents = array();

		foreach ( array_unique( $loaded ) as $candidate ) {
			if ( $candidate !== $handle && in_array( $handle, self::requires( $deps, $candidate ), true ) ) {
				$dependents[] = $candidate;
			}
		}

		sort( $dependents, SORT_STRING );

		return $dependents;
	}

	/**
	 * The handles that stay loaded and still need any of the given handles (what a pattern rule would break).
	 *
	 * @param WP_Dependencies $deps    Registry to read.
	 * @param string[]        $handles Handles a pattern matches.
	 * @param string[]        $queue   Handles currently loaded.
	 * @return string[] Dependents, each once, sorted.
	 */
	public static function needed_by_any( WP_Dependencies $deps, array $handles, array $queue ): array {
		$dependents = array();
		foreach ( self::warnings( $deps, $handles, $queue ) as $found ) {
			$dependents = array_merge( $dependents, $found );
		}
		$dependents = array_values( array_unique( $dependents ) );
		sort( $dependents, SORT_STRING );

		return $dependents;
	}

	/**
	 * For each item to switch off, the loaded items that stay loaded and still need it.
	 *
	 * Items that are switched off too do not count as dependents. An empty array means no warning.
	 *
	 * @param WP_Dependencies $deps   Registry to read.
	 * @param string[]        $off    Handles the rules would switch off.
	 * @param string[]        $loaded Handles currently loaded.
	 * @return array<string, string[]> Each handle that has dependents, mapped to those dependents.
	 */
	public static function warnings( WP_Dependencies $deps, array $off, array $loaded ): array {
		$staying  = array_values( array_diff( $loaded, $off ) );
		$warnings = array();

		foreach ( array_unique( $off ) as $handle ) {
			$dependents = self::needed_by( $deps, $handle, $staying );
			if ( array() !== $dependents ) {
				$warnings[ $handle ] = $dependents;
			}
		}

		return $warnings;
	}

	/**
	 * The registered handles that $handle lists as dependencies, unregistered ones removed.
	 *
	 * @param WP_Dependencies $deps   Registry to read.
	 * @param string          $handle Handle to look up.
	 * @return string[] Direct, registered dependencies.
	 */
	private static function direct_deps( WP_Dependencies $deps, string $handle ): array {
		if ( ! isset( $deps->registered[ $handle ] ) ) {
			return array();
		}

		$listed = (array) $deps->registered[ $handle ]->deps;

		return array_values(
			array_filter(
				$listed,
				static fn( $dep ): bool => isset( $deps->registered[ $dep ] )
			)
		);
	}
}
