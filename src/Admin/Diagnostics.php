<?php
/**
 * The Copy diagnostics text: plugin, site and rule state for a support reply, with no personal data (SPEC §9, §13).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Admin;

use Performant\ScriptManager\Inspect\Owner;
use Performant\ScriptManager\Log\Changes;
use Performant\ScriptManager\Rules\Index;
use Performant\ScriptManager\Rules\Rule;
use Performant\ScriptManager\Rules\State;
use Performant\ScriptManager\Rules\Store;
use Performant\ScriptManager\Settings;

/**
 * Builds plain text only; Screen prints it and assets/screen.js copies it. Nothing is sent anywhere.
 */
final class Diagnostics {

	private const INDEX_LIMIT = 2048;

	/**
	 * The scope types, in the order the summary line counts them.
	 */
	private const TYPES = array(
		'page'      => 'page',
		'pattern'   => 'pattern',
		'regex'     => 'regex',
		'post_type' => 'post type',
		'except'    => 'except',
	);

	/**
	 * The whole text. The caller has already loaded the rules and log for the screen, so no query is added.
	 *
	 * @param Rule[]                           $rules Every saved rule.
	 * @param array<int, array<string, mixed>> $lines Change log lines.
	 */
	public static function text( array $rules, array $lines ): string {
		usort( $rules, static fn( Rule $a, Rule $b ): int => $a->id <=> $b->id );
		$settings = Settings::get();

		$index = strlen( maybe_serialize( get_option( Index::OPTION, false ) ) );

		$out = array(
			'Performant Script Manager ' . PERFSM_VERSION,
			'WordPress ' . get_bloginfo( 'version' ),
			'PHP ' . PHP_VERSION,
			'Multisite: ' . ( is_multisite() ? 'yes' : 'no' ),
			'Safe mode: ' . self::safe_text(),
			'Toolbar link: ' . ( $settings['admin_bar_link'] ? 'on' : 'off' ),
			'Keep data on delete: ' . ( $settings['keep_data'] ? 'yes' : 'no' ),
			self::rules_summary( $rules ),
			'Index: ' . $index . ' bytes (limit ' . self::INDEX_LIMIT . ')',
			'Change log: ' . count( $lines ) . ' lines (limit ' . Changes::CAP . ')',
			'Active plugins:',
		);
		$out = array_merge( $out, self::plugin_lines() );
		foreach ( $rules as $rule ) {
			$out[] = self::rule_line( $rule );
		}

		return implode( "\n", $out );
	}

	/**
	 * Where safe mode came from, in words the support reply can quote.
	 */
	private static function safe_text(): string {
		return match ( State::safe_source() ) {
			'constant' => 'on (wp-config.php)',
			'flag'     => 'on (screen)',
			default    => 'off',
		};
	}

	/**
	 * The rule count, split by test and published, and by scope type.
	 *
	 * @param Rule[] $rules Every saved rule.
	 */
	private static function rules_summary( array $rules ): string {
		$test   = count( array_filter( $rules, static fn( Rule $r ): bool => 'test' === $r->state ) );
		$counts = array_fill_keys( array_keys( self::TYPES ), 0 );
		foreach ( $rules as $rule ) {
			$type = (string) ( $rule->scope['type'] ?? '' );
			if ( isset( $counts[ $type ] ) ) {
				++$counts[ $type ];
			}
		}

		$by_type = array();
		foreach ( self::TYPES as $type => $label ) {
			$by_type[] = $label . ' ' . $counts[ $type ];
		}

		return sprintf(
			'Rules: %1$d (test %2$d, published %3$d); %4$s; cap %5$d',
			count( $rules ),
			$test,
			count( $rules ) - $test,
			implode( ', ', $by_type ),
			Store::CAP
		);
	}

	/**
	 * One line per rule: id, handle, kind, where, state, and the owner's name.
	 *
	 * @param Rule $rule The rule.
	 */
	private static function rule_line( Rule $rule ): string {
		$owner = $rule->owner['name'];

		$active = Owner::is_active(
			array(
				'type' => $rule->owner['type'],
				'slug' => $rule->owner['slug'],
				'name' => $rule->owner['name'],
			)
		);
		if ( ! $active ) {
			$owner .= ' (owner not active)';
		}

		return sprintf( '#%d %s %s | %s | %s | %s | %s', $rule->id, $rule->handle, $rule->kind, self::where( $rule ), $rule->state, $owner, $rule->device );
	}

	/**
	 * The scope for a support reply; an expression shows its length only, as it can hold a page address.
	 *
	 * @param Rule $rule The rule.
	 */
	private static function where( Rule $rule ): string {
		if ( 'regex' === ( $rule->scope['type'] ?? '' ) ) {
			return sprintf( 'regex (%d chars)', strlen( (string) $rule->scope['regex'] ) );
		}

		return Wording::where( $rule->scope );
	}

	/**
	 * One line per plugin active on this site, "Name version", sorted by name, so a known optimiser conflict can be spotted.
	 * Network-activated plugins are not listed: reading them is a query the screen's budget (SPEC §10) does not allow.
	 *
	 * @return string[]
	 */
	private static function plugin_lines(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$active = (array) get_option( 'active_plugins', array() );
		$all    = get_plugins();

		$found = array();
		foreach ( $active as $file ) {
			if ( isset( $all[ $file ] ) ) {
				$found[] = $all[ $file ];
			}
		}
		usort( $found, static fn( array $a, array $b ): int => strcasecmp( (string) $a['Name'], (string) $b['Name'] ) );

		return array_map( static fn( array $plugin ): string => $plugin['Name'] . ' ' . $plugin['Version'], $found );
	}
}
