<?php
/**
 * The screen's words: a scope, a log line, a time and a user in plain language (SPEC F8, P2).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Admin;

use Performant\ScriptManager\Rules\Rule;

/**
 * Pure formatting; Screen prints what it returns, escaped.
 */
final class Wording {

	/**
	 * A log line in words.
	 *
	 * @param array<string, mixed> $line Log line.
	 */
	public static function what( array $line ): string {
		if ( ! empty( $line['items'] ) ) {
			return self::batch( $line );
		}
		$text = self::action( (string) $line['action'] );

		$rule = $line['after'] ?? $line['before'];
		if ( is_array( $rule ) ) {
			$rule = Rule::from_array( $rule );

			$text .= ': ' . self::item( $rule ) . ' (' . self::where_and_device( $rule ) . ')';
		}
		if ( '' !== (string) $line['note'] ) {
			$text .= ' (' . $line['note'] . ')';
		}

		return $text;
	}

	/**
	 * A batch line (import, or the undo of one) in words.
	 *
	 * @param array<string, mixed> $line Log line with items.
	 */
	private static function batch( array $line ): string {
		$count = count( $line['items'] );
		if ( 'import' === $line['action'] ) {
			/* translators: %d: number of rules */
			$text = sprintf( _n( 'Imported %d rule', 'Imported %d rules', $count, 'performant-script-manager' ), $count );
			if ( preg_match( '/(\d+) skipped/', (string) $line['note'], $m ) ) {
				/* translators: %d: number of rules skipped */
				$text .= ' (' . sprintf( __( '%d skipped', 'performant-script-manager' ), (int) $m[1] ) . ')';
			}
			return $text;
		}
		/* translators: %d: number of rules */
		return sprintf( _n( 'Undid import of %d rule', 'Undid import of %d rules', $count, 'performant-script-manager' ), $count );
	}

	/**
	 * The handle, with the kind when it is a pattern.
	 *
	 * @param Rule $rule The rule.
	 */
	public static function item( Rule $rule ): string {
		if ( ! $rule->is_pattern() ) {
			return $rule->handle;
		}
		/* translators: 1: handle pattern, 2: script or style */
		return sprintf( __( '%1$s (every %2$s whose handle matches)', 'performant-script-manager' ), $rule->handle, $rule->kind );
	}

	/**
	 * The scope, plus the device when it is not all devices.
	 *
	 * @param Rule $rule The rule.
	 */
	public static function where_and_device( Rule $rule ): string {
		$text = self::where( $rule->scope );

		return 'all' === $rule->device ? $text : $text . ', ' . self::devices( $rule->device );
	}

	/**
	 * A device choice in words.
	 *
	 * @param string $device all, mobile or other.
	 */
	public static function devices( string $device ): string {
		return match ( $device ) {
			'mobile' => __( 'Phones and tablets only', 'performant-script-manager' ),
			'other'  => __( 'Other devices only', 'performant-script-manager' ),
			default  => __( 'All devices', 'performant-script-manager' ),
		};
	}

	/**
	 * A log line's action in words.
	 *
	 * @param string $action save, publish, delete, undo or safe.
	 */
	public static function action( string $action ): string {
		$words = array(
			'save'    => __( 'Saved in test', 'performant-script-manager' ),
			'publish' => __( 'Published', 'performant-script-manager' ),
			'delete'  => __( 'Deleted', 'performant-script-manager' ),
			'undo'    => __( 'Undid a change to', 'performant-script-manager' ),
			'safe'    => __( 'Safe mode', 'performant-script-manager' ),
			'import'  => __( 'Imported rules', 'performant-script-manager' ),
		);

		return $words[ $action ] ?? $action;
	}

	/**
	 * A scope in words.
	 *
	 * @param array<string, mixed> $scope Rule scope.
	 */
	public static function where( array $scope ): string {
		switch ( $scope['type'] ) {
			case 'page':
				/* translators: %s: page path */
				return sprintf( __( 'This page: %s', 'performant-script-manager' ), $scope['path'] );
			case 'pattern':
				/* translators: %s: path pattern */
				return sprintf( __( 'Pages matching %s', 'performant-script-manager' ), $scope['pattern'] );
			case 'regex':
				/* translators: %s: regular expression */
				return sprintf( __( 'Pages matching the expression %s', 'performant-script-manager' ), $scope['regex'] );
			case 'post_type':
				$type = get_post_type_object( $scope['post_type'] );
				/* translators: %s: post type name, for example Page */
				return sprintf( __( 'Every %s', 'performant-script-manager' ), $type ? $type->labels->singular_name : $scope['post_type'] );
			default:
				/* translators: %s: comma-separated paths */
				return sprintf( __( 'Everywhere except %s', 'performant-script-manager' ), implode( ', ', $scope['paths'] ) );
		}
	}

	/**
	 * A time in the site's formats.
	 *
	 * @param int $time Unix time.
	 */
	public static function when( int $time ): string {
		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time );
	}

	/**
	 * A user's display name.
	 *
	 * @param int $user_id User id.
	 */
	public static function who( int $user_id ): string {
		$user = $user_id ? get_userdata( $user_id ) : false;

		return $user ? $user->display_name : __( 'Unknown user', 'performant-script-manager' );
	}
}
