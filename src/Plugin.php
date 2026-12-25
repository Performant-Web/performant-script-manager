<?php
/**
 * Plugin entry point.
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §9, ROADMAP).
 */
final class Plugin {

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		add_action(
			'perfsm_rules_changed',
			static function (): void {
				Rules\Index::rebuild( Rules\Store::all() );
			}
		);

		Rules\Applier::boot();
		Inspect\Collector::boot();
		Inspect\Panel::boot();
		Admin\Screen::boot();
		Log\Privacy::boot();
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			Cli\Command::register();
		}
		add_action( 'rest_api_init', array( Rest\Routes::class, 'register' ) );

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfsm_loaded' );
	}
}
