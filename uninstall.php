<?php
/**
 * Uninstall: each site's data is removed unless "keep data" is ticked there (SPEC §14).
 *
 * @package Performant\ScriptManager
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// The plugin file does not load during uninstall, so load the autoloader here.
require_once __DIR__ . '/src/Autoloader.php';
Performant\ScriptManager\Autoloader::register( __DIR__ . '/src' );

if ( is_multisite() ) {
	$perfsm_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $perfsm_site_ids as $perfsm_site_id ) {
		switch_to_blog( (int) $perfsm_site_id );
		Performant\ScriptManager\Lifecycle::uninstall_site();
		restore_current_blog();
	}
} else {
	Performant\ScriptManager\Lifecycle::uninstall_site();
}
