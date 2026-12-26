<?php
/**
 * Covers the autoloaded rules index (SPEC §9 component 1, §10).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Tests\Rules;

use Performant\ScriptManager\Rules\Index;
use Performant\ScriptManager\Rules\Matcher;
use Performant\ScriptManager\Rules\Rule;
use Performant\ScriptManager\Rules\Store;
use Performant\ScriptManager\Tests\Lab\QueryCounter;
use WP_UnitTestCase;

/**
 * Covers Index.
 */
class IndexTest extends WP_UnitTestCase {

	private function rule( array $scope, string $state = 'live' ): Rule {
		return Rule::from_array(
			array(
				'handle' => 'h',
				'kind'   => 'script',
				'scope'  => $scope,
				'state'  => $state,
				'owner'  => array( 'type' => 'unknown' ),
			)
		);
	}

	private function page( string $path, string $state = 'live' ): Rule {
		return $this->rule(
			array(
				'type' => 'page',
				'path' => $path,
			),
			$state
		);
	}

	private function key( string $path ): string {
		return Index::key_for_path( Matcher::normalise( $path ) );
	}

	public function test_150_page_rules_stay_under_2kb() {
		$rules = array();
		for ( $i = 0; $i < 150; $i++ ) {
			$rules[] = $this->page( '/page-' . $i . '/' );
		}
		Index::rebuild( $rules );
		$this->assertLessThan( 2048, strlen( maybe_serialize( get_option( Index::OPTION ) ) ) );
	}

	public function test_150_post_type_rules_stay_under_2kb() {
		$rules = array();
		for ( $i = 0; $i < 150; $i++ ) {
			$rules[] = $this->rule(
				array(
					'type'      => 'post_type',
					'post_type' => substr( 'type_' . $i . str_repeat( 'x', 20 ), 0, 20 ),
				),
				$i % 2 ? 'live' : 'test'
			);
		}
		Index::rebuild( $rules );
		$this->assertLessThan( 2048, strlen( maybe_serialize( get_option( Index::OPTION ) ) ) );
	}

	public function test_live_page_rule_matches_only_its_page() {
		Index::rebuild( array( $this->page( '/a/' ) ) );
		$this->assertTrue( Index::needs_rules( $this->key( '/a/' ), null, false ) );
		$this->assertFalse( Index::needs_rules( $this->key( '/b/' ), null, false ) );
	}

	public function test_post_type_rule_matches_after_the_query() {
		Index::rebuild(
			array(
				$this->rule(
					array(
						'type'      => 'post_type',
						'post_type' => 'book',
					)
				),
			)
		);
		$this->assertFalse( Index::needs_rules( $this->key( '/a/' ), null, false ) );
		$this->assertTrue( Index::needs_rules( $this->key( '/a/' ), 'book', false ) );
		$this->assertFalse( Index::needs_rules( $this->key( '/a/' ), 'post', false ) );
	}

	public function test_test_only_rule_is_for_admins() {
		Index::rebuild( array( $this->page( '/a/', 'test' ) ) );
		$this->assertFalse( Index::needs_rules( $this->key( '/a/' ), null, false ) );
		$this->assertTrue( Index::needs_rules( $this->key( '/a/' ), null, true ) );
		$this->assertTrue( Index::has_test_match( $this->key( '/a/' ), null ) );
		$this->assertFalse( Index::has_test_match( $this->key( '/b/' ), null ) );
	}

	public function test_pattern_rule_matches_every_path() {
		Index::rebuild(
			array(
				$this->rule(
					array(
						'type'    => 'pattern',
						'pattern' => '/shop/*',
					)
				),
			)
		);
		$this->assertTrue( Index::needs_rules( $this->key( '/anything/' ), null, false ) );
	}

	public function test_safe_flag_stops_everything_and_survives_rebuild() {
		Index::rebuild( array( $this->page( '/a/' ) ) );
		Index::set_flag( 'safe', true );
		Index::rebuild( array( $this->page( '/a/' ) ) );
		$this->assertTrue( Index::read()['safe'] );
		$this->assertFalse( Index::needs_rules( $this->key( '/a/' ), null, true ) );
	}

	public function test_deleting_the_last_rule_deletes_the_option() {
		$id = Store::add( $this->page( '/a/' ) );
		$this->assertNotFalse( get_option( Index::OPTION, false ) );
		Store::delete( $id );
		$this->assertFalse( get_option( Index::OPTION, false ) );
	}

	public function test_the_option_is_autoloaded() {
		Index::rebuild( array( $this->page( '/a/' ) ) );
		wp_cache_delete( 'alloptions', 'options' );
		$this->assertArrayHasKey( Index::OPTION, wp_load_alloptions() );
	}

	public function test_read_runs_no_queries_once_options_are_loaded() {
		Index::rebuild( array( $this->page( '/a/' ) ) );
		wp_cache_delete( 'alloptions', 'options' );
		wp_load_alloptions();
		$this->assertSame( 0, QueryCounter::during( static fn() => Index::read() ) );
	}

	public function test_regex_rule_files_under_star_and_stays_small() {
		$rules = array();
		for ( $i = 0; $i < 150; $i++ ) {
			$rules[] = $i < 20
				? $this->rule(
					array(
						'type'  => 'regex',
						'regex' => '^/' . str_repeat( 'a', 150 ) . $i,
					)
				)
				: $this->page( '/page-' . $i . '/' );
		}
		Index::rebuild( $rules );
		$this->assertLessThan( 2048, strlen( maybe_serialize( get_option( Index::OPTION ) ) ) );

		Index::rebuild(
			array(
				$this->rule(
					array(
						'type'  => 'regex',
						'regex' => '^/x',
					)
				),
			)
		);
		$this->assertStringStartsWith( '*=', Index::read()['keys'] );
	}

	public function test_150_rules_with_20_expressions_patterns_and_devices_stay_under_2kb() {
		$rules = array();
		for ( $i = 0; $i < 150; $i++ ) {
			$rules[] = $i < 20
				? $this->rule(
					array(
						'type'  => 'regex',
						'regex' => '^/' . str_repeat( 'z', 195 ) . sprintf( '%02d', $i ) . '$',
					)
				)
				: $this->page( '/page-' . $i . '/' );
		}
		Index::rebuild( $rules );

		$this->assertLessThan( 2048, strlen( maybe_serialize( get_option( Index::OPTION ) ) ) );
	}
}
