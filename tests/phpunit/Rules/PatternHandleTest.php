<?php
/**
 * Covers handle patterns such as wc-* (SPEC F13).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Tests\Rules;

use Performant\ScriptManager\Rules\Applier;
use Performant\ScriptManager\Rules\Pattern;
use Performant\ScriptManager\Tests\Lab\ApplierCase;

/**
 * Covers Pattern's handle half and the Applier's expansion.
 */
class PatternHandleTest extends ApplierCase {

	public function test_pattern_removes_every_match_of_its_kind_and_keeps_them_registered() {
		$id = $this->add_rule( 'wc-*' );
		add_action(
			'wp_print_footer_scripts',
			static function () use ( &$registered ) {
				$registered = array_keys( wp_scripts()->registered );
			},
			99
		);
		$page = $this->load( '/a' );

		foreach ( array( 'wc-cart', 'wc-checkout', 'wc-late' ) as $handle ) {
			$this->assertNotContains( $handle, $page['scripts'] );
			$this->assertContains( $handle, $registered );
		}
		$this->assertContains( 'wc-blocks-style', $page['styles'] );
		$this->assertSame( 'applied', Applier::outcomes()[ $id ]['status'] );
		$this->assertSame( 'applied', Applier::outcomes()[ $id ]['handles']['wc-late'] );
	}

	public function test_bad_patterns_are_refused_with_their_messages() {
		foreach ( array( '*', 'w*', '*c*' ) as $bad ) {
			$this->assertSame( 'This pattern would match too much. Type at least 3 characters.', Pattern::check_handle( $bad )->get_error_message() );
		}
		$this->assertSame( 'A handle pattern may hold only letters, digits, -, _, . and *.', Pattern::check_handle( 'wc-$*' )->get_error_message() );
		$this->assertSame( 'perfsm_invalid', Pattern::check_handle( 'wc-$*' )->get_error_code() );
		$this->assertTrue( Pattern::check_handle( 'wc-*' ) );
		$this->assertWPError( Pattern::check_handle( str_repeat( 'a', 101 ) . '*' ) );
	}

	public function test_the_whole_handle_must_match_and_case_counts() {
		$this->assertTrue( Pattern::matches_handle( 'wc-*', 'wc-cart' ) );
		$this->assertTrue( Pattern::matches_handle( 'wc-*', 'wc-' ) );
		$this->assertFalse( Pattern::matches_handle( 'wc-*', 'my-wc-cart' ) );
		$this->assertFalse( Pattern::matches_handle( 'wc-*', 'WC-cart' ) );
		$this->assertFalse( Pattern::matches_handle( 'wc.a*', 'wcxabc' ) );
	}

	public function test_a_never_dequeue_handle_stays() {
		add_filter(
			'perfsm_never_dequeue',
			static fn( $names ) => array_merge( $names, array( 'wc-cart' ) )
		);
		$id   = $this->add_rule( 'wc-*' );
		$page = $this->load( '/a' );

		$this->assertContains( 'wc-cart', $page['scripts'] );
		$this->assertNotContains( 'wc-checkout', $page['scripts'] );
		$this->assertSame( 'protected', Applier::outcomes()[ $id ]['handles']['wc-cart'] );
	}

	public function test_a_staying_dependent_gives_needed_by() {
		add_action(
			'wp_enqueue_scripts',
			static function () {
				wp_enqueue_script( 'fx-needs-cart', 'https://cdn.example.com/n.js', array( 'wc-cart' ), '1.0', false );
			}
		);
		$id   = $this->add_rule( 'wc-*' );
		$page = $this->load( '/a' );
		$out  = Applier::outcomes()[ $id ];

		$this->assertContains( 'wc-cart', $page['scripts'] );
		$this->assertSame( 'needed_by', $out['status'] );
		$this->assertSame( array( 'fx-needs-cart' ), $out['detail'] );
		$this->assertSame( 'needed_by', $out['handles']['wc-cart'] );
		$this->assertSame( 'applied', $out['handles']['wc-checkout'] );
	}

	public function test_a_dependent_dequeued_before_the_footer_clears_needed_by() {
		add_action(
			'wp_enqueue_scripts',
			static function () {
				wp_enqueue_script( 'fx-needs-cart', 'https://cdn.example.com/n.js', array( 'wc-cart' ), '1.0', true );
			}
		);
		// Another rule takes the dependent off the queue after the first pass and before the footer pass.
		add_action(
			'wp_print_footer_scripts',
			static function () {
				wp_dequeue_script( 'fx-needs-cart' );
			},
			0
		);
		$id   = $this->add_rule( 'wc-*' );
		$page = $this->load( '/a' );
		$out  = Applier::outcomes()[ $id ];

		$this->assertNotContains( 'fx-needs-cart', $page['scripts'] );
		$this->assertSame( 'applied', $out['status'] );
		$this->assertSame( array(), $out['detail'] );
		$this->assertSame( 'applied', $out['handles']['wc-cart'] );
	}

	public function test_no_match() {
		$id = $this->add_rule( 'zz-*' );
		$this->load( '/a' );

		$this->assertSame( 'no_handle_matched', Applier::outcomes()[ $id ]['status'] );
	}

	public function test_the_kind_is_respected() {
		$id = $this->add_rule( 'wc-*', 'style' );
		$this->load( '/a' );

		$this->assertSame( array( 'wc-blocks-style' => 'applied' ), Applier::outcomes()[ $id ]['handles'] );
	}
}
