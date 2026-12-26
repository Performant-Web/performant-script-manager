<?php
/**
 * Keeps readme.txt in step with the code: its sections exist, and the messages it quotes are the ones the code shows.
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Tests;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use WP_UnitTestCase;

/**
 * Covers readme.txt (SPEC §13, design-guidance 14 and 15).
 */
class ReadmeTest extends WP_UnitTestCase {

	// The code's own wording, with the placeholder as printf() sees it.
	private const CAP_MESSAGE   = 'This site already has 150 rules, the most it can keep. Delete one before adding another.';
	private const STALE_MESSAGE = 'This rule changed again in log line %d. Undo that change first.';
	private const CACHE_MESSAGE = 'If a page cache is on, purge it so visitors get the change.';

	private function readme(): string {
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/readme.txt' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads our own file.
	}

	private function source(): string {
		$text  = '';
		$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( dirname( __DIR__, 2 ) . '/src' ) );
		foreach ( $files as $file ) {
			if ( 'php' === $file->getExtension() ) {
				$text .= file_get_contents( $file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads our own source.
			}
		}
		return $text;
	}

	public function test_the_device_rule_faqs_exist() {
		$this->assertStringContainsString( '= What counts as a phone or tablet? =', $this->readme() );
		$this->assertStringContainsString( '= Device rules and page caches =', $this->readme() );
	}

	public function test_the_v02_faqs_and_changelog_exist() {
		foreach ( array( '= What may a URL expression contain? =', '= What does a handle pattern match? =', '= What is in an export file? =', '= 0.2.0 =' ) as $heading ) {
			$this->assertStringContainsString( $heading, $this->readme() );
		}
	}

	public function test_external_services_section_still_says_none() {
		$this->assertMatchesRegularExpression( '/== External services ==\s+This plugin connects to no outside service/', $this->readme() );
	}

	public function test_readme_is_released_not_in_development() {
		$this->assertStringNotContainsString( 'in development and not yet released', $this->readme() );
	}

	public function test_readme_has_the_sections_users_and_reviewers_look_for() {
		$readme = $this->readme();
		foreach ( array( '== Installation ==', '== Frequently Asked Questions ==', '== WP-CLI ==', '== Privacy ==', '== External services ==', '== Changelog ==' ) as $heading ) {
			$this->assertStringContainsString( $heading, $readme );
		}
	}

	public function test_external_services_says_nothing_is_sent_off_the_site() {
		$this->assertStringContainsString( 'This plugin connects to no outside service and sends nothing off your site.', $this->readme() );
	}

	public function test_quoted_messages_match_the_code_verbatim() {
		$readme = $this->readme();
		$source = $this->source();

		$this->assertStringContainsString( self::CAP_MESSAGE, $readme );
		$this->assertStringContainsString( self::CAP_MESSAGE, $source );

		// The log line number differs per case, so the readme shows N where the code has %d.
		$this->assertStringContainsString( str_replace( '%d', 'N', self::STALE_MESSAGE ), $readme );
		$this->assertStringContainsString( self::STALE_MESSAGE, $source );

		$this->assertStringContainsString( self::CACHE_MESSAGE, $readme );
		$this->assertStringContainsString( self::CACHE_MESSAGE, $source );
	}
}
