<?php
/**
 * Covers the outcome recorded for each matched rule (SPEC F3, §6.4-§6.6).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Tests\Rules;

use Performant\ScriptManager\Rules\Applier;
use Performant\ScriptManager\Tests\Lab\ApplierCase;

/**
 * Covers Applier::outcomes().
 */
class OutcomeTest extends ApplierCase {

	private function outcome( int $id ): array {
		return Applier::outcomes()[ $id ];
	}

	public function test_applied() {
		$id = $this->add_rule( 'fx-style', 'style' );
		$this->load( '/a' );

		$this->assertSame( 'applied', $this->outcome( $id )['status'] );
	}

	public function test_not_loaded_when_registered_but_not_queued() {
		$id = $this->add_rule( 'jquery-core' );
		$this->load( '/a' );

		$this->assertSame( 'not_loaded', $this->outcome( $id )['status'] );
	}

	public function test_unknown_handle() {
		$id = $this->add_rule( 'no-such-handle' );
		$this->load( '/a' );

		$this->assertSame( 'unknown_handle', $this->outcome( $id )['status'] );
	}

	public function test_needed_by_still_prints_and_names_the_dependent() {
		$id   = $this->add_rule( 'fx-b' );
		$page = $this->load( '/a' );

		$this->assertSame( 'needed_by', $this->outcome( $id )['status'] );
		$this->assertSame( array( 'fx-a' ), $this->outcome( $id )['detail'] );
		$this->assertContains( 'fx-b', $page['scripts'] );
	}

	public function test_protected_handle_is_kept() {
		add_action(
			'wp_enqueue_scripts',
			static function () {
				wp_enqueue_script( 'admin-bar' );
			}
		);
		$id   = $this->add_rule( 'admin-bar' );
		$page = $this->load( '/a' );

		$this->assertSame( 'protected', $this->outcome( $id )['status'] );
		$this->assertContains( 'admin-bar', $page['scripts'] );
	}

	public function test_the_action_fires_once_per_matched_rule() {
		$this->add_rule( 'fx-style', 'style' );
		$this->add_rule( 'fx-late' );
		$count = 0;
		add_action(
			'perfsm_rule_applied',
			static function () use ( &$count ) {
				++$count;
			}
		);
		$this->load( '/a' );

		$this->assertSame( 2, $count );
	}
}
