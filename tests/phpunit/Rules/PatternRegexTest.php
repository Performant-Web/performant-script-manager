<?php
/**
 * Covers regular-expression scopes (SPEC F12).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Tests\Rules;

use Performant\ScriptManager\Rules\Pattern;
use WP_Error;
use WP_UnitTestCase;

/**
 * Covers Pattern.
 */
class PatternRegexTest extends WP_UnitTestCase {

	/**
	 * The host's pcre.backtrack_limit before the test; tear_down() puts it back.
	 *
	 * @var string
	 */
	private string $original_limit = '';

	public function set_up() {
		parent::set_up();
		$this->original_limit = (string) ini_get( 'pcre.backtrack_limit' );
	}

	public function tear_down() {
		ini_set( 'pcre.backtrack_limit', $this->original_limit ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Test isolation: put back what the host had.
		Pattern::reset();
		parent::tear_down();
	}

	public function test_matches_and_misses() {
		$this->assertTrue( Pattern::matches_regex( '^/(en|fr)/shop/', '/fr/shop/a' ) );
		$this->assertFalse( Pattern::matches_regex( '^/(en|fr)/shop/', '/de/shop' ) );
	}

	public function test_case_insensitive() {
		$this->assertTrue( Pattern::matches_regex( '^/Shop/', '/shop/x' ) );
	}

	public function test_hash_in_expression() {
		$this->assertTrue( Pattern::check_regex( 'a#b' ) );
		$this->assertTrue( Pattern::matches_regex( '/a#b', '/a#b' ) );
	}

	public function test_unicode_path() {
		$this->assertTrue( Pattern::matches_regex( '^/über/', '/über/' ) );
		$this->assertTrue( Pattern::matches_regex( '^/über', '/über' ) );
	}

	public function test_invalid_expression_refused() {
		$check = Pattern::check_regex( '(' );
		$this->assertWPError( $check );
		$this->assertSame( 'perfsm_invalid', $check->get_error_code() );
		$this->assertStringContainsString( 'This expression is not valid', $check->get_error_message() );
	}

	public function test_empty_refused() {
		foreach ( array( '', '   ' ) as $expr ) {
			$check = Pattern::check_regex( $expr );
			$this->assertWPError( $check );
			$this->assertStringContainsString( 'Enter an expression', $check->get_error_message() );
		}
	}

	public function test_match_everything_refused() {
		$check = Pattern::check_regex( '.*' );
		$this->assertWPError( $check );
		$this->assertStringContainsString( 'matches every page', $check->get_error_message() );
	}

	public function test_length_cap() {
		$check = Pattern::check_regex( '^/' . str_repeat( 'a', 199 ) );
		$this->assertWPError( $check );
		$this->assertSame( 'Expressions are limited to 200 characters.', $check->get_error_message() );
		$this->assertTrue( Pattern::check_regex( '^/' . str_repeat( 'a', 198 ) ) );
	}

	public function test_catastrophic_backtracking_is_an_error_and_restores_the_limit() {
		$limit  = ini_get( 'pcre.backtrack_limit' );
		$result = Pattern::matches_regex( '(a+)+$', str_repeat( 'a', 40 ) . '!' );

		$this->assertWPError( $result );
		$this->assertSame( 'perfsm_pattern_error', $result->get_error_code() );
		$this->assertSame( $limit, ini_get( 'pcre.backtrack_limit' ) );
	}

	/**
	 * (a+)+!|a+ on 16 a's matches under a 1,000,000 limit, but only after more than 10,000 backtracks.
	 * So an error here proves our match ran under the lowered limit; the host's setting stays as it was.
	 */
	public function test_limit_is_lowered_during_the_match() {
		ini_set( 'pcre.backtrack_limit', '1000000' ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Test setup: the host's usual limit.
		$result = Pattern::matches_regex( '(a+)+!|a+', str_repeat( 'a', 16 ) );

		$this->assertWPError( $result );
		$this->assertSame( 'perfsm_pattern_error', $result->get_error_code() );
		$this->assertSame( '1000000', ini_get( 'pcre.backtrack_limit' ) );
	}

	public function test_a_lower_host_limit_is_never_changed() {
		ini_set( 'pcre.backtrack_limit', '5000' ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Test setup: a host with a lower limit.
		Pattern::matches_regex( '(a+)+$', str_repeat( 'a', 40 ) . '!' );

		$this->assertSame( '5000', ini_get( 'pcre.backtrack_limit' ) );
	}

	public function test_result_is_memoised() {
		$this->assertInstanceOf( WP_Error::class, Pattern::matches_regex( '(a+)+$', str_repeat( 'a', 40 ) . '!' ) );
		$this->assertNotNull( Pattern::error_for( '(a+)+$', str_repeat( 'a', 40 ) . '!' ) );
	}
}
