<?php
/**
 * Covers the change log (SPEC F5).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Tests\Log;

use Performant\ScriptManager\Admin\Wording;
use Performant\ScriptManager\Log\Changes;
use Performant\ScriptManager\Rules\Rule;
use WP_UnitTestCase;

/**
 * Covers Changes::record() and lines().
 */
class ChangesTest extends WP_UnitTestCase {

	private function rule(): Rule {
		return Rule::from_array(
			array(
				'id'     => 1,
				'handle' => 'a-script',
				'kind'   => 'script',
				'scope'  => array(
					'type' => 'page',
					'path' => '/x',
				),
				'state'  => 'test',
				'owner'  => array( 'type' => 'unknown' ),
			)
		);
	}

	public function test_cap_drops_lowest_id_and_lines_are_newest_first() {
		for ( $i = 0; $i < 201; $i++ ) {
			Changes::record( 'save', null, $this->rule() );
		}
		$lines = Changes::lines();
		$this->assertCount( 200, $lines );
		$this->assertSame( 201, $lines[0]['id'] );
		$this->assertSame( 2, $lines[199]['id'] );
		$this->assertCount( 5, Changes::lines( 5 ) );
	}

	public function test_log_is_not_autoloaded_and_stores_the_user() {
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user );
		Changes::record( 'save', null, $this->rule(), 'needed by fx-a' );

		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- reading autoload is the test.
		$this->assertContains(
			$wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Changes::OPTION ) ),
			array( 'off', 'no' )
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		$line = Changes::lines()[0];
		$this->assertSame( $user, $line['user_id'] );
		$this->assertSame( 'needed by fx-a', $line['note'] );
		$this->assertNull( $line['before'] );
		$this->assertSame( 1, $line['rule_id'] );
	}

	public function test_batch_line_shows_skipped_from_data_not_from_the_note() {
		$item = array(
			'rule_id' => 1,
			'before'  => null,
			'after'   => $this->rule()->to_array(),
		);
		Changes::record_batch( 'import', array( $item ), 'autre texte, pas en anglais', 1 );
		Changes::record_batch( 'import', array( $item ), '1 added, 0 skipped', 0 );

		$lines = Changes::lines();
		$this->assertSame( 0, $lines[0]['skipped'] );
		$this->assertStringNotContainsString( '(', Wording::what( $lines[0] ) );
		$this->assertSame( 1, $lines[1]['skipped'] );
		$this->assertStringContainsString( '(1 skipped)', Wording::what( $lines[1] ) );
	}

	public function test_batch_line_without_the_key_reads_as_none_skipped() {
		$item = array(
			'rule_id' => 1,
			'before'  => null,
			'after'   => $this->rule()->to_array(),
		);
		Changes::record_batch( 'import', array( $item ), '2 added, 4 skipped' );
		$line = Changes::lines()[0];
		unset( $line['skipped'] );

		$this->assertStringNotContainsString( 'skipped', Wording::what( $line ) );
	}
}
