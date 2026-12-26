<?php
/**
 * Edge cases from SPEC §12: other plugins are left alone (§6.1), and a style enqueued in the footer is removed.
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Tests\Rules;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Reads wp_options and the plugin folders to prove other plugins are untouched.

use FilesystemIterator;
use Performant\ScriptManager\Rules\Applier;
use Performant\ScriptManager\Rules\Rule;
use Performant\ScriptManager\Rules\Store;
use Performant\ScriptManager\Tests\Lab\ApplierCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Covers the SPEC §12 edge cases that the other Applier tests don't.
 */
class EdgeCasesTest extends ApplierCase {

	/**
	 * Save a live rule with any scope.
	 *
	 * @param string $handle Handle.
	 * @param string $kind   script or style.
	 * @param array  $scope  Scope array.
	 */
	private function add_scoped_rule( string $handle, string $kind, array $scope ): int {
		return Store::add(
			Rule::from_array(
				array(
					'handle' => $handle,
					'kind'   => $kind,
					'scope'  => $scope,
					'state'  => 'live',
					'owner'  => array( 'type' => 'unknown' ),
				)
			)
		);
	}

	/**
	 * The options that belong to other plugins or to WordPress itself, keyed by name.
	 *
	 * @return array<string, string>
	 */
	private function other_options(): array {
		global $wpdb;
		$rows = $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} ORDER BY option_name", ARRAY_A );

		$kept = array();
		foreach ( $rows as $row ) {
			$name = (string) $row['option_name'];
			if ( str_starts_with( $name, 'perfsm_' ) || str_starts_with( $name, '_transient_' ) || str_starts_with( $name, '_site_transient_' ) || 'cron' === $name ) {
				continue;
			}
			$kept[ $name ] = (string) $row['option_value'];
		}

		return $kept;
	}

	/**
	 * MD5 of every file under the plugins folder that is not this plugin, keyed by path.
	 *
	 * @return array<string, string>
	 */
	private function other_plugin_files(): array {
		$own   = trailingslashit( dirname( PERFSM_FILE ) );
		$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WP_PLUGIN_DIR, FilesystemIterator::SKIP_DOTS ) );

		$hashes = array();
		foreach ( $files as $file ) {
			$path = $file->getPathname();
			if ( $file->isFile() && ! str_starts_with( $path, $own ) ) {
				$hashes[ $path ] = (string) md5_file( $path );
			}
		}
		ksort( $hashes );

		return $hashes;
	}

	public function test_a_visitor_and_an_inspect_request_leave_other_plugins_untouched() {
		$post_id = self::factory()->post->create();
		$admin   = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->add_scoped_rule(
			'fx-style',
			'style',
			array(
				'type' => 'page',
				'path' => '/',
			)
		);
		$this->add_scoped_rule(
			'fx-a',
			'script',
			array(
				'type'    => 'pattern',
				'pattern' => '/*',
			)
		);
		$this->add_scoped_rule(
			'fx-remote',
			'script',
			array(
				'type'      => 'post_type',
				'post_type' => 'post',
			)
		);

		// WordPress writes a few options the first time a front page is built; that is core's own setup, not another plugin's.
		$this->load( '/?p=' . $post_id );
		$options_before = $this->other_options();
		$files_before   = $this->other_plugin_files();

		$visitor = $this->load( '/?p=' . $post_id );
		$this->assertNotContains( 'fx-style', $visitor['styles'] );
		$this->assertNotContains( 'fx-a', $visitor['scripts'] );
		$this->assertNotContains( 'fx-remote', $visitor['scripts'] );
		$this->assertSame( array( 'applied', 'applied', 'applied' ), array_column( Applier::outcomes(), 'status' ) );

		$this->assertSame( $options_before, $this->other_options(), 'A visitor request changed another plugin\'s options.' );
		$this->assertSame( $files_before, $this->other_plugin_files(), 'A visitor request changed a file in another plugin.' );

		$this->load( '/?p=' . $post_id . '&perfsm_inspect=1', $admin );

		$this->assertSame( $options_before, $this->other_options(), 'An inspect request changed another plugin\'s options.' );
		$this->assertSame( $files_before, $this->other_plugin_files(), 'An inspect request changed a file in another plugin.' );
	}

	public function test_a_style_enqueued_in_the_footer_is_removed_by_its_rule() {
		$this->add_rule( 'fx-late-style', 'style' );
		$page = $this->load( '/a' );

		$this->assertNotContains( 'fx-late-style', $page['styles'] );
		$this->assertStringNotContainsString( 'fx-late-style-css', $page['html'] );
		$this->assertSame( 'applied', Applier::outcomes()[ array_key_first( Applier::outcomes() ) ]['status'] );
	}

	public function test_a_footer_style_without_a_rule_still_prints() {
		$page = $this->load( '/a' );

		$this->assertContains( 'fx-late-style', $page['styles'] );
		$this->assertStringContainsString( 'fx-late-style-css', $page['html'] );
	}
}
// phpcs:enable
