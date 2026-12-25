<?php
/**
 * The wp-config constant that turns safe mode on (SPEC F6, §6.7). Run in its own process, because the constant cannot be undefined.
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Tests\Rules;

use Performant\ScriptManager\Rules\Rule;
use Performant\ScriptManager\Rules\State;
use WP_UnitTestCase;

/**
 * Covers the constant path of State::is_safe().
 */
class SafeModeConstantTest extends WP_UnitTestCase {

	/**
	 * With the constant defined, safe mode is on and reports its source as the constant.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_the_constant_turns_safe_mode_on() {
		define( 'PERFORMANT_SCRIPT_MANAGER_OFF', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- The name is the public wp-config constant (SPEC F6).

		$rule = Rule::from_array(
			array(
				'handle' => 'a-script',
				'kind'   => 'script',
				'scope'  => array(
					'type' => 'page',
					'path' => '/x',
				),
				'state'  => 'live',
				'owner'  => array( 'type' => 'unknown' ),
			)
		);

		$this->assertTrue( State::is_safe() );
		$this->assertSame( 'constant', State::safe_source() );
		$this->assertFalse( State::applies( $rule ) );
	}
}
