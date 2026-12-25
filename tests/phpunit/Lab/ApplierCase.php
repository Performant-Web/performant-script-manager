<?php
/**
 * Shared set-up for the Applier tests (SPEC §12).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Tests\Lab;

use Performant\ScriptManager\Rules\Applier;
use Performant\ScriptManager\Rules\Rule;
use Performant\ScriptManager\Rules\Store;
use WP_UnitTestCase;

/**
 * Installs the asset fixture and saves rules; the Applier is booted by the test after its rules are saved.
 */
abstract class ApplierCase extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		AssetsFixture::install();
	}

	public function tear_down() {
		AssetsFixture::remove();
		Applier::reset();
		parent::tear_down();
	}

	/**
	 * Save a rule on one page.
	 *
	 * @param string $handle Handle.
	 * @param string $kind   script or style.
	 * @param string $path   Page path.
	 * @param string $state  test or live.
	 */
	protected function add_rule( string $handle, string $kind = 'script', string $path = '/a', string $state = 'live' ): int {
		return Store::add(
			Rule::from_array(
				array(
					'handle' => $handle,
					'kind'   => $kind,
					'scope'  => array(
						'type' => 'page',
						'path' => $path,
					),
					'state'  => $state,
					'owner'  => array( 'type' => 'unknown' ),
				)
			)
		);
	}

	/**
	 * Boot the Applier as the plugin does, now that the rules are saved, and load a page.
	 *
	 * @param string          $path Path.
	 * @param string|int|null $who  Role, user id or null for a visitor.
	 * @return array{scripts: string[], styles: string[], html: string}
	 */
	protected function load( string $path, string|int|null $who = null ): array {
		Applier::reset();
		Applier::boot();

		return FrontRequest::get( $path, $who );
	}
}
