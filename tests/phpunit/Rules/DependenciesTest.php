<?php
/**
 * Tests of Rules\Dependencies: what needs what, and the warnings before an item is switched off (SPEC F3, §12).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Tests\Rules;

use Performant\ScriptManager\Rules\Dependencies;
use WP_Scripts;
use WP_Styles;
use WP_UnitTestCase;

/**
 * Covers Dependencies::requires(), needed_by() and warnings().
 */
class DependenciesTest extends WP_UnitTestCase {

	/**
	 * A fresh script registry with the lab fixture's handles: fx-a needs fx-b, and fx-c needs fx-b.
	 *
	 * @return WP_Scripts
	 */
	private function fixture_scripts(): WP_Scripts {
		$scripts = new WP_Scripts();
		$scripts->add( 'fx-b', 'https://example.test/fixture.js', array(), '1.0' );
		$scripts->add( 'fx-a', 'https://example.test/fixture.js', array( 'fx-b' ), '1.0' );
		$scripts->add( 'fx-c', 'https://example.test/fixture.js', array( 'fx-b' ), '1.0' );

		return $scripts;
	}

	public function test_needed_by_names_the_loaded_handle_that_needs_it() {
		$this->assertSame( array( 'fx-a' ), Dependencies::needed_by( $this->fixture_scripts(), 'fx-b', array( 'fx-a', 'fx-b' ) ) );
	}

	public function test_requires_lists_what_a_handle_needs() {
		$this->assertSame( array( 'fx-b' ), Dependencies::requires( $this->fixture_scripts(), 'fx-a' ) );
		$this->assertSame( array(), Dependencies::requires( $this->fixture_scripts(), 'fx-b' ) );
	}

	public function test_requires_skips_unregistered_handles() {
		$scripts = new WP_Scripts();
		$scripts->add( 'fx-a', 'https://example.test/fixture.js', array( 'fx-missing' ), '1.0' );

		$this->assertSame( array(), Dependencies::requires( $scripts, 'fx-a' ) );
	}

	public function test_warning_names_the_loaded_dependent_when_its_needed_item_is_switched_off() {
		$warnings = Dependencies::warnings( $this->fixture_scripts(), array( 'fx-b' ), array( 'fx-a', 'fx-b' ) );

		$this->assertSame( array( 'fx-b' => array( 'fx-a' ) ), $warnings );
	}

	public function test_no_warning_when_every_dependent_is_switched_off_too() {
		$this->assertSame( array(), Dependencies::warnings( $this->fixture_scripts(), array( 'fx-a', 'fx-b' ), array( 'fx-a', 'fx-b' ) ) );
	}

	public function test_a_three_level_chain_reports_the_far_dependent() {
		$scripts = new WP_Scripts();
		$scripts->add( 'fx-a', 'https://example.test/fixture.js', array(), '1.0' );
		$scripts->add( 'fx-b', 'https://example.test/fixture.js', array( 'fx-a' ), '1.0' );
		$scripts->add( 'fx-c', 'https://example.test/fixture.js', array( 'fx-b' ), '1.0' );

		$this->assertSame( array( 'fx-b', 'fx-c' ), Dependencies::needed_by( $scripts, 'fx-a', array( 'fx-a', 'fx-b', 'fx-c' ) ) );
	}

	public function test_a_cycle_returns_without_hanging() {
		$scripts = new WP_Scripts();
		$scripts->add( 'fx-a', 'https://example.test/fixture.js', array( 'fx-b' ), '1.0' );
		$scripts->add( 'fx-b', 'https://example.test/fixture.js', array( 'fx-a' ), '1.0' );

		$this->assertSame( array( 'fx-b' ), Dependencies::requires( $scripts, 'fx-a' ) );
	}

	public function test_a_style_is_not_reported_as_needing_a_script_of_the_same_handle() {
		$styles = new WP_Styles();
		$styles->add( 'fx-a', 'https://example.test/fixture.css', array(), '1.0' );

		$this->assertSame( array(), Dependencies::needed_by( $styles, 'fx-b', array( 'fx-a' ) ) );
		$this->assertSame( array(), Dependencies::warnings( $styles, array( 'fx-b' ), array( 'fx-a' ) ) );
	}
}
