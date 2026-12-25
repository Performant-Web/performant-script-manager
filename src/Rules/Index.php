<?php
/**
 * The small autoloaded index that decides whether a request needs the rules at all (SPEC §9 component 1).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Rules;

/**
 * Option perfsm_index = { keys: "<key>=<bits>,...", safe, test, live }, autoload on.
 *
 * Keys: an exact page is dechex( crc32( normalised path ) ); a post type is "t" . dechex( crc32( name ) );
 * a pattern or "except" rule is "*". Bits: 1 = a test rule uses the key, 2 = a live rule does.
 * Hashed post types keep 150 rules of 20-character names under 2 KB; a collision only costs one needless rule read.
 */
final class Index {

	public const OPTION   = 'perfsm_index';
	public const BIT_TEST = 1;
	public const BIT_LIVE = 2;

	/**
	 * Rebuild the index from the rules. Deletes it when there is nothing to remember.
	 *
	 * @param Rule[] $rules All saved rules.
	 */
	public static function rebuild( array $rules ): void {
		$map   = array();
		$flags = array(
			'test' => false,
			'live' => false,
		);
		foreach ( $rules as $rule ) {
			$bit = 'live' === $rule->state ? self::BIT_LIVE : self::BIT_TEST;

			$flags[ $rule->state ] = true;
			$key                   = self::key_for_scope( $rule->scope );
			$map[ $key ]           = ( $map[ $key ] ?? 0 ) | $bit;
		}

		$safe = (bool) self::read()['safe'];
		if ( ! $map && ! $safe ) {
			delete_option( self::OPTION );
			return;
		}

		$parts = array();
		foreach ( $map as $key => $bits ) {
			$parts[] = $key . '=' . $bits;
		}
		self::write(
			array(
				'keys' => implode( ',', $parts ),
				'safe' => $safe,
				'test' => $flags['test'],
				'live' => $flags['live'],
			)
		);
	}

	/**
	 * The stored index, with every field present. One get_option, served from alloptions.
	 *
	 * @return array{keys: string, safe: bool, test: bool, live: bool}
	 */
	public static function read(): array {
		// Straight from alloptions: a missing option then costs no query, which is the common case on a visitor's request.
		$all    = wp_load_alloptions();
		$stored = isset( $all[ self::OPTION ] ) ? maybe_unserialize( $all[ self::OPTION ] ) : array();
		$stored = is_array( $stored ) ? $stored : array();

		return array(
			'keys' => is_string( $stored['keys'] ?? null ) ? $stored['keys'] : '',
			'safe' => ! empty( $stored['safe'] ),
			'test' => ! empty( $stored['test'] ),
			'live' => ! empty( $stored['live'] ),
		);
	}

	/**
	 * Whether this request needs the rules read.
	 *
	 * @param string      $path_key      From key_for_path().
	 * @param string|null $post_type     Null before the main query is known.
	 * @param bool        $is_admin_user Whether test rules apply to this visitor.
	 */
	public static function needs_rules( string $path_key, ?string $post_type, bool $is_admin_user ): bool {
		$index = self::read();
		if ( $index['safe'] ) {
			return false;
		}

		return self::matched_bits( $index, $path_key, $post_type ) & ( $is_admin_user ? 3 : self::BIT_LIVE ) ? true : false;
	}

	/**
	 * Whether a test rule uses a key this request matches; the caller then checks the user's capability.
	 *
	 * @param string      $path_key  From key_for_path().
	 * @param string|null $post_type Null before the main query is known.
	 */
	public static function has_test_match( string $path_key, ?string $post_type ): bool {
		$index = self::read();

		return ! $index['safe'] && ( self::matched_bits( $index, $path_key, $post_type ) & self::BIT_TEST ) > 0;
	}

	/**
	 * Set a flag; only 'safe' is set from outside (Rules\State).
	 *
	 * @param string $flag  Flag name.
	 * @param bool   $value New value.
	 */
	public static function set_flag( string $flag, bool $value ): void {
		if ( 'safe' !== $flag ) {
			return;
		}
		$index         = self::read();
		$index['safe'] = $value;
		if ( '' === $index['keys'] && ! $value ) {
			delete_option( self::OPTION );
			return;
		}
		self::write( $index );
	}

	/**
	 * The index key of a normalised path.
	 *
	 * @param string $normalised Path from Matcher::normalise().
	 */
	public static function key_for_path( string $normalised ): string {
		return dechex( crc32( $normalised ) );
	}

	/**
	 * The index key of a post type.
	 *
	 * @param string $post_type Post type name.
	 */
	public static function key_for_post_type( string $post_type ): string {
		return 't' . dechex( crc32( $post_type ) );
	}

	/**
	 * The key a rule's scope is filed under.
	 *
	 * @param array<string, mixed> $scope A rule scope.
	 */
	private static function key_for_scope( array $scope ): string {
		return match ( $scope['type'] ?? '' ) {
			'page'      => self::key_for_path( Matcher::normalise( (string) $scope['path'] ) ),
			'post_type' => self::key_for_post_type( (string) $scope['post_type'] ),
			default     => '*',
		};
	}

	/**
	 * The bits of every key this request matches, combined.
	 *
	 * @param array{keys: string, safe: bool, test: bool, live: bool} $index     The index.
	 * @param string                                                  $path_key  Path key.
	 * @param string|null                                             $post_type Post type or null.
	 */
	private static function matched_bits( array $index, string $path_key, ?string $post_type ): int {
		$wanted = array( '*', $path_key );
		if ( null !== $post_type && '' !== $post_type ) {
			$wanted[] = self::key_for_post_type( $post_type );
		}

		$bits = 0;
		foreach ( explode( ',', $index['keys'] ) as $entry ) {
			$pair = explode( '=', $entry );
			if ( 2 === count( $pair ) && in_array( $pair[0], $wanted, true ) ) {
				$bits |= (int) $pair[1];
			}
		}

		return $bits;
	}

	/**
	 * Save with autoload on; update_option() ignores the flag only when it is not given, so pass it.
	 *
	 * @param array{keys: string, safe: bool, test: bool, live: bool} $index What to keep.
	 */
	private static function write( array $index ): void {
		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, $index, '', true );
		} else {
			update_option( self::OPTION, $index, true );
		}
	}
}
