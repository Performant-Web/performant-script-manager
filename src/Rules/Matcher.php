<?php
/**
 * Decides whether a rule's scope covers a request path (SPEC F2, §9 component 3).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Rules;

/**
 * Pure functions: no WordPress state, so the same rules apply to saved paths and to requests.
 *
 * Scope shapes (the shapes Rules\Rule stores):
 * - page:      array{ type: 'page', path: string }
 * - pattern:   array{ type: 'pattern', pattern: string } where '*' is any run of characters
 * - post_type: array{ type: 'post_type', post_type: string }
 * - except:    array{ type: 'except', paths: string[] }
 * - regex:     array{ type: 'regex', regex: string } (see Pattern)
 */
final class Matcher {

	/**
	 * Normalise a request URI or a saved path so that equal pages compare equal.
	 *
	 * The order matters: the home path is removed after decoding, so an encoded slash
	 * can't hide the prefix, and case is folded last so the home path compares in lower case.
	 *
	 * @param string $uri       Request URI or saved path.
	 * @param string $home_path Path the site lives under, e.g. '/blog', or '/' for the root.
	 * @return string A path that starts with '/', has no query, no trailing slash (except '/') and is lower case.
	 */
	public static function normalise( string $uri, string $home_path = '/' ): string {
		$path = substr( $uri, 0, strcspn( $uri, '?#' ) );
		$path = rawurldecode( $path );
		$path = self::strip_home( $path, $home_path );
		$path = mb_strtolower( $path );
		$path = (string) preg_replace( '#/+#', '/', $path );

		if ( '' === $path || '/' !== $path[0] ) {
			$path = '/' . $path;
		}

		return strlen( $path ) > 1 ? rtrim( $path, '/' ) : '/';
	}

	/**
	 * Decide whether a scope covers a normalised request path.
	 *
	 * @param array<string, mixed> $scope     Rule scope; see the class comment for the shapes.
	 * @param string               $path      Request path, normalised with the home path already removed.
	 * @param string|null          $post_type Queried post type for a singular view, or the archive's type; null otherwise.
	 * @return bool True when the scope covers the path.
	 */
	public static function matches( array $scope, string $path, ?string $post_type ): bool {
		// Not normalised again: normalise() is not idempotent (it decodes, then drops '?' and '#'),
		// so a second pass would cut a path that legitimately contains them.
		return match ( $scope['type'] ?? '' ) {
			'page'      => self::normalise( (string) ( $scope['path'] ?? '' ) ) === $path,
			'pattern'   => self::matches_pattern( self::normalise( (string) ( $scope['pattern'] ?? '' ) ), $path ),
			'post_type' => null !== $post_type && ( $scope['post_type'] ?? null ) === $post_type,
			'regex'     => self::matches_regex( (string) ( $scope['regex'] ?? '' ), $path ),
			'except'    => ! self::is_listed( $path, (array) ( $scope['paths'] ?? array() ) ),
			default     => false,
		};
	}

	/**
	 * A regular expression that errors at match time does not match (SPEC F12).
	 *
	 * @param string $expr Expression.
	 * @param string $path Normalised request path.
	 */
	private static function matches_regex( string $expr, string $path ): bool {
		$result = Pattern::matches_regex( $expr, $path );

		return true === $result;
	}

	/**
	 * Remove the home path when the URI sits under it, on a whole-segment boundary.
	 *
	 * @param string $path      Decoded path.
	 * @param string $home_path Home path of the site.
	 * @return string The path without the home prefix, lower-cased; '' when it was the home path alone.
	 */
	private static function strip_home( string $path, string $home_path ): string {
		$home  = rtrim( '/' . ltrim( mb_strtolower( $home_path ), '/' ), '/' );
		$lower = mb_strtolower( $path );

		if ( '' === $home ) {
			return $lower;
		}
		if ( $lower === $home || str_starts_with( $lower, $home . '/' ) ) {
			return (string) substr( $lower, strlen( $home ) );
		}

		return $lower;
	}

	/**
	 * Match a normalised pattern against a normalised path; '*' matches any run of characters, '/' included.
	 *
	 * A trailing '/*' also matches the base path itself, because the trailing slash is dropped
	 * from paths: '/blog/*' covers '/blog'. Nothing else in the pattern has a special meaning.
	 *
	 * @param string $pattern Normalised pattern.
	 * @param string $path    Normalised request path.
	 * @return bool True when the whole path matches.
	 */
	private static function matches_pattern( string $pattern, string $path ): bool {
		if ( str_ends_with( $pattern, '/*' ) ) {
			$regex = '#^' . self::star_to_regex( substr( $pattern, 0, -2 ) ) . '(?:/.*)?$#us';
		} else {
			$regex = '#^' . self::star_to_regex( $pattern ) . '$#us';
		}

		return 1 === preg_match( $regex, $path );
	}

	/**
	 * Turn a literal-with-stars string into a regex body, quoting everything except the stars.
	 *
	 * @param string $text Text with '*' wildcards.
	 * @return string Regex body with '#' as the delimiter.
	 */
	private static function star_to_regex( string $text ): string {
		$parts = array_map( static fn( string $part ): string => preg_quote( $part, '#' ), explode( '*', $text ) );

		return implode( '.*', $parts );
	}

	/**
	 * Whether a normalised path is one of the listed paths.
	 *
	 * @param string   $path  Normalised request path.
	 * @param string[] $paths Saved paths, normalised here.
	 * @return bool True when listed.
	 */
	private static function is_listed( string $path, array $paths ): bool {
		foreach ( $paths as $listed ) {
			if ( self::normalise( (string) $listed ) === $path ) {
				return true;
			}
		}

		return false;
	}
}
