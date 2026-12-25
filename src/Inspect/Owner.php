<?php
/**
 * Maps an asset's source URL to the plugin, theme, WordPress or host it belongs to (SPEC F1, §9 component 8).
 *
 * @package Performant\ScriptManager
 */

namespace Performant\ScriptManager\Inspect;

/**
 * Rules are checked in order: the first match wins, so a CDN copy of a plugin file is listed under its host.
 */
final class Owner {

	private const NO_FILE   = 'No file (groups other items)';
	private const THIS_SITE = 'This site';
	// The type value is a fixed slug the screen and the tests compare against, not prose.
	private const CORE = 'wordpress'; // phpcs:ignore WordPress.WP.CapitalPDangit.MisspelledInText

	/**
	 * Who a source URL belongs to.
	 *
	 * @param string|false|null $src Source URL as printed or registered; may be relative or protocol-relative.
	 * @return array{type: string, slug: string, name: string} Type is plugin, theme, WordPress, host or unknown.
	 */
	public static function of( $src ): array {
		if ( ! is_string( $src ) || '' === $src ) {
			return self::owner( 'unknown', '', self::NO_FILE );
		}

		$url  = self::absolute( $src );
		$file = substr( $url, 0, strcspn( $url, '?#' ) );
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );

		if ( '' !== $host && self::site_host() !== $host ) {
			return self::owner( 'host', $host, $host );
		}
		if ( str_starts_with( $file, includes_url( '' ) ) || str_starts_with( $file, admin_url( '' ) ) ) {
			return self::owner( self::CORE, self::CORE, 'WordPress' );
		}

		$owner = self::under( $file, trailingslashit( plugins_url() ), 'plugin' )
			?? self::under( $file, trailingslashit( self::mu_plugins_url() ), 'plugin' )
			?? self::under( $file, trailingslashit( get_theme_root_uri() ), 'theme' );

		return $owner ?? self::owner( 'unknown', '', self::THIS_SITE );
	}

	/**
	 * Whether the owner is switched on, for the screen's "owner not active" notice (F8).
	 *
	 * @param array{type: string, slug: string, name: string} $owner An owner from of().
	 * @return bool False only for a plugin or theme that is installed but not in use, or not installed at all.
	 */
	public static function is_active( array $owner ): bool {
		return match ( $owner['type'] ) {
			'plugin' => self::plugin_is_active( $owner['slug'] ),
			'theme'  => in_array( $owner['slug'], array( get_stylesheet(), get_template() ), true ),
			default  => true,
		};
	}

	/**
	 * Owner of a URL under one of our folders, or null when it is not under it.
	 *
	 * @param string $file   URL without query or fragment.
	 * @param string $prefix Folder URL with a trailing slash.
	 * @param string $type   plugin or theme.
	 * @return array{type: string, slug: string, name: string}|null
	 */
	private static function under( string $file, string $prefix, string $type ): ?array {
		if ( ! str_starts_with( $file, $prefix ) ) {
			return null;
		}

		$slug = explode( '/', substr( $file, strlen( $prefix ) ), 2 )[0];
		if ( '' === $slug ) {
			return null;
		}

		return 'plugin' === $type
			? self::owner( 'plugin', $slug, self::plugin_name( $slug ) )
			: self::owner( 'theme', $slug, self::theme_name( $slug ) );
	}

	/**
	 * Turn a relative or protocol-relative source into an absolute URL on this site or elsewhere.
	 *
	 * @param string $src Source as printed.
	 * @return string Absolute URL (or the source unchanged when it already has a scheme).
	 */
	private static function absolute( string $src ): string {
		if ( str_starts_with( $src, '//' ) ) {
			return (string) wp_parse_url( site_url(), PHP_URL_SCHEME ) . ':' . $src;
		}
		if ( 1 === preg_match( '#^[a-z][a-z0-9+.-]*:#i', $src ) ) {
			return $src;
		}
		if ( str_starts_with( $src, '/' ) ) {
			return self::origin() . $src;
		}

		return trailingslashit( site_url() ) . $src;
	}

	/**
	 * Folder of must-use plugins. This is WordPress's default for WPMU_PLUGIN_URL; a site that moves
	 * the folder with that constant is not covered (PHPStan bans the constant in this plugin).
	 *
	 * @return string
	 */
	private static function mu_plugins_url(): string {
		return content_url( 'mu-plugins' );
	}

	/**
	 * Scheme, host and port of the site, with no path.
	 *
	 * @return string For example 'https://example.com:8443'.
	 */
	private static function origin(): string {
		$parts = wp_parse_url( site_url() );
		$port  = isset( $parts['port'] ) ? ':' . $parts['port'] : '';

		return ( $parts['scheme'] ?? 'https' ) . '://' . ( $parts['host'] ?? '' ) . $port;
	}

	/**
	 * Lower-cased host of the site, to tell this site from another host.
	 *
	 * @return string
	 */
	private static function site_host(): string {
		return strtolower( (string) wp_parse_url( site_url(), PHP_URL_HOST ) );
	}

	/**
	 * Display name of an installed plugin folder, or its folder name when no header is found.
	 *
	 * @param string $slug Plugin folder, or file name of a single-file plugin.
	 * @return string
	 */
	private static function plugin_name( string $slug ): string {
		foreach ( self::installed_plugins() as $file => $data ) {
			if ( self::plugin_folder( (string) $file ) === $slug ) {
				$name = (string) ( $data['Name'] ?? '' );
				return '' !== $name ? $name : $slug;
			}
		}

		return $slug;
	}

	/**
	 * Display name of a theme folder, or its folder name when the theme is not installed.
	 *
	 * @param string $slug Theme folder.
	 * @return string
	 */
	private static function theme_name( string $slug ): string {
		$name = (string) wp_get_theme( $slug )->get( 'Name' );

		return '' !== $name ? $name : $slug;
	}

	/**
	 * Whether any plugin file in this folder is active. False when the folder holds no installed plugin.
	 *
	 * @param string $slug Plugin folder, or file name of a single-file plugin.
	 * @return bool
	 */
	private static function plugin_is_active( string $slug ): bool {
		foreach ( array_keys( self::installed_plugins() ) as $file ) {
			if ( self::plugin_folder( (string) $file ) === $slug && is_plugin_active( (string) $file ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The folder part of a plugin file path: 'folder/file.php' gives 'folder', 'file.php' gives 'file.php'.
	 *
	 * @param string $file Plugin file path relative to the plugins folder.
	 * @return string
	 */
	private static function plugin_folder( string $file ): string {
		return explode( '/', $file, 2 )[0];
	}

	/**
	 * Installed plugins, read from disk once per request. Only inspect mode and our screen get here.
	 *
	 * The admin plugin helpers are not loaded on the front end, so they are required on first use.
	 *
	 * @return array<string, array<string, mixed>> Plugin file path => header data.
	 */
	private static function installed_plugins(): array {
		static $plugins = null;

		if ( null === $plugins ) {
			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			$plugins = get_plugins();
		}

		return $plugins;
	}

	/**
	 * Build an owner array in the shape of() returns.
	 *
	 * @param string $type Owner type.
	 * @param string $slug Owner slug.
	 * @param string $name Display name.
	 * @return array{type: string, slug: string, name: string}
	 */
	private static function owner( string $type, string $slug, string $name ): array {
		return array(
			'type' => $type,
			'slug' => $slug,
			'name' => $name,
		);
	}
}
