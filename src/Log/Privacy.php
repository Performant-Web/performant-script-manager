<?php
/**
 * The personal-data exporter, eraser and privacy-policy suggestion (SPEC §13).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Log;

use Performant\ScriptManager\Admin\Wording;
use Performant\ScriptManager\Rules\Store;

/**
 * The only personal data the plugin keeps is the user ID on log lines and rules.
 * WordPress runs these callbacks only in its admin privacy tools, never on a visitor's request.
 */
final class Privacy {

	private const SLUG = 'performant-script-manager';
	private const NAME = 'Performant Script Manager';

	/**
	 * Hook the exporter, eraser and policy text.
	 */
	public static function boot(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'add_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'add_eraser' ) );
		add_action( 'admin_init', array( self::class, 'add_policy_text' ) );
	}

	/**
	 * Register the exporter.
	 *
	 * @param array<string, array<string, mixed>> $exporters Registered exporters.
	 * @return array<string, array<string, mixed>>
	 */
	public static function add_exporter( array $exporters ): array {
		$exporters[ self::SLUG ] = array(
			'exporter_friendly_name' => self::NAME,
			'callback'               => array( self::class, 'export' ),
		);

		return $exporters;
	}

	/**
	 * Register the eraser.
	 *
	 * @param array<string, array<string, mixed>> $erasers Registered erasers.
	 * @return array<string, array<string, mixed>>
	 */
	public static function add_eraser( array $erasers ): array {
		$erasers[ self::SLUG ] = array(
			'eraser_friendly_name' => self::NAME,
			'callback'             => array( self::class, 'erase' ),
		);

		return $erasers;
	}

	/**
	 * Suggest the privacy-policy text.
	 */
	public static function add_policy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			self::NAME,
			wp_kses_post( wpautop( __( "When an administrator changes a script or style rule with Performant Script Manager, the plugin stores that administrator's user ID with the change, in a log of the last 200 changes kept in this site's database. It sends nothing to anyone.", 'performant-script-manager' ), false ) )
		);
	}

	/**
	 * The user's log lines and rules. All of it fits on one page: at most 200 lines and 150 rules.
	 *
	 * @param string $email The request's email address.
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public static function export( $email ): array {
		$user_id = self::user_id( (string) $email );
		if ( ! $user_id ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}

		return array(
			'data' => array_merge( self::export_log( $user_id ), self::export_rules( $user_id ) ),
			'done' => true,
		);
	}

	/**
	 * Replace the user's ID with 0 on every log line, inside its before and after, and on every rule.
	 * The index holds no user IDs, so perfsm_rules_changed is not fired, and no log line is added.
	 *
	 * @param string $email The request's email address.
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public static function erase( $email ): array {
		$user_id = self::user_id( (string) $email );
		$changed = $user_id && self::erase_log( $user_id );
		$changed = ( $user_id && self::erase_rules( $user_id ) ) || $changed;

		return array(
			'items_removed'  => $changed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * The log group's items, oldest first.
	 *
	 * @param int $user_id User.
	 * @return array<int, array<string, mixed>>
	 */
	private static function export_log( int $user_id ): array {
		$lines = array_reverse( Changes::lines() );
		$items = array();
		foreach ( $lines as $line ) {
			if ( (int) $line['user_id'] !== $user_id ) {
				continue;
			}
			$rule    = $line['after'] ?? $line['before'];
			$items[] = self::item(
				'perfsm-log',
				__( 'Script Manager change log', 'performant-script-manager' ),
				'perfsm-log-' . (int) $line['id'],
				array(
					__( 'Date', 'performant-script-manager' )   => Wording::when( (int) $line['time'] ),
					__( 'Change', 'performant-script-manager' ) => Wording::action( (string) $line['action'] ),
					__( 'Item', 'performant-script-manager' )   => is_array( $rule ) ? self::label( $rule ) : '',
				)
			);
		}

		return $items;
	}

	/**
	 * The rules group's items, by id.
	 *
	 * @param int $user_id User.
	 * @return array<int, array<string, mixed>>
	 */
	private static function export_rules( int $user_id ): array {
		$items = array();
		foreach ( Store::all() as $rule ) {
			if ( $rule->user_id !== $user_id ) {
				continue;
			}
			$items[] = self::item(
				'perfsm-rules',
				__( 'Script Manager rules', 'performant-script-manager' ),
				'perfsm-rule-' . $rule->id,
				array(
					__( 'Item', 'performant-script-manager' )         => self::label( $rule->to_array() ),
					__( 'Where', 'performant-script-manager' )        => Wording::where( $rule->scope ),
					__( 'Last changed', 'performant-script-manager' ) => Wording::when( $rule->changed ),
				)
			);
		}

		return $items;
	}

	/**
	 * One export item.
	 *
	 * @param string                $group_id    Group id.
	 * @param string                $group_label Group label.
	 * @param string                $item_id     Item id.
	 * @param array<string, string> $fields      Name => value.
	 * @return array<string, mixed>
	 */
	private static function item( string $group_id, string $group_label, string $item_id, array $fields ): array {
		$data = array();
		foreach ( $fields as $name => $value ) {
			$data[] = array(
				'name'  => $name,
				'value' => $value,
			);
		}

		return array(
			'group_id'    => $group_id,
			'group_label' => $group_label,
			'item_id'     => $item_id,
			'data'        => $data,
		);
	}

	/**
	 * A rule's handle and kind.
	 *
	 * @param array<string, mixed> $rule Stored rule.
	 */
	private static function label( array $rule ): string {
		return (string) ( $rule['handle'] ?? '' ) . ' (' . (string) ( $rule['kind'] ?? '' ) . ')';
	}

	/**
	 * Set user 0 on the user's log lines and the rules inside them.
	 *
	 * @param int $user_id User.
	 * @return bool Whether anything changed.
	 */
	private static function erase_log( int $user_id ): bool {
		$stored = self::read( Changes::OPTION );
		$lines  = is_array( $stored['lines'] ?? null ) ? $stored['lines'] : array();
		$found  = false;
		foreach ( $lines as $id => $line ) {
			if ( ! is_array( $line ) ) {
				continue;
			}
			$found = self::forget( $lines[ $id ], $user_id ) || $found;
			foreach ( array( 'before', 'after' ) as $key ) {
				if ( isset( $line[ $key ] ) && is_array( $line[ $key ] ) ) {
					$found = self::forget( $lines[ $id ][ $key ], $user_id ) || $found;
				}
			}
			foreach ( (array) ( $line['items'] ?? array() ) as $n => $item ) { // A batch line holds a before/after pair per rule.
				foreach ( array( 'before', 'after' ) as $key ) {
					if ( is_array( $item[ $key ] ?? null ) ) {
						$found = self::forget( $lines[ $id ]['items'][ $n ][ $key ], $user_id ) || $found;
					}
				}
			}
		}
		if ( $found ) {
			$stored['lines'] = $lines;
			update_option( Changes::OPTION, $stored, false );
		}

		return $found;
	}

	/**
	 * Set user 0 on the user's rules, without telling the index.
	 *
	 * @param int $user_id User.
	 * @return bool Whether anything changed.
	 */
	private static function erase_rules( int $user_id ): bool {
		$stored = self::read( Store::OPTION );
		$rules  = is_array( $stored['rules'] ?? null ) ? $stored['rules'] : array();
		$found  = false;
		foreach ( $rules as $id => $rule ) {
			if ( is_array( $rule ) ) {
				$found = self::forget( $rules[ $id ], $user_id ) || $found;
			}
		}
		if ( $found ) {
			$stored['rules'] = $rules;
			update_option( Store::OPTION, $stored, false );
		}

		return $found;
	}

	/**
	 * Set user_id 0 on an entry that holds the user's ID.
	 *
	 * @param array<string, mixed> $entry   A log line or a stored rule, changed in place.
	 * @param int                  $user_id User.
	 * @return bool Whether it held the user's ID.
	 */
	private static function forget( array &$entry, int $user_id ): bool {
		if ( (int) ( $entry['user_id'] ?? 0 ) !== $user_id ) {
			return false;
		}
		$entry['user_id'] = 0;

		return true;
	}

	/**
	 * Read an option from the database, not the object cache, as Store and Changes do before a write.
	 *
	 * @param string $option Option name.
	 * @return array<string, mixed>
	 */
	private static function read( string $option ): array {
		wp_cache_delete( $option, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		$stored = get_option( $option, array() );

		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * The ID of the user with this email address, 0 when there is none.
	 *
	 * @param string $email Email address.
	 */
	private static function user_id( string $email ): int {
		$user = get_user_by( 'email', $email );

		return $user ? (int) $user->ID : 0;
	}
}
