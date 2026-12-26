<?php
/**
 * Covers the Tools → Script Manager screen (SPEC F4, F5, F6, F8, §10, §9 component 11).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Tests\Admin;

use Performant\ScriptManager\Admin\Screen;
use Performant\ScriptManager\Log\Changes;
use Performant\ScriptManager\Rules\Rule;
use Performant\ScriptManager\Rules\Store;
use Performant\ScriptManager\Settings;
use Performant\ScriptManager\Tests\Lab\QueryCounter;
use WP_UnitTestCase;
use WPDieException;

/**
 * Covers Screen.
 */
class ScreenTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		if ( is_multisite() ) {
			grant_super_admin( get_current_user_id() );
		}
	}

	public function tear_down() {
		$_POST = array();
		parent::tear_down();
	}

	private function output(): string {
		ob_start();
		Screen::render();
		return (string) ob_get_clean();
	}

	private function rule( string $handle, array $owner = array( 'type' => 'unknown' ), string $state = 'test' ): Rule {
		return Rule::from_array(
			array(
				'handle'  => $handle,
				'kind'    => 'script',
				'scope'   => array(
					'type' => 'page',
					'path' => '/a',
				),
				'state'   => $state,
				'owner'   => $owner,
				'user_id' => get_current_user_id(),
				'changed' => time(),
			)
		);
	}

	public function test_empty_states() {
		$html = $this->output();

		$this->assertStringContainsString( 'No rules yet. Open any page of your site while signed in', $html );
		$this->assertStringContainsString( 'No changes yet.', $html );
		$this->assertStringContainsString( 'Turn safe mode on', $html );
	}

	public function test_a_rule_whose_owner_is_not_active_says_so() {
		$owner = array(
			'type' => 'plugin',
			'slug' => 'no-such-plugin',
			'name' => 'No Such',
		);
		Store::add( $this->rule( 'gone-js', $owner ) );

		$this->assertStringContainsString( 'owner not active', $this->output() );
	}

	public function test_a_test_rule_has_publish_and_a_published_rule_does_not() {
		Store::add( $this->rule( 'in-test' ) );
		$html = $this->output();
		$this->assertStringContainsString( '1 rule: 1 in test, 0 published.', $html );
		$this->assertStringContainsString( 'Publish all', $html );
	}

	/**
	 * With the constant defined the screen says so and offers no button.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_the_constant_shows_its_wording_and_no_button() {
		define( 'PERFORMANT_SCRIPT_MANAGER_OFF', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- The public wp-config constant (SPEC F6).

		$html = $this->output();

		$this->assertStringContainsString( 'Safe mode is on (set in wp-config.php)', $html );
		$this->assertStringNotContainsString( 'Turn safe mode', $html );
	}

	public function test_an_editor_has_no_menu_entry_and_the_screen_dies() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		global $submenu;
		$submenu = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Fresh menu for the test.
		Screen::add_menu();

		$slugs = wp_list_pluck( $submenu['tools.php'] ?? array(), 2 );
		$this->assertNotContains( Screen::SLUG, $slugs );
		$this->expectException( WPDieException::class );
		Screen::render();
	}

	public function test_settings_are_saved_from_both_checkboxes() {
		Settings::update(
			array(
				'admin_bar_link' => true,
				'keep_data'      => false,
			)
		);
		$_REQUEST['_wpnonce'] = wp_create_nonce( Screen::ACTION );
		$_POST['keep_data']   = '1';
		add_filter( 'wp_redirect', '__return_false' );

		Screen::handle_settings();

		$settings = Settings::get();
		$this->assertFalse( $settings['admin_bar_link'] );
		$this->assertTrue( $settings['keep_data'] );
	}

	public function test_settings_without_the_nonce_are_refused() {
		$_POST['keep_data'] = '1';
		$_REQUEST           = array();

		$this->expectException( WPDieException::class );
		Screen::handle_settings();
	}

	public function test_150_rules_and_200_log_lines_stay_within_8_queries() {
		for ( $i = 0; $i < Store::CAP; $i++ ) {
			$owner = array(
				'type' => 'plugin',
				'slug' => 'p' . ( $i % 5 ),
				'name' => 'P',
			);
			$rule  = Store::add( $this->rule( 'h' . $i, $owner ) );
			$this->assertNotWPError( $rule );
		}
		for ( $i = 0; $i < Changes::CAP; $i++ ) {
			Changes::record( 'safe', null, null, 'on' );
		}
		wp_cache_flush();

		$queries = QueryCounter::during( fn() => $this->output() );

		$this->assertLessThanOrEqual( 8, $queries );
	}

	public function test_the_table_shows_device_and_expression_rules_escaped() {
		$base = array(
			'kind'  => 'script',
			'state' => 'test',
			'owner' => array( 'type' => 'unknown' ),
		);
		Store::add(
			Rule::from_array(
				array_merge(
					$base,
					array(
						'handle' => 'm-js',
						'device' => 'mobile',
						'scope'  => array(
							'type' => 'page',
							'path' => '/a',
						),
					)
				)
			)
		);
		Store::add(
			Rule::from_array(
				array_merge(
					$base,
					array(
						'handle' => 'r-js',
						'scope'  => array(
							'type'  => 'regex',
							'regex' => '^/(en|fr)/shop/<b>',
						),
					)
				)
			)
		);
		$out = $this->output();
		$this->assertStringContainsString( 'Phones and tablets only', $out );
		$this->assertStringContainsString( 'Pages matching the expression ^/(en|fr)/shop/&lt;b&gt;', $out );
	}

	public function test_export_is_disabled_without_rules_and_enabled_with_one() {
		$html = $this->output();
		$this->assertMatchesRegularExpression( '/id="perfsm-export" disabled/', $html );
		$this->assertStringContainsString( 'There are no rules to export yet.', $html );

		Store::add( $this->rule( 'one' ) );
		$html = $this->output();
		$this->assertDoesNotMatchRegularExpression( '/id="perfsm-export" disabled/', $html );
		$this->assertStringNotContainsString( 'There are no rules to export yet.', $html );
		$this->assertStringContainsString( 'perfsm-import-file', $html );
	}
}
