<?php
/**
 * Activation, deactivation and uninstall (SPEC §14).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager;

/**
 * Activation and deactivation write nothing: rules stop when the plugin is not loaded, and data is kept.
 * Uninstall removes our options and transients on one site, unless "keep data" is ticked.
 */
final class Lifecycle {

	private const OPTIONS = array( 'perfsm_index', 'perfsm_rules', 'perfsm_log', Settings::OPTION );

	/**
	 * Activation: nothing to create yet (SPEC §14: no table, no rules).
	 */
	public static function activate(): void {
	}

	/**
	 * Deactivation: nothing to delete; the data stays for the next activation.
	 */
	public static function deactivate(): void {
	}

	/**
	 * Remove this site's data, unless the owner chose to keep it. Called once per site by uninstall.php.
	 */
	public static function uninstall_site(): void {
		if ( Settings::get()['keep_data'] ) {
			return;
		}

		foreach ( self::OPTIONS as $name ) {
			delete_option( $name );
		}
		self::delete_transients();
	}

	/**
	 * Delete our transients through delete_option(), so the object cache is cleared with them.
	 */
	private static function delete_transients(): void {
		global $wpdb;

		// No WordPress API lists transients by name, and this runs once at uninstall.
		$names = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- See above.
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_perfsm_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_perfsm_' ) . '%'
			)
		);

		foreach ( $names as $name ) {
			delete_option( $name );
		}
	}
}
