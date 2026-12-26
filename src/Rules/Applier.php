<?php
/**
 * Dequeues the matched handles on a front-end request and records each rule's outcome (SPEC F2-F4, F7, §6.8, §9 component 4).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Rules;

use WP_Dependencies;

/**
 * Runs only when the index says this request has a rule to read; otherwise no hook is added at all.
 */
final class Applier {

	public const NONCE_ACTION = 'perfsm_norules';

	/**
	 * Outcomes of this request, keyed by rule id.
	 *
	 * @var array<int, array{status: string, detail: string[], device?: string, handles?: array<string, string>}>
	 */
	private static array $outcomes = array();

	/**
	 * The rules this request matched; null until they are read (once per request).
	 *
	 * @var Rule[]|null
	 */
	private static ?array $matched = null;

	/**
	 * Rules whose regular expression failed at match time on this request.
	 *
	 * @var array<int, array{rule: Rule, detail: string}>
	 */
	private static array $errored = array();

	/**
	 * Add the hooks when there is something to do. Safe mode or an empty index adds nothing.
	 */
	public static function boot(): void {
		if ( State::is_safe() || '' === Index::read()['keys'] ) {
			return;
		}
		add_action( 'wp_enqueue_scripts', array( self::class, 'apply' ), PHP_INT_MAX );
		add_action( 'wp_print_footer_scripts', array( self::class, 'apply' ), 1 );
	}

	/**
	 * Forget this request's state and remove the hooks; for tests and long-running processes.
	 */
	public static function reset(): void {
		self::$outcomes = array();
		self::$matched  = null;
		self::$errored  = array();
		Pattern::reset();
		Device::reset();
		remove_action( 'wp_enqueue_scripts', array( self::class, 'apply' ), PHP_INT_MAX );
		remove_action( 'wp_print_footer_scripts', array( self::class, 'apply' ), 1 );
	}

	/**
	 * What happened to each matched rule on this request.
	 *
	 * @return array<int, array{status: string, detail: string[], device?: string, handles?: array<string, string>}> Keyed by rule id.
	 */
	public static function outcomes(): array {
		return self::$outcomes;
	}

	/**
	 * Dequeue the matched handles. Runs at wp_enqueue_scripts and again before the footer scripts print.
	 */
	public static function apply(): void {
		if ( ! self::is_front_request() || self::is_view_without_rules() ) {
			return;
		}

		$matched = self::matched_rules();
		if ( array() === $matched && array() === self::$errored ) {
			return;
		}

		// F11: the device is checked only after the page matched.
		$rules = array_values( array_filter( $matched, static fn( Rule $rule ): bool => Device::matches( $rule->device ) ) );

		$final = doing_action( 'wp_print_footer_scripts' );
		$never = array_map( 'strval', (array) apply_filters( 'perfsm_never_dequeue', array( 'admin-bar', 'perfsm-panel' ) ) );
		$todo  = array();
		foreach ( $rules as $rule ) {
			$deps = self::registry( $rule );
			foreach ( self::targets( $rule, $deps ) as $handle ) {
				if ( ! in_array( $handle, $never, true ) && $deps->query( $handle, 'enqueued' ) ) {
					$todo[ $rule->id ][ $handle ] = true;
					$deps->dequeue( $handle );
				}
			}
		}

		foreach ( $rules as $rule ) {
			$removed = $todo[ $rule->id ] ?? array();
			$outcome = $rule->is_pattern()
				? Pattern::outcome( self::registry( $rule ), $rule->handle, $never, $removed, self::$outcomes[ $rule->id ] ?? array() )
				: self::outcome( $rule, in_array( $rule->handle, $never, true ), isset( $removed[ $rule->handle ] ) );
			if ( self::keeps_earlier( $rule->id, $outcome['status'] ) ) {
				continue;
			}
			self::$outcomes[ $rule->id ] = $outcome + array( 'device' => Device::current() );
		}

		foreach ( $matched as $rule ) {
			if ( ! Device::matches( $rule->device ) ) {
				self::$outcomes[ $rule->id ] = self::result( 'other_device' ) + array( 'device' => Device::current() );
			}
		}

		foreach ( self::$errored as $id => $failed ) {
			self::$outcomes[ $id ] = self::result( 'pattern_error', array( $failed['detail'] ) ) + array( 'device' => Device::current() );
		}

		if ( $final ) {
			foreach ( $matched as $rule ) {
				do_action( 'perfsm_rule_applied', $rule, self::$outcomes[ $rule->id ] );
			}
		}
	}

	/**
	 * The handles a rule acts on: its own, or what its pattern matches among the registered handles of its kind.
	 *
	 * @param Rule            $rule The rule.
	 * @param WP_Dependencies $deps Its registry.
	 * @return string[]
	 */
	private static function targets( Rule $rule, WP_Dependencies $deps ): array {
		return $rule->is_pattern() ? Pattern::matching( $rule->handle, array_keys( $deps->registered ) ) : array( $rule->handle );
	}

	/**
	 * Work out one rule's outcome after the dequeuing.
	 *
	 * @param Rule $rule      The rule.
	 * @param bool $is_protected Whether the handle is on the never-dequeue list.
	 * @param bool $removed   Whether this pass took it off the queue.
	 * @return array{status: string, detail: string[]}
	 */
	private static function outcome( Rule $rule, bool $is_protected, bool $removed ): array {
		$deps = self::registry( $rule );
		if ( $is_protected ) {
			return self::result( 'protected' );
		}
		if ( ! isset( $deps->registered[ $rule->handle ] ) ) {
			return self::result( 'unknown_handle' );
		}
		if ( ! $removed ) {
			return self::result( 'not_loaded' );
		}

		$needed = Dependencies::needed_by( $deps, $rule->handle, $deps->queue );

		return array() === $needed ? self::result( 'applied' ) : self::result( 'needed_by', $needed );
	}

	/**
	 * Whether the footer pass should keep an earlier outcome: a handle gone from the queue is not "not loaded".
	 *
	 * @param int    $id     Rule id.
	 * @param string $status The new status.
	 */
	private static function keeps_earlier( int $id, string $status ): bool {
		return 'not_loaded' === $status && in_array( self::$outcomes[ $id ]['status'] ?? '', array( 'applied', 'needed_by' ), true );
	}

	/**
	 * Build an outcome.
	 *
	 * @param string   $status Status name.
	 * @param string[] $detail Handles that need this one.
	 * @return array{status: string, detail: string[]}
	 */
	private static function result( string $status, array $detail = array() ): array {
		return array(
			'status' => $status,
			'detail' => $detail,
		);
	}

	/**
	 * The registry a rule's kind lives in.
	 *
	 * @param Rule $rule The rule.
	 */
	private static function registry( Rule $rule ): WP_Dependencies {
		return 'style' === $rule->kind ? wp_styles() : wp_scripts();
	}

	/**
	 * The rules that match this request and apply to this user. Reads perfsm_rules once, and only when the index asks.
	 *
	 * @return Rule[]
	 */
	private static function matched_rules(): array {
		if ( null !== self::$matched ) {
			return self::$matched;
		}

		self::$matched = array();
		$path          = self::request_path();
		$post_type     = self::post_type();
		if ( ! Index::needs_rules( Index::key_for_path( $path ), $post_type, current_user_can( 'manage_options' ) ) ) {
			return self::$matched;
		}

		// Regular expressions last: the cheap scopes are tested first (SPEC §10).
		$rules = Store::all( false );
		usort( $rules, static fn( Rule $a, Rule $b ): int => ( 'regex' === $a->scope['type'] ) <=> ( 'regex' === $b->scope['type'] ) );
		$found = array();
		foreach ( $rules as $rule ) {
			if ( Matcher::matches( $rule->scope, $path, $post_type ) && State::applies( $rule ) ) {
				$found[] = $rule;
			} elseif ( 'regex' === $rule->scope['type'] ) {
				self::note_error( $rule, $path );
			}
		}
		self::$matched = $found;

		return $found;
	}

	/**
	 * Remember a rule whose expression failed, so its outcome can show it (SPEC §6.6).
	 *
	 * @param Rule   $rule The regex rule.
	 * @param string $path Normalised request path.
	 */
	private static function note_error( Rule $rule, string $path ): void {
		$error = Pattern::error_for( (string) $rule->scope['regex'], $path );
		if ( null !== $error && State::applies( $rule ) ) {
			self::$errored[ $rule->id ] = array(
				'rule'   => $rule,
				'detail' => $error->get_error_message(),
			);
		}
	}

	/**
	 * The post type of a single view or post type archive, else null.
	 */
	public static function post_type(): ?string {
		$object = get_queried_object();
		if ( is_singular() && $object instanceof \WP_Post ) {
			return $object->post_type;
		}
		if ( is_post_type_archive() && $object instanceof \WP_Post_Type ) {
			return $object->name;
		}

		return null;
	}

	/**
	 * The request path as the rules see it: relative to the home URL, normalised.
	 */
	public static function request_path(): string {
		return Matcher::normalise( self::request_uri(), (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
	}

	/**
	 * The raw request URI.
	 */
	private static function request_uri(): string {
		return isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only normalised and compared.
	}

	/**
	 * Whether this is a page a visitor loads. The hooks don't fire elsewhere; this is the belt to that braces.
	 */
	public static function is_front_request(): bool {
		$login = 'wp-login.php' === ( $GLOBALS['pagenow'] ?? '' );

		return ! ( is_admin() || wp_doing_ajax() || wp_doing_cron() || $login || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) );
	}

	/**
	 * F7: an administrator with a valid nonce asked to see this page without rules.
	 */
	public static function is_view_without_rules(): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The nonce is verified on the next line.
		if ( ! isset( $_GET['perfsm_norules'], $_GET['_wpnonce'] ) || '1' !== $_GET['perfsm_norules'] ) {
			return false;
		}
		$nonce = sanitize_text_field( wp_unslash( (string) $_GET['_wpnonce'] ) );
		// phpcs:enable

		return current_user_can( 'manage_options' ) && false !== wp_verify_nonce( $nonce, self::NONCE_ACTION );
	}
}
