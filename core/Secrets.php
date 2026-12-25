<?php
/**
 * Store for API keys and other secrets: one option, every value encrypted by Crypto. Plain text is never written.
 * Values are never logged. get() is the only way to read one back, for the code that calls the provider.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Secrets {

	public const OPTION = 'autopotamus_secrets';

	/** Result of the last connection test per secret id: ok and time. Holds no key material. */
	public const CHECKS = 'autopotamus_key_checks';

	/**
	 * Whether an id is acceptable (lowercase letters, digits, underscore).
	 *
	 * @param string $id Secret id, for example "provider_openai".
	 */
	public static function valid_id( string $id ): bool {
		return 1 === preg_match( '/^[a-z][a-z0-9_]{1,40}$/', $id );
	}

	/**
	 * Save a secret. Returns false (and stores nothing) for a bad id, an empty value, or when encryption is not possible.
	 *
	 * @param string $id    Secret id.
	 * @param string $value Secret value.
	 */
	public static function set( string $id, string $value ): bool {
		$value = trim( $value );
		if ( ! self::valid_id( $id ) || '' === $value ) {
			return false;
		}
		$stored = Crypto::encrypt( $value );
		if ( null === $stored ) {
			return false;
		}
		$all        = self::all();
		$all[ $id ] = $stored;
		update_option( self::OPTION, $all, false );
		self::forget_test( $id ); // A new value has not been tested.
		return true;
	}

	/**
	 * Read a secret, or null if it is missing or can no longer be decrypted.
	 *
	 * @param string $id Secret id.
	 */
	public static function get( string $id ): ?string {
		$all = self::all();
		return isset( $all[ $id ] ) ? Crypto::decrypt( $all[ $id ] ) : null;
	}

	/**
	 * State of a secret: missing, ok, or unreadable (stored but the key changed, so the owner must enter it again).
	 *
	 * @param string $id Secret id.
	 */
	public static function status( string $id ): string {
		$all = self::all();
		if ( ! isset( $all[ $id ] ) ) {
			return 'missing';
		}
		return null === Crypto::decrypt( $all[ $id ] ) ? 'unreadable' : 'ok';
	}

	/**
	 * The last 4 characters, to show which key is saved. Empty for a missing, unreadable or short (under 12 characters) secret, so little of it is ever revealed.
	 *
	 * @param string $id Secret id.
	 */
	public static function tail( string $id ): string {
		$value = self::get( $id );
		return null !== $value && strlen( $value ) >= 12 ? substr( $value, -4 ) : '';
	}

	/**
	 * Remove a secret.
	 *
	 * @param string $id Secret id.
	 */
	public static function delete( string $id ): void {
		$all = self::all();
		if ( isset( $all[ $id ] ) ) {
			unset( $all[ $id ] );
			update_option( self::OPTION, $all, false );
		}
		self::forget_test( $id );
	}

	/**
	 * Remember a connection test of a stored secret. A pass or a rejection of the key is kept; any other failure (service not reached) clears the record, because the key was not judged.
	 *
	 * @param string $id     Secret id.
	 * @param array  $result Test result: ok, and rejected when the service refused the key.
	 */
	public static function record_test( string $id, array $result ): void {
		self::forget_test( $id );
		if ( ! isset( self::all()[ $id ] ) || ( empty( $result['ok'] ) && empty( $result['rejected'] ) ) ) {
			return;
		}
		$checks        = (array) get_option( self::CHECKS, array() );
		$checks[ $id ] = array(
			'ok' => ! empty( $result['ok'] ),
			'at' => time(),
		);
		update_option( self::CHECKS, $checks, false );
	}

	/**
	 * The last remembered test, or null if the stored value has not been tested.
	 *
	 * @param string $id Secret id.
	 * @return array{ok:bool,at:int}|null
	 */
	public static function checked( string $id ): ?array {
		$checks = (array) get_option( self::CHECKS, array() );
		return isset( $checks[ $id ]['ok'], $checks[ $id ]['at'] ) ? array(
			'ok' => (bool) $checks[ $id ]['ok'],
			'at' => (int) $checks[ $id ]['at'],
		) : null;
	}

	/**
	 * Drop the remembered test of a secret.
	 *
	 * @param string $id Secret id.
	 */
	private static function forget_test( string $id ): void {
		$checks = (array) get_option( self::CHECKS, array() );
		if ( isset( $checks[ $id ] ) ) {
			unset( $checks[ $id ] );
			update_option( self::CHECKS, $checks, false );
		}
	}

	/**
	 * Stored ciphertexts keyed by id (never plain text).
	 *
	 * @return array<string,string>
	 */
	private static function all(): array {
		$stored = get_option( self::OPTION, array() );
		$out    = array();
		foreach ( is_array( $stored ) ? $stored : array() as $id => $cipher ) {
			if ( is_string( $id ) && self::valid_id( $id ) && is_string( $cipher ) ) {
				$out[ $id ] = $cipher;
			}
		}
		return $out;
	}
}
