<?php
/**
 * Builds the rules file (SPEC F14, §9 component 18).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Transfer;

use Performant\ScriptManager\Rules\Store;

/**
 * Pure output: no id, state, user, time, log, setting or site address leaves the site (§13).
 */
final class Exporter {

	public const FORMAT  = 'performant-script-manager-rules';
	public const VERSION = 1;

	/**
	 * The file's content as an array, rules in id order.
	 *
	 * @return array{format: string, version: int, rules: array<int, array<string, mixed>>}
	 */
	public static function build(): array {
		$rules = array();
		foreach ( Store::all() as $rule ) {
			$rules[] = array(
				'handle' => $rule->handle,
				'kind'   => $rule->kind,
				'scope'  => $rule->scope,
				'device' => $rule->device,
				'owner'  => array(
					'type' => $rule->owner['type'],
					'slug' => $rule->owner['slug'],
					'name' => $rule->owner['name'],
				),
			);
		}

		return array(
			'format'  => self::FORMAT,
			'version' => self::VERSION,
			'rules'   => $rules,
		);
	}

	/**
	 * The file's content as JSON.
	 */
	public static function json(): string {
		return (string) wp_json_encode( self::build(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}

	/**
	 * The suggested file name: the date in the site's time zone, no site name.
	 */
	public static function filename(): string {
		return 'script-manager-rules-' . wp_date( 'Y-m-d' ) . '.json';
	}
}
