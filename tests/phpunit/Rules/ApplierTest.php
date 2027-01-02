<?php
/**
 * Covers Rules\Applier on a front-end request (SPEC F2-F4, F7, §6.8).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Tests\Rules;

use Performant\ScriptManager\Rules\Applier;
use Performant\ScriptManager\Tests\Lab\ApplierCase;

/**
 * Covers Applier.
 */
class ApplierTest extends ApplierCase {

	public function test_a_page_rule_removes_the_style_on_that_page_only() {
		$this->add_rule( 'fx-style', 'style', '/a' );

		$this->assertNotContains( 'fx-style', $this->load( '/a' )['styles'] );
		$this->assertContains( 'fx-style', $this->load( '/b' )['styles'] );
	}

	public function test_the_footer_pass_removes_an_asset_enqueued_late() {
		$this->add_rule( 'fx-late' );

		$this->assertNotContains( 'fx-late', $this->load( '/a' )['scripts'] );
		$this->assertSame( 'applied', Applier::outcomes()[ array_key_first( Applier::outcomes() ) ]['status'] );
	}

	public function test_the_handle_stays_registered() {
		$this->add_rule( 'fx-style', 'style' );
		$this->load( '/a' );

		$this->assertTrue( wp_style_is( 'fx-style', 'registered' ) );
	}

	public function test_a_script_rule_leaves_the_style_with_the_same_handle() {
		$this->add_rule( 'fx-a', 'script' );
		$page = $this->load( '/a' );

		$this->assertNotContains( 'fx-a', $page['scripts'] );
		$this->assertContains( 'fx-a', $page['styles'] );
	}

	public function test_nothing_applies_in_the_admin() {
		$this->add_rule( 'fx-style', 'style' );
		$this->setExpectedDeprecated( 'print_emoji_styles' );

		/*
		 * In the admin, core never turns a missing page into a 404, so on multisite (pretty permalinks) /a stays
		 * a singular query with no post, and feed_links_extra() on WordPress 6.8 reads $post->comment_count
		 * on null. A real page at /a keeps the simulated load valid on every supported version.
		 */
		self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_name'   => 'a',
				'post_status' => 'publish',
			)
		);
		set_current_screen( 'dashboard' );

		$this->assertContains( 'fx-style', $this->load( '/a' )['styles'] );
		set_current_screen( 'front' );
	}

	public function test_nothing_applies_in_an_ajax_request() {
		$this->add_rule( 'fx-style', 'style' );
		add_filter( 'wp_doing_ajax', '__return_true' );

		$this->assertContains( 'fx-style', $this->load( '/a' )['styles'] );
		remove_filter( 'wp_doing_ajax', '__return_true' );
	}

	public function test_nothing_applies_in_a_cron_request() {
		$this->add_rule( 'fx-style', 'style' );
		add_filter( 'wp_doing_cron', '__return_true' );

		$this->assertContains( 'fx-style', $this->load( '/a' )['styles'] );
		remove_filter( 'wp_doing_cron', '__return_true' );
	}

	// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulating the login screen.
	public function test_nothing_applies_on_the_login_screen() {
		$this->add_rule( 'fx-style', 'style' );
		$GLOBALS['pagenow'] = 'wp-login.php';

		$this->assertContains( 'fx-style', $this->load( '/a' )['styles'] );
		$GLOBALS['pagenow'] = 'index.php';
	}
	// phpcs:enable

	/**
	 * A constant can't be undone, so the REST request gets its own process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_nothing_applies_in_a_rest_request() {
		define( 'REST_REQUEST', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own constant.
		$this->add_rule( 'fx-style', 'style' );

		$this->assertContains( 'fx-style', $this->load( '/a' )['styles'] );
	}

	public function test_view_without_rules_needs_the_nonce_and_the_capability() {
		$this->add_rule( 'fx-style', 'style' );
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$nonce = wp_create_nonce( Applier::NONCE_ACTION );

		$this->assertContains( 'fx-style', $this->load( '/a?perfsm_norules=1&_wpnonce=' . $nonce, $admin )['styles'] );
		$this->assertNotContains( 'fx-style', $this->load( '/a?perfsm_norules=1', $admin )['styles'] );
		$this->assertNotContains( 'fx-style', $this->load( '/a?perfsm_norules=1&_wpnonce=bad', $admin )['styles'] );

		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor );
		$nonce = wp_create_nonce( Applier::NONCE_ACTION );
		$this->assertNotContains( 'fx-style', $this->load( '/a?perfsm_norules=1&_wpnonce=' . $nonce, $editor )['styles'] );
	}
}
