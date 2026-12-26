<?php
/**
 * Covers device rules (SPEC F11, §9 component 17).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Tests\Rules;

use Performant\ScriptManager\Rules\Applier;
use Performant\ScriptManager\Rules\Rule;
use Performant\ScriptManager\Rules\Store;
use Performant\ScriptManager\Tests\Lab\ApplierCase;

/**
 * Covers Device and the check in Applier.
 */
class DeviceTest extends ApplierCase {

	private const IPHONE   = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1';
	private const ANDROID  = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Mobile Safari/537.36';
	private const IPAD     = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Safari/605.1.15';
	private const IPAD_OLD = 'Mozilla/5.0 (iPad; CPU OS 12_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/12.0 Mobile/15E148 Safari/604.1';
	private const TABLET   = 'Mozilla/5.0 (Linux; Android 13; SM-X700) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';
	private const WINDOWS  = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';
	private const MACOS    = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Safari/605.1.15';
	private const KINDLE   = 'Mozilla/5.0 (Linux; Android 9; KFMAWI) AppleWebKit/537.36 (KHTML, like Gecko) Silk/120.0 like Chrome/120.0.0.0 Safari/537.36';

	public function tear_down() {
		unset( $_SERVER['HTTP_USER_AGENT'] );
		parent::tear_down();
	}

	private function device_rule( string $device ): int {
		return Store::add(
			Rule::from_array(
				array(
					'handle' => 'fx-style',
					'kind'   => 'style',
					'scope'  => array(
						'type' => 'page',
						'path' => '/a',
					),
					'state'  => 'live',
					'owner'  => array( 'type' => 'unknown' ),
					'device' => $device,
				)
			)
		);
	}

	private function removed_for( ?string $agent ): bool {
		if ( null === $agent ) {
			unset( $_SERVER['HTTP_USER_AGENT'] );
		} else {
			$_SERVER['HTTP_USER_AGENT'] = $agent;
		}

		return ! in_array( 'fx-style', $this->load( '/a' )['styles'], true );
	}

	public function test_a_mobile_rule_removes_the_style_for_a_phone_only() {
		$this->device_rule( 'mobile' );

		$this->assertTrue( $this->removed_for( self::IPHONE ) );
		$this->assertTrue( $this->removed_for( self::ANDROID ) );
		$this->assertFalse( $this->removed_for( self::WINDOWS ) );
	}

	public function test_an_other_rule_leaves_the_style_for_a_phone() {
		$this->device_rule( 'other' );

		$this->assertFalse( $this->removed_for( self::IPHONE ) );
		$this->assertTrue( $this->removed_for( self::WINDOWS ) );
	}

	public function test_no_user_agent_counts_as_other() {
		$this->device_rule( 'other' );
		$this->assertTrue( $this->removed_for( null ) );

		$id = array_key_first( Applier::outcomes() );
		$this->assertSame( 'other', Applier::outcomes()[ $id ]['device'] );
	}

	public function test_an_all_rule_removes_the_style_for_every_agent() {
		$this->device_rule( 'all' );

		foreach ( array( self::IPHONE, self::ANDROID, self::IPAD, self::IPAD_OLD, self::TABLET, self::WINDOWS, self::MACOS, self::KINDLE, null ) as $agent ) {
			$this->assertTrue( $this->removed_for( $agent ), (string) $agent );
		}
	}

	public function test_tablets_follow_wp_is_mobile_as_the_readme_says() {
		$this->device_rule( 'mobile' );

		$this->assertTrue( $this->removed_for( self::TABLET ), 'Android tablet' );
		$this->assertTrue( $this->removed_for( self::IPAD_OLD ), 'iPad with a mobile user agent' );
		$this->assertTrue( $this->removed_for( self::KINDLE ), 'Kindle Silk' );
		$this->assertFalse( $this->removed_for( self::IPAD ), 'iPad with a desktop-class browser' );
		$this->assertFalse( $this->removed_for( self::MACOS ), 'macOS Safari' );
	}

	public function test_a_page_match_for_another_device_records_other_device() {
		$id = $this->device_rule( 'mobile' );

		$_SERVER['HTTP_USER_AGENT'] = self::WINDOWS;
		$this->load( '/a' );

		$this->assertSame( 'other_device', Applier::outcomes()[ $id ]['status'] );
		$this->assertSame( 'other', Applier::outcomes()[ $id ]['device'] );
	}

	public function test_the_outcome_carries_the_device() {
		$id = $this->device_rule( 'all' );

		$_SERVER['HTTP_USER_AGENT'] = self::IPHONE;
		$this->load( '/a' );

		$this->assertSame( 'applied', Applier::outcomes()[ $id ]['status'] );
		$this->assertSame( 'mobile', Applier::outcomes()[ $id ]['device'] );
	}
}
