<?php
/**
 * The REST routes the panel and the screen call (SPEC §9 component 13, "Hooks and REST").
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Rest;

use InvalidArgumentException;
use Performant\ScriptManager\Inspect\Collector;
use Performant\ScriptManager\Log\Changes;
use Performant\ScriptManager\Rules\Pattern;
use Performant\ScriptManager\Rules\Rule;
use Performant\ScriptManager\Rules\State;
use Performant\ScriptManager\Rules\Store;
use Performant\ScriptManager\Transfer\Exporter;
use Performant\ScriptManager\Transfer\Importer;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Every route needs manage_options; WordPress's cookie nonce (wp_rest) covers the writes. Each change is logged.
 */
final class Routes {

	public const NAMESPACE = 'performant-script-manager/v1';
	public const MAX_ITEMS = Store::CAP;
	public const MAX_NOTE  = 200;

	/**
	 * Register the routes; hooked on rest_api_init.
	 */
	public static function register(): void {
		$routes = array(
			'/rules'                     => array( 'POST', 'save' ),
			'/rules/publish'             => array( 'POST', 'publish_all' ),
			'/rules/(?P<id>\d+)/publish' => array( 'POST', 'publish' ),
			'/rules/(?P<id>\d+)'         => array( 'DELETE', 'delete' ),
			'/undo/(?P<log_id>\d+)'      => array( 'POST', 'undo' ),
			'/safe'                      => array( 'POST', 'safe' ),
			'/inspect'                   => array( 'GET', 'inspect' ),
			'/export'                    => array( 'GET', 'export' ),
			'/import'                    => array( 'POST', 'import' ),
		);
		foreach ( $routes as $route => [ $method, $callback ] ) {
			register_rest_route(
				self::NAMESPACE,
				$route,
				array(
					'methods'             => $method,
					'callback'            => array( self::class, $callback ),
					'permission_callback' => array( self::class, 'allowed' ),
				)
			);
		}
	}

	/**
	 * Only administrators (SPEC §13).
	 */
	public static function allowed(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * POST /rules: save test rules, one per item; a rule already saved is returned, not added again.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save( WP_REST_Request $request ) {
		$rules = self::rules_from( $request );
		if ( is_wp_error( $rules ) ) {
			return $rules;
		}

		$existing = Store::all();
		$new      = array();
		$out      = array();
		foreach ( $rules as $rule ) {
			$found = self::find_same( $rule, array_merge( $existing, $new ) );
			if ( $found ) {
				$out[] = $found;
				continue;
			}
			$new[] = $rule;
			$out[] = $rule;
		}
		if ( $new && Store::count() + count( $new ) > Store::CAP ) {
			return Store::cap_error();
		}

		$note = mb_substr( sanitize_text_field( (string) $request->get_param( 'note' ) ), 0, self::MAX_NOTE );
		foreach ( $new as $rule ) {
			$id = Store::add( $rule );
			if ( is_wp_error( $id ) ) {
				return $id;
			}
			$saved = Store::get( $id );
			Changes::record( 'save', null, $saved, $note );
			foreach ( array_keys( $out, $rule, true ) as $key ) {
				$out[ $key ] = $saved ?? $rule;
			}
		}

		return new WP_REST_Response( array( 'rules' => array_map( static fn( Rule $r ): array => $r->to_array(), $out ) ), 201 );
	}

	/**
	 * POST /rules/{id}/publish: make one test rule live.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function publish( WP_REST_Request $request ) {
		$before = Store::get( (int) $request['id'] );
		if ( null === $before ) {
			return self::not_found();
		}
		if ( 'test' === $before->state && State::publish( $before->id ) ) {
			Changes::record( 'publish', $before, Store::get( $before->id ) );
		}

		return new WP_REST_Response( array( 'rule' => Store::get( $before->id )?->to_array() ), 200 );
	}

	/**
	 * POST /rules/publish: make every test rule live, one log line each.
	 */
	public static function publish_all(): WP_REST_Response {
		$published = 0;
		foreach ( Store::all() as $before ) {
			if ( 'test' === $before->state && State::publish( $before->id ) ) {
				Changes::record( 'publish', $before, Store::get( $before->id ) );
				++$published;
			}
		}

		return new WP_REST_Response( array( 'published' => $published ), 200 );
	}

	/**
	 * DELETE /rules/{id}.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete( WP_REST_Request $request ) {
		$rule = Store::delete( (int) $request['id'] );
		if ( null === $rule ) {
			return self::not_found();
		}
		Changes::record( 'delete', $rule, null );

		return new WP_REST_Response( array( 'deleted' => $rule->id ), 200 );
	}

	/**
	 * POST /undo/{log_id}: Changes::undo()'s errors pass through with their statuses.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function undo( WP_REST_Request $request ) {
		$line_id = (int) $request['log_id'];
		$result  = Changes::undo( $line_id );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response( array( 'undone' => $line_id ), 200 );
	}

	/**
	 * POST /safe {on: bool}: the safe-mode switch. Deletes no rule.
	 *
	 * @param WP_REST_Request $request The request.
	 */
	public static function safe( WP_REST_Request $request ): WP_REST_Response {
		$on = (bool) rest_sanitize_boolean( (string) $request->get_param( 'on' ) );
		State::set_safe( $on );
		Changes::record( 'safe', null, null, $on ? 'on' : 'off' );

		return new WP_REST_Response(
			array(
				'safe'   => State::is_safe(),
				'source' => State::safe_source(),
			),
			200
		);
	}

	/**
	 * GET /inspect?url=: the page's inspect-mode URL. Makes no request to it (SPEC §13).
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function inspect( WP_REST_Request $request ) {
		$url = InspectUrl::resolve( (string) $request->get_param( 'url' ) );
		if ( null === $url ) {
			return new WP_Error(
				'perfsm_bad_url',
				__( 'Enter the address of a page on this site. Admin and login pages have no rules.', 'performant-script-manager' ),
				array( 'status' => 400 )
			);
		}

		return new WP_REST_Response( array( 'url' => Collector::inspect_url( $url ) ), 200 );
	}

	/**
	 * GET /export: the rules file and the name to save it under.
	 */
	public static function export(): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'filename' => Exporter::filename(),
				'file'     => Exporter::build(),
			),
			200
		);
	}

	/**
	 * POST /import {content}: the file's text; the Importer's errors pass through as they are.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function import( WP_REST_Request $request ) {
		$content = $request->get_param( 'content' );
		if ( ! is_string( $content ) ) {
			return self::invalid( __( 'Send the text of the rules file as "content".', 'performant-script-manager' ) );
		}
		$result = Importer::import( $content );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response(
			array(
				'added'   => $result['added'],
				'skipped' => $result['skipped'],
				'message' => $result['message'],
			),
			200
		);
	}

	/**
	 * The posted items as new test rules, or perfsm_invalid.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return Rule[]|WP_Error
	 */
	private static function rules_from( WP_REST_Request $request ) {
		$items = $request->get_param( 'items' );
		if ( ! is_array( $items ) || ! $items || count( $items ) > self::MAX_ITEMS ) {
			/* translators: %d: the most items one request may hold */
			return self::invalid( sprintf( __( 'Send between 1 and %d items.', 'performant-script-manager' ), self::MAX_ITEMS ) );
		}

		$problem = self::batch_problem( $request, $items );
		if ( $problem ) {
			return $problem;
		}

		$rules = array();
		try {
			foreach ( $items as $item ) {
				$item    = is_array( $item ) ? $item : array();
				$rules[] = Rule::from_array(
					array(
						'handle'  => $item['handle'] ?? '',
						'kind'    => $item['kind'] ?? '',
						'owner'   => $item['owner'] ?? array(),
						'scope'   => $request->get_param( 'scope' ),
						'device'  => $request->get_param( 'device' ) ?? 'all',
						'state'   => 'test',
						'user_id' => get_current_user_id(),
						'changed' => time(),
					)
				);
			}
		} catch ( InvalidArgumentException $e ) {
			return self::invalid( $e->getMessage() );
		}

		return $rules;
	}

	/**
	 * The first problem with the device, the expression or a handle pattern, before any rule is built.
	 *
	 * @param WP_REST_Request $request The request.
	 * @param array<mixed>    $items   The posted items.
	 */
	private static function batch_problem( WP_REST_Request $request, array $items ): ?WP_Error {
		$device = $request->get_param( 'device' ) ?? 'all';
		if ( ! is_string( $device ) || ! in_array( $device, Rule::DEVICES, true ) ) {
			return self::invalid( __( 'Devices must be all, mobile or other.', 'performant-script-manager' ) );
		}

		$scope = $request->get_param( 'scope' );
		if ( is_array( $scope ) && 'regex' === ( $scope['type'] ?? '' ) ) {
			$checked = Pattern::check_regex( is_string( $scope['regex'] ?? null ) ? $scope['regex'] : '' );
			if ( is_wp_error( $checked ) ) {
				return self::invalid( $checked->get_error_message() );
			}
		}

		foreach ( $items as $item ) {
			$handle = is_array( $item ) && is_string( $item['handle'] ?? null ) ? $item['handle'] : '';
			if ( str_contains( $handle, '*' ) ) {
				$checked = Pattern::check_handle( $handle );
				if ( is_wp_error( $checked ) ) {
					return self::invalid( $checked->get_error_message() );
				}
			}
		}

		return null;
	}

	/**
	 * A saved rule with the same handle, kind and scope, if any.
	 *
	 * @param Rule   $rule  The candidate.
	 * @param Rule[] $rules Saved or about to be saved.
	 */
	private static function find_same( Rule $rule, array $rules ): ?Rule {
		foreach ( $rules as $other ) {
			if ( $other->handle === $rule->handle && $other->kind === $rule->kind && $other->device === $rule->device && $other->scope === $rule->scope ) {
				return $other;
			}
		}

		return null;
	}

	/**
	 * A 400 perfsm_invalid.
	 *
	 * @param string $message Plain words.
	 */
	private static function invalid( string $message ): WP_Error {
		return new WP_Error( 'perfsm_invalid', $message, array( 'status' => 400 ) );
	}

	/**
	 * A 404 perfsm_not_found.
	 */
	private static function not_found(): WP_Error {
		return new WP_Error( 'perfsm_not_found', __( 'That rule no longer exists.', 'performant-script-manager' ), array( 'status' => 404 ) );
	}
}
