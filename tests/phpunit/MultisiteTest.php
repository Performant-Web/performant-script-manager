<?php
/**
 * Multisite: rules, the index and safe mode are per site; the constant covers the whole network (SPEC §9, §11, §12).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Tests;

use Performant\ScriptManager\Log\Changes;
use Performant\ScriptManager\Rules\Applier;
use Performant\ScriptManager\Rules\Index;
use Performant\ScriptManager\Rules\Rule;
use Performant\ScriptManager\Rules\State;
use Performant\ScriptManager\Rules\Store;
use Performant\ScriptManager\Tests\Lab\AssetsFixture;
use Performant\ScriptManager\Tests\Lab\FrontRequest;
use Performant\ScriptManager\Tests\Lab\QueryCounter;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Runs in the multisite pass of bin/check; skipped on a single site.
 *
 * @group ms-required
 */
class MultisiteTest extends WP_UnitTestCase {

	private const PAGE = '/a';

	public function tear_down() {
		AssetsFixture::remove();
		Applier::reset();
		if ( is_multisite() ) {
			State::set_safe( false );
			restore_current_blog();
		}
		parent::tear_down();
	}

	/**
	 * Skip on a single site, and make the second site (the main site is the first).
	 *
	 * @return int The second site's id.
	 */
	private function second_site(): int {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only: runs in the multisite pass of bin/check --gate.' );
		}

		return self::factory()->blog->create();
	}

	/**
	 * A live or test rule on the page, for a handle.
	 *
	 * @param string $handle Handle.
	 * @param string $state  live or test.
	 */
	private function rule( string $handle, string $state = 'live' ): Rule {
		return Rule::from_array(
			array(
				'handle' => $handle,
				'kind'   => 'script',
				'scope'  => array(
					'type' => 'page',
					'path' => self::PAGE,
				),
				'state'  => $state,
				'owner'  => array( 'type' => 'unknown' ),
			)
		);
	}

	/**
	 * Every option whose name starts with our prefix, on the current site.
	 */
	private function perfsm_option_names(): array {
		global $wpdb;
		// Lists every option with our prefix, which no WordPress API does.
		return $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'perfsm\\_%' ORDER BY option_name" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Lists our prefixed options.
	}

	/**
	 * Load the page as a visitor, with the Applier booted on the current site.
	 */
	private function visit(): array {
		AssetsFixture::install();
		Applier::reset();
		Applier::boot();

		return FrontRequest::get( self::PAGE );
	}

	public function test_a_rule_saved_on_the_second_site_stays_there() {
		$second = $this->second_site();
		$main   = get_current_blog_id();

		switch_to_blog( $second );
		Store::add( $this->rule( 'fx-a' ) );
		$this->assertCount( 1, Store::all() );
		$this->assertNotSame( '', Index::read()['keys'] );
		$this->assertNotFalse( get_option( Store::OPTION, false ) );
		$on_second = $this->visit();
		restore_current_blog();

		$this->assertSame( $main, get_current_blog_id() );
		$this->assertCount( 0, Store::all() );
		$this->assertSame( '', Index::read()['keys'] );
		$this->assertFalse( get_option( Store::OPTION, false ) );

		// The item is removed on site 2's page and still loaded on the main site's page.
		$this->assertNotContains( 'fx-a', $on_second['scripts'] );
		$on_main = $this->visit();
		$this->assertContains( 'fx-a', $on_main['scripts'] );
	}

	public function test_safe_mode_on_the_second_site_leaves_the_main_site_alone() {
		$second = $this->second_site();

		switch_to_blog( $second );
		State::set_safe( true );
		$this->assertTrue( State::is_safe() );
		restore_current_blog();

		$this->assertFalse( State::is_safe() );
		$this->assertFalse( (bool) Index::read()['safe'] );
	}

	/**
	 * The constant is process-wide, so it covers every site; it cannot be undefined, hence the separate process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_the_constant_covers_the_whole_network() {
		$second = $this->second_site();
		define( 'PERFORMANT_SCRIPT_MANAGER_OFF', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- The name is the public wp-config constant (SPEC F6).

		$this->assertTrue( State::is_safe() );
		switch_to_blog( $second );
		$this->assertTrue( State::is_safe() );
		Store::add( $this->rule( 'fx-a' ) );
		$this->visit(); // Warm the caches first, so the first measured request is not a cold one.
		$reads = 0;
		add_filter(
			'pre_option_' . Store::OPTION,
			static function ( $pre ) use ( &$reads ) {
				++$reads;
				return $pre;
			}
		);
		$with_rules = QueryCounter::during( fn() => $this->visit() );
		$this->assertSame( 0, $reads, 'a visitor on the second site reads no perfsm_rules' );
		Store::delete( Store::all()[0]->id );
		$this->visit(); // The delete rebuilds the index: warm again before the second measure.
		$without_rules = QueryCounter::during( fn() => $this->visit() );
		restore_current_blog();

		$this->assertSame( $without_rules, $with_rules, 'a visitor adds no queries for the rules' );
		$this->assertTrue( State::is_safe() );
		$reads = 0; // The reads above were the test's own Store calls; count the main site's visit alone.
		$this->visit();
		$this->assertSame( 0, $reads, 'nor on the main site' );
	}

	public function test_saving_a_rule_over_rest_on_the_second_site_writes_only_there() {
		$second = $this->second_site();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		grant_super_admin( get_current_user_id() );
		add_user_to_blog( $second, get_current_user_id(), 'administrator' );

		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WordPress's own server, reset so our routes register afresh.
		switch_to_blog( $second );
		$request = new WP_REST_Request( 'POST', '/performant-script-manager/v1/rules' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'items' => array(
						array(
							'handle' => 'fx-a',
							'kind'   => 'script',
							'owner'  => array(
								'type' => 'plugin',
								'slug' => 'fx',
								'name' => 'FX',
							),
						),
					),
					'scope' => array(
						'type' => 'page',
						'path' => self::PAGE,
					),
				)
			)
		);
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 201, $response->get_status() );
		$this->assertCount( 1, Store::all() );
		restore_current_blog();

		$this->assertCount( 0, Store::all() );
		$this->assertFalse( get_option( Changes::OPTION, false ) );
	}

	public function test_network_activation_adds_no_option_on_either_site() {
		$second = $this->second_site();
		$file   = plugin_basename( PERFSM_FILE );

		activate_plugin( $file, '', true );

		$this->assertSame( array(), $this->perfsm_option_names(), 'main site' );
		switch_to_blog( $second );
		$this->assertSame( array(), $this->perfsm_option_names(), 'second site' );
		restore_current_blog();

		deactivate_plugins( $file, false, true );
	}
}
