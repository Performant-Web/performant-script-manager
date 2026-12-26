<?php
/**
 * Covers the rules option (SPEC F2, F5, §9 component 2).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Tests\Rules;

use Performant\ScriptManager\Rules\Rule;
use Performant\ScriptManager\Rules\Store;
use WP_Error;
use WP_UnitTestCase;

/**
 * Covers Store.
 */
class StoreTest extends WP_UnitTestCase {

	private function rule( string $handle = 'a-script' ): Rule {
		return Rule::from_array(
			array(
				'handle' => $handle,
				'kind'   => 'script',
				'scope'  => array(
					'type' => 'page',
					'path' => '/x',
				),
				'state'  => 'test',
				'owner'  => array(
					'type' => 'unknown',
					'slug' => '',
					'name' => '',
				),
			)
		);
	}

	public function test_add_get_update_delete() {
		$id = Store::add( $this->rule() );
		$this->assertIsInt( $id );
		$this->assertSame( 'a-script', Store::get( $id )->handle );

		$this->assertTrue( Store::update( Store::get( $id )->with( array( 'state' => 'live' ) ) ) );
		$this->assertSame( 'live', Store::get( $id )->state );

		$this->assertSame( $id, Store::delete( $id )->id );
		$this->assertNull( Store::get( $id ) );
		$this->assertNull( Store::delete( $id ) );
		$this->assertFalse( Store::update( $this->rule()->with( array( 'id' => $id ) ) ) );
	}

	public function test_ids_increase_and_are_not_reused() {
		$first  = Store::add( $this->rule() );
		$second = Store::add( $this->rule() );
		Store::delete( $second );
		$third = Store::add( $this->rule() );

		$this->assertGreaterThan( $first, $second );
		$this->assertGreaterThan( $second, $third );
	}

	public function test_all_is_ordered_by_id() {
		$a = Store::add( $this->rule( 'a' ) );
		$b = Store::add( $this->rule( 'b' ) );
		$c = Store::add( $this->rule( 'c' ) );

		$this->assertSame( array( $a, $b, $c ), array_map( static fn( Rule $r ) => $r->id, Store::all() ) );
		$this->assertSame( 3, Store::count() );
	}

	public function test_the_cap_refuses_the_151st_rule() {
		for ( $i = 0; $i < 150; $i++ ) {
			Store::add( $this->rule() );
		}
		$result = Store::add( $this->rule() );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'perfsm_cap', $result->get_error_code() );
		$this->assertSame( 409, $result->get_error_data()['status'] );
		$this->assertSame( 150, Store::count() );
	}

	public function test_the_option_is_not_autoloaded() {
		Store::add( $this->rule() );
		wp_cache_delete( 'alloptions', 'options' );

		$this->assertArrayNotHasKey( Store::OPTION, wp_load_alloptions() );
	}

	public function test_the_changed_action_fires_once_per_successful_write() {
		$fired = 0;
		add_action(
			'perfsm_rules_changed',
			static function () use ( &$fired ) {
				++$fired;
			}
		);

		$id = Store::add( $this->rule() );
		$this->assertSame( 1, $fired );
		Store::update( Store::get( $id ) );
		$this->assertSame( 2, $fired );
		Store::delete( $id );
		$this->assertSame( 3, $fired );

		Store::delete( $id );
		Store::update( $this->rule()->with( array( 'id' => 99 ) ) );
		$this->assertSame( 3, $fired );
	}

	public function test_a_refused_add_does_not_fire_the_action() {
		for ( $i = 0; $i < Store::CAP; $i++ ) {
			Store::add( $this->rule() );
		}
		$fired = 0;
		add_action(
			'perfsm_rules_changed',
			static function () use ( &$fired ) {
				++$fired;
			}
		);
		Store::add( $this->rule() );

		$this->assertSame( 0, $fired );
	}

	public function test_a_write_does_not_lose_another_admins_save() {
		$a = Store::add( $this->rule( 'a' ) );
		// Another request writes behind this one's object cache.
		global $wpdb;
		$stored              = get_option( Store::OPTION );
		$stored['rules'][99] = $this->rule( 'other' )->with( array( 'id' => 99 ) )->to_array();
		$stored['next_id']   = 100;
		$wpdb->update( $wpdb->options, array( 'option_value' => maybe_serialize( $stored ) ), array( 'option_name' => Store::OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$b = Store::add( $this->rule( 'b' ) );

		$this->assertNotNull( Store::get( 99 ) );
		$this->assertSame( 100, $b );
		$this->assertNotNull( Store::get( $a ) );
	}

	public function test_a_pattern_rule_counts_once_toward_the_cap() {
		for ( $i = 0; $i < 149; $i++ ) {
			Store::add( $this->rule() );
		}
		$pattern = Store::add( $this->rule()->with( array( 'handle' => 'wc-*' ) ) );

		$this->assertIsInt( $pattern );
		$this->assertSame( 150, Store::count() );
	}
}
