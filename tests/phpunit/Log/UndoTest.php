<?php
/**
 * Covers Undo (SPEC F5).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Tests\Log;

use Performant\ScriptManager\Log\Changes;
use Performant\ScriptManager\Rules\Rule;
use Performant\ScriptManager\Rules\Store;
use WP_UnitTestCase;

/**
 * Covers Changes::undo().
 */
class UndoTest extends WP_UnitTestCase {

	private function rule(): Rule {
		return Rule::from_array(
			array(
				'handle' => 'a-script',
				'kind'   => 'script',
				'scope'  => array(
					'type' => 'page',
					'path' => '/x',
				),
				'state'  => 'test',
				'owner'  => array( 'type' => 'unknown' ),
			)
		);
	}

	private function save(): Rule {
		$id   = Store::add( $this->rule() );
		$rule = Store::get( $id );
		Changes::record( 'save', null, $rule );
		return $rule;
	}

	public function test_undo_of_a_save_removes_the_rule() {
		$rule = $this->save();
		$this->assertTrue( Changes::undo( Changes::lines()[0]['id'] ) );
		$this->assertNull( Store::get( $rule->id ) );
		$this->assertSame( 'undo', Changes::lines()[0]['action'] );
	}

	public function test_undo_of_a_delete_restores_id_and_state() {
		$rule = $this->save();
		Store::delete( $rule->id );
		Changes::record( 'delete', $rule, null );
		$this->assertTrue( Changes::undo( Changes::lines()[0]['id'] ) );
		$this->assertEquals( $rule, Store::get( $rule->id ) );
		$this->assertGreaterThan( $rule->id, Store::add( $this->rule() ) );
	}

	public function test_undo_of_a_publish_returns_to_test() {
		$rule = $this->save();
		$live = $rule->with( array( 'state' => 'live' ) );
		Store::update( $live );
		Changes::record( 'publish', $rule, $live );
		$this->assertTrue( Changes::undo( Changes::lines()[0]['id'] ) );
		$this->assertSame( 'test', Store::get( $rule->id )->state );
	}

	public function test_an_undo_is_logged_and_can_be_undone() {
		$rule = $this->save();
		Changes::undo( Changes::lines()[0]['id'] );
		$this->assertNull( Store::get( $rule->id ) );
		$this->assertTrue( Changes::undo( Changes::lines()[0]['id'] ) );
		$this->assertEquals( $rule, Store::get( $rule->id ) );
	}

	public function test_undo_of_a_stale_line_changes_nothing() {
		$rule = $this->save();
		$save = Changes::lines()[0]['id'];
		$live = $rule->with( array( 'state' => 'live' ) );
		Store::update( $live );
		$publish = Changes::record( 'publish', $rule, $live );

		$result = Changes::undo( $save );
		$this->assertWPError( $result );
		$this->assertSame( 'perfsm_undo_stale', $result->get_error_code() );
		$this->assertStringContainsString( (string) $publish, $result->get_error_message() );
		$this->assertSame( 'live', Store::get( $rule->id )->state );
		$this->assertSame( $publish, Changes::lines()[0]['id'] );
	}

	private function import_two(): int {
		$items = array();
		foreach ( array( 'imp-one', 'imp-two' ) as $handle ) {
			$id      = Store::add( $this->rule()->with( array( 'handle' => $handle ) ) );
			$items[] = array(
				'rule_id' => $id,
				'before'  => null,
				'after'   => Store::get( $id )->to_array(),
			);
		}
		return Changes::record_batch( 'import', $items, '2 added, 0 skipped' );
	}

	public function test_undo_of_an_import_removes_exactly_the_imported_rules() {
		$keep = $this->save();
		$line = $this->import_two();
		$this->assertTrue( Changes::undo( $line ) );
		$this->assertSame( array( $keep->id ), array_map( static fn( Rule $r ): int => $r->id, Store::all() ) );
	}

	public function test_undo_of_an_import_is_stale_after_one_rule_is_published() {
		$line = $this->import_two();
		$rule = Store::all()[0];
		$live = $rule->with( array( 'state' => 'live' ) );
		Store::update( $live );
		$later = Changes::record( 'publish', $rule, $live );
		$error = Changes::undo( $line );
		$this->assertWPError( $error );
		$this->assertSame( 'perfsm_undo_stale', $error->get_error_code() );
		$this->assertSame( 409, $error->get_error_data()['status'] );
		$this->assertSame( $later, $error->get_error_data()['later_id'] );
		$this->assertSame( 2, Store::count() );
	}

	public function test_undoing_the_undo_restores_the_imported_rules() {
		$line = $this->import_two();
		$ids  = array_map( static fn( Rule $r ): int => $r->id, Store::all() );
		Changes::undo( $line );
		$this->assertSame( 0, Store::count() );
		$this->assertTrue( Changes::undo( Changes::lines()[0]['id'] ) );
		$this->assertSame( $ids, array_map( static fn( Rule $r ): int => $r->id, Store::all() ) );
	}
}
