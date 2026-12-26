<?php
/**
 * Covers the query budget for a visitor (SPEC §10).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Tests\Rules;

use Performant\ScriptManager\Rules\Pattern;
use Performant\ScriptManager\Rules\Rule;
use Performant\ScriptManager\Rules\State;
use Performant\ScriptManager\Rules\Store;
use Performant\ScriptManager\Transfer\Exporter;
use Performant\ScriptManager\Transfer\Importer;
use Performant\ScriptManager\Tests\Lab\ApplierCase;
use Performant\ScriptManager\Tests\Lab\FrontRequest;
use Performant\ScriptManager\Tests\Lab\QueryCounter;

/**
 * Covers the queries Applier adds.
 */
class BudgetTest extends ApplierCase {

	/**
	 * Queries a visitor's page load costs with the Applier booted, beyond the same load without it.
	 *
	 * @param string $path Path to load.
	 */
	private function extra_queries( string $path ): int {
		$cold = static function (): void {
			wp_cache_flush();
			wp_load_alloptions();
		};

		$this->load( $path ); // Warm-up: the first load of a process costs queries of its own.
		$cold();
		$with = QueryCounter::during( fn() => $this->load( $path ) );
		$cold();
		$without = QueryCounter::during( fn() => FrontRequest::get( $path ) );

		return $with - $without;
	}

	public function test_no_rules_adds_no_queries() {
		$this->assertSame( 0, $this->extra_queries( '/a' ) );
	}

	public function test_safe_mode_adds_no_queries() {
		$this->add_rule( 'fx-style', 'style' );
		State::set_safe( true );

		$this->assertSame( 0, $this->extra_queries( '/a' ) );
	}

	public function test_150_rules_that_do_not_match_add_no_queries() {
		for ( $i = 0; $i < 150; $i++ ) {
			$this->add_rule( 'fx-style', 'style', '/page-' . $i );
		}

		$this->assertSame( 0, $this->extra_queries( '/a' ) );
	}

	public function test_test_only_rules_add_no_queries_for_a_visitor() {
		$this->add_rule( 'fx-style', 'style', '/a', 'test' );

		$this->assertSame( 0, $this->extra_queries( '/a' ) );
	}

	public function test_a_matching_page_adds_at_most_one_query() {
		$this->add_rule( 'fx-style', 'style', '/a' );

		$this->assertLessThanOrEqual( 1, $this->extra_queries( '/a' ) );
	}

	public function test_a_device_rule_adds_no_more_queries_than_an_all_rule() {
		$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Mobile/15E148';

		$id  = $this->add_rule( 'fx-style', 'style', '/a' );
		$all = $this->extra_queries( '/a' );
		Store::update( Store::get( $id )->with( array( 'device' => 'mobile' ) ) );

		$this->assertLessThanOrEqual( $all, $this->extra_queries( '/a' ) );
		unset( $_SERVER['HTTP_USER_AGENT'] );
	}

	public function test_a_matching_regex_rule_adds_at_most_one_query() {
		\Performant\ScriptManager\Rules\Store::add(
			\Performant\ScriptManager\Rules\Rule::from_array(
				array(
					'handle' => 'fx-style',
					'kind'   => 'style',
					'scope'  => array(
						'type'  => 'regex',
						'regex' => '^/a',
					),
					'state'  => 'live',
					'owner'  => array( 'type' => 'unknown' ),
				)
			)
		);

		$this->assertLessThanOrEqual( 1, $this->extra_queries( '/a' ) );
	}

	public function test_a_pattern_rule_costs_no_more_than_a_single_handle_rule() {
		$this->add_rule( 'wc-cart' );
		$single = $this->extra_queries( '/a' );
		\Performant\ScriptManager\Rules\Store::delete( \Performant\ScriptManager\Rules\Store::all( false )[0]->id );
		$this->add_rule( 'wc-*' );

		$this->assertSame( $single, $this->extra_queries( '/a' ) );
	}

	/**
	 * The v0.2 worst case (SPEC §10): 150 live rules, 20 of them 200-character expressions that do not match,
	 * 10 handle patterns and 10 device rules, the rest exact pages.
	 */
	private function add_v02_rules(): void {
		for ( $i = 0; $i < 150; $i++ ) {
			$scope  = array(
				'type' => 'page',
				'path' => '/page-' . $i,
			);
			$handle = 'fx-style';
			$device = 'all';
			if ( $i < 20 ) {
				$scope = array(
					'type'  => 'regex',
					'regex' => '^/' . str_repeat( 'z', 195 ) . sprintf( '%02d', $i ) . '$',
				);
			} elseif ( $i < 30 ) {
				$handle = 'fx-*';
			} elseif ( $i < 40 ) {
				$device = 'mobile';
			}
			Store::add(
				Rule::from_array(
					array(
						'handle' => $handle,
						'kind'   => 'style',
						'scope'  => $scope,
						'device' => $device,
						'state'  => 'live',
						'owner'  => array( 'type' => 'unknown' ),
					)
				)
			);
		}
	}

	public function test_150_rules_with_20_expressions_add_at_most_one_query() {
		$this->add_v02_rules();
		$this->assertSame( 150, Store::count() );

		$this->assertLessThanOrEqual( 1, $this->extra_queries( '/a' ) );
	}

	public function test_each_of_the_20_expressions_is_tested_once_per_request() {
		$this->add_v02_rules();
		$this->load( '/a' );

		// Pattern keeps one result per expression and path; a second test of the same pair would reuse it.
		// 20 entries after the request means 20 expressions were each tested on the one path, and no more.
		$memo = ( new \ReflectionClass( Pattern::class ) )->getProperty( 'memo' );
		$memo->setAccessible( true );
		$this->assertCount( 20, $memo->getValue() );
	}

	/**
	 * A visitor request never loads the export and import classes (SPEC §10).
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_a_visitor_request_loads_neither_transfer_class() {
		$this->add_v02_rules();
		$this->load( '/a' );

		$this->assertFalse( class_exists( Exporter::class, false ) );
		$this->assertFalse( class_exists( Importer::class, false ) );
	}
}
