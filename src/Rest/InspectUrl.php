<?php
/**
 * Which addresses GET /inspect accepts (SPEC F8, §12, §13).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Rest;

/**
 * A full URL or a path, on this site's host, and not an admin or login page.
 */
final class InspectUrl {

	/**
	 * The full URL to inspect, or null when it is not a front-end page of this site.
	 *
	 * @param string $url A full URL or a path.
	 */
	public static function resolve( string $url ): ?string {
		$url = trim( $url );
		if ( '' === $url || strlen( $url ) > 2048 ) {
			return null;
		}
		if ( str_starts_with( $url, '/' ) && ! str_starts_with( $url, '//' ) ) {
			$url = home_url( $url );
		}
		$url   = esc_url_raw( $url, array( 'http', 'https' ) );
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return null;
		}
		if ( strtolower( $parts['host'] ) !== strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
			return null;
		}

		$path = '/' . ltrim( (string) ( $parts['path'] ?? '/' ), '/' );
		if ( self::under( $path, (string) wp_parse_url( admin_url(), PHP_URL_PATH ) ) || str_ends_with( $path, '/wp-login.php' ) ) {
			return null;
		}

		return $url;
	}

	/**
	 * Whether a path is at or under a base path.
	 *
	 * @param string $path The path.
	 * @param string $base The base, e.g. /wp-admin/.
	 */
	private static function under( string $path, string $base ): bool {
		$base = rtrim( $base, '/' );
		return $path === $base || str_starts_with( $path, $base . '/' );
	}
}
