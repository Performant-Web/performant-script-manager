<?php
/**
 * Which kind of device a request comes from, for device rules (SPEC F11, §9 component 17).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Rules;

/**
 * Reads the User-Agent through wp_is_mobile() and stores nothing.
 */
final class Device {

	/**
	 * The class of this request, worked out once.
	 *
	 * @var string|null
	 */
	private static ?string $current = null;

	/**
	 * Forget the cached class; for tests and long-running processes.
	 */
	public static function reset(): void {
		self::$current = null;
	}

	/**
	 * The class of this request: mobile for a phone or tablet, else other (no User-Agent is other).
	 */
	public static function current(): string {
		if ( null === self::$current ) {
			self::$current = wp_is_mobile() ? 'mobile' : 'other';
		}

		return self::$current;
	}

	/**
	 * Whether a rule's device choice includes this request.
	 *
	 * @param string $rule_device all, mobile or other.
	 */
	public static function matches( string $rule_device ): bool {
		return 'all' === $rule_device || self::current() === $rule_device;
	}
}
