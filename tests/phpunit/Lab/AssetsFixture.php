<?php
/**
 * A known set of enqueued assets for rule tests (SPEC §12).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Tests\Lab;

/**
 * Enqueues local, remote, late, inline and same-handle assets on the front end.
 */
class AssetsFixture {

	/**
	 * Hook the fixture in.
	 */
	public static function install(): void {
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_action( 'wp_footer', array( self::class, 'enqueue_late' ), 5 );
		add_action( 'wp_footer', array( self::class, 'print_by_hand' ) );
	}

	/**
	 * Unhook the fixture.
	 */
	public static function remove(): void {
		remove_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
		remove_action( 'wp_footer', array( self::class, 'enqueue_late' ), 5 );
		remove_action( 'wp_footer', array( self::class, 'print_by_hand' ) );
	}

	/**
	 * Enqueue the assets known at wp_enqueue_scripts.
	 */
	public static function enqueue(): void {
		$local = plugins_url( 'tests/phpunit/Lab/fixture.js', PERFSM_FILE );
		wp_enqueue_script( 'fx-b', $local, array(), '1.0', false );
		wp_enqueue_script( 'fx-a', $local, array( 'fx-b' ), '1.0', false );
		wp_add_inline_script( 'fx-a', 'window.fxInline = true;' );
		wp_enqueue_style( 'fx-style', plugins_url( 'tests/phpunit/Lab/fixture.css', PERFSM_FILE ), array(), '1.0' );
		wp_enqueue_style( 'fx-a', plugins_url( 'tests/phpunit/Lab/fixture.css', PERFSM_FILE ), array(), '1.0' );
		wp_enqueue_script( 'wc-cart', $local, array(), '1.0', false );
		wp_enqueue_script( 'wc-checkout', $local, array(), '1.0', false );
		wp_enqueue_style( 'wc-blocks-style', plugins_url( 'tests/phpunit/Lab/fixture.css', PERFSM_FILE ), array(), '1.0' );
		wp_enqueue_script( 'fx-remote', 'https://cdn.example.com/x.js', array(), '1.0', false );
	}

	/**
	 * Enqueue a script and a style after wp_enqueue_scripts has run, as a widget or builder does in the footer.
	 */
	public static function enqueue_late(): void {
		wp_enqueue_script( 'fx-late', plugins_url( 'tests/phpunit/Lab/fixture.js', PERFSM_FILE ), array(), '1.0', true );
		wp_enqueue_script( 'wc-late', plugins_url( 'tests/phpunit/Lab/fixture.js', PERFSM_FILE ), array(), '1.0', true );
		wp_enqueue_style( 'fx-late-style', plugins_url( 'tests/phpunit/Lab/fixture.css', PERFSM_FILE ), array(), '1.0' );
	}

	/**
	 * A script echoed straight into the page, not through the enqueue API.
	 */
	public static function print_by_hand(): void {
		echo '<script id="fx-by-hand">window.fxByHand = true;</script>';
	}
}
