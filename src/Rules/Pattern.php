<?php
/**
 * Regular-expression path scopes: compile, check and test (SPEC F12, §9 component 16).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Rules;

use WP_Error;

/**
 * No WordPress state. The expression is the owner's, written without delimiters or modifiers.
 */
final class Pattern {

	public const MAX_REGEX     = 200;
	public const BACKTRACK_CAP = 10000;
	private const PROBE_PATHS  = array( '/', '/a', '/perfsm-probe/9z/' );

	/**
	 * Results of this request, by expression: true, false or the error.
	 *
	 * @var array<string, bool|WP_Error>
	 */
	private static array $memo = array();

	/**
	 * Save-time check: is this expression one we accept?
	 *
	 * @param string $expr The expression as typed.
	 * @return bool|WP_Error True when accepted.
	 */
	public static function check_regex( string $expr ): bool|WP_Error {
		if ( '' === trim( $expr ) ) {
			return self::invalid( 'Enter an expression, or use "everywhere except named pages" instead.' );
		}
		if ( strlen( $expr ) > self::MAX_REGEX ) {
			return self::invalid( 'Expressions are limited to 200 characters.' );
		}

		$reason = self::compile_error( $expr );
		if ( null !== $reason ) {
			return self::invalid( 'This expression is not valid: ' . $reason );
		}

		$all = true;
		foreach ( self::PROBE_PATHS as $probe ) {
			if ( true !== self::run( $expr, $probe ) ) {
				$all = false;
			}
		}
		if ( $all ) {
			return self::invalid( 'This expression matches every page. Use "everywhere except named pages" instead.' );
		}

		return true;
	}

	/**
	 * Match time: does the expression match this normalised path?
	 *
	 * @param string $expr Expression.
	 * @param string $path Normalised request path.
	 * @return bool|WP_Error WP_Error (perfsm_pattern_error) when PCRE gave up.
	 */
	public static function matches_regex( string $expr, string $path ): bool|WP_Error {
		$key = $expr . "\0" . $path;
		if ( ! isset( self::$memo[ $key ] ) ) {
			self::$memo[ $key ] = self::run( $expr, $path );
		}

		return self::$memo[ $key ];
	}

	/**
	 * The error this request got for an expression on a path, if any.
	 *
	 * @param string $expr Expression.
	 * @param string $path Normalised request path.
	 */
	public static function error_for( string $expr, string $path ): ?WP_Error {
		$result = self::$memo[ $expr . "\0" . $path ] ?? null;

		return $result instanceof WP_Error ? $result : null;
	}

	/**
	 * Forget this request's results; for tests and long-running processes.
	 */
	public static function reset(): void {
		self::$memo = array();
	}

	/**
	 * Run one match with a lowered backtrack limit.
	 *
	 * @param string $expr Expression.
	 * @param string $path Path.
	 * @return bool|WP_Error
	 */
	private static function run( string $expr, string $path ): bool|WP_Error {
		$before = ini_get( 'pcre.backtrack_limit' );
		ini_set( 'pcre.backtrack_limit', (string) self::BACKTRACK_CAP ); // phpcs:ignore WordPress.PHP.IniSet.Risky, Squiz.PHP.DiscouragedFunctions.Discouraged -- Restored below.
		$result = @preg_match( self::wrap( $expr ), $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- The failure is returned as a WP_Error.
		$error  = preg_last_error_msg();
		ini_set( 'pcre.backtrack_limit', (string) $before ); // phpcs:ignore WordPress.PHP.IniSet.Risky, Squiz.PHP.DiscouragedFunctions.Discouraged -- Restores the owner's value.

		if ( false === $result ) {
			return new WP_Error( 'perfsm_pattern_error', $error );
		}

		return 1 === $result;
	}

	/**
	 * Why an expression does not compile, or null when it does.
	 *
	 * @param string $expr Expression.
	 */
	private static function compile_error( string $expr ): ?string {
		$warning = null;
		set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_error_reporting, WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Catches the compile warning.
			static function ( int $no, string $message ) use ( &$warning ): bool {
				$warning = $message;
				return true;
			}
		);
		$result = preg_match( self::wrap( $expr ), '' );
		restore_error_handler();

		if ( false !== $result ) {
			return null;
		}
		$reason = (string) preg_replace( '/^preg_match\(\): /', '', (string) $warning );

		return '' !== $reason ? $reason : preg_last_error_msg();
	}

	/**
	 * Add delimiters and modifiers, escaping each unescaped '#'.
	 *
	 * @param string $expr Expression.
	 */
	private static function wrap( string $expr ): string {
		$body = (string) preg_replace( '/(?<!\\\\)((?:\\\\\\\\)*)#/', '$1\\#', $expr );

		return '#' . $body . '#iu';
	}

	/**
	 * A save-time refusal.
	 *
	 * @param string $message Plain message.
	 */
	private static function invalid( string $message ): WP_Error {
		return new WP_Error( 'perfsm_invalid', $message, array( 'status' => 400 ) );
	}
}
