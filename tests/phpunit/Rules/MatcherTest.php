<?php
/**
 * Tests of Rules\Matcher: path normalising and scope matching (SPEC F2, §12).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Tests\Rules;

use Performant\ScriptManager\Rules\Matcher;
use Performant\ScriptManager\Rules\Rule;
use Performant\ScriptManager\Rules\Store;
use WP_UnitTestCase;

/**
 * Covers Matcher::normalise() and Matcher::matches().
 */
class MatcherTest extends WP_UnitTestCase {

	/**
	 * Rows of label, request URI, home path, expected normalised path.
	 *
	 * @return array<int, array{string, string, string, string}>
	 */
	public function normalise_provider() {
		return array(
			array( 'trailing slash is dropped', '/a/', '/', '/a' ),
			array( 'query string is dropped', '/a?x=1', '/', '/a' ),
			array( 'fragment is dropped', '/a#top', '/', '/a' ),
			array( 'query and trailing slash', '/a/?x=1', '/', '/a' ),
			array( 'case is ignored', '/A', '/', '/a' ),
			array( 'repeated slashes collapse', '//a///b//', '/', '/a/b' ),
			array( 'encoded unicode is decoded', '/caf%C3%A9/', '/', '/café' ),
			array( 'encoded unicode is case-folded', '/CAF%C3%89', '/', '/café' ),
			array( 'empty uri is the homepage', '', '/', '/' ),
			array( 'homepage stays a slash', '/', '/', '/' ),
			array( 'missing leading slash is added', 'a/b', '/', '/a/b' ),
			array( 'home path is removed', '/blog/a/', '/blog', '/a' ),
			array( 'home path alone is the homepage', '/blog', '/blog', '/' ),
			array( 'home path needs a whole segment', '/blogs/a', '/blog', '/blogs/a' ),
			array( 'home path is case-insensitive', '/Blog/A/', '/blog', '/a' ),
			array( 'encoded character is decoded', '/a%20b/', '/', '/a b' ),
		);
	}

	/**
	 * Each row of the provider normalises to the expected path.
	 *
	 * @dataProvider normalise_provider
	 *
	 * @param string $label    What the row checks.
	 * @param string $uri      Request URI.
	 * @param string $home     Home path of the site.
	 * @param string $expected Expected normalised path.
	 */
	public function test_normalise( string $label, string $uri, string $home, string $expected ) {
		$this->assertSame( $expected, Matcher::normalise( $uri, $home ), $label );
	}

	/**
	 * Requests that differ only in slash, query or case compare equal after normalising.
	 */
	public function test_saved_paths_and_requests_compare_equal_after_normalising() {
		$this->assertSame( Matcher::normalise( '/a/' ), Matcher::normalise( '/a?x=1' ) );
		$this->assertSame( Matcher::normalise( '/A' ), Matcher::normalise( '/a' ) );
	}

	/**
	 * Rows of label, scope, request path, post type, expected match.
	 *
	 * @return array<int, array{string, array<string, mixed>, string, ?string, bool}>
	 */
	public function matches_provider() {
		$about = array(
			'type' => 'page',
			'path' => '/about',
		);
		return array(
			array( 'page matches its path', $about, '/about', null, true ),
			array( 'page does not match another path', $about, '/contact', null, false ),
			array(
				'page matches a saved path with a slash',
				array(
					'type' => 'page',
					'path' => '/about/',
				),
				'/about',
				null,
				true,
			),
			array(
				'homepage rule matches the homepage',
				array(
					'type' => 'page',
					'path' => '/',
				),
				'/',
				null,
				true,
			),
			array(
				'homepage rule ignores other pages',
				array(
					'type' => 'page',
					'path' => '/',
				),
				'/x/y',
				null,
				false,
			),
			array(
				'pattern matches nested paths',
				array(
					'type'    => 'pattern',
					'pattern' => '/blog/*',
				),
				'/blog/a/b',
				null,
				true,
			),
			array(
				'pattern matches its base path',
				array(
					'type'    => 'pattern',
					'pattern' => '/blog/*',
				),
				'/blog',
				null,
				true,
			),
			array(
				'pattern does not match a longer word',
				array(
					'type'    => 'pattern',
					'pattern' => '/blog/*',
				),
				'/blogs',
				null,
				false,
			),
			array(
				'pattern is anchored at the start',
				array(
					'type'    => 'pattern',
					'pattern' => '/blog/*',
				),
				'/x/blog/a',
				null,
				false,
			),
			array(
				'star alone matches the homepage',
				array(
					'type'    => 'pattern',
					'pattern' => '*',
				),
				'/',
				null,
				true,
			),
			array(
				'star alone matches any path',
				array(
					'type'    => 'pattern',
					'pattern' => '*',
				),
				'/x/y',
				null,
				true,
			),
			array(
				'pattern has no regex meaning',
				array(
					'type'    => 'pattern',
					'pattern' => '/a.b/*',
				),
				'/axb/c',
				null,
				false,
			),
			array(
				'post type matches the same type',
				array(
					'type'      => 'post_type',
					'post_type' => 'post',
				),
				'/x',
				'post',
				true,
			),
			array(
				'post type does not match a page',
				array(
					'type'      => 'post_type',
					'post_type' => 'post',
				),
				'/x',
				'page',
				false,
			),
			array(
				'post type needs a known type',
				array(
					'type'      => 'post_type',
					'post_type' => 'post',
				),
				'/x',
				null,
				false,
			),
			array(
				'except does not match a listed path',
				array(
					'type'  => 'except',
					'paths' => array( '/shop/' ),
				),
				'/shop',
				null,
				false,
			),
			array(
				'except matches an unlisted path',
				array(
					'type'  => 'except',
					'paths' => array( '/shop/' ),
				),
				'/about',
				null,
				true,
			),
		);
	}

	/**
	 * Each scope matches or misses the request as the row says.
	 *
	 * @dataProvider matches_provider
	 *
	 * @param string               $label     What the row checks.
	 * @param array<string, mixed> $scope     Rule scope.
	 * @param string               $path      Normalised request path.
	 * @param string|null          $post_type Queried post type, or null.
	 * @param bool                 $expected  Whether the scope matches.
	 */
	public function test_matches( string $label, array $scope, string $path, ?string $post_type, bool $expected ) {
		$this->assertSame( $expected, Matcher::matches( $scope, $path, $post_type ), $label );
	}

	/**
	 * A request whose decoded path contains '?' or '#' must not be cut a second time.
	 *
	 * Each request is built with normalise(), as the caller does, so the row tests matches() alone.
	 */
	public function test_encoded_query_marker_does_not_match_shorter_page() {
		$scope = array(
			'type' => 'page',
			'path' => '/a',
		);
		$this->assertFalse( Matcher::matches( $scope, Matcher::normalise( '/a%3Fb' ), null ) );
	}

	/**
	 * A double-encoded space decodes once to '%20' and must not decode again to a space.
	 */
	public function test_double_encoded_space_does_not_match_page_with_space() {
		$scope = array(
			'type' => 'page',
			'path' => '/a b',
		);
		$this->assertFalse( Matcher::matches( $scope, Matcher::normalise( '/a%2520b' ), null ) );
	}

	/**
	 * A non-root home path is removed from the request, then the page rule matches.
	 */
	public function test_page_rule_matches_under_non_root_home_path() {
		$scope = array(
			'type' => 'page',
			'path' => '/about',
		);
		$this->assertTrue( Matcher::matches( $scope, Matcher::normalise( '/blog/about/', '/blog' ), null ) );
	}

	/**
	 * A page saved with accented letters matches the encoded form of the same request.
	 */
	public function test_unicode_page_rule_matches_encoded_request() {
		$scope = array(
			'type' => 'page',
			'path' => Matcher::normalise( '/café' ),
		);
		$this->assertTrue( Matcher::matches( $scope, Matcher::normalise( '/caf%C3%A9/' ), null ) );
	}

	/**
	 * A pattern with accented letters matches the encoded form of the request.
	 */
	public function test_pattern_with_unicode_matches() {
		$scope = array(
			'type'    => 'pattern',
			'pattern' => '/café/*',
		);
		$this->assertTrue( Matcher::matches( $scope, Matcher::normalise( '/caf%C3%A9/x' ), null ) );
	}

	/**
	 * A pattern scope that carries only 'path' is not a pattern scope and matches nothing.
	 */
	public function test_pattern_scope_with_only_path_does_not_match() {
		$scope = array(
			'type' => 'pattern',
			'path' => '/blog/*',
		);
		$this->assertFalse( Matcher::matches( $scope, '/blog/a', null ) );
	}

	/**
	 * Rows of label, scope, matching request path, non-matching request path.
	 *
	 * @return array<string, array{array<string, mixed>, string, string}>
	 */
	public function stored_scope_provider() {
		return array(
			'pattern' => array(
				array(
					'type'    => 'pattern',
					'pattern' => '/shop/*',
				),
				'/shop/a/',
				'/shops',
			),
			'page'    => array(
				array(
					'type' => 'page',
					'path' => '/shop/a',
				),
				'/shop/a/',
				'/shops',
			),
			'except'  => array(
				array(
					'type'  => 'except',
					'paths' => array( '/shops' ),
				),
				'/shop/a/',
				'/shops',
			),
		);
	}

	/**
	 * A rule saved by Store and read back is in the shape Matcher reads.
	 *
	 * @dataProvider stored_scope_provider
	 *
	 * @param array<string, mixed> $scope Rule scope.
	 * @param string               $hit   Request URI the scope covers.
	 * @param string               $miss  Request URI the scope does not cover.
	 */
	public function test_scope_saved_by_store_is_read_by_matcher( array $scope, string $hit, string $miss ) {
		$id   = Store::add( $this->stored_rule( $scope ) );
		$rule = Store::get( $id );

		$this->assertTrue( Matcher::matches( $rule->scope, Matcher::normalise( $hit ), null ) );
		$this->assertFalse( Matcher::matches( $rule->scope, Matcher::normalise( $miss ), null ) );
	}

	/**
	 * A post-type rule saved by Store matches its type only.
	 */
	public function test_post_type_scope_saved_by_store_is_read_by_matcher() {
		$scope = array(
			'type'      => 'post_type',
			'post_type' => 'product',
		);
		$rule  = Store::get( Store::add( $this->stored_rule( $scope ) ) );

		$this->assertTrue( Matcher::matches( $rule->scope, '/x', 'product' ) );
		$this->assertFalse( Matcher::matches( $rule->scope, '/x', 'post' ) );
	}

	/**
	 * A valid rule with the given scope.
	 *
	 * @param array<string, mixed> $scope Rule scope.
	 */
	private function stored_rule( array $scope ): Rule {
		return Rule::from_array(
			array(
				'handle' => 'a-script',
				'kind'   => 'script',
				'scope'  => $scope,
				'state'  => 'test',
				'owner'  => array(
					'type' => 'unknown',
					'slug' => '',
					'name' => '',
				),
			)
		);
	}

	public function test_regex_scope() {
		$scope = array(
			'type'  => 'regex',
			'regex' => '^/shop/',
		);
		$this->assertTrue( Matcher::matches( $scope, '/shop/x', null ) );
		$this->assertFalse( Matcher::matches( $scope, '/blog', null ) );
	}

	public function test_regex_scope_with_a_match_time_error_does_not_match() {
		$scope = array(
			'type'  => 'regex',
			'regex' => '(a+)+$',
		);
		$this->assertFalse( Matcher::matches( $scope, str_repeat( 'a', 40 ) . '!', null ) );
	}
}
