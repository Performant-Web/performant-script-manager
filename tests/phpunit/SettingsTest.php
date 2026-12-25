<?php
/**
 * Covers the one settings option (SPEC §9 Data).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Tests;

use Performant\ScriptManager\Settings;
use WP_UnitTestCase;

/**
 * Covers the settings option.
 */
class SettingsTest extends WP_UnitTestCase {

	public function test_defaults_when_nothing_is_stored() {
		$this->assertSame(
			array(
				'admin_bar_link' => true,
				'safe_mode'      => false,
				'keep_data'      => false,
			),
			Settings::get()
		);
	}

	public function test_unknown_keys_are_dropped() {
		Settings::update(
			array(
				'safe_mode' => true,
				'unknown'   => 'x',
			)
		);

		$this->assertArrayNotHasKey( 'unknown', Settings::get() );
		$this->assertTrue( Settings::get()['safe_mode'] );
	}

	public function test_values_are_cast_to_bool() {
		Settings::update(
			array(
				'admin_bar_link' => 0,
				'keep_data'      => '1',
			)
		);

		$this->assertFalse( Settings::get()['admin_bar_link'] );
		$this->assertTrue( Settings::get()['keep_data'] );
	}

	public function test_option_is_stored_without_autoload() {
		global $wpdb;
		Settings::update( array( 'safe_mode' => true ) );

		// Read the column directly: the options cache would hide what the database holds.
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Settings::OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Checks the stored autoload flag.
		// WordPress 6.6+ writes "off" (older cores "no"); either way it is not an autoloaded value.
		$this->assertContains( $autoload, array( 'off', 'no', 'auto-off' ) );
	}

	public function test_no_write_when_nothing_changes() {
		Settings::update( array( 'safe_mode' => false ) );

		$this->assertFalse( get_option( Settings::OPTION, false ) );
	}
}
