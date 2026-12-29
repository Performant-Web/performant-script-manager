<?php
/**
 * Regular-expression path scopes (SPEC F12) and handle patterns with * (SPEC F13): compile, check and test (§9 component 16).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Rules;

use WP_Dependencies;
use WP_Error;

/**
 * No WordPress state. The expression is the owner's, written without delimiters or modifiers.
 */
final class Pattern {

	public const MAX_REGEX        = 200;
	private const PROBE_PATHS     = array( '/', '/a', '/perfsm-probe/9z/' );
	private const BACKTRACK_LIMIT = 10000;

	/**
	 * Results of this request, by expression and path (the result depends on the path): true, false or the error.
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
	 * Save-time check of a handle pattern such as wc-*.
	 *
	 * @param string $pattern The pattern as typed.
	 * @return true|WP_Error True when accepted.
	 */
	public static function check_handle( string $pattern ): bool|WP_Error {
		if ( 1 !== preg_match( '/^[A-Za-z0-9_.\-*]*$/D', $pattern ) ) {
			return self::invalid( 'A handle pattern may hold only letters, digits, -, _, . and *.' );
		}
		if ( strlen( str_replace( '*', '', $pattern ) ) < 3 ) {
			return self::invalid( 'This pattern would match too much. Type at least 3 characters.' );
		}
		if ( strlen( $pattern ) > Rule::MAX_HANDLE ) {
			return self::invalid( 'Handles are limited to 100 characters.' );
		}

		return true;
	}

	/**
	 * Does a handle match a pattern? * is any run of characters; the rest is literal and case-sensitive.
	 *
	 * @param string $pattern Handle pattern.
	 * @param string $handle  A registered handle.
	 */
	public static function matches_handle( string $pattern, string $handle ): bool {
		$parts = array_map( static fn( string $part ): string => preg_quote( $part, '/' ), explode( '*', $pattern ) );

		return 1 === preg_match( '/^' . implode( '.*', $parts ) . '$/Ds', $handle );
	}

	/**
	 * The registered handles a pattern matches.
	 *
	 * @param string   $pattern    Handle pattern.
	 * @param string[] $registered Registered handles of one kind.
	 * @return string[]
	 */
	public static function matching( string $pattern, array $registered ): array {
		return array_values( array_filter( array_map( 'strval', $registered ), static fn( string $h ): bool => self::matches_handle( $pattern, $h ) ) );
	}

	/**
	 * A pattern rule's outcome on this pass: one status for the rule and one per matched handle (F13).
	 * A handle removed on an earlier pass is checked again against the current queue, so its
	 * dependents are the ones still queued now (F3: the warning names what needs the asset).
	 *
	 * @param WP_Dependencies      $deps    The registry of the rule's kind.
	 * @param string               $pattern The rule's handle pattern.
	 * @param string[]             $kept    Handles never dequeued.
	 * @param array<string, true>  $removed Handles this pass took off the queue.
	 * @param array<string, mixed> $before  The rule's outcome from the earlier pass, if any.
	 * @return array{status: string, detail: string[], handles: array<string, string>}
	 */
	public static function outcome( WP_Dependencies $deps, string $pattern, array $kept, array $removed, array $before ): array {
		$handles = array();
		$detail  = array();
		foreach ( self::matching( $pattern, array_keys( $deps->registered ) ) as $handle ) {
			$earlier = $before['handles'][ $handle ] ?? '';
			if ( in_array( $handle, $kept, true ) ) {
				$handles[ $handle ] = 'protected';
			} elseif ( isset( $removed[ $handle ] ) || in_array( $earlier, array( 'applied', 'needed_by' ), true ) ) {
				// Re-checked against the queue now: a dependent another rule took off since the first pass no longer counts.
				$needed             = Dependencies::needed_by( $deps, $handle, $deps->queue );
				$handles[ $handle ] = array() === $needed ? 'applied' : 'needed_by';
				$detail             = array_merge( $detail, $needed );
			} else {
				$handles[ $handle ] = 'not_loaded';
			}
		}

		return self::summarise( $handles, $detail );
	}

	/**
	 * One outcome for a pattern rule from what happened to each handle it matched.
	 *
	 * @param array<string, string> $handles Handle => applied, needed_by, protected or not_loaded.
	 * @param string[]              $detail  The handles that still need a matched one.
	 * @return array{status: string, detail: string[], handles: array<string, string>}
	 */
	public static function summarise( array $handles, array $detail ): array {
		$statuses = array_values( $handles );
		$status   = match ( true ) {
			array() === $handles                  => 'no_handle_matched',
			in_array( 'needed_by', $statuses, true ) => 'needed_by',
			in_array( 'applied', $statuses, true )   => 'applied',
			! in_array( 'not_loaded', $statuses, true ) => 'protected',
			default                               => 'not_loaded',
		};
		$detail = array_values( array_unique( $detail ) );
		sort( $detail, SORT_STRING );

		return array(
			'status'  => $status,
			'detail'  => 'needed_by' === $status ? $detail : array(),
			'handles' => $handles,
		);
	}

	/**
	 * Forget this request's results; for tests and long-running processes.
	 */
	public static function reset(): void {
		self::$memo = array();
	}

	/**
	 * Run one match, capped at BACKTRACK_LIMIT by a verb in the pattern (SPEC §15 item 8). The verb limits only this
	 * match: ini_set() is not allowed in plugins, and a host's pcre.backtrack_limit is never read or changed.
	 *
	 * @param string $expr Expression.
	 * @param string $path Path.
	 * @return bool|WP_Error
	 */
	private static function run( string $expr, string $path ): bool|WP_Error {
		$regex  = '#(*LIMIT_MATCH=' . self::BACKTRACK_LIMIT . ')' . substr( self::wrap( $expr ), 1 );
		$result = @preg_match( $regex, $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- The failure is returned as a WP_Error.
		$error  = preg_last_error_msg();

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
