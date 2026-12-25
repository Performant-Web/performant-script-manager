<?php
/**
 * Covers the admin-bar link and the panel's assets and data (SPEC F1, §6.5, §9 component 9).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Tests\Inspect;

use Performant\ScriptManager\Inspect\Collector;
use Performant\ScriptManager\Inspect\Panel;
use Performant\ScriptManager\Settings;
use Performant\ScriptManager\Tests\Lab\ApplierCase;

/**
 * Covers Panel.
 */
class PanelTest extends ApplierCase {

	public function tear_down() {
		Collector::reset();
		Panel::reset();
		unset( $_GET['perfsm_inspect'] );
		set_current_screen( 'front' );
		parent::tear_down();
	}

	/**
	 * Load a page in inspect mode as a new user; returns the page output.
	 *
	 * @param string      $role  Role, or '' for a visitor.
	 * @param string|null $nonce Nonce to send; null makes a valid one.
	 */
	private function inspect( string $role = 'administrator', ?string $nonce = null ): string {
		$user = '' === $role ? 0 : self::factory()->user->create( array( 'role' => $role ) );
		wp_set_current_user( $user );
		$nonce                  = $nonce ?? wp_create_nonce( 'perfsm_inspect' );
		$_GET['perfsm_inspect'] = $nonce;
		Collector::reset();
		Panel::reset();
		Collector::boot();
		Panel::boot();

		return $this->load( '/?perfsm_inspect=' . rawurlencode( $nonce ), $user ? $user : null )['html'];
	}

	/**
	 * The admin-bar node for a user, or null.
	 *
	 * @param string $role Role.
	 */
	private function node( string $role ): ?object {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		Panel::reset();
		Panel::boot();
		require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';
		$bar = new \WP_Admin_Bar();
		do_action_ref_array( 'admin_bar_menu', array( &$bar ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's hook, fired by the test.

		return $bar->get_node( 'perfsm-inspect' );
	}

	public function test_admin_bar_node_for_an_administrator() {
		$node = $this->node( 'administrator' );
		$this->assertNotNull( $node );
		$this->assertSame( 'Scripts on this page', $node->title );
		$this->assertStringContainsString( 'perfsm_inspect=', $node->href );
	}

	public function test_no_node_for_an_editor_or_with_the_setting_off_or_in_admin() {
		$this->assertNull( $this->node( 'editor' ) );

		Settings::update( array( 'admin_bar_link' => false ) );
		$this->assertNull( $this->node( 'administrator' ) );
		Settings::update( array( 'admin_bar_link' => true ) );

		set_current_screen( 'dashboard' );
		$this->assertNull( $this->node( 'administrator' ) );
	}

	public function test_inspect_mode_enqueues_the_panel_and_prints_the_items() {
		$html = $this->inspect();
		$this->assertTrue( wp_script_is( 'perfsm-panel', 'enqueued' ) );
		$this->assertTrue( wp_style_is( 'perfsm-panel', 'enqueued' ) );
		$this->assertMatchesRegularExpression( '#<script type="application/json" id="perfsm-panel-data">(.*?)</script>#s', $html );
		preg_match( '#id="perfsm-panel-data">(.*?)</script>#s', $html, $m );
		$data = json_decode( $m[1], true );
		$this->assertSame( Collector::items(), $data['items'] );
		$this->assertNotEmpty( $data['items'] );
		$this->assertStringNotContainsString( 'fxInline', $m[1] );
	}

	public function test_the_data_holds_the_path_the_post_type_and_the_public_post_types() {
		$post = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user );
		$nonce                  = wp_create_nonce( 'perfsm_inspect' );
		$_GET['perfsm_inspect'] = $nonce;
		Collector::reset();
		Panel::reset();
		Collector::boot();
		Panel::boot();
		$url  = '/?p=' . $post . '&perfsm_inspect=' . rawurlencode( $nonce );
		$html = $this->load( $url, $user )['html'];
		preg_match( '#id="perfsm-panel-data">(.*?)</script>#s', $html, $m );
		$data = json_decode( $m[1], true );
		$this->assertSame( Collector::context()['path'], $data['path'] );
		$this->assertSame( 'post', $data['postType'] );
		$names = wp_list_pluck( $data['postTypes'], 'name' );
		$this->assertContains( 'post', $names );
		$this->assertContains( 'page', $names );
	}

	public function test_nothing_for_a_visitor_an_editor_or_a_wrong_nonce() {
		foreach ( array( array( '', null ), array( 'editor', null ), array( 'administrator', 'wrong' ) ) as $case ) {
			$html = $this->inspect( $case[0], $case[1] );
			$this->assertFalse( wp_script_is( 'perfsm-panel', 'enqueued' ), $case[0] );
			$this->assertFalse( wp_style_is( 'perfsm-panel', 'enqueued' ), $case[0] );
			$this->assertStringNotContainsString( 'perfsm-panel-data', $html, $case[0] );
		}
	}
}
