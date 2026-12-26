<?php
/**
 * Covers the personal-data exporter, eraser and policy text (SPEC §13).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Tests\Log;

use Performant\ScriptManager\Log\Changes;
use Performant\ScriptManager\Log\Privacy;
use Performant\ScriptManager\Rules\Rule;
use Performant\ScriptManager\Rules\Store;
use WP_UnitTestCase;

/**
 * Covers Privacy.
 */
class PrivacyTest extends WP_UnitTestCase {

	/**
	 * User A's id.
	 *
	 * @var int
	 */
	private int $a;

	/**
	 * User B's id.
	 *
	 * @var int
	 */
	private int $b;

	public function set_up(): void {
		parent::set_up();
		$this->a = self::factory()->user->create(
			array(
				'role'       => 'administrator',
				'user_email' => 'a@example.org',
			)
		);
		$this->b = self::factory()->user->create(
			array(
				'role'       => 'administrator',
				'user_email' => 'b@example.org',
			)
		);
	}

	private function rule( string $handle, int $user_id ): Rule {
		return Rule::from_array(
			array(
				'handle'  => $handle,
				'kind'    => 'script',
				'scope'   => array(
					'type' => 'page',
					'path' => '/x',
				),
				'state'   => 'test',
				'owner'   => array( 'type' => 'unknown' ),
				'user_id' => $user_id,
				'changed' => time(),
			)
		);
	}

	/**
	 * Three log lines and one rule by A, one line and one rule by B.
	 */
	private function seed(): void {
		wp_set_current_user( $this->a );
		$a_id = Store::add( $this->rule( 'a-one', $this->a ) );
		$a    = Store::get( $a_id );
		Changes::record( 'save', null, $a );
		Changes::record( 'publish', $a, $a->with( array( 'state' => 'live' ) ) );

		wp_set_current_user( $this->b );
		$b_id = Store::add( $this->rule( 'b-one', $this->b ) );
		Changes::record( 'save', null, Store::get( $b_id ) );

		wp_set_current_user( $this->a );
		Changes::record( 'safe', null, null );
		wp_set_current_user( 0 );
	}

	/**
	 * The items of one group in an export.
	 *
	 * @param array<string, mixed> $export Exporter result.
	 * @param string               $group  Group id.
	 * @return array<int, array<string, mixed>>
	 */
	private function group( array $export, string $group ): array {
		return array_values( array_filter( $export['data'], static fn( array $item ): bool => $group === $item['group_id'] ) );
	}

	public function test_export_lists_the_users_log_lines_in_order_and_their_rules() {
		$this->seed();

		$export = Privacy::export( 'a@example.org' );
		$this->assertTrue( $export['done'] );
		$log = $this->group( $export, 'perfsm-log' );
		$this->assertCount( 3, $log );
		$ids = array_map( static fn( array $item ): string => $item['item_id'], $log );
		$this->assertSame( array( 'perfsm-log-1', 'perfsm-log-2', 'perfsm-log-4' ), $ids );
		$this->assertSame( 'Script Manager change log', $log[0]['group_label'] );
		$this->assertSame( 'Change', $log[0]['data'][1]['name'] );
		$this->assertSame( 'a-one (script)', $log[0]['data'][2]['value'] );
		$this->assertSame( '', $log[2]['data'][2]['value'] );

		$rules = $this->group( $export, 'perfsm-rules' );
		$this->assertCount( 1, $rules );
		$this->assertSame( 'a-one (script)', $rules[0]['data'][0]['value'] );

		$this->assertCount( 1, $this->group( Privacy::export( 'b@example.org' ), 'perfsm-log' ) );
		$this->assertSame( array(), Privacy::export( 'nobody@example.org' )['data'] );
	}

	public function test_erase_sets_user_zero_on_the_users_lines_and_rules_only() {
		$this->seed();
		$fired = did_action( 'perfsm_rules_changed' );

		$result = Privacy::erase( 'a@example.org' );
		$this->assertTrue( $result['items_removed'] );
		$this->assertFalse( $result['items_retained'] );
		$this->assertTrue( $result['done'] );
		$this->assertSame( $fired, did_action( 'perfsm_rules_changed' ) );

		$lines = Changes::lines();
		$this->assertCount( 4, $lines );
		foreach ( $lines as $line ) {
			$expected = 'b-one' === ( $line['after']['handle'] ?? '' ) ? $this->b : 0;
			$this->assertSame( $expected, $line['user_id'] );
			foreach ( array( 'before', 'after' ) as $key ) {
				if ( is_array( $line[ $key ] ) ) {
					$this->assertSame( $expected, $line[ $key ]['user_id'] );
				}
			}
		}
		foreach ( Store::all() as $rule ) {
			$this->assertSame( 'b-one' === $rule->handle ? $this->b : 0, $rule->user_id );
		}
		$this->assertSame( array(), $this->group( Privacy::export( 'a@example.org' ), 'perfsm-log' ) );
	}

	public function test_erase_of_unknown_email_changes_nothing() {
		$this->seed();
		$log   = get_option( Changes::OPTION );
		$rules = get_option( Store::OPTION );

		$result = Privacy::erase( 'nobody@example.org' );
		$this->assertFalse( $result['items_removed'] );
		$this->assertTrue( $result['done'] );
		$this->assertSame( $log, get_option( Changes::OPTION ) );
		$this->assertSame( $rules, get_option( Store::OPTION ) );
	}

	public function test_exporter_and_eraser_are_registered() {
		$exporters = apply_filters( 'wp_privacy_personal_data_exporters', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's filter, applied by the test.
		$erasers   = apply_filters( 'wp_privacy_personal_data_erasers', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's filter, applied by the test.
		$this->assertSame( 'Performant Script Manager', $exporters['performant-script-manager']['exporter_friendly_name'] );
		$this->assertSame( 'Performant Script Manager', $erasers['performant-script-manager']['eraser_friendly_name'] );
		$this->assertIsCallable( $exporters['performant-script-manager']['callback'] );
		$this->assertIsCallable( $erasers['performant-script-manager']['callback'] );
	}

	public function test_policy_text_is_suggested_on_admin_init() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-privacy-policy-content.php';
		wp_set_current_user( $this->a );
		set_current_screen( 'dashboard' );
		$this->assertSame( 10, has_action( 'admin_init', array( Privacy::class, 'add_policy_text' ) ) );
		// Only our callback: core's would check for updates over the network. The hooks are restored after the test.
		remove_all_actions( 'admin_init' );
		add_action( 'admin_init', array( Privacy::class, 'add_policy_text' ) );
		do_action( 'admin_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's hook, fired by the test.

		$suggested = \WP_Privacy_Policy_Content::get_suggested_policy_text();
		$this->assertContains( 'Performant Script Manager', wp_list_pluck( $suggested, 'plugin_name' ) );
		$this->assertStringContainsString( 'Performant Script Manager', implode( ' ', wp_list_pluck( $suggested, 'policy_text' ) ) );
		set_current_screen( 'front' );
	}

	public function test_import_line_is_exported_and_erased() {
		wp_set_current_user( $this->a );
		$id = Store::add( $this->rule( 'imp-one', $this->a ) );
		Changes::record_batch(
			'import',
			array(
				array(
					'rule_id' => $id,
					'before'  => null,
					'after'   => Store::get( $id )->to_array(),
				),
			),
			'1 added, 0 skipped'
		);
		wp_set_current_user( 0 );

		$this->assertCount( 1, $this->group( Privacy::export( 'a@example.org' ), 'perfsm-log' ) );
		Privacy::erase( 'a@example.org' );
		$line = Changes::lines()[0];
		$this->assertSame( 0, $line['user_id'] );
		$this->assertSame( 0, $line['items'][0]['after']['user_id'] );
		$this->assertCount( 0, $this->group( Privacy::export( 'a@example.org' ), 'perfsm-log' ) );
	}
}
