<?php
/**
 * Covers v0.1 rules after the v0.2 fields arrive (SPEC §14).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Tests\Rules;

use Performant\ScriptManager\Rules\Rule;
use Performant\ScriptManager\Rules\Store;
use Performant\ScriptManager\Tests\Lab\ApplierCase;

/**
 * Covers rules stored by v0.1.
 */
class UpgradeTest extends ApplierCase {

	public function tear_down() {
		unset( $_SERVER['HTTP_USER_AGENT'] );
		parent::tear_down();
	}

	private function v01_rule(): array {
		return array(
			'id'      => 1,
			'handle'  => 'fx-style',
			'kind'    => 'style',
			'scope'   => array(
				'type' => 'page',
				'path' => '/a',
			),
			'state'   => 'live',
			'owner'   => array( 'type' => 'unknown' ),
			'user_id' => 1,
			'changed' => 1,
		);
	}

	public function test_a_rule_without_a_device_loads_as_all_and_saves_it_back() {
		$rule = Rule::from_array( $this->v01_rule() );

		$this->assertSame( 'all', $rule->device );
		$this->assertSame( 'all', $rule->to_array()['device'] );
	}

	public function test_a_stored_v01_rule_applies_to_a_phone_and_a_desktop() {
		$id     = Store::add( Rule::from_array( $this->v01_rule() ) );
		$stored = get_option( Store::OPTION );
		unset( $stored['rules'][ $id ]['device'] ); // As v0.1 wrote it.
		update_option( Store::OPTION, $stored );

		foreach ( array( 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Mobile/15E148', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120.0' ) as $agent ) {
			$_SERVER['HTTP_USER_AGENT'] = $agent;
			$this->assertNotContains( 'fx-style', $this->load( '/a' )['styles'], $agent );
		}
		$this->assertSame( 'all', Store::get( $id )->device );
	}
}
