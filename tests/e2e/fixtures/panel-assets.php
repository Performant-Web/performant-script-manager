<?php
/**
 * Plugin Name: Panel Fixture Plugin
 * Description: Test-only assets for tests/e2e/panel.spec.ts. tests/ never ships (.distignore).
 *
 * @package Performant\ScriptManager
 */

add_action(
	'wp_enqueue_scripts',
	static function (): void {
		$base = plugins_url( 'panel-assets.js', __FILE__ );
		wp_enqueue_script( 'pfx-base', $base, array(), '1.0', true );
		wp_enqueue_script( 'pfx-child', $base, array( 'pfx-base' ), '1.0', true );
		wp_enqueue_style( 'pfx-style', plugins_url( 'panel-assets.css', __FILE__ ), array(), '1.0' );
		// .invalid is reserved (RFC 6761) and never resolves, so the spec sends no request off the dev stack.
		wp_enqueue_script( 'pfx-remote', 'https://cdn.example.invalid/pfx.js', array(), '1.0', true );
	}
);

add_action(
	'wp_footer',
	static function (): void {
		echo '<script id="pfx-by-hand">window.pfxByHand = true;</script>';
	}
);
