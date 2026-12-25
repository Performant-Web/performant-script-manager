<?php
/**
 * Covers who sees a test rule on the front end (SPEC F4, §6.3).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Tests\Rules;

use Performant\ScriptManager\Rules\State;
use Performant\ScriptManager\Tests\Lab\ApplierCase;

/**
 * Covers Applier with test rules.
 */
class TestModeTest extends ApplierCase {

	public function test_a_test_rule_removes_the_item_for_the_admin_and_not_for_a_visitor() {
		$id    = $this->add_rule( 'fx-style', 'style', '/a', 'test' );
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );

		$this->assertNotContains( 'fx-style', $this->load( '/a', $admin )['styles'] );
		$this->assertContains( 'fx-style', $this->load( '/a' )['styles'] );

		State::publish( $id );
		$this->assertNotContains( 'fx-style', $this->load( '/a' )['styles'] );
	}
}
