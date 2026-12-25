<?php
/**
 * Test-only: the leftover scan of QUALITY §3.1 for tests/e2e/org/lifecycle.spec.ts. Run with
 * `wp eval-file <this file>`, with the plugin inactive or uninstalled: it uses no plugin code.
 *
 * Prints a JSON list of what still carries our prefix, each as `<where>:<name>`: options and network
 * options, user and post meta keys, cron hooks on any site, Action Scheduler groups, tables, and an
 * uploads folder.
 *
 * @package Performant\ScriptManager
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.NamingConventions.PrefixAllGlobals -- a test-only scan.

global $wpdb;
$perfsm_like  = '%' . $wpdb->esc_like( 'perfsm' ) . '%';
$perfsm_found = array();
$perfsm_scan  = static function ( string $where, string $sql ) use ( $wpdb, &$perfsm_found ) {
	foreach ( (array) $wpdb->get_col( $sql ) as $name ) {
		$perfsm_found[] = $where . ':' . $name;
	}
};

$perfsm_sites = is_multisite() ? get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
) : array( get_current_blog_id() );
foreach ( $perfsm_sites as $perfsm_site ) {
	if ( is_multisite() ) {
		switch_to_blog( (int) $perfsm_site );
	}
	$perfsm_scan( 'option', $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $perfsm_like ) );
	$perfsm_scan( 'postmeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $perfsm_like ) );
	wp_cache_delete( 'cron', 'options' );
	foreach ( (array) _get_cron_array() as $perfsm_hooks ) {
		foreach ( array_keys( (array) $perfsm_hooks ) as $perfsm_hook ) {
			if ( false !== strpos( (string) $perfsm_hook, 'perfsm' ) ) {
				$perfsm_found[] = 'cron:' . $perfsm_hook;
			}
		}
	}
	// Tables named with this site's prefix: the database also holds other installs' (Plugin Check's `wp_pc_`).
	$perfsm_scan( 'table', $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'perfsm' ) . '%' ) );
	$perfsm_groups = $wpdb->prefix . 'actionscheduler_groups';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $perfsm_groups ) ) ) ) {
		$perfsm_scan( 'actionscheduler_group', $wpdb->prepare( "SELECT slug FROM {$perfsm_groups} WHERE slug LIKE %s", $perfsm_like ) );
	}
	if ( is_multisite() ) {
		restore_current_blog();
	}
}
if ( is_multisite() ) {
	$perfsm_scan( 'sitemeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $perfsm_like ) );
}
$perfsm_scan( 'usermeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $perfsm_like ) );
foreach ( (array) glob( wp_upload_dir( null, false )['basedir'] . '/*perfsm*' ) as $perfsm_path ) {
	$perfsm_found[] = 'uploads:' . basename( (string) $perfsm_path );
}

$perfsm_found = array_values( array_unique( $perfsm_found ) );
sort( $perfsm_found );
echo wp_json_encode( $perfsm_found );
