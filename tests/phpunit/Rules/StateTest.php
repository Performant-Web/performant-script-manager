<?php
/**
 * Covers who a rule applies to, and safe mode (SPEC F4, F6, §6.3, §6.7, §9 component 6).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Tests\Rules;

use Performant\ScriptManager\Rules\Index;
use Performant\ScriptManager\Rules\Rule;
use Performant\ScriptManager\Rules\State;
use Performant\ScriptManager\Rules\Store;
use Performant\ScriptManager\Settings;
use WP_UnitTestCase;

/**
 * Covers State.
 */
class StateTest extends WP_UnitTestCase {

	private function rule( string $handle, string $state ): Rule {
		return Rule::from_array(
			array(
				'handle' => $handle,
				'kind'   => 'script',
				'scope'  => array(
					'type' => 'page',
					'path' => '/x',
				),
				'state'  => $state,
				'owner'  => array( 'type' => 'unknown' ),
			)
		);
	}

	public function test_a_test_rule_applies_to_an_administrator_only() {
		$admin  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		$rule   = $this->rule( 'a-script', 'test' );

		wp_set_current_user( $admin );
		$this->assertTrue( State::applies( $rule ) );

		wp_set_current_user( $editor );
		$this->assertFalse( State::applies( $rule ) );

		wp_set_current_user( 0 );
		$this->assertFalse( State::applies( $rule ) );
	}

	public function test_a_live_rule_applies_to_everyone() {
		$rule = $this->rule( 'a-script', 'live' );

		wp_set_current_user( 0 );
		$this->assertTrue( State::applies( $rule ) );
	}

	public function test_publish_makes_a_test_rule_live() {
		$id = Store::add( $this->rule( 'a-script', 'test' ) );

		$this->assertTrue( State::publish( $id ) );
		$this->assertSame( 'live', Store::get( $id )->state );
		$this->assertFalse( State::publish( $id ) );
		$this->assertFalse( State::publish( 999 ) );
	}

	public function test_publish_all_returns_how_many_changed() {
		Store::add( $this->rule( 'one', 'test' ) );
		Store::add( $this->rule( 'two', 'test' ) );
		Store::add( $this->rule( 'three', 'live' ) );

		$this->assertSame( 2, State::publish_all() );
		$this->assertSame( 0, State::publish_all() );
		foreach ( Store::all() as $rule ) {
			$this->assertSame( 'live', $rule->state );
		}
	}

	public function test_safe_mode_flag_stops_rules_and_keeps_them_saved() {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		Store::add( $this->rule( 'a-script', 'test' ) );
		Store::add( $this->rule( 'b-script', 'live' ) );
		wp_set_current_user( $admin );

		State::set_safe( true );

		$this->assertTrue( State::is_safe() );
		$this->assertSame( 'flag', State::safe_source() );
		$this->assertFalse( State::applies( $this->rule( 'c-script', 'live' ) ) );
		$this->assertFalse( State::applies( $this->rule( 'd-script', 'test' ) ) );
		$this->assertSame( 2, Store::count() );
		$this->assertTrue( Settings::get()['safe_mode'] );
		$this->assertTrue( Index::read()['safe'] );
	}

	public function test_turning_safe_mode_off_restores_the_rules() {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		Store::add( $this->rule( 'a-script', 'live' ) );
		wp_set_current_user( $admin );

		State::set_safe( true );
		State::set_safe( false );

		$this->assertFalse( State::is_safe() );
		$this->assertNull( State::safe_source() );
		$this->assertTrue( State::applies( $this->rule( 'b-script', 'live' ) ) );
		$this->assertFalse( Settings::get()['safe_mode'] );
		$this->assertFalse( Index::read()['safe'] );
	}

	public function test_nothing_is_safe_by_default() {
		$this->assertFalse( State::is_safe() );
		$this->assertNull( State::safe_source() );
	}
}
