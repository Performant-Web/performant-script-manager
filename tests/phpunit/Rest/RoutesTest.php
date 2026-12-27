<?php
/**
 * Covers the REST routes (SPEC §9 component 13, F2, F4, F5, F6, F8, §13).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Tests\Rest;

use Performant\ScriptManager\Inspect\Collector;
use Performant\ScriptManager\Log\Changes;
use Performant\ScriptManager\Rules\Index;
use Performant\ScriptManager\Rules\Rule;
use Performant\ScriptManager\Rules\State;
use Performant\ScriptManager\Rules\Store;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

/**
 * Dispatches through rest_get_server().
 */
class RoutesTest extends WP_UnitTestCase {

	private const NS = '/performant-script-manager/v1';

	public function set_up() {
		parent::set_up();
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WordPress's own server, reset so our routes register afresh.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		if ( is_multisite() ) {
			grant_super_admin( get_current_user_id() );
		}
	}

	public function tear_down() {
		State::set_safe( false );
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WordPress's own server, reset so our routes register afresh.
		parent::tear_down();
	}

	private function call( string $method, string $route, array $body = array() ): WP_REST_Response {
		$request = new WP_REST_Request( $method, self::NS . $route );
		if ( 'GET' === $method ) {
			$request->set_query_params( $body );
		} else {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( wp_json_encode( $body ) );
		}
		return rest_get_server()->dispatch( $request );
	}

	private function item( string $handle ): array {
		return array(
			'handle' => $handle,
			'kind'   => 'script',
			'owner'  => array(
				'type' => 'plugin',
				'slug' => 'fx',
				'name' => 'FX',
			),
		);
	}

	private function home_scope(): array {
		return array(
			'type' => 'page',
			'path' => '/',
		);
	}

	private function save_two( string $note = '' ): WP_REST_Response {
		return $this->call(
			'POST',
			'/rules',
			array(
				'items' => array( $this->item( 'fx-a' ), $this->item( 'fx-b' ) ),
				'scope' => array(
					'type' => 'page',
					'path' => '/about/',
				),
				'note'  => $note,
			)
		);
	}

	private function seed( int $count ): void {
		for ( $i = 0; $i < $count; $i++ ) {
			Store::add(
				Rule::from_array(
					array(
						'handle' => 'seed-' . $i,
						'kind'   => 'style',
						'scope'  => array(
							'type'      => 'post_type',
							'post_type' => 'post',
						),
						'state'  => 'test',
						'owner'  => array( 'type' => 'unknown' ),
					)
				)
			);
		}
	}

	public function test_save_adds_test_rules_and_logs_the_note() {
		$response = $this->save_two( 'needed by fx-a' );
		$this->assertSame( 201, $response->get_status() );
		$this->assertCount( 2, $response->get_data()['rules'] );
		$this->assertSame( 2, Store::count() );
		foreach ( Store::all() as $rule ) {
			$this->assertSame( 'test', $rule->state );
			$this->assertSame( get_current_user_id(), $rule->user_id );
		}
		$lines = Changes::lines();
		$this->assertCount( 2, $lines );
		foreach ( $lines as $line ) {
			$this->assertSame( 'save', $line['action'] );
			$this->assertSame( 'needed by fx-a', $line['note'] );
		}
	}

	public function test_saving_the_same_rule_again_adds_nothing() {
		$first  = $this->save_two();
		$second = $this->save_two();
		$this->assertSame( 2, Store::count() );
		$this->assertCount( 2, Changes::lines() );
		$this->assertSame( $first->get_data()['rules'], $second->get_data()['rules'] );
	}

	public function test_the_same_scope_with_its_keys_reordered_is_the_same_rule() {
		$path  = array( '/a/', '/b/' );
		$first = $this->call(
			'POST',
			'/rules',
			array(
				'items' => array( $this->item( 'fx-a' ) ),
				'scope' => array(
					'type'  => 'except',
					'paths' => $path,
				),
			)
		);
		$this->assertSame( 201, $first->get_status() );
		$second = $this->call(
			'POST',
			'/rules',
			array(
				'items' => array( $this->item( 'fx-a' ) ),
				'scope' => array(
					'paths' => $path,
					'type'  => 'except',
				),
			)
		);
		$this->assertSame( 201, $second->get_status() );
		$this->assertSame( $first->get_data()['rules'][0]['id'], $second->get_data()['rules'][0]['id'] );
		$this->assertSame( 1, Store::count() );
		$this->assertCount( 1, Changes::lines() );
	}

	public function test_the_same_item_twice_in_one_request_saves_one_rule() {
		$response = $this->call(
			'POST',
			'/rules',
			array(
				'items' => array( $this->item( 'fx-a' ), $this->item( 'fx-a' ) ),
				'scope' => $this->home_scope(),
			)
		);
		$this->assertSame( 1, Store::count() );
		$rules = $response->get_data()['rules'];
		$this->assertSame( $rules[0], $rules[1] );
		$this->assertGreaterThan( 0, $rules[1]['id'] );
	}

	public function test_save_past_the_cap_stores_nothing() {
		$this->seed( 149 );
		$response = $this->save_two();
		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'perfsm_cap', $response->get_data()['code'] );
		$this->assertSame( 149, Store::count() );
		$this->assertCount( 0, Changes::lines() );
	}

	public function test_a_long_handle_is_refused() {
		$response = $this->call(
			'POST',
			'/rules',
			array(
				'items' => array( $this->item( str_repeat( 'a', 101 ) ) ),
				'scope' => $this->home_scope(),
			)
		);
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfsm_invalid', $response->get_data()['code'] );
		$this->assertSame( 0, Store::count() );
	}

	public function test_too_many_items_are_refused() {
		$items    = array_map( array( $this, 'item' ), array_map( static fn( $i ) => 'h' . $i, range( 1, 152 ) ) );
		$response = $this->call(
			'POST',
			'/rules',
			array(
				'items' => $items,
				'scope' => $this->home_scope(),
			)
		);
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 0, Store::count() );
	}

	public function test_publish_one_and_all() {
		$this->save_two();
		[ $a, $b ] = Store::all();
		$this->assertSame( 200, $this->call( 'POST', '/rules/' . $a->id . '/publish' )->get_status() );
		$this->assertSame( 'live', Store::get( $a->id )->state );
		$this->assertSame( 'publish', Changes::lines()[0]['action'] );

		$again = count( Changes::lines() );
		$this->call( 'POST', '/rules/' . $a->id . '/publish' );
		$this->assertCount( $again, Changes::lines(), 'already live: no log line' );

		$all = $this->call( 'POST', '/rules/publish' );
		$this->assertSame( 1, $all->get_data()['published'] );
		$this->assertSame( 'live', Store::get( $b->id )->state );
		$this->assertSame( 'publish', Changes::lines()[0]['action'] );
		$this->assertSame( $b->id, Changes::lines()[0]['rule_id'] );
	}

	public function test_delete_and_undo() {
		$this->save_two();
		$rule     = Store::all()[0];
		$response = $this->call( 'DELETE', '/rules/' . $rule->id );
		$this->assertSame( 200, $response->get_status() );
		$this->assertNull( Store::get( $rule->id ) );
		$line = Changes::lines()[0];
		$this->assertSame( 'delete', $line['action'] );
		$this->assertSame( $rule->to_array(), $line['before'] );

		$undo = $this->call( 'POST', '/undo/' . $line['id'] );
		$this->assertSame( 200, $undo->get_status() );
		$this->assertSame( $line['id'], $undo->get_data()['undone'] );
		$this->assertEquals( $rule, Store::get( $rule->id ) );
		$this->assertSame( 'undo', Changes::lines()[0]['action'] );
	}

	public function test_undo_of_a_stale_line_is_refused() {
		$this->save_two();
		$rule = Store::all()[0];
		$save = Changes::lines()[1]['id'];
		$this->call( 'POST', '/rules/' . $rule->id . '/publish' );
		$response = $this->call( 'POST', '/undo/' . $save );
		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'perfsm_undo_stale', $response->get_data()['code'] );
		$this->assertSame( 'live', Store::get( $rule->id )->state );
	}

	public function test_unknown_ids_are_404() {
		$this->assertSame( 404, $this->call( 'POST', '/rules/999/publish' )->get_status() );
		$this->assertSame( 404, $this->call( 'DELETE', '/rules/999' )->get_status() );
		$this->assertSame( 404, $this->call( 'POST', '/undo/999' )->get_status() );
	}

	public function test_safe_mode_switch_keeps_the_rules() {
		$this->save_two();
		$response = $this->call( 'POST', '/safe', array( 'on' => true ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( State::is_safe() );
		$this->assertTrue( $response->get_data()['safe'] );
		$this->assertSame( 2, Store::count() );
		$this->assertSame( 'safe', Changes::lines()[0]['action'] );
		$this->assertSame( 'on', Changes::lines()[0]['note'] );

		$this->call( 'POST', '/safe', array( 'on' => false ) );
		$this->assertFalse( State::is_safe() );
	}

	public function test_inspect_by_path() {
		$response = $this->call( 'GET', '/inspect', array( 'url' => '/about/' ) );
		$this->assertSame( 200, $response->get_status() );
		$url = $response->get_data()['url'];
		$this->assertSame( wp_parse_url( home_url(), PHP_URL_HOST ), wp_parse_url( $url, PHP_URL_HOST ) );
		$this->assertStringContainsString( Collector::ARG . '=', $url );
		$this->assertStringContainsString( '/about/', $url );
	}

	public function test_inspect_refuses_other_hosts_admin_and_login() {
		foreach ( array( 'https://elsewhere.example/', 'https://example.org.evil.example/', admin_url( 'options.php' ), site_url( 'wp-login.php' ), '' ) as $url ) {
			$response = $this->call( 'GET', '/inspect', array( 'url' => $url ) );
			$this->assertSame( 400, $response->get_status(), $url );
			$this->assertSame( 'perfsm_bad_url', $response->get_data()['code'], $url );
		}
	}

	public function test_editor_and_visitor_are_refused_and_nothing_changes() {
		$this->save_two();
		$rule  = Store::all()[0];
		$line  = Changes::lines()[0]['id'];
		$calls = array(
			array(
				'POST',
				'/rules',
				array(
					'items' => array( $this->item( 'fx-c' ) ),
					'scope' => $this->home_scope(),
				),
			),
			array( 'POST', '/rules/' . $rule->id . '/publish', array() ),
			array( 'POST', '/rules/publish', array() ),
			array( 'DELETE', '/rules/' . $rule->id, array() ),
			array( 'POST', '/undo/' . $line, array() ),
			array( 'POST', '/safe', array( 'on' => true ) ),
			array( 'GET', '/inspect', array( 'url' => '/about/' ) ),
		);
		$rules = get_option( Store::OPTION );
		$log   = get_option( Changes::OPTION );

		foreach ( array( self::factory()->user->create( array( 'role' => 'editor' ) ), 0 ) as $user ) {
			wp_set_current_user( $user );
			foreach ( $calls as [ $method, $route, $body ] ) {
				$status = $this->call( $method, $route, $body )->get_status();
				$this->assertContains( $status, array( 401, 403 ), "$method $route as user $user" );
			}
		}
		$this->assertSame( $rules, get_option( Store::OPTION ) );
		$this->assertSame( $log, get_option( Changes::OPTION ) );
		$this->assertFalse( State::is_safe() );
		$this->assertFalse( (bool) Index::read()['safe'] );
	}

	private function post_rules( array $items, array $scope, array $extra = array() ): WP_REST_Response {
		$body = array_merge(
			array(
				'items' => $items,
				'scope' => $scope,
			),
			$extra
		);
		return $this->call( 'POST', '/rules', $body );
	}

	public function test_a_device_is_saved_with_the_rule() {
		$response = $this->post_rules( array( $this->item( 'fx-a' ) ), $this->home_scope(), array( 'device' => 'mobile' ) );
		$this->assertSame( 201, $response->get_status() );
		$this->assertSame( 'mobile', $response->get_data()['rules'][0]['device'] );
		$this->assertSame( 'all', $this->post_rules( array( $this->item( 'fx-b' ) ), $this->home_scope() )->get_data()['rules'][0]['device'] );
	}

	public function test_an_unknown_device_is_refused_and_nothing_saved() {
		$response = $this->post_rules( array( $this->item( 'fx-a' ) ), $this->home_scope(), array( 'device' => 'tablet' ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfsm_invalid', $response->get_data()['code'] );
		$this->assertSame( 'Devices must be all, mobile or other.', $response->get_data()['message'] );
		$this->assertSame( 0, Store::count() );
	}

	public function test_a_regex_scope_is_checked() {
		$scope = static fn( string $r ): array => array(
			'type'  => 'regex',
			'regex' => $r,
		);
		$this->assertSame( 201, $this->post_rules( array( $this->item( 'fx-a' ) ), $scope( '^/(en|fr)/shop/' ) )->get_status() );
		foreach ( array( '(', '.*', str_repeat( 'a', 201 ) ) as $bad ) {
			$response = $this->post_rules( array( $this->item( 'fx-b' ) ), $scope( $bad ) );
			$this->assertSame( 400, $response->get_status(), $bad );
			$this->assertSame( 'perfsm_invalid', $response->get_data()['code'] );
		}
		$this->assertSame( 1, Store::count() );
	}

	public function test_a_handle_pattern_is_checked() {
		$this->assertSame( 201, $this->post_rules( array( $this->item( 'wc-*' ) ), $this->home_scope() )->get_status() );
		$this->assertSame( 1, Store::count() );
		$response = $this->post_rules( array( $this->item( '*' ) ), $this->home_scope() );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfsm_invalid', $response->get_data()['code'] );
		$this->assertSame( 1, Store::count() );
	}

	public function test_a_batch_of_30_is_saved_and_an_over_cap_batch_saves_none() {
		$items = array_map( fn( $i ) => $this->item( 'h' . $i ), range( 1, 30 ) );
		$this->assertSame( 201, $this->post_rules( $items, $this->home_scope() )->get_status() );
		$this->assertSame( 30, Store::count() );

		$this->seed( 110 );
		$items    = array_map( fn( $i ) => $this->item( 'x' . $i ), range( 1, 11 ) );
		$response = $this->post_rules( $items, $this->home_scope() );
		$this->assertSame( 'perfsm_cap', $response->get_data()['code'] );
		$this->assertSame( 140, Store::count() );
	}

	public function test_a_subscriber_cannot_save_a_device_rule() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$response = $this->post_rules( array( $this->item( 'fx-a' ) ), $this->home_scope(), array( 'device' => 'mobile' ) );
		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 0, Store::count() );
	}

	public function test_export_answers_with_a_name_and_the_file() {
		$this->save_two();
		$response = $this->call( 'GET', '/export' );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertMatchesRegularExpression( '/^script-manager-rules-\d{4}-\d{2}-\d{2}\.json$/', $data['filename'] );
		$this->assertSame( 1, $data['file']['version'] );
		$this->assertCount( 2, $data['file']['rules'] );
	}

	public function test_import_adds_a_valid_file_and_refuses_bad_ones() {
		$this->save_two();
		$file = $this->call( 'GET', '/export' )->get_data()['file'];
		foreach ( Store::all() as $rule ) {
			Store::delete( $rule->id );
		}

		$ok = $this->call( 'POST', '/import', array( 'content' => wp_json_encode( $file ) ) );
		$this->assertSame( 200, $ok->get_status() );
		$this->assertSame( 2, $ok->get_data()['added'] );
		$this->assertSame( 2, Store::count() );

		$bad = $this->call( 'POST', '/import', array( 'content' => '{' ) );
		$this->assertSame( 400, $bad->get_status() );
		$this->assertSame( 'perfsm_import_invalid', $bad->get_data()['code'] );

		$none = $this->call( 'POST', '/import', array() );
		$this->assertSame( 400, $none->get_status() );
	}

	public function test_export_and_import_refuse_a_subscriber_and_save_nothing() {
		$this->save_two();
		$file = wp_json_encode( $this->call( 'GET', '/export' )->get_data()['file'] );
		foreach ( Store::all() as $rule ) {
			Store::delete( $rule->id );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$this->assertSame( 403, $this->call( 'GET', '/export' )->get_status() );
		$this->assertSame( 403, $this->call( 'POST', '/import', array( 'content' => $file ) )->get_status() );
		$this->assertSame( 0, Store::count() );
	}
}
