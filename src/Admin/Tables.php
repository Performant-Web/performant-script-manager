<?php
/**
 * The screen's two tables: the rules and the change log (SPEC F4, F5, F8, §9 component 11).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Admin;

use Performant\ScriptManager\Inspect\Owner;
use Performant\ScriptManager\Log\Changes;
use Performant\ScriptManager\Rules\Rule;

/**
 * Prints escaped markup; Screen decides when.
 */
final class Tables {

	/**
	 * Section 4: the rules.
	 *
	 * @param Rule[] $rules Rules, in order.
	 */
	public static function rules( array $rules ): void {
		echo '<h2>' . esc_html__( 'Rules', 'performant-script-manager' ) . '</h2>';
		if ( ! $rules ) {
			Screen::notice( __( 'No rules yet. Open any page of your site while signed in, choose "Scripts on this page" in the toolbar, and pick what to switch off. Or enter a page\'s address above.', 'performant-script-manager' ), 'info' );
			return;
		}
		$undo = array();
		foreach ( Changes::lines() as $line ) { // Newest first, so the first line seen for a rule is its newest.
			if ( 'safe' !== $line['action'] ) {
				$undo[ (int) $line['rule_id'] ] ??= (int) $line['id'];
			}
		}
		echo '<table class="widefat striped perfsm-rules"><thead><tr>';
		foreach ( array( __( 'Item', 'performant-script-manager' ), __( 'Owner', 'performant-script-manager' ), __( 'Where', 'performant-script-manager' ), __( 'State', 'performant-script-manager' ), __( 'Last change', 'performant-script-manager' ), __( 'Actions', 'performant-script-manager' ) ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rules as $rule ) {
			self::rule_row( $rule, $undo[ $rule->id ] ?? 0 );
		}
		echo '</tbody></table>';
	}

	/**
	 * One rule row.
	 *
	 * @param Rule $rule    The rule.
	 * @param int  $undo_id Newest log line for this rule, 0 for none.
	 */
	private static function rule_row( Rule $rule, int $undo_id ): void {
		$kind   = 'style' === $rule->kind ? __( 'style', 'performant-script-manager' ) : __( 'script', 'performant-script-manager' );
		$owner  = array(
			'type' => $rule->owner['type'],
			'slug' => $rule->owner['slug'],
			'name' => $rule->owner['name'],
		);
		$active = Owner::is_active( $owner );
		echo '<tr><td><code>' . esc_html( Wording::item( $rule ) ) . '</code> (' . esc_html( $kind ) . ')</td>';
		echo '<td>' . esc_html( $rule->owner['name'] );
		if ( ! $active ) {
			echo ' <em>' . esc_html__( 'owner not active', 'performant-script-manager' ) . '</em>';
		}
		echo '</td><td>' . esc_html( Wording::where_and_device( $rule ) ) . '</td>';
		echo '<td>' . esc_html( 'live' === $rule->state ? __( 'Published', 'performant-script-manager' ) : __( 'Test', 'performant-script-manager' ) ) . '</td>';
		echo '<td>' . esc_html( Wording::when( $rule->changed ) . ', ' . Wording::who( $rule->user_id ) ) . '</td><td>';
		if ( 'test' === $rule->state ) {
			Screen::button( __( 'Publish', 'performant-script-manager' ), 'POST', 'rules/' . $rule->id . '/publish', '', '', 'perfsm-publish' );
		}
		/* translators: %s: asset handle */
		$question = sprintf( __( 'Delete the rule for %s?', 'performant-script-manager' ), $rule->handle );
		Screen::button( __( 'Delete', 'performant-script-manager' ), 'DELETE', 'rules/' . $rule->id, $question );
		if ( $undo_id ) {
			Screen::button( __( 'Undo', 'performant-script-manager' ), 'POST', 'undo/' . $undo_id );
		}
		echo '</td></tr>';
	}

	/**
	 * Section 5: the change log.
	 *
	 * @param array<int, array<string, mixed>> $lines Log lines, newest first.
	 */
	public static function log( array $lines ): void {
		echo '<h2>' . esc_html__( 'Change log', 'performant-script-manager' ) . '</h2>';
		if ( ! $lines ) {
			Screen::notice( __( 'No changes yet.', 'performant-script-manager' ), 'info' );
			return;
		}
		echo '<table class="widefat striped perfsm-log"><thead><tr><th scope="col">' . esc_html__( 'When', 'performant-script-manager' ) . '</th><th scope="col">' . esc_html__( 'Who', 'performant-script-manager' ) . '</th><th scope="col">' . esc_html__( 'What', 'performant-script-manager' ) . '</th><th scope="col">' . esc_html__( 'Undo', 'performant-script-manager' ) . '</th></tr></thead><tbody>';
		foreach ( $lines as $line ) {
			echo '<tr><td>' . esc_html( Wording::when( (int) $line['time'] ) ) . '</td><td>' . esc_html( Wording::who( (int) $line['user_id'] ) ) . '</td><td>' . esc_html( Wording::what( $line ) ) . '</td><td>';
			if ( 'safe' !== $line['action'] ) {
				Screen::button( __( 'Undo', 'performant-script-manager' ), 'POST', 'undo/' . (int) $line['id'] );
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}
}
