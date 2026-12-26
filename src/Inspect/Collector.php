<?php
/**
 * Inspect mode, and the list of every printed script and style the panel shows (SPEC F1, F7, §6.5, §6.6, §9 component 7).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Inspect;

use Performant\ScriptManager\Rules\Applier;
use Performant\ScriptManager\Rules\Dependencies;
use Performant\ScriptManager\Rules\Rule;
use Performant\ScriptManager\Rules\State;
use Performant\ScriptManager\Rules\Store;
use WP_Dependencies;

/**
 * Collects data only; it prints nothing. Without the perfsm_inspect argument it adds no hook at all.
 */
final class Collector {

	public const ARG = 'perfsm_inspect';

	private const OWNER_ORDER = array( 'plugin', 'theme', 'wordpress', 'host', 'unknown' );
	private const OWN_HANDLES = array( 'perfsm-panel' );

	/**
	 * Whether this is an inspect request; null until asked (once per request).
	 *
	 * @var bool|null
	 */
	private static ?bool $inspect = null;

	/**
	 * The collected items; null until the footer pass.
	 *
	 * @var array<int, array<string, mixed>>|null
	 */
	private static ?array $items = null;

	/**
	 * Styles already printed when wp_head finished.
	 *
	 * @var string[]
	 */
	private static array $head_styles = array();

	/**
	 * Add the hooks, only when the request carries the inspect argument.
	 */
	public static function boot(): void {
		if ( ! isset( $_GET[ self::ARG ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only presence is tested; the nonce is verified in is_inspect_request().
			return;
		}
		add_action( 'wp_head', array( self::class, 'note_head' ), PHP_INT_MAX );
		add_action( 'wp_footer', array( self::class, 'collect' ), PHP_INT_MAX - 1 );
	}

	/**
	 * Forget this request's state and remove the hooks; for tests and long-running processes.
	 */
	public static function reset(): void {
		self::$inspect     = null;
		self::$items       = null;
		self::$head_styles = array();
		remove_action( 'wp_head', array( self::class, 'note_head' ), PHP_INT_MAX );
		remove_action( 'wp_footer', array( self::class, 'collect' ), PHP_INT_MAX - 1 );
	}

	/**
	 * Whether an administrator with a valid nonce asked to inspect this front-end page.
	 */
	public static function is_inspect_request(): bool {
		if ( null === self::$inspect ) {
			self::$inspect = self::check_request();
		}

		return self::$inspect;
	}

	/**
	 * A page URL that opens in inspect mode.
	 *
	 * @param string $url Page URL.
	 */
	public static function inspect_url( string $url ): string {
		return add_query_arg( self::ARG, wp_create_nonce( self::ARG ), $url );
	}

	/**
	 * What the panel says about hand-printed scripts, which cannot be listed.
	 */
	public static function hand_printed_note(): string {
		return __( 'Scripts and styles printed directly into the page are not listed here and cannot be switched off.', 'performant-script-manager' );
	}

	/**
	 * The printed items and the removed ones, sorted by owner type, owner name, handle, kind.
	 *
	 * @return array<int, array<string, mixed>> Empty outside inspect mode.
	 */
	public static function items(): array {
		return self::$items ?? array();
	}

	/**
	 * What the panel needs to say about this page.
	 *
	 * @return array{safe: bool, safe_source: ?string, without_rules: bool, path: string, post_type: ?string}
	 */
	public static function context(): array {
		return array(
			'safe'          => State::is_safe(),
			'safe_source'   => State::safe_source(),
			'without_rules' => Applier::is_view_without_rules(),
			'path'          => Applier::request_path(),
			'post_type'     => Applier::post_type(),
		);
	}

	/**
	 * Remember which styles wp_head printed, so later ones count as footer styles.
	 */
	public static function note_head(): void {
		if ( self::is_inspect_request() ) {
			self::$head_styles = array_values( wp_styles()->done );
		}
	}

	/**
	 * Build the list, once, after the footer scripts have printed.
	 */
	public static function collect(): void {
		if ( null !== self::$items || ! self::is_inspect_request() ) {
			return;
		}

		$rules      = self::rules_by_key();
		$items      = array();
		$registries = array(
			'script' => wp_scripts(),
			'style'  => wp_styles(),
		);
		foreach ( $registries as $kind => $deps ) {
			$printed = array_values( array_diff( $deps->done, self::OWN_HANDLES ) );
			foreach ( $printed as $handle ) {
				$items[] = self::item( $deps, $kind, $handle, $printed, $rules[ $kind . ':' . $handle ] ?? null );
			}
			foreach ( $rules as $found ) {
				if ( $found['rule']->kind === $kind && 'applied' === $found['outcome']['status'] && isset( $deps->registered[ $found['handle'] ] ) ) {
					$items[] = self::item( $deps, $kind, $found['handle'], $printed, $found, false );
				}
			}
		}

		usort( $items, array( self::class, 'compare' ) );
		self::$items = $items;
	}

	/**
	 * Matched rules that have no item to show: a failed expression, a pattern that matched no handle,
	 * or a pattern rule skipped for the device (SPEC §6.6, F12, F13).
	 *
	 * @return array<int, array{id: int, handle: string, kind: string, state: string, status: string, detail: string[]}>
	 */
	public static function rule_outcomes(): array {
		$list = array();
		foreach ( Applier::outcomes() as $id => $outcome ) {
			$rule = self::rule_by_id( $id );
			if ( ! $rule || ! self::has_no_item( $rule, $outcome ) ) {
				continue;
			}
			$list[] = array(
				'id'     => $rule->id,
				'handle' => $rule->handle,
				'kind'   => $rule->kind,
				'state'  => $rule->state,
				'status' => $outcome['status'],
				'detail' => $outcome['detail'],
			);
		}

		return $list;
	}

	/**
	 * Whether a matched rule has no item to carry its outcome.
	 *
	 * @param Rule                 $rule    The rule.
	 * @param array<string, mixed> $outcome Its outcome.
	 */
	private static function has_no_item( Rule $rule, array $outcome ): bool {
		return in_array( $outcome['status'], array( 'pattern_error', 'no_handle_matched' ), true )
			|| ( 'other_device' === $outcome['status'] && $rule->is_pattern() );
	}

	/**
	 * A stored rule by id.
	 *
	 * @param int $id Rule id.
	 */
	private static function rule_by_id( int $id ): ?Rule {
		foreach ( Store::all( false ) as $rule ) {
			if ( $rule->id === $id ) {
				return $rule;
			}
		}

		return null;
	}

	/**
	 * The inspect-mode test: front request, capability, then nonce. A visitor stops at the capability, with no query.
	 */
	private static function check_request(): bool {
		if ( ! isset( $_GET[ self::ARG ] ) || ! Applier::is_front_request() || ! current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified below.
			return false;
		}
		$nonce = sanitize_text_field( wp_unslash( (string) $_GET[ self::ARG ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		return false !== wp_verify_nonce( $nonce, self::ARG );
	}

	/**
	 * The matched rules that got an outcome, keyed "kind:handle".
	 *
	 * A pattern rule is listed once per handle it matched, with that handle's own status.
	 *
	 * @return array<string, array{rule: Rule, handle: string, outcome: array<string, mixed>}>
	 */
	private static function rules_by_key(): array {
		$outcomes = Applier::outcomes();
		$found    = array();
		if ( array() === $outcomes ) {
			return $found;
		}
		foreach ( Store::all( false ) as $rule ) {
			if ( ! isset( $outcomes[ $rule->id ] ) ) {
				continue;
			}
			$outcome = $outcomes[ $rule->id ];
			if ( $rule->is_pattern() ) {
				foreach ( (array) ( $outcome['handles'] ?? array() ) as $handle => $status ) {
					$key = $rule->kind . ':' . $handle;
					if ( ! isset( $found[ $key ] ) ) {
						$found[ $key ] = array(
							'rule'    => $rule,
							'handle'  => (string) $handle,
							'outcome' => array(
								'status' => (string) $status,
								'detail' => 'needed_by' === $status ? $outcome['detail'] : array(),
							),
						);
					}
				}
				continue;
			}
			$key = $rule->kind . ':' . $rule->handle;
			if ( ! isset( $found[ $key ] ) ) {
				$found[ $key ] = array(
					'rule'    => $rule,
					'handle'  => $rule->handle,
					'outcome' => $outcome,
				);
			}
		}

		return $found;
	}

	/**
	 * One list entry. Inline code is never read, only its presence.
	 *
	 * @param WP_Dependencies           $deps        The registry.
	 * @param string                    $kind        script or style.
	 * @param string                    $handle      Handle.
	 * @param string[]                  $printed     Printed handles of this kind.
	 * @param array<string, mixed>|null $found       Matched rule and its outcome.
	 * @param bool                      $was_printed Whether it was printed (false: a rule removed it).
	 * @return array<string, mixed>
	 */
	private static function item( WP_Dependencies $deps, string $kind, string $handle, array $printed, ?array $found, bool $was_printed = true ): array {
		$reg = $deps->registered[ $handle ] ?? null;
		$src = $reg && is_string( $reg->src ) ? $reg->src : '';
		// WordPress resolves a relative src against the site; the owner and size lookups need the same.
		$full = ( '' !== $src && str_starts_with( $src, '/' ) && ! str_starts_with( $src, '//' ) ) ? site_url( $src ) : $src;

		return array(
			'handle'    => $handle,
			'kind'      => $kind,
			'src'       => $full,
			'owner'     => Owner::of( $full ),
			'size'      => self::size( $full ),
			'where'     => self::where( $deps, $kind, $handle, $was_printed ),
			'needs'     => $reg ? array_values( array_filter( (array) $reg->deps, static fn( $d ): bool => isset( $deps->registered[ $d ] ) ) ) : array(),
			'needed_by' => Dependencies::needed_by( $deps, $handle, $printed ),
			'inline'    => $reg && self::has_inline( $kind, (array) $reg->extra ),
			'rule'      => $found ? self::rule_part( $found ) : null,
		);
	}

	/**
	 * The rule fields on an item.
	 *
	 * @param array<string, mixed> $found Matched rule and outcome.
	 * @return array{id: int, state: string, status: string, detail: string[]}
	 */
	private static function rule_part( array $found ): array {
		return array(
			'id'     => $found['rule']->id,
			'state'  => $found['rule']->state,
			'status' => $found['outcome']['status'],
			'detail' => $found['outcome']['detail'],
		);
	}

	/**
	 * Head or footer.
	 *
	 * @param WP_Dependencies $deps    The registry.
	 * @param string          $kind    script or style.
	 * @param string          $handle  Handle.
	 * @param bool            $printed Whether it was printed.
	 */
	private static function where( WP_Dependencies $deps, string $kind, string $handle, bool $printed ): string {
		if ( 'script' === $kind ) {
			return ( $deps instanceof \WP_Scripts && in_array( $handle, $deps->in_footer, true ) ) || 1 === ( $deps->registered[ $handle ]->extra['group'] ?? 0 ) ? 'footer' : 'head';
		}

		return $printed && ! in_array( $handle, self::$head_styles, true ) ? 'footer' : 'head';
	}

	/**
	 * Whether the handle carries inline code.
	 *
	 * @param string               $kind  script or style.
	 * @param array<string, mixed> $extra The registration's extra data.
	 */
	private static function has_inline( string $kind, array $extra ): bool {
		$keys = 'script' === $kind ? array( 'before', 'after', 'data' ) : array( 'after' );
		foreach ( $keys as $key ) {
			if ( array() !== array_filter( (array) ( $extra[ $key ] ?? array() ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Bytes of the local file behind a URL, or null for another host, no file or a missing file.
	 *
	 * @param string $src Absolute source URL.
	 */
	private static function size( string $src ): ?int {
		$path = substr( $src, 0, strcspn( $src, '?#' ) );
		if ( '' === $path || str_contains( $path, '..' ) ) {
			return null;
		}
		$maps = array(
			content_url( '/' ) => trailingslashit( WP_CONTENT_DIR ),
			includes_url( '' ) => trailingslashit( ABSPATH . 'wp-includes' ),
			site_url( '/' )    => trailingslashit( ABSPATH ),
		);
		foreach ( $maps as $url => $dir ) {
			if ( str_starts_with( $path, $url ) ) {
				$file = $dir . rawurldecode( substr( $path, strlen( $url ) ) );
				return is_file( $file ) ? (int) filesize( $file ) : null;
			}
		}

		return null;
	}

	/**
	 * Sort order: owner type, owner name, handle, kind.
	 *
	 * @param array<string, mixed> $a One item.
	 * @param array<string, mixed> $b Another.
	 */
	private static function compare( array $a, array $b ): int {
		$ta = array_search( $a['owner']['type'], self::OWNER_ORDER, true );
		$tb = array_search( $b['owner']['type'], self::OWNER_ORDER, true );

		return array( $ta, $a['owner']['name'], $a['handle'], $a['kind'] ) <=> array( $tb, $b['owner']['name'], $b['handle'], $b['kind'] );
	}
}
