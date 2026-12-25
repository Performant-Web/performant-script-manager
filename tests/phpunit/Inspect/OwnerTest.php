<?php
/**
 * Tests of Inspect\Owner: mapping a source URL to its plugin, theme, WordPress or host (SPEC F1, §9 component 8).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Tests\Inspect;

use Performant\ScriptManager\Inspect\Owner;
use WP_UnitTestCase;

/**
 * Covers Owner::of() and Owner::is_active().
 */
class OwnerTest extends WP_UnitTestCase {

	/**
	 * Rows of label, source, expected type, expected slug, expected name.
	 *
	 * @return array<int, array{string, string|false|null, string, string, string}>
	 */
	public function owner_provider() {
		$own_folder = dirname( plugin_basename( PERFSM_FILE ) );
		$own_name   = (string) get_plugin_data( PERFSM_FILE, false, false )['Name'];
		$theme      = get_stylesheet();
		$theme_name = (string) wp_get_theme()->get( 'Name' );

		return array(
			array( 'core script is WordPress', includes_url( 'js/jquery/jquery.min.js' ), 'wordpress', 'wordpress', 'WordPress' ),
			array( 'relative core path is WordPress', '/wp-includes/js/x.js', 'wordpress', 'wordpress', 'WordPress' ),
			array( 'admin script is WordPress', admin_url( 'js/x.js' ), 'wordpress', 'wordpress', 'WordPress' ),
			array( 'plugin file is the plugin', plugins_url( $own_folder . '/js/x.js' ), 'plugin', $own_folder, $own_name ),
			array( 'query string is ignored for the plugin', plugins_url( $own_folder . '/js/x.js' ) . '?ver=1.2', 'plugin', $own_folder, $own_name ),
			array( 'plugin with no header falls back to its folder', plugins_url( 'no-header-plugin/x.js' ), 'plugin', 'no-header-plugin', 'no-header-plugin' ),
			array( 'theme file is the theme', get_theme_root_uri() . '/' . $theme . '/style.css', 'theme', $theme, $theme_name ),
			array( 'CDN file is the host', 'https://cdn.example.com/x.js', 'host', 'cdn.example.com', 'cdn.example.com' ),
			array( 'protocol-relative CDN file is the host', '//cdn.example.com/x.js', 'host', 'cdn.example.com', 'cdn.example.com' ),
			array( 'other file on this site is unknown', site_url( 'random/x.js' ), 'unknown', '', 'This site' ),
			array( 'false source groups other items', false, 'unknown', '', 'No file (groups other items)' ),
			array( 'null source groups other items', null, 'unknown', '', 'No file (groups other items)' ),
			array( 'empty source groups other items', '', 'unknown', '', 'No file (groups other items)' ),
		);
	}

	/**
	 * Each source maps to the expected owner.
	 *
	 * @dataProvider owner_provider
	 *
	 * @param string            $label    What the row checks.
	 * @param string|false|null $src      Source URL as printed.
	 * @param string            $type     Expected owner type.
	 * @param string            $slug     Expected owner slug.
	 * @param string            $name     Expected display name.
	 */
	public function test_of_maps_source_to_owner( string $label, $src, string $type, string $slug, string $name ): void {
		$owner = Owner::of( $src );

		$this->assertSame( $type, $owner['type'], $label );
		$this->assertSame( $slug, $owner['slug'], $label );
		$this->assertSame( $name, $owner['name'], $label );
	}

	/**
	 * A plugin folder with no plugin installed is not active.
	 */
	public function test_is_active_is_false_for_a_deactivated_plugin(): void {
		$owner = Owner::of( plugins_url( 'not-active-plugin/x.js' ) );

		$this->assertFalse( Owner::is_active( $owner ) );
	}

	/**
	 * The plugin this code ships in is active once it is in active_plugins.
	 */
	public function test_is_active_is_true_for_an_active_plugin(): void {
		$file = plugin_basename( PERFSM_FILE );
		update_option( 'active_plugins', array( $file ) );

		$owner = Owner::of( plugins_url( dirname( $file ) . '/js/x.js' ) );

		$this->assertTrue( Owner::is_active( $owner ) );
	}

	/**
	 * The active theme is active; another theme is not.
	 */
	public function test_is_active_for_themes(): void {
		$active = Owner::of( get_theme_root_uri() . '/' . get_stylesheet() . '/style.css' );
		$other  = Owner::of( get_theme_root_uri() . '/not-a-theme/style.css' );

		$this->assertTrue( Owner::is_active( $active ) );
		$this->assertFalse( Owner::is_active( $other ) );
	}

	/**
	 * WordPress and host owners are always active.
	 */
	public function test_is_active_is_true_for_core_and_host(): void {
		$this->assertTrue( Owner::is_active( Owner::of( includes_url( 'js/x.js' ) ) ) );
		$this->assertTrue( Owner::is_active( Owner::of( 'https://cdn.example.com/x.js' ) ) );
	}
}
