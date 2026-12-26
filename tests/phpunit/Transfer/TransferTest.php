<?php
/**
 * Covers the rules file: export and import (SPEC F14, §6.2, §6.3).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Tests\Transfer;

use Performant\ScriptManager\Admin\Wording;
use Performant\ScriptManager\Log\Changes;
use Performant\ScriptManager\Rules\Rule;
use Performant\ScriptManager\Rules\State;
use Performant\ScriptManager\Rules\Store;
use Performant\ScriptManager\Tests\Lab\ApplierCase;
use Performant\ScriptManager\Transfer\Exporter;
use Performant\ScriptManager\Transfer\Importer;

/**
 * Covers Exporter and Importer.
 */
class TransferTest extends ApplierCase {

	/**
	 * Build a rule.
	 *
	 * @param string               $handle Handle.
	 * @param array<string, mixed> $scope  Scope.
	 * @param string               $kind   script or style.
	 * @param string               $device Device.
	 */
	private function make( string $handle, array $scope, string $kind = 'script', string $device = 'all' ): Rule {
		return Rule::from_array(
			array(
				'handle'  => $handle,
				'kind'    => $kind,
				'scope'   => $scope,
				'state'   => 'live',
				'owner'   => array(
					'type' => 'plugin',
					'slug' => 'fx',
					'name' => 'Fx',
				),
				'device'  => $device,
				'user_id' => 5,
				'changed' => 1000,
			)
		);
	}

	private function seed_three(): void {
		Store::add( $this->make( 'fx-a', $this->page( '/a' ) ) );
		$regex = array(
			'type'  => 'regex',
			'regex' => '^/a',
		);
		Store::add( $this->make( 'fx-style', $regex, 'style', 'mobile' ) );
		Store::add( $this->make( 'wc-*', $this->page( '/a' ) ) );
	}

	private function page( string $path ): array {
		return array(
			'type' => 'page',
			'path' => $path,
		);
	}

	private function wipe(): void {
		foreach ( Store::all() as $rule ) {
			Store::delete( $rule->id );
		}
	}

	private function file( array $rules ): string {
		return (string) wp_json_encode(
			array(
				'format'  => Exporter::FORMAT,
				'version' => 1,
				'rules'   => $rules,
			)
		);
	}

	private function shape( array $rules ): array {
		return array_map( static fn( Rule $r ): array => array( $r->handle, $r->kind, $r->scope, $r->device ), $rules );
	}

	public function test_round_trip_gives_test_rules_no_visitor_sees() {
		$this->seed_three();
		$before = $this->shape( Store::all() );
		$json   = Exporter::json();
		$this->wipe();

		$result = Importer::import( $json );
		$this->assertSame( 3, $result['added'] );
		$this->assertSame( $before, $this->shape( Store::all() ) );
		foreach ( Store::all() as $rule ) {
			$this->assertSame( 'test', $rule->state );
		}
		$page = $this->load( '/a' );
		$this->assertContains( 'fx-a', $page['scripts'] );
		$this->assertContains( 'wc-cart', $page['scripts'] );
		$this->assertContains( 'fx-style', $page['styles'] );
	}

	public function test_export_holds_no_ids_users_times_or_site_address() {
		$this->seed_three();
		$json = Exporter::json();
		foreach ( array( 'user_id', '"id"', '"state"', '"changed"', home_url() ) as $needle ) {
			$this->assertStringNotContainsString( $needle, $json );
		}
		$this->wipe();
		$this->assertSame( array(), Exporter::build()['rules'] );
		$this->assertMatchesRegularExpression( '/^script-manager-rules-\d{4}-\d{2}-\d{2}\.json$/', Exporter::filename() );
	}

	/**
	 * A bad file is refused with its message and nothing changes.
	 *
	 * @dataProvider bad_files
	 * @param string $json    The file.
	 * @param string $message Part of the expected message.
	 */
	public function test_a_bad_file_changes_nothing( string $json, string $message ) {
		$this->seed_three();
		$lines  = count( Changes::lines() );
		$result = Importer::import( $json );
		$this->assertWPError( $result );
		$this->assertSame( 'perfsm_import_invalid', $result->get_error_code() );
		$this->assertSame( 400, $result->get_error_data()['status'] );
		$this->assertStringContainsString( $message, $result->get_error_message() );
		$this->assertSame( 3, Store::count() );
		$this->assertCount( $lines, Changes::lines() );
	}

	public function bad_files(): array {
		$ok     = array(
			'handle' => 'fx-b',
			'kind'   => 'script',
			'scope'  => array(
				'type' => 'page',
				'path' => '/b',
			),
			'owner'  => array( 'type' => 'unknown' ),
		);
		$font   = array_merge( $ok, array( 'kind' => 'font' ) );
		$second = (string) wp_json_encode(
			array(
				'format'  => Exporter::FORMAT,
				'version' => 1,
				'rules'   => array( $ok, $font ),
			)
		);
		return array(
			'too big'       => array( str_repeat( 'a', 102401 ), 'The file is over 100 KB.' ),
			'not json'      => array( '{', 'not valid JSON' ),
			'wrong format'  => array( '{"format":"x","version":1,"rules":[]}', 'unknown version' ),
			'version 2'     => array( '{"format":"performant-script-manager-rules","version":2,"rules":[]}', 'unknown version (2)' ),
			'second is bad' => array( $second, 'Rule 2:' ),
		);
	}

	public function test_twice_in_a_row_adds_nothing_the_second_time() {
		$this->seed_three();
		$json = Exporter::json();
		$this->wipe();
		Importer::import( $json );
		$lines  = count( Changes::lines() );
		$result = Importer::import( $json );
		$this->assertSame( '0 added, 3 skipped', $result['message'] );
		$this->assertCount( $lines, Changes::lines() );
	}

	public function test_over_the_cap_says_by_how_many() {
		for ( $i = 0; $i < 148; $i++ ) {
			Store::add( $this->make( 'h-' . $i . 'x', $this->page( '/p' ) ) );
		}
		$rules = array();
		foreach ( array( 'n-1x', 'n-2x', 'n-3x' ) as $h ) {
			$rules[] = array(
				'handle' => $h,
				'kind'   => 'script',
				'scope'  => $this->page( '/n' ),
				'owner'  => array( 'type' => 'unknown' ),
			);
		}
		$result = Importer::import( $this->file( $rules ) );
		$this->assertSame( 'perfsm_import_over_cap', $result->get_error_code() );
		$this->assertStringContainsString( 'Importing would make 151 rules', $result->get_error_message() );
		$this->assertStringContainsString( 'Remove 1 rules', $result->get_error_message() );
		$this->assertSame( 148, Store::count() );
	}

	/**
	 * A rule that dequeues wc-cart on /a, with an unknown key that must be ignored.
	 * fx-b is not used: fx-a depends on it, so WordPress re-queues it on every page.
	 */
	private function incoming_dequeue(): array {
		return array(
			'handle' => 'wc-cart',
			'kind'   => 'script',
			'scope'  => $this->page( '/a' ),
			'owner'  => array( 'type' => 'unknown' ),
			'extra'  => 'ignored',
		);
	}

	public function test_safe_mode_saves_but_applies_nothing_and_unknown_keys_are_ignored() {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );

		State::set_safe( false );
		$result = Importer::import( $this->file( array( $this->incoming_dequeue() ) ) );
		$this->assertSame( 1, $result['added'] );
		$this->assertNotContains( 'wc-cart', $this->load( '/a', $admin )['scripts'], 'Without safe mode the test rule dequeues wc-cart for an admin.' );

		State::set_safe( true );
		$this->assertContains( 'wc-cart', $this->load( '/a', $admin )['scripts'], 'With safe mode on the same rule must not apply.' );
	}

	public function test_import_counts_skipped_duplicates_on_the_log_line() {
		$this->seed_three();

		$json = $this->file(
			array(
				array(
					'handle' => 'fx-a',
					'kind'   => 'script',
					'scope'  => $this->page( '/a' ),
					'owner'  => array( 'type' => 'unknown' ),
				),
				$this->incoming_dequeue(),
				array(
					'handle' => 'fx-c',
					'kind'   => 'script',
					'scope'  => $this->page( '/c' ),
					'owner'  => array( 'type' => 'unknown' ),
				),
			)
		);

		$result = Importer::import( $json );
		$this->assertSame( 2, $result['added'] );
		$this->assertSame( 1, $result['skipped'] );
		$line = Changes::lines()[0];
		$this->assertSame( 'import', $line['action'] );
		$this->assertSame( 1, $line['skipped'] );
		$this->assertStringContainsString( '(1 skipped)', Wording::what( $line ) );
	}

	public function test_a_failed_save_partway_leaves_no_rules_and_no_log_line() {
		$this->seed_three();
		$lines = count( Changes::lines() );
		$calls = 0;
		// The first write of the import pads the store to the cap, so the second add fails.
		add_filter(
			'pre_update_option_' . Store::OPTION,
			static function ( $value ) use ( &$calls ) {
				if ( 1 === ++$calls ) {
					$missing = Store::CAP - count( $value['rules'] );
					for ( $i = 0; $i < $missing; $i++ ) {
						$value['rules'][ 9000 + $i ] = array( 'handle' => 'filler' );
					}
				}
				return $value;
			}
		);

		$second = array_merge( $this->incoming_dequeue(), array( 'handle' => 'fx-c' ) );
		$result = Importer::import( $this->file( array( $this->incoming_dequeue(), $second ) ) );
		remove_all_filters( 'pre_update_option_' . Store::OPTION );

		$this->assertWPError( $result );
		$this->assertSame( 'perfsm_cap', $result->get_error_code() );
		$this->assertNull( $this->find_rule( 'wc-cart' ) );
		$this->assertCount( $lines, Changes::lines() );
	}

	private function find_rule( string $handle ): ?Rule {
		foreach ( Store::all() as $rule ) {
			if ( $rule->handle === $handle ) {
				return $rule;
			}
		}
		return null;
	}
}
