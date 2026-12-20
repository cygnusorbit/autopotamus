<?php
/**
 * Sender details and the optional SMTP connection. One option (autopotamus_mailer); the SMTP password lives in Secrets only.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Mailer {

	public const OPTION  = 'autopotamus_mailer';
	public const SECRET  = 'mail_smtp_pass';
	public const ERRORS  = 'autopotamus_mail_errors';

	/**
	 * Defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			'from_name'     => (string) get_bloginfo( 'name' ),
			'from_email'    => '',
			'reply_to'      => '',
			'company'       => '',
			'address'       => '',
			'unsub_text'    => __( 'You are receiving this because you signed up on our website.', 'autopotamus' ),
			'batch_size'    => 25,
			'batch_minutes' => 5,
			'smtp_on'       => 0,
			'smtp_host'     => '',
			'smtp_port'     => 587,
			'smtp_secure'   => 'tls',
			'smtp_user'     => '',
		);
	}

	/**
	 * The saved settings with defaults filled in.
	 *
	 * @return array<string,mixed>
	 */
	public static function get(): array {
		$stored = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Clean and save the submitted settings. A password is saved only when one is typed.
	 *
	 * @param array  $raw      Submitted values.
	 * @param string $password New SMTP password or empty to keep the old one.
	 * @return string[] Problems found (the settings that were fine are still saved).
	 */
	public static function save( array $raw, string $password ): array {
		$old    = self::get();
		$errors = array();
		$cut    = static function ( string $s, int $max ): string {
			$s = trim( sanitize_text_field( $s ) );
			return function_exists( 'mb_substr' ) ? mb_substr( $s, 0, $max ) : substr( $s, 0, $max );
		};
		$str = static function ( string $key ) use ( $raw ): string {
			return isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) ? (string) $raw[ $key ] : '';
		};
		$out               = $old;
		$out['from_name']  = $cut( $str( 'from_name' ), 80 );
		$out['company']    = $cut( $str( 'company' ), 120 );
		$out['address']    = $cut( $str( 'address' ), 200 );
		$out['unsub_text'] = '' !== $cut( $str( 'unsub_text' ), 200 ) ? $cut( $str( 'unsub_text' ), 200 ) : (string) self::defaults()['unsub_text'];
		foreach ( array( 'from_email' => 'the From address', 'reply_to' => 'the Reply-To address' ) as $key => $label ) {
			$typed = strtolower( trim( $str( $key ) ) );
			if ( '' !== $typed && ! is_email( $typed ) ) {
				/* translators: %s: which address. */
				$errors[] = sprintf( __( 'Check %s: it is not a valid email address, so the old one was kept.', 'autopotamus' ), $label );
			} else {
				$out[ $key ] = $typed;
			}
		}
		$out['batch_size']    = max( 1, min( 200, absint( $str( 'batch_size' ) ) ) );
		$out['batch_minutes'] = max( 1, min( 60, absint( $str( 'batch_minutes' ) ) ) );
		$out['smtp_on']       = ! empty( $raw['smtp_on'] ) && '1' === (string) $raw['smtp_on'] ? 1 : 0;
		$host                 = strtolower( trim( $str( 'smtp_host' ) ) );
		if ( '' !== $host && ! preg_match( '/^[a-z0-9]([a-z0-9.-]{0,251}[a-z0-9])?$/', $host ) ) {
			$errors[] = __( 'The SMTP server name is not valid, so the old one was kept.', 'autopotamus' );
		} else {
			$out['smtp_host'] = $host;
		}
		$out['smtp_port']   = max( 1, min( 65535, absint( $str( 'smtp_port' ) ) ) );
		$out['smtp_secure'] = in_array( $str( 'smtp_secure' ), array( 'none', 'tls', 'ssl' ), true ) ? $str( 'smtp_secure' ) : 'tls';
		$out['smtp_user']   = $cut( $str( 'smtp_user' ), 190 );
		if ( 1 === $out['smtp_on'] && ( '' === $out['smtp_host'] || ( '' === $password && 'ok' !== Secrets::status( self::SECRET ) && '' !== $out['smtp_user'] ) ) ) {
			$out['smtp_on'] = 0;
			$errors[]       = __( 'The SMTP connection was left off: it needs a server name and, when you type a user name, a password.', 'autopotamus' );
		}
		update_option( self::OPTION, $out, false );
		if ( '' !== trim( $password ) && ! Secrets::set( self::SECRET, $password ) ) {
			$errors[] = __( 'The password could not be saved (encryption is not available).', 'autopotamus' );
		}
		return $errors;
	}

	/**
	 * Forget the SMTP password.
	 */
	public static function forget_password(): void {
		Secrets::delete( self::SECRET );
	}

	/**
	 * What is missing before a campaign may be sent. Empty array means ready.
	 *
	 * @return string[]
	 */
	public static function missing(): array {
		$s   = self::get();
		$out = array();
		if ( '' === $s['from_email'] || ! is_email( (string) $s['from_email'] ) ) {
			$out[] = __( 'a valid From email address', 'autopotamus' );
		}
		if ( '' === trim( (string) $s['company'] ) ) {
			$out[] = __( 'your company or site name for the footer', 'autopotamus' );
		}
		if ( '' === trim( (string) $s['address'] ) ) {
			$out[] = __( 'your postal address for the footer', 'autopotamus' );
		}
		return $out;
	}

	/**
	 * Add one error to the list of the latest 50.
	 *
	 * @param string $text What went wrong.
	 */
	public static function log_error( string $text ): void {
		$all   = get_option( self::ERRORS, array() );
		$all   = is_array( $all ) ? $all : array();
		array_unshift( $all, array( 'at' => gmdate( 'Y-m-d H:i:s' ), 'text' => Leads::cut( sanitize_text_field( $text ), 190 ) ) );
		update_option( self::ERRORS, array_slice( $all, 0, 50 ), false );
		Log::add( 'error', 'leads', $text );
	}

	/**
	 * The latest errors, newest first.
	 *
	 * @return array<int,array{at:string,text:string}>
	 */
	public static function errors(): array {
		$all = get_option( self::ERRORS, array() );
		return is_array( $all ) ? $all : array();
	}

	/**
	 * Hand the next email to the SMTP server (phpmailer_init). Used only while our own mail is going out.
	 *
	 * @param \PHPMailer\PHPMailer\PHPMailer $mailer Mailer.
	 */
	public static function apply_smtp( $mailer ): void {
		$s = self::get();
		if ( 1 !== (int) $s['smtp_on'] || '' === $s['smtp_host'] ) {
			return;
		}
		$mailer->isSMTP();
		$mailer->Host       = (string) $s['smtp_host'];
		$mailer->Port       = (int) $s['smtp_port'];
		$mailer->SMTPSecure = 'none' === $s['smtp_secure'] ? '' : (string) $s['smtp_secure'];
		$mailer->SMTPAutoTLS = 'none' !== $s['smtp_secure'];
		if ( '' !== (string) $s['smtp_user'] ) {
			$mailer->SMTPAuth = true;
			$mailer->Username = (string) $s['smtp_user'];
			$mailer->Password = (string) Secrets::get( self::SECRET );
		} else {
			$mailer->SMTPAuth = false;
		}
	}
}
