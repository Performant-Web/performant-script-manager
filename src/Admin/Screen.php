<?php
/**
 * Tools → Script Manager: safe mode, rules, change log, Undo and settings (SPEC F4, F5, F6, F8, §6.10, §9 component 11).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Admin;

use Performant\ScriptManager\Log\Changes;
use Performant\ScriptManager\Rules\Rule;
use Performant\ScriptManager\Rules\State;
use Performant\ScriptManager\Rules\Store;
use Performant\ScriptManager\Settings;

/**
 * Rendered in PHP; assets/screen.js sends each action to the REST routes and reloads.
 */
final class Screen {

	public const SLUG   = 'performant-script-manager';
	public const ACTION = 'perfsm_settings';

	/**
	 * The screen's hook suffix, once the menu is added.
	 *
	 * @var string|false
	 */
	private static $hook = false;

	/**
	 * Add the hooks.
	 */
	public static function boot(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle_settings' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * The one submenu, under Tools.
	 */
	public static function add_menu(): void {
		self::$hook = add_management_page(
			__( 'Script Manager', 'performant-script-manager' ),
			__( 'Script Manager', 'performant-script-manager' ),
			'manage_options',
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * Load the script and style on this screen only.
	 *
	 * @param string $suffix The admin page's hook suffix.
	 */
	public static function enqueue( string $suffix ): void {
		if ( ! self::$hook || $suffix !== self::$hook ) {
			return;
		}
		$base = plugins_url( 'assets/', PERFSM_FILE );
		wp_enqueue_style( 'perfsm-screen', $base . 'screen.css', array(), PERFSM_VERSION );
		wp_enqueue_script( 'perfsm-screen', $base . 'screen.js', array( 'wp-api-fetch', 'wp-i18n', 'wp-a11y' ), PERFSM_VERSION, true );
		wp_localize_script(
			'perfsm-screen',
			'perfsmScreen',
			array(
				'namespace'  => \Performant\ScriptManager\Rest\Routes::NAMESPACE,
				'failed'     => __( 'That did not work. Try again.', 'performant-script-manager' ),
				'noFile'     => __( 'Choose a rules file first.', 'performant-script-manager' ),
				'copied'     => __( 'Diagnostics copied.', 'performant-script-manager' ),
				'copyFailed' => __( 'The text is selected. Press Ctrl+C or Cmd+C to copy it.', 'performant-script-manager' ),
			)
		);
	}

	/**
	 * Save the two settings (admin-post.php).
	 */
	public static function handle_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You need to be an administrator to change this.', 'performant-script-manager' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		// A checkbox that is not ticked is not sent.
		Settings::update(
			array(
				'admin_bar_link' => isset( $_POST['admin_bar_link'] ),
				'keep_data'      => isset( $_POST['keep_data'] ),
			)
		);
		// wp_safe_redirect() is false when a filter cancels it, which is how the tests avoid the exit.
		if ( wp_safe_redirect( add_query_arg( 'perfsm_saved', '1', self::url() ) ) ) {
			exit;
		}
	}

	/**
	 * The screen's address.
	 */
	public static function url(): string {
		return admin_url( 'tools.php?page=' . self::SLUG );
	}

	/**
	 * Print the screen.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'performant-script-manager' ), '', array( 'response' => 403 ) );
		}
		$rules = Store::all( false );
		usort( $rules, static fn( Rule $a, Rule $b ): int => array( $b->changed, $b->id ) <=> array( $a->changed, $a->id ) );
		$lines = Changes::lines();
		self::prime_users( $rules, $lines );

		echo '<div class="wrap perfsm-screen"><h1>' . esc_html__( 'Script Manager', 'performant-script-manager' ) . '</h1>';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		if ( isset( $_GET['perfsm_saved'] ) ) {
			self::notice( __( 'Settings saved.', 'performant-script-manager' ), 'success' );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		if ( isset( $_GET['perfsm_published'] ) ) {
			self::notice( __( 'Published. If a page cache is on, purge it so visitors get the change.', 'performant-script-manager' ), 'success' );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		if ( isset( $_GET['perfsm_imported'] ) && preg_match( '/^(\d+),(\d+)$/', sanitize_text_field( wp_unslash( $_GET['perfsm_imported'] ) ), $m ) ) {
			/* translators: 1: rules added, 2: rules skipped */
			self::notice( sprintf( __( '%1$d added, %2$d skipped. Imported rules are in test mode: only you see them until you publish.', 'performant-script-manager' ), $m[1], $m[2] ), 'success' );
		}
		echo '<div id="perfsm-error" class="notice notice-error inline" hidden><p></p></div>';
		self::safe_mode();
		self::status( $rules );
		self::open_page();
		Tables::rules( $rules );
		self::move_rules( $rules );
		Tables::log( $lines );
		self::settings_form();
		self::diagnostics( $rules, $lines );
		echo '</div>';
	}

	/**
	 * Load every user the tables name in one query.
	 *
	 * @param Rule[]                           $rules Rules.
	 * @param array<int, array<string, mixed>> $lines Log lines.
	 */
	private static function prime_users( array $rules, array $lines ): void {
		$ids = array_merge( wp_list_pluck( $rules, 'user_id' ), wp_list_pluck( $lines, 'user_id' ) );
		cache_users( array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) ) );
	}

	/**
	 * Print an inline notice.
	 *
	 * @param string $message Text.
	 * @param string $type    success, warning or error.
	 */
	public static function notice( string $message, string $type ): void {
		echo '<div class="notice notice-' . esc_attr( $type ) . ' inline"><p>' . esc_html( $message ) . '</p></div>';
	}

	/**
	 * A button that sends one REST request.
	 *
	 * @param string $label   Button text.
	 * @param string $method  HTTP method.
	 * @param string $path    Route under our namespace.
	 * @param string $confirm Question to ask first, or ''.
	 * @param string $data    JSON body, or ''.
	 * @param string $extra   Extra button class.
	 */
	public static function button( string $label, string $method, string $path, string $confirm = '', string $data = '', string $extra = '' ): void {
		printf(
			'<button type="button" class="button %1$s" data-perfsm-method="%2$s" data-perfsm-path="%3$s" data-perfsm-confirm="%4$s" data-perfsm-data="%5$s">%6$s</button> ',
			esc_attr( $extra ),
			esc_attr( $method ),
			esc_attr( $path ),
			esc_attr( $confirm ),
			esc_attr( $data ),
			esc_html( $label )
		);
	}

	/**
	 * Section 1: the safe-mode switch. Always shown, so the screen opens however the front end is broken.
	 */
	private static function safe_mode(): void {
		$source = State::safe_source();
		echo '<h2>' . esc_html__( 'Safe mode', 'performant-script-manager' ) . '</h2><p>';
		if ( 'constant' === $source ) {
			esc_html_e( 'Safe mode is on (set in wp-config.php)', 'performant-script-manager' );
		} elseif ( 'flag' === $source ) {
			esc_html_e( 'Safe mode is on: no rule applies.', 'performant-script-manager' );
			echo ' ';
			self::button( __( 'Turn safe mode off', 'performant-script-manager' ), 'POST', 'safe', '', '{"on":false}' );
		} else {
			esc_html_e( 'Safe mode is off.', 'performant-script-manager' );
			echo ' ';
			self::button( __( 'Turn safe mode on', 'performant-script-manager' ), 'POST', 'safe', '', '{"on":true}' );
		}
		echo '</p>';
	}

	/**
	 * Section 2: counts, and Publish all.
	 *
	 * @param Rule[] $rules Rules.
	 */
	private static function status( array $rules ): void {
		$test = count( array_filter( $rules, static fn( Rule $r ): bool => 'test' === $r->state ) );
		echo '<p class="perfsm-status">';
		echo esc_html(
			sprintf(
				/* translators: 1: number of rules, 2: rules in test, 3: rules published */
				_n( '%1$d rule: %2$d in test, %3$d published.', '%1$d rules: %2$d in test, %3$d published.', count( $rules ), 'performant-script-manager' ),
				count( $rules ),
				$test,
				count( $rules ) - $test
			)
		);
		echo ' ';
		if ( $test > 0 ) {
			self::button( __( 'Publish all', 'performant-script-manager' ), 'POST', 'rules/publish', '', '', 'button-primary perfsm-publish' );
		}
		echo '</p>';
	}

	/**
	 * Section 3: open a page's list from its address.
	 */
	private static function open_page(): void {
		echo '<h2>' . esc_html__( "Open a page's list", 'performant-script-manager' ) . '</h2>';
		echo '<p><label class="screen-reader-text" for="perfsm-url">' . esc_html__( 'Page address', 'performant-script-manager' ) . '</label>';
		echo '<input type="text" id="perfsm-url" class="regular-text" placeholder="' . esc_attr( home_url( '/' ) ) . '"> ';
		echo '<button type="button" class="button" id="perfsm-open">' . esc_html__( 'Open', 'performant-script-manager' ) . '</button></p>';
	}

	/**
	 * Export and import: the file is read in the browser and sent through the REST routes.
	 *
	 * @param Rule[] $rules Rules.
	 */
	private static function move_rules( array $rules ): void {
		echo '<h2>' . esc_html__( 'Move rules', 'performant-script-manager' ) . '</h2><p>';
		printf(
			'<button type="button" class="button" id="perfsm-export"%s>%s</button>',
			$rules ? '' : ' disabled',
			esc_html__( 'Export rules', 'performant-script-manager' )
		);
		if ( ! $rules ) {
			echo ' ' . esc_html__( 'There are no rules to export yet.', 'performant-script-manager' );
		}
		echo '</p><p><label for="perfsm-import-file">' . esc_html__( 'Import rules', 'performant-script-manager' ) . '</label> ';
		echo '<input type="file" id="perfsm-import-file" accept=".json,application/json"> ';
		echo '<button type="button" class="button" id="perfsm-import">' . esc_html__( 'Import', 'performant-script-manager' ) . '</button></p>';
	}

	/**
	 * Section 6: the settings form.
	 */
	private static function settings_form(): void {
		$settings = Settings::get();
		echo '<h2>' . esc_html__( 'Settings', 'performant-script-manager' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<p><label><input type="checkbox" name="admin_bar_link" value="1"' . checked( $settings['admin_bar_link'], true, false ) . '> ' . esc_html__( 'Show the "Scripts on this page" link in the toolbar', 'performant-script-manager' ) . '</label></p>';
		echo '<p><label><input type="checkbox" name="keep_data" value="1"' . checked( $settings['keep_data'], true, false ) . '> ' . esc_html__( 'Keep the rules and log when the plugin is deleted', 'performant-script-manager' ) . '</label></p>';
		submit_button( __( 'Save settings', 'performant-script-manager' ) );
		echo '</form>';
	}

	/**
	 * Section 7: the diagnostics text, read-only, with a button that copies it. Nothing is sent anywhere.
	 *
	 * @param Rule[]                           $rules Rules, already loaded for the screen.
	 * @param array<int, array<string, mixed>> $lines Log lines, already loaded for the screen.
	 */
	private static function diagnostics( array $rules, array $lines ): void {
		echo '<h2>' . esc_html__( 'Copy diagnostics', 'performant-script-manager' ) . '</h2>';
		echo '<p>' . esc_html__( 'Copy this text into a support request. It lists the plugin, the site and the rules. It holds no names, email addresses or log contents.', 'performant-script-manager' ) . '</p>';
		echo '<p><textarea id="perfsm-diagnostics" class="large-text code" rows="12" readonly>' . esc_textarea( Diagnostics::text( $rules, $lines ) ) . '</textarea></p>';
		echo '<p><button type="button" class="button" id="perfsm-copy">' . esc_html__( 'Copy diagnostics', 'performant-script-manager' ) . '</button></p>';
	}
}
