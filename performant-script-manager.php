<?php
/**
 * Plugin Name:       Performant Script Manager
 * Description:       See every script and style a page loads, switch off what it doesn't need, test it first, and undo it in one click. Safe mode included.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.0
 * Author:            Performant
 * Author URI:        https://performantweb.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       performant-script-manager
 *
 * @package Performant\ScriptManager
 */

// This file must parse on old PHP so the requirement check can run: no PHP 8 syntax here.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PERFSM_VERSION', '0.1.0' );
define( 'PERFSM_FILE', __FILE__ );
define( 'PERFSM_DIR', __DIR__ );

require_once __DIR__ . '/src/Requirements.php';

if ( ! Performant\ScriptManager\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	// The message is translated at display time (translations can't load this early), on the Plugins screen only.
	add_action( 'admin_notices', array( 'Performant\\ScriptManager\\Requirements', 'render_notice' ) );
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\ScriptManager\Autoloader::register( __DIR__ . '/src' );

register_activation_hook( PERFSM_FILE, array( Performant\ScriptManager\Lifecycle::class, 'activate' ) );
register_deactivation_hook( PERFSM_FILE, array( Performant\ScriptManager\Lifecycle::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( Performant\ScriptManager\Plugin::class, 'boot' ) );
