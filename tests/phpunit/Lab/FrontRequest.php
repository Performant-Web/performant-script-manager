<?php
/**
 * Runs a front-end request in a test and reports what was printed (SPEC §12).
 *
 * @package Performant\ScriptManager
 */

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.Security.NonceVerification.Recommended -- Test helper simulating a page load.

namespace Performant\ScriptManager\Tests\Lab;

/**
 * A simulated front-end page load.
 */
class FrontRequest {

	/**
	 * Load a front-end URL as a visitor or a role.
	 *
	 * @param string          $path Path under the home URL.
	 * @param string|int|null $role Role of a new user to act as, the id of an existing user, or null for a visitor.
	 * @return array{scripts: string[], styles: string[], html: string}
	 */
	public static function get( string $path, string|int|null $role = null ): array {
		if ( null === $role ) {
			wp_set_current_user( 0 );
		} elseif ( is_int( $role ) ) {
			wp_set_current_user( $role );
		} else {
			wp_set_current_user( self::create_user( $role ) );
		}

		self::go_to( home_url( $path ) );

		$GLOBALS['wp_scripts'] = new \WP_Scripts();
		$GLOBALS['wp_styles']  = new \WP_Styles();

		ob_start();
		do_action( 'wp_enqueue_scripts' );
		do_action( 'wp_head' );
		do_action( 'wp_footer' );
		$html = (string) ob_get_clean();

		return array(
			'scripts' => array_values( $GLOBALS['wp_scripts']->done ),
			'styles'  => array_values( $GLOBALS['wp_styles']->done ),
			'html'    => $html,
		);
	}

	/**
	 * Create a user with a role.
	 *
	 * @param string $role Role name.
	 */
	private static function create_user( string $role ): int {
		return wp_insert_user(
			array(
				'user_login' => 'perfsm_lab_' . $role . '_' . wp_generate_password( 6, false ),
				'user_pass'  => wp_generate_password(),
				'role'       => $role,
			)
		);
	}

	/**
	 * Point the main query at a URL, as WP_UnitTestCase::go_to() does.
	 *
	 * @param string $url Full URL.
	 */
	private static function go_to( string $url ): void {
		$_GET  = array();
		$_POST = array();
		$parts = wp_parse_url( $url );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$_SERVER['REQUEST_URI'] = ( $parts['path'] ?? '/' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
		if ( isset( $parts['query'] ) ) {
			parse_str( $parts['query'], $_GET );
		}
		unset( $GLOBALS['wp_query'], $GLOBALS['wp_the_query'] );
		$GLOBALS['wp_the_query'] = new \WP_Query();
		$GLOBALS['wp_query']     = $GLOBALS['wp_the_query'];
		$GLOBALS['wp']           = new \WP();
		$GLOBALS['wp']->main();
	}
}
