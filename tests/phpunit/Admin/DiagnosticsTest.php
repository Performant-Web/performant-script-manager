<?php
/**
 * Covers the Copy diagnostics text on Tools → Script Manager (SPEC §9 component 14, §13).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Tests\Admin;

use Performant\ScriptManager\Admin\Diagnostics;
use Performant\ScriptManager\Admin\Screen;
use Performant\ScriptManager\Log\Changes;
use Performant\ScriptManager\Rules\Index;
use Performant\ScriptManager\Rules\Rule;
use Performant\ScriptManager\Rules\State;
use Performant\ScriptManager\Rules\Store;
use WP_UnitTestCase;

/**
 * Covers Diagnostics.
 */
class DiagnosticsTest extends WP_UnitTestCase {

	/**
	 * The administrator who saves the rules.
	 *
	 * @var int
	 */
	private int $admin;

	public function set_up() {
		parent::set_up();
		$this->admin = self::factory()->user->create(
			array(
				'role'         => 'administrator',
				'user_login'   => 'secretlogin',
				'display_name' => 'Secret Display',
				'user_email'   => 'secret@example.test',
			)
		);
		wp_set_current_user( $this->admin );
	}

	/**
	 * Save one rule and return its id.
	 *
	 * @param string               $handle Asset handle.
	 * @param array<string, mixed> $scope  Rule scope.
	 * @param string               $state  test or live.
	 */
	private function rule( string $handle, array $scope, string $state ): int {
		$id = Store::add(
			Rule::from_array(
				array(
					'handle'  => $handle,
					'kind'    => 'script',
					'scope'   => $scope,
					'state'   => $state,
					'owner'   => array( 'type' => 'unknown' ),
					'user_id' => $this->admin,
					'changed' => time(),
				)
			)
		);
		$this->assertIsInt( $id );

		return $id;
	}

	/**
	 * A page scope.
	 *
	 * @param string $path Page path.
	 * @return array<string, string>
	 */
	private function page( string $path ): array {
		return array(
			'type' => 'page',
			'path' => $path,
		);
	}

	private function text(): string {
		return Diagnostics::text( Store::all(), Changes::lines() );
	}

	public function test_counts_per_type_and_safe_mode_off() {
		$this->rule( 'a-js', $this->page( '/a' ), 'test' );
		$this->rule(
			'b-js',
			array(
				'type'    => 'pattern',
				'pattern' => '/blog/*',
			),
			'test'
		);
		$this->rule(
			'c-js',
			array(
				'type'  => 'except',
				'paths' => array( '/x' ),
			),
			'live'
		);

		$text = $this->text();

		$this->assertStringContainsString( 'Rules: 3 (test 2, published 1); page 1, pattern 1, regex 0, post type 0, except 1; cap 150', $text );
		$this->assertStringContainsString( 'Safe mode: off', $text );
		$this->assertStringContainsString( 'Change log: 0 lines (limit 200)', $text );
		$this->assertStringContainsString( 'Toolbar link: on', $text );
		$this->assertStringContainsString( 'Keep data on delete: no', $text );
	}

	public function test_index_size_is_the_serialised_option() {
		$this->rule( 'a-js', $this->page( '/a' ), 'test' );
		$expected = strlen( maybe_serialize( get_option( Index::OPTION ) ) );

		$this->assertStringContainsString( "Index: {$expected} bytes (limit 2048)", $this->text() );
	}

	public function test_the_safe_flag_says_on_screen() {
		State::set_safe( true );

		$this->assertStringContainsString( 'Safe mode: on (screen)', $this->text() );
	}

	public function test_one_line_per_rule_in_id_order_and_no_user_details() {
		$first  = $this->rule( 'first-js', $this->page( '/a' ), 'test' );
		$second = $this->rule( 'second-js', $this->page( '/b' ), 'live' );

		$text = $this->text();

		$this->assertStringContainsString( "#{$first} first-js script | ", $text );
		$this->assertStringContainsString( "#{$second} second-js script | ", $text );
		$this->assertLessThan( strpos( $text, "#{$second} " ), strpos( $text, "#{$first} " ) );
		$this->assertStringNotContainsString( 'secretlogin', $text );
		$this->assertStringNotContainsString( 'Secret Display', $text );
		$this->assertStringNotContainsString( 'secret@example.test', $text );
	}

	public function test_the_screen_ends_with_the_copy_section() {
		ob_start();
		Screen::render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'id="perfsm-diagnostics"', $html );
		$this->assertStringContainsString( 'id="perfsm-copy"', $html );
		$this->assertStringContainsString( 'Copy diagnostics', $html );
		$this->assertStringContainsString( 'Active plugins:', $html );
	}

	public function test_a_regex_rule_shows_its_length_and_every_line_ends_with_the_device() {
		$this->rule(
			'r-js',
			array(
				'type'  => 'regex',
				'regex' => '^/(en|fr)/shop/abcd',
			),
			'test'
		);
		$this->rule( 'p-js', $this->page( '/a' ), 'test' );
		Store::add(
			Rule::from_array(
				array(
					'handle'  => 'm-js',
					'kind'    => 'script',
					'scope'   => $this->page( '/m' ),
					'state'   => 'test',
					'owner'   => array( 'type' => 'unknown' ),
					'user_id' => $this->admin,
					'changed' => time(),
					'device'  => 'mobile',
				)
			)
		);

		$text = $this->text();

		$this->assertStringContainsString( 'regex 1,', $text );
		$this->assertStringContainsString( 'regex (19 chars)', $text );
		$this->assertStringNotContainsString( '/shop/abcd', $text );
		$devices = array();
		foreach ( explode( "\n", $text ) as $line ) {
			if ( preg_match( '/^#\d+ /', $line ) ) {
				$devices[] = substr( $line, (int) strrpos( $line, '| ' ) + 2 );
			}
		}
		sort( $devices );
		$this->assertSame( array( 'all', 'all', 'mobile' ), $devices );
	}
}
