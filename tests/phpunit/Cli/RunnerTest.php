<?php
/**
 * Covers the work behind `wp script-manager` (SPEC F9).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Tests\Cli;

use Performant\ScriptManager\Cli\Runner;
use Performant\ScriptManager\Log\Changes;
use Performant\ScriptManager\Rules\Rule;
use Performant\ScriptManager\Rules\State;
use Performant\ScriptManager\Rules\Store;
use WP_UnitTestCase;

/**
 * Covers Cli\Runner.
 */
class RunnerTest extends WP_UnitTestCase {

	/**
	 * Save a test rule with a scope.
	 *
	 * @param array<string, mixed> $scope The scope.
	 * @param string               $handle Asset handle.
	 */
	private function add( array $scope, string $handle = 'a-script' ): Rule {
		$id   = Store::add(
			Rule::from_array(
				array(
					'handle'  => $handle,
					'kind'    => 'script',
					'scope'   => $scope,
					'state'   => 'test',
					'owner'   => array( 'type' => 'unknown' ),
					'changed' => time(),
				)
			)
		);
		$rule = Store::get( $id );
		Changes::record( 'save', null, $rule );
		return $rule;
	}

	/**
	 * A page scope.
	 *
	 * @param string $path Path.
	 * @return array<string, string>
	 */
	private function page( string $path ): array {
		return array(
			'type' => 'page',
			'path' => $path,
		);
	}

	public function test_rules_lists_by_id_with_the_screens_words(): void {
		$this->add(
			array(
				'type' => 'page',
				'path' => '/x',
			),
			'one'
		);
		$this->add(
			array(
				'type'    => 'pattern',
				'pattern' => '/blog/*',
			),
			'two'
		);
		$this->add(
			array(
				'type'      => 'post_type',
				'post_type' => 'post',
			),
			'three'
		);
		$this->add(
			array(
				'type'  => 'except',
				'paths' => array( '/shop/', '/about/' ),
			),
			'four'
		);

		$rows = Runner::rules();

		$this->assertSame( array( 'one', 'two', 'three', 'four' ), array_column( $rows, 'handle' ) );
		$this->assertSame(
			array( 'This page (/x)', 'Pages matching /blog/*', 'Every post', 'Everywhere except /shop/, /about/' ),
			array_column( $rows, 'where' )
		);
		$this->assertSame( 'test', $rows[0]['state'] );
	}

	public function test_publish_makes_the_rule_live_and_logs_once(): void {
		$rule = $this->add( $this->page( '/x' ) );

		$this->assertTrue( Runner::publish( $rule->id ) );
		$this->assertSame( 'live', Store::get( $rule->id )->state );
		$this->assertSame( 'publish', Changes::lines( 1 )[0]['action'] );

		$before = count( Changes::lines() );
		Runner::publish( $rule->id );
		$this->assertCount( $before, Changes::lines() );
		$this->assertSame( 'published', Runner::rules()[0]['state'] );
	}

	public function test_publish_all_counts_the_changed_rules(): void {
		$this->add( $this->page( '/x' ), 'one' );
		$live = $this->add( $this->page( '/y' ), 'two' );
		Runner::publish( $live->id );
		$this->add( $this->page( '/z' ), 'three' );

		$this->assertSame( 2, Runner::publish_all() );
		$this->assertSame( 0, Runner::publish_all() );
	}

	public function test_publish_unknown_id_is_an_error(): void {
		$result = Runner::publish( 9 );

		$this->assertWPError( $result );
		$this->assertSame( 'No rule with id 9.', $result->get_error_message() );
	}

	public function test_undo_restores_the_rule(): void {
		$rule = $this->add( $this->page( '/x' ) );
		Runner::publish( $rule->id );

		$this->assertTrue( Runner::undo( Changes::lines( 1 )[0]['id'] ) );
		$this->assertSame( 'test', Store::get( $rule->id )->state );
	}

	public function test_undo_a_stale_line_is_refused(): void {
		$rule = $this->add( $this->page( '/x' ) );
		$save = Changes::lines( 1 )[0]['id'];
		Runner::publish( $rule->id );

		$result = Runner::undo( $save );
		$this->assertWPError( $result );
		$this->assertSame( 'perfsm_undo_stale', $result->get_error_code() );
	}

	public function test_safe_on_keeps_rules_and_logs(): void {
		$this->add( $this->page( '/x' ) );

		$this->assertTrue( Runner::safe( 'on' ) );
		$this->assertTrue( State::is_safe() );
		$this->assertSame( 'flag', State::safe_source() );
		$this->assertSame( 1, Store::count() );
		$this->assertSame( 'safe', Changes::lines( 1 )[0]['action'] );

		$this->assertTrue( Runner::safe( 'off' ) );
		$this->assertFalse( State::is_safe() );
	}

	public function test_safe_with_anything_else_is_an_error(): void {
		$this->assertWPError( Runner::safe( 'maybe' ) );
		$this->assertFalse( State::is_safe() );
	}

	public function test_rules_rows_include_the_device_and_a_v1_rule_shows_all(): void {
		$this->add( $this->page( '/x' ), 'old' );
		$id = Store::add(
			Rule::from_array(
				array(
					'handle' => 'phone',
					'kind'   => 'script',
					'scope'  => $this->page( '/y' ),
					'state'  => 'test',
					'owner'  => array( 'type' => 'unknown' ),
					'device' => 'mobile',
				)
			)
		);
		$this->assertIsInt( $id );

		$this->assertSame( array( 'all', 'mobile' ), array_column( Runner::rules(), 'device' ) );
	}

	public function test_rules_handle_is_the_raw_handle_in_every_locale(): void {
		$this->add(
			array(
				'type'    => 'pattern',
				'pattern' => '/blog/*',
			),
			'wc-*'
		);
		$this->add( $this->page( '/a' ), 'jquery' );

		$expected = array( 'wc-*', 'jquery' );
		$this->assertSame( $expected, array_column( Runner::rules(), 'handle' ) );

		switch_to_locale( 'de_DE' );
		$handles = array_column( Runner::rules(), 'handle' );
		restore_previous_locale();

		$this->assertSame( $expected, $handles );
	}

	private function read( string $path ): string {
		return (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A temp file in a test.
	}

	private function write( string $path, string $text ): void {
		file_put_contents( $path, $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temp file in a test.
	}

	public function test_export_to_a_new_file_matches_the_route_and_import_reads_it(): void {
		$this->add( $this->page( '/a' ), 'one' );
		$this->add( $this->page( '/b' ), 'two' );
		$path = wp_tempnam( 'perfsm' );
		wp_delete_file( $path );

		$this->assertSame( $path, Runner::export( $path ) );
		$this->assertSame( \Performant\ScriptManager\Transfer\Exporter::json() . "\n", $this->read( $path ) );

		$first = Runner::import( $path );
		$this->assertSame( 0, $first['added'] );
		$this->assertSame( 2, $first['skipped'] );
		foreach ( Store::all() as $rule ) {
			Store::delete( $rule->id );
		}
		$second = Runner::import( $path );
		$this->assertSame( 2, $second['added'] );
		wp_delete_file( $path );
	}

	public function test_export_to_an_existing_file_errors_and_leaves_it(): void {
		$this->add( $this->page( '/a' ) );
		$path = wp_tempnam( 'perfsm' );
		$this->write( $path, 'mine' );

		$result = Runner::export( $path );
		$this->assertWPError( $result );
		$this->assertSame( 'File exists: ' . $path . '.', $result->get_error_message() );
		$this->assertSame( 'mine', $this->read( $path ) );
		wp_delete_file( $path );
	}

	public function test_import_of_a_missing_file_is_an_error(): void {
		$this->assertWPError( Runner::import( '/nonexistent/perfsm.json' ) );
	}
}
