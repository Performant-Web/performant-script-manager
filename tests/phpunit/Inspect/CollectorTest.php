<?php
/**
 * Covers inspect mode and the item list (SPEC F1, F7, §6.5, §10).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Tests\Inspect;

use Performant\ScriptManager\Inspect\Collector;
use Performant\ScriptManager\Tests\Lab\ApplierCase;
use Performant\ScriptManager\Tests\Lab\FrontRequest;
use Performant\ScriptManager\Tests\Lab\QueryCounter;

/**
 * Covers Collector.
 */
class CollectorTest extends ApplierCase {

	public function tear_down() {
		Collector::reset();
		unset( $_GET['perfsm_inspect'] );
		parent::tear_down();
	}

	/**
	 * Load a page in inspect mode as a new user of a role; returns the items keyed "kind:handle".
	 *
	 * @param string      $role  Role.
	 * @param string|null $nonce Nonce to send; null makes a valid one.
	 * @return array<string, array<string, mixed>>
	 */
	private function inspect( string $role = 'administrator', ?string $nonce = null ): array {
		$user = self::factory()->user->create( array( 'role' => $role ) );
		wp_set_current_user( $user );
		$nonce                  = $nonce ?? wp_create_nonce( 'perfsm_inspect' );
		$_GET['perfsm_inspect'] = $nonce;
		Collector::reset();
		Collector::boot();
		$this->load( '/?perfsm_inspect=' . rawurlencode( $nonce ), $user );

		$items = array();
		foreach ( Collector::items() as $item ) {
			$items[ $item['kind'] . ':' . $item['handle'] ] = $item;
		}
		return $items;
	}

	public function test_lists_items_with_owner_size_place_and_dependencies() {
		$items = $this->inspect();
		$file  = dirname( __DIR__ ) . '/Lab/fixture.js';

		$this->assertSame( filesize( $file ), $items['script:fx-a']['size'] );
		$this->assertSame( 'head', $items['script:fx-a']['where'] );
		$this->assertSame( 'footer', $items['script:fx-late']['where'] );
		$this->assertNotNull( $items['style:fx-style']['size'] );
		$this->assertSame( 'plugin', $items['script:fx-a']['owner']['type'] );
		$this->assertSame( 'host', $items['script:fx-remote']['owner']['type'] );
		$this->assertSame( 'cdn.example.com', $items['script:fx-remote']['owner']['name'] );
		$this->assertNull( $items['script:fx-remote']['size'] );
		$this->assertContains( 'fx-b', $items['script:fx-a']['needs'] );
		$this->assertContains( 'fx-a', $items['script:fx-b']['needed_by'] );
		$this->assertSame( array( 'fx-a' ), $items['script:fx-b']['needed_by'] );
	}

	public function test_inline_is_a_flag_only() {
		$items = $this->inspect();

		$this->assertTrue( $items['script:fx-a']['inline'] );
		$this->assertStringNotContainsString( 'fxInline', wp_json_encode( Collector::items() ) );
	}

	public function test_a_removed_item_stays_listed_with_its_rule() {
		$this->add_rule( 'fx-style', 'style', '/' );
		$items = $this->inspect();

		$this->assertSame( 'applied', $items['style:fx-style']['rule']['status'] );
	}

	public function test_not_inspect_for_visitor_editor_or_wrong_nonce() {
		foreach ( array( array( 'subscriber', null ), array( 'editor', null ), array( 'administrator', 'wrong' ) ) as $case ) {
			$this->assertSame( array(), $this->inspect( $case[0], $case[1] ), $case[0] );
			$this->assertFalse( Collector::is_inspect_request() );
		}

		$_GET['perfsm_inspect'] = 'x';
		Collector::reset();
		Collector::boot();
		FrontRequest::get( '/?perfsm_inspect=x' );
		$this->assertFalse( Collector::is_inspect_request() );
		$this->assertSame( array(), Collector::items() );
	}

	public function test_no_hook_without_the_argument() {
		unset( $_GET['perfsm_inspect'] );
		Collector::reset();
		Collector::boot();

		$this->assertFalse( has_action( 'wp_footer', array( Collector::class, 'collect' ) ) );
	}

	public function test_visitor_with_the_argument_costs_no_queries() {
		$base = QueryCounter::during( fn() => FrontRequest::get( '/' ) );

		$_GET['perfsm_inspect'] = 'x';
		Collector::reset();
		Collector::boot();
		$with = QueryCounter::during( fn() => FrontRequest::get( '/?perfsm_inspect=x' ) );

		$this->assertLessThanOrEqual( $base, $with );
	}
}
