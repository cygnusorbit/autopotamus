<?php
/**
 * Redirects: plain 301 rules from an old address on this site to a new address. Up to 200 rules in one small option.
 * Nothing is written and nothing is sent when a visitor is redirected.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Redirects {

	public const OPTION = 'autopotamus_redirects';
	public const MAX    = 200;

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'template_redirect', array( self::class, 'maybe_redirect' ), 1 );
	}

	/**
	 * Stored rules, keyed by a short id: from (path), to (path or address).
	 *
	 * @return array<string,array{from:string,to:string}>
	 */
	public static function all(): array {
		$raw = get_option( self::OPTION, array() );
		$out = array();
		if ( is_array( $raw ) ) {
			foreach ( $raw as $id => $rule ) {
				if ( is_array( $rule ) && isset( $rule['from'], $rule['to'] ) && is_string( $rule['from'] ) && is_string( $rule['to'] ) ) {
					$out[ (string) $id ] = array( 'from' => $rule['from'], 'to' => $rule['to'] );
				}
			}
		}
		return $out;
	}

	/**
	 * An old address as a path: it must start with a slash, holds no query or fragment, no spaces, and its trailing slash is dropped.
	 * Returns an empty string when the address cannot be used.
	 *
	 * @param string $raw Typed address.
	 */
	public static function clean_from( string $raw ): string {
		$raw = trim( $raw );
		if ( preg_match( '#^https?://#i', $raw ) ) {
			$raw = (string) wp_parse_url( $raw, PHP_URL_PATH );
		}
		$raw = (string) strtok( $raw, '?#' );
		if ( '' === $raw || '/' !== $raw[0] || strlen( $raw ) > 300 || preg_match( '/[\s<>"\\\\]/', $raw ) || 0 === strpos( $raw, '//' ) ) {
			return '';
		}
		$raw = untrailingslashit( $raw );
		return '' === $raw ? '' : $raw;
	}

	/**
	 * A new address: a path on this site (starts with one slash) or an http or https address. Empty when it cannot be used.
	 *
	 * @param string $raw Typed address.
	 */
	public static function clean_to( string $raw ): string {
		$raw = trim( $raw );
		if ( '' === $raw || strlen( $raw ) > 500 || preg_match( '/[\s<>"]/', $raw ) ) {
			return '';
		}
		if ( '/' === $raw[0] && 0 !== strpos( $raw, '//' ) ) {
			return $raw;
		}
		return preg_match( '#^https?://#i', $raw ) ? esc_url_raw( $raw, array( 'http', 'https' ) ) : '';
	}

	/**
	 * The path a new address points at on this site, or an empty string for another site.
	 *
	 * @param string $to Cleaned new address.
	 */
	private static function local_path( string $to ): string {
		if ( '/' === $to[0] ) {
			return self::clean_from( $to );
		}
		$home = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$host = (string) wp_parse_url( $to, PHP_URL_HOST );
		if ( '' === $host || 0 !== strcasecmp( $host, $home ) ) {
			return '';
		}
		$path = self::clean_from( (string) wp_parse_url( $to, PHP_URL_PATH ) );
		$base = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
		return ( '' !== $base && 0 === strpos( $path, $base ) ) ? substr( $path, strlen( $base ) ) : $path;
	}

	/**
	 * Add a rule. Returns true, or a WP_Error: from, to, same, loop, exists, limit.
	 *
	 * @param string $from Old address.
	 * @param string $to   New address.
	 * @return true|\WP_Error
	 */
	public static function add( string $from, string $to ) {
		$from_clean = self::clean_from( $from );
		$to_clean   = self::clean_to( $to );
		if ( '' === $from_clean ) {
			return new \WP_Error( 'from', __( 'The old address must be a path on your site that starts with a slash, for example /old-page.', 'autopotamus' ) );
		}
		if ( '' === $to_clean ) {
			return new \WP_Error( 'to', __( 'The new address must be a path that starts with a slash or an address that starts with http:// or https://.', 'autopotamus' ) );
		}
		$target = self::local_path( $to_clean );
		if ( '' !== $target && strtolower( $target ) === strtolower( $from_clean ) ) {
			return new \WP_Error( 'same', __( 'The old and the new address are the same page.', 'autopotamus' ) );
		}
		$rules = self::all();
		if ( count( $rules ) >= self::MAX ) {
			/* translators: %d: rule limit. */
			return new \WP_Error( 'limit', sprintf( __( 'You can keep up to %d redirects. Delete one first.', 'autopotamus' ), self::MAX ) );
		}
		foreach ( $rules as $rule ) {
			if ( strtolower( $rule['from'] ) === strtolower( $from_clean ) ) {
				return new \WP_Error( 'exists', __( 'There is already a redirect for that old address.', 'autopotamus' ) );
			}
			if ( '' !== $target && strtolower( $rule['from'] ) === strtolower( $target ) && strtolower( self::local_path( $rule['to'] ) ) === strtolower( $from_clean ) ) {
				return new \WP_Error( 'loop', __( 'That would send visitors back and forth between two addresses.', 'autopotamus' ) );
			}
		}
		$rules[ substr( md5( strtolower( $from_clean ) ), 0, 8 ) ] = array( 'from' => $from_clean, 'to' => $to_clean );
		update_option( self::OPTION, $rules, true );
		return true;
	}

	/**
	 * Delete a rule. Returns false when there is no such rule.
	 *
	 * @param string $id Rule id.
	 */
	public static function remove( string $id ): bool {
		$rules = self::all();
		if ( ! isset( $rules[ $id ] ) ) {
			return false;
		}
		unset( $rules[ $id ] );
		update_option( self::OPTION, $rules, true );
		return true;
	}

	/**
	 * The new address for a requested path, or null.
	 *
	 * @param string $path Requested path on this site (without the site's own folder).
	 */
	public static function resolve( string $path ): ?string {
		$key = strtolower( untrailingslashit( $path ) );
		if ( '' === $key ) {
			return null;
		}
		foreach ( self::all() as $rule ) {
			if ( strtolower( $rule['from'] ) === $key ) {
				return $rule['to'];
			}
		}
		return null;
	}

	/**
	 * Send the redirect when the requested address has a rule.
	 */
	public static function maybe_redirect(): void {
		if ( is_admin() || ! self::all() ) {
			return;
		}
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only the path is read, compared with stored rules and never printed.
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$base = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
		if ( '' !== $base && 0 === strpos( $path, $base ) ) {
			$path = substr( $path, strlen( $base ) );
		}
		$to = self::resolve( rawurldecode( $path ) );
		if ( null === $to ) {
			return;
		}
		$to = '/' === $to[0] ? home_url( $to ) : $to;
		wp_redirect( $to, 301, 'Autopotamus' ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the owner chose this address, which may be on another site.
		exit;
	}
}
