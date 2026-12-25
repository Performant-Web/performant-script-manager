<?php
/**
 * Tests of the lab itself, so a lab bug can't hide a product bug.
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Tests;

use Performant\ScriptManager\Tests\Lab\AssetsFixture;
use Performant\ScriptManager\Tests\Lab\FrontRequest;
use Performant\ScriptManager\Tests\Lab\QueryCounter;
use WP_UnitTestCase;

/**
 * Covers FrontRequest, AssetsFixture and QueryCounter.
 */
class LabTest extends WP_UnitTestCase {

	public function tear_down() {
		AssetsFixture::remove();
		parent::tear_down();
	}

	public function test_fixture_assets_print_in_dependency_order() {
		AssetsFixture::install();
		$page = FrontRequest::get( '/' );

		$this->assertContains( 'fx-b', $page['scripts'] );
		$this->assertContains( 'fx-a', $page['scripts'] );
		$this->assertLessThan( array_search( 'fx-a', $page['scripts'], true ), array_search( 'fx-b', $page['scripts'], true ) );
		$this->assertContains( 'fx-remote', $page['scripts'] );
		$this->assertContains( 'fx-late', $page['scripts'] );
		$this->assertContains( 'fx-style', $page['styles'] );
		$this->assertContains( 'fx-a', $page['styles'] );
		$this->assertStringContainsString( 'id="fx-by-hand"', $page['html'] );
	}

	public function test_without_the_fixture_no_fx_handles_print() {
		$page = FrontRequest::get( '/' );
		foreach ( array_merge( $page['scripts'], $page['styles'] ) as $handle ) {
			$this->assertStringStartsNotWith( 'fx-', $handle );
		}
		$this->assertStringNotContainsString( 'fx-by-hand', $page['html'] );
	}

	public function test_query_counter_counts_one_query() {
		global $wpdb;
		$count = QueryCounter::during(
			static function () use ( $wpdb ) {
				$wpdb->get_var( 'SELECT 1' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Lab self-test.
			}
		);
		$this->assertSame( 1, $count );
	}

	public function test_a_request_as_a_role_sets_the_current_user() {
		FrontRequest::get( '/', 'administrator' );
		$this->assertTrue( current_user_can( 'manage_options' ) );
		$this->assertContains( 'administrator', wp_get_current_user()->roles );
	}

	public function test_a_visitor_request_has_no_user() {
		FrontRequest::get( '/' );
		$this->assertSame( 0, get_current_user_id() );
	}
}
