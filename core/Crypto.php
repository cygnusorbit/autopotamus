<?php
/**
 * Encryption for secrets at rest (libsodium secretbox). The key is derived from AUTOPOTAMUS_SECRET (wp-config.php, optional)
 * or from the WordPress salts, never from a value stored in the database next to the ciphertext.
 * Stored form: "v1:" + base64( nonce . ciphertext ).
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Crypto {

	private const PREFIX = 'v1:';

	/**
	 * Whether this server can encrypt.
	 */
	public static function available(): bool {
		return function_exists( 'sodium_crypto_secretbox' ) && function_exists( 'random_bytes' );
	}

	/**
	 * Where the key material comes from: constant, salts or database.
	 * "database" means wp-config.php has no real salts, so WordPress keeps generated ones in the database (weaker).
	 */
	public static function key_source(): string {
		if ( defined( 'AUTOPOTAMUS_SECRET' ) && is_string( AUTOPOTAMUS_SECRET ) && '' !== AUTOPOTAMUS_SECRET ) {
			return 'constant';
		}
		$placeholder = 'put your unique phrase here';
		foreach ( array( 'AUTH_KEY', 'AUTH_SALT' ) as $name ) {
			if ( ! defined( $name ) || ! is_string( constant( $name ) ) || '' === constant( $name ) || $placeholder === constant( $name ) ) {
				return 'database';
			}
		}
		return 'salts';
	}

	/**
	 * Key material string.
	 */
	private static function secret(): string {
		if ( 'constant' === self::key_source() ) {
			return (string) AUTOPOTAMUS_SECRET;
		}
		return wp_salt( 'auth' );
	}

	/**
	 * 32-byte box key derived from the secret.
	 */
	private static function box_key(): string {
		return sodium_crypto_generichash( 'autopotamus-box|' . self::secret(), '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}

	/**
	 * Encrypt. Returns null when encryption is not possible (nothing is ever stored in clear text).
	 *
	 * @param string $plain Text to protect.
	 */
	public static function encrypt( string $plain ): ?string {
		if ( ! self::available() ) {
			return null;
		}
		$key    = self::box_key();
		$nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = sodium_crypto_secretbox( $plain, $nonce, $key );
		sodium_memzero( $key );
		return self::PREFIX . base64_encode( $nonce . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- binary ciphertext to text, not obfuscation.
	}

	/**
	 * Decrypt. Returns null when the value is malformed or the key changed (for example new salts).
	 *
	 * @param string $stored Value made by encrypt().
	 */
	public static function decrypt( string $stored ): ?string {
		if ( ! self::available() || 0 !== strpos( $stored, self::PREFIX ) ) {
			return null;
		}
		$raw = base64_decode( substr( $stored, strlen( self::PREFIX ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- ciphertext decoding.
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return null;
		}
		$key   = self::box_key();
		$plain = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), $key );
		sodium_memzero( $key );
		return false === $plain ? null : $plain;
	}

	/**
	 * Live round trip with a random value: true when encrypting and decrypting works on this server with the current key.
	 */
	public static function self_test(): bool {
		try {
			$probe  = bin2hex( random_bytes( 16 ) );
			$stored = self::encrypt( $probe );
			return null !== $stored && $stored !== $probe && self::decrypt( $stored ) === $probe;
		} catch ( \Throwable $e ) {
			return false;
		}
	}
}
