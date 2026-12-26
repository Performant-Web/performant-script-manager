<?php
/**
 * One rule: the shape and its sanitising (SPEC §9 Data, §13).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Rules;

use InvalidArgumentException;

/**
 * A value object. Construction throws on anything out of shape; from_array() is the way in for stored or posted data.
 */
final class Rule {

	public const MAX_HANDLE = 100;
	public const MAX_PATH   = 255;
	public const MAX_EXCEPT = 20;

	private const KINDS  = array( 'script', 'style' );
	private const STATES = array( 'test', 'live' );
	public const DEVICES = array( 'all', 'mobile', 'other' );

	private const OWNERS = array( 'plugin', 'theme', 'wordpress', 'host', 'unknown' );

	/**
	 * Build a rule; every field is checked here.
	 *
	 * @param int                   $id      Zero until the store assigns one.
	 * @param string                $handle  Asset handle.
	 * @param string                $kind    script or style.
	 * @param array<string, mixed>  $scope   One of the five scope shapes.
	 * @param string                $state   test or live.
	 * @param array<string, string> $owner   type, slug, name.
	 * @param int                   $user_id Who last changed it.
	 * @param int                   $changed Unix time of the last change.
	 * @param string                $device  all, mobile (phones and tablets) or other (F11).
	 * @throws InvalidArgumentException When a field is out of shape.
	 */
	public function __construct(
		public int $id,
		public string $handle,
		public string $kind,
		public array $scope,
		public string $state,
		public array $owner,
		public int $user_id,
		public int $changed,
		public string $device = 'all'
	) {
		if ( ! self::valid_handle( $handle ) ) {
			throw new InvalidArgumentException( 'Invalid handle.' );
		}
		if ( ! in_array( $kind, self::KINDS, true ) || ! in_array( $state, self::STATES, true ) ) {
			throw new InvalidArgumentException( 'Invalid kind or state.' );
		}
		if ( ! in_array( $device, self::DEVICES, true ) ) {
			throw new InvalidArgumentException( 'Devices must be all, mobile or other.' );
		}
		if ( ! self::valid_scope( $scope ) || ! self::valid_owner( $owner ) ) {
			throw new InvalidArgumentException( 'Invalid scope or owner.' );
		}
	}

	/**
	 * Build a rule from an array, keeping only the known keys and cleaning the text.
	 *
	 * @param array<string, mixed> $data Stored or posted data.
	 * @throws InvalidArgumentException When the result is out of shape.
	 */
	public static function from_array( array $data ): self {
		$scope = is_array( $data['scope'] ?? null ) ? $data['scope'] : array();
		$owner = is_array( $data['owner'] ?? null ) ? $data['owner'] : array();

		return new self(
			(int) ( $data['id'] ?? 0 ),
			self::clean_handle( $data['handle'] ?? '' ),
			(string) ( $data['kind'] ?? '' ),
			self::clean_scope( $scope ),
			(string) ( $data['state'] ?? '' ),
			array(
				'type' => (string) ( $owner['type'] ?? '' ),
				'slug' => sanitize_text_field( (string) ( $owner['slug'] ?? '' ) ),
				'name' => sanitize_text_field( (string) ( $owner['name'] ?? '' ) ),
			),
			(int) ( $data['user_id'] ?? 0 ),
			(int) ( $data['changed'] ?? 0 ),
			// A v0.1 rule has no device: it applies everywhere.
			is_scalar( $data['device'] ?? null ) ? (string) $data['device'] : 'all'
		);
	}

	/**
	 * The stored form.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'id'      => $this->id,
			'handle'  => $this->handle,
			'kind'    => $this->kind,
			'scope'   => $this->scope,
			'state'   => $this->state,
			'owner'   => $this->owner,
			'user_id' => $this->user_id,
			'changed' => $this->changed,
			'device'  => $this->device,
		);
	}

	/**
	 * A copy with some fields changed.
	 *
	 * @param array<string, mixed> $changes Field => value.
	 * @throws InvalidArgumentException When the result is out of shape.
	 */
	public function with( array $changes ): self {
		return self::from_array( array_merge( $this->to_array(), $changes ) );
	}

	/**
	 * Like sanitize_key, but keeps '.', '-' and upper case, which WordPress handles allow, and '*' for patterns.
	 *
	 * @param mixed $handle Raw handle.
	 */
	private static function clean_handle( $handle ): string {
		return preg_replace( '/[^A-Za-z0-9_.\-*]/', '', (string) $handle ) ?? '';
	}

	/**
	 * Whether a handle is non-empty, short enough and already clean.
	 *
	 * @param string $handle Candidate handle.
	 */
	private static function valid_handle( string $handle ): bool {
		if ( '' === $handle || strlen( $handle ) > self::MAX_HANDLE || self::clean_handle( $handle ) !== $handle ) {
			return false;
		}

		return ! str_contains( $handle, '*' ) || true === Pattern::check_handle( $handle );
	}

	/**
	 * Whether the handle is a pattern with *, expanded against the registered handles of the kind (F13).
	 */
	public function is_pattern(): bool {
		return str_contains( $this->handle, '*' );
	}

	/**
	 * Keep only the keys of the scope's type, with text cleaned.
	 *
	 * @param array<string, mixed> $scope Raw scope.
	 * @return array<string, mixed>
	 */
	private static function clean_scope( array $scope ): array {
		$type = (string) ( $scope['type'] ?? '' );
		return match ( $type ) {
			'page'      => array(
				'type' => $type,
				'path' => self::clean_path( $scope['path'] ?? '' ),
			),
			'pattern'   => array(
				'type'    => $type,
				'pattern' => self::clean_path( $scope['pattern'] ?? '' ),
			),
			'regex'     => array(
				'type'  => $type,
				'regex' => is_scalar( $scope['regex'] ?? null ) ? (string) preg_replace( '/[\x00-\x1F\x7F]/', '', (string) $scope['regex'] ) : '',
			),
			'post_type' => array(
				'type'      => $type,
				'post_type' => sanitize_key( (string) ( $scope['post_type'] ?? '' ) ),
			),
			'except'    => array(
				'type'  => $type,
				'paths' => array_map( array( self::class, 'clean_path' ), array_values( (array) ( $scope['paths'] ?? array() ) ) ),
			),
			default     => array( 'type' => $type ),
		};
	}

	/**
	 * Clean one path or pattern.
	 *
	 * @param mixed $path Raw path.
	 */
	private static function clean_path( $path ): string {
		return is_scalar( $path ) ? sanitize_text_field( (string) $path ) : '';
	}

	/**
	 * Whether a cleaned scope is one of the five shapes, within the caps.
	 *
	 * @param array<string, mixed> $scope A cleaned scope.
	 */
	private static function valid_scope( array $scope ): bool {
		switch ( $scope['type'] ?? '' ) {
			case 'page':
				return self::valid_path( $scope['path'] ?? null );
			case 'pattern':
				return self::valid_path( $scope['pattern'] ?? null );
			case 'regex':
				$regex = $scope['regex'] ?? null;
				return is_string( $regex ) && '' !== trim( $regex ) && strlen( $regex ) <= Pattern::MAX_REGEX;
			case 'post_type':
				$post_type = $scope['post_type'] ?? null;
				return is_string( $post_type ) && '' !== $post_type && strlen( $post_type ) <= 20;
			case 'except':
				$paths = $scope['paths'] ?? null;
				if ( ! is_array( $paths ) || count( $paths ) > self::MAX_EXCEPT ) {
					return false;
				}
				foreach ( $paths as $path ) {
					if ( ! self::valid_path( $path ) ) {
						return false;
					}
				}
				return true;
		}
		return false;
	}

	/**
	 * Whether a path or pattern is a non-empty string within the length cap.
	 *
	 * @param mixed $path Candidate path.
	 */
	private static function valid_path( $path ): bool {
		return is_string( $path ) && '' !== $path && strlen( $path ) <= self::MAX_PATH;
	}

	/**
	 * Whether the owner type is a known one.
	 *
	 * @param array<string, string> $owner A cleaned owner.
	 */
	private static function valid_owner( array $owner ): bool {
		return in_array( $owner['type'] ?? '', self::OWNERS, true );
	}
}
