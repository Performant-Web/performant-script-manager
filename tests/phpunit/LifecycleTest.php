<?php
/**
 * Covers activation, deactivation and uninstall (SPEC §14).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Tests;

use Performant\ScriptManager\Lifecycle;
use Performant\ScriptManager\Settings;
use WP_UnitTestCase;

/**
 * Covers activation, deactivation and uninstall.
 */
class LifecycleTest extends WP_UnitTestCase {

	private const OPTIONS = array( 'perfsm_index', 'perfsm_rules', 'perfsm_log', 'perfsm_settings' );

	private function store_all_options(): void {
		foreach ( self::OPTIONS as $name ) {
			update_option( $name, array( 'stored' => $name ), false );
		}
	}

	private function perfsm_option_names(): array {
		global $wpdb;
		// Lists every option with our prefix, which no WordPress API does.
		return $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'perfsm\\_%' ORDER BY option_name" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Lists our prefixed options.
	}

	public function test_activation_on_a_fresh_site_adds_no_option() {
		$this->assertSame( array(), $this->perfsm_option_names() );

		Lifecycle::activate();

		$this->assertSame( array(), $this->perfsm_option_names() );
	}

	public function test_deactivation_leaves_all_options_as_they_were() {
		$this->store_all_options();
		$before = $this->perfsm_option_names();

		Lifecycle::deactivate();

		$this->assertSame( $before, $this->perfsm_option_names() );
		foreach ( self::OPTIONS as $name ) {
			$this->assertSame( array( 'stored' => $name ), get_option( $name ) );
		}
	}

	public function test_uninstall_removes_the_four_options_and_perfsm_transients() {
		$this->store_all_options();
		set_transient( 'perfsm_test', 1, HOUR_IN_SECONDS );

		Lifecycle::uninstall_site();

		$this->assertSame( array(), $this->perfsm_option_names() );
		$this->assertFalse( get_transient( 'perfsm_test' ) );
	}

	public function test_uninstall_keeps_everything_when_keep_data_is_ticked() {
		$this->store_all_options();
		Settings::update( array( 'keep_data' => true ) );
		set_transient( 'perfsm_test', 1, HOUR_IN_SECONDS );
		$before = $this->perfsm_option_names();

		Lifecycle::uninstall_site();

		$this->assertSame( $before, $this->perfsm_option_names() );
		$this->assertSame( 1, get_transient( 'perfsm_test' ) );
	}

	public function test_uninstall_leaves_other_plugins_transients_alone() {
		set_transient( 'other_plugin_test', 1, HOUR_IN_SECONDS );

		Lifecycle::uninstall_site();

		$this->assertSame( 1, get_transient( 'other_plugin_test' ) );
	}

	public function test_uninstall_cleans_each_site_of_a_network() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only: runs in the multisite pass of bin/check --gate.' );
		}
		$second = self::factory()->blog->create();

		switch_to_blog( $second );
		$this->store_all_options();
		Lifecycle::uninstall_site();
		$cleaned = $this->perfsm_option_names();
		restore_current_blog();

		$this->assertSame( array(), $cleaned );
	}
}
