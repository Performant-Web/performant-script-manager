<?php
/**
 * Covers the rule shape and its limits (SPEC §9 Data, §13).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Tests\Rules;

use InvalidArgumentException;
use Performant\ScriptManager\Rules\Rule;
use WP_UnitTestCase;

/**
 * Covers Rule.
 */
class RuleTest extends WP_UnitTestCase {

	/**
	 * A valid rule as an array, with some fields changed.
	 *
	 * @param array<string, mixed> $changes Field => value.
	 * @return array<string, mixed>
	 */
	private function data( array $changes = array() ): array {
		return array_merge(
			array(
				'id'      => 3,
				'handle'  => 'jquery-migrate.min',
				'kind'    => 'script',
				'scope'   => array(
					'type' => 'page',
					'path' => '/about',
				),
				'state'   => 'test',
				'owner'   => array(
					'type' => 'plugin',
					'slug' => 'akismet',
					'name' => 'Akismet',
				),
				'user_id' => 1,
				'changed' => 1700000000,
				'device'  => 'all',
			),
			$changes
		);
	}

	public function test_a_valid_rule_round_trips() {
		$data = $this->data();
		$this->assertSame( $data, Rule::from_array( $data )->to_array() );
	}

	public function test_every_scope_type_round_trips() {
		$scopes = array(
			array(
				'type'    => 'pattern',
				'pattern' => '/shop/*',
			),
			array(
				'type'      => 'post_type',
				'post_type' => 'product',
			),
			array(
				'type'  => 'except',
				'paths' => array( '/a', '/b' ),
			),
		);
		foreach ( $scopes as $scope ) {
			$data = $this->data( array( 'scope' => $scope ) );
			$this->assertSame( $data, Rule::from_array( $data )->to_array() );
		}
	}

	/**
	 * Each bad input is refused.
	 *
	 * @dataProvider invalid
	 * @param array<string, mixed> $changes Field => bad value.
	 */
	public function test_bad_input_is_rejected( array $changes ) {
		$this->expectException( InvalidArgumentException::class );
		Rule::from_array( $this->data( $changes ) );
	}

	/**
	 * The bad inputs.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function invalid(): array {
		return array(
			'long handle'     => array( array( 'handle' => str_repeat( 'a', 101 ) ) ),
			'empty handle'    => array( array( 'handle' => '' ) ),
			'long path'       => array(
				array(
					'scope' => array(
						'type' => 'page',
						'path' => '/' . str_repeat( 'a', 255 ),
					),
				),
			),
			'unknown kind'    => array( array( 'kind' => 'font' ) ),
			'unknown state'   => array( array( 'state' => 'paused' ) ),
			'unknown scope'   => array( array( 'scope' => array( 'type' => 'everywhere' ) ) ),
			'21 except paths' => array(
				array(
					'scope' => array(
						'type'  => 'except',
						'paths' => array_map( static fn( $i ) => "/p$i", range( 1, 21 ) ),
					),
				),
			),
			'unknown owner'   => array(
				array(
					'owner' => array(
						'type' => 'alien',
						'slug' => '',
						'name' => '',
					),
				),
			),
		);
	}

	public function test_twenty_except_paths_are_allowed() {
		$scope = array(
			'type'  => 'except',
			'paths' => array_map( static fn( $i ) => "/p$i", range( 1, 20 ) ),
		);
		$this->assertCount( 20, Rule::from_array( $this->data( array( 'scope' => $scope ) ) )->scope['paths'] );
	}

	public function test_owner_without_a_type_is_rejected_without_a_warning() {
		$this->expectException( InvalidArgumentException::class );
		$scope = array(
			'type' => 'page',
			'path' => '/a',
		);
		new Rule( 1, 'a-script', 'script', $scope, 'test', array( 'slug' => 'x' ), 1, 1 );
	}

	public function test_an_unknown_device_is_rejected_with_a_plain_message() {
		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessage( 'Devices must be all, mobile or other.' );
		Rule::from_array( $this->data( array( 'device' => 'tablet' ) ) );
	}

	public function test_a_handle_pattern_round_trips() {
		$data = array(
			'handle' => 'wc-*',
			'kind'   => 'script',
			'scope'  => array(
				'type' => 'page',
				'path' => '/a',
			),
			'state'  => 'live',
			'owner'  => array( 'type' => 'unknown' ),
		);
		$rule = Rule::from_array( $data );

		$this->assertSame( 'wc-*', Rule::from_array( $rule->to_array() )->handle );
		$this->assertTrue( $rule->is_pattern() );
		$this->assertFalse( Rule::from_array( array_merge( $data, array( 'handle' => 'jquery' ) ) )->is_pattern() );
	}
}
