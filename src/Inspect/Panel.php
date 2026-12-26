<?php
/**
 * The admin-bar link and the read-only panel that lists what the page loaded (SPEC F1, F4, F6, F7, §6.5, §9 component 9).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Inspect;

use Performant\ScriptManager\Rules\Applier;
use Performant\ScriptManager\Settings;
use WP_Admin_Bar;

/**
 * Prints nothing, and enqueues nothing, unless an administrator with a valid nonce is in inspect mode.
 */
final class Panel {

	public const HANDLE = 'perfsm-panel';

	/**
	 * Add the hooks. The admin bar hook only fires when the bar shows; the rest only in an inspect request.
	 */
	public static function boot(): void {
		add_action( 'admin_bar_menu', array( self::class, 'add_admin_bar_node' ), 100 );
		if ( ! isset( $_GET[ Collector::ARG ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Presence only; Collector verifies the nonce.
			return;
		}
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_action( 'wp_footer', array( self::class, 'print_data' ), PHP_INT_MAX );
	}

	/**
	 * Remove the hooks; for tests.
	 */
	public static function reset(): void {
		remove_action( 'admin_bar_menu', array( self::class, 'add_admin_bar_node' ), 100 );
		remove_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
		remove_action( 'wp_footer', array( self::class, 'print_data' ), PHP_INT_MAX );
	}

	/**
	 * The "Scripts on this page" link, or "Close the script list" in inspect mode.
	 *
	 * @param WP_Admin_Bar $bar The admin bar.
	 */
	public static function add_admin_bar_node( WP_Admin_Bar $bar ): void {
		if ( is_admin() || ! current_user_can( 'manage_options' ) || empty( Settings::get()['admin_bar_link'] ) ) {
			return;
		}
		$inspecting = Collector::is_inspect_request();
		$bar->add_node(
			array(
				'id'    => 'perfsm-inspect',
				'title' => $inspecting ? __( 'Close the script list', 'performant-script-manager' ) : __( 'Scripts on this page', 'performant-script-manager' ),
				'href'  => $inspecting ? self::plain_url() : Collector::inspect_url( self::plain_url() ),
			)
		);
	}

	/**
	 * Load the panel's script and style, in inspect mode only.
	 */
	public static function enqueue(): void {
		if ( ! Collector::is_inspect_request() ) {
			return;
		}
		$base    = plugins_url( 'assets/', PERFSM_FILE );
		$version = PERFSM_VERSION;
		wp_enqueue_script( self::HANDLE, $base . 'panel.js', array( 'wp-api-fetch', 'wp-a11y', 'wp-i18n' ), $version, true );
		wp_enqueue_style( self::HANDLE, $base . 'panel.css', array(), $version );
	}

	/**
	 * Print what the panel shows as JSON; panel.js renders it. Inline code is never in the items.
	 */
	public static function print_data(): void {
		if ( ! Collector::is_inspect_request() ) {
			return;
		}
		$context = Collector::context();
		$plain   = self::plain_url();
		$data    = array(
			'items'        => Collector::items(),
			'rules'        => Collector::rule_outcomes(),
			'context'      => $context,
			'note'         => Collector::hand_printed_note(),
			'closeUrl'     => $plain,
			'toggleUrl'    => $context['without_rules'] ? Collector::inspect_url( $plain ) : self::without_rules_url( Collector::inspect_url( $plain ) ),
			'inspectLabel' => __( 'Scripts on this page', 'performant-script-manager' ),
			'path'         => $context['path'],
			'postType'     => $context['post_type'],
			'postTypes'    => self::public_post_types(),
		);
		$json    = wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP );
		echo '<script type="application/json" id="perfsm-panel-data">' . $json . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with < and & escaped.
	}

	/**
	 * The public post types, for the "Every ..." choice.
	 *
	 * @return array<int, array{name: string, label: string}>
	 */
	private static function public_post_types(): array {
		$types = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			$types[] = array(
				'name'  => $type->name,
				'label' => $type->labels->singular_name,
			);
		}

		return $types;
	}

	/**
	 * This page's URL without any of our arguments.
	 */
	private static function plain_url(): string {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated
		$url = set_url_scheme( '//' . wp_parse_url( home_url(), PHP_URL_HOST ) . ( wp_parse_url( home_url(), PHP_URL_PORT ) ? ':' . wp_parse_url( home_url(), PHP_URL_PORT ) : '' ) . $uri );

		return remove_query_arg( array( Collector::ARG, 'perfsm_norules', '_wpnonce' ), $url );
	}

	/**
	 * The URL that shows the page without rules (F7), with its nonce.
	 *
	 * @param string $url Page URL.
	 */
	private static function without_rules_url( string $url ): string {
		return add_query_arg(
			array(
				'perfsm_norules' => '1',
				'_wpnonce'       => wp_create_nonce( Applier::NONCE_ACTION ),
			),
			$url
		);
	}
}
