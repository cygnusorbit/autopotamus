<?php
/**
 * Email check: plain rules that look for the things that send mail to the spam folder. No AI and no outside call.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class MailCheck {

	/**
	 * Phrases that spam filters and readers distrust.
	 *
	 * @return string[]
	 */
	public static function trigger_words(): array {
		return array( 'free', 'guaranteed', 'act now', 'urgent', 'winner', 'cash', '100%', 'click here', 'risk-free', 'no obligation', 'limited time', 'buy now', 'order now', 'congratulations', 'earn money', 'make money', 'no cost', 'once in a lifetime', '$$$' );
	}

	/**
	 * Check a subject and body.
	 *
	 * @param string $subject Subject line.
	 * @param string $body    Body HTML.
	 * @return array<int,array{level:string,text:string}> level is ok, warn or bad.
	 */
	public static function check( string $subject, string $body ): array {
		$out  = array();
		$subject = trim( $subject );
		$text    = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $body ) ) );
		$len     = function_exists( 'mb_strlen' ) ? mb_strlen( $subject ) : strlen( $subject );
		if ( '' === $subject ) {
			$out[] = array( 'level' => 'bad', 'text' => __( 'The subject is empty.', 'autopotamus' ) );
		} elseif ( $len > 60 ) {
			/* translators: %d: characters. */
			$out[] = array( 'level' => 'warn', 'text' => sprintf( __( 'The subject has %d characters. Phones cut it off after about 40 to 60.', 'autopotamus' ), $len ) );
		} else {
			$out[] = array( 'level' => 'ok', 'text' => __( 'The subject length is fine.', 'autopotamus' ) );
		}
		$letters = preg_replace( '/[^A-Za-z]/', '', $subject );
		if ( strlen( $letters ) >= 6 && $letters === strtoupper( $letters ) ) {
			$out[] = array( 'level' => 'bad', 'text' => __( 'The subject is all capital letters.', 'autopotamus' ) );
		}
		if ( substr_count( $subject . ' ' . $text, '!' ) > 2 ) {
			$out[] = array( 'level' => 'warn', 'text' => __( 'There are more than two exclamation marks.', 'autopotamus' ) );
		}
		$hay   = strtolower( $subject . ' ' . $text );
		$found = array();
		foreach ( self::trigger_words() as $word ) {
			if ( false !== strpos( $hay, $word ) ) {
				$found[] = $word;
			}
		}
		if ( $found ) {
			/* translators: %s: list of words. */
			$out[] = array( 'level' => count( $found ) > 2 ? 'bad' : 'warn', 'text' => sprintf( __( 'Words that spam filters dislike: %s.', 'autopotamus' ), implode( ', ', $found ) ) );
		} else {
			$out[] = array( 'level' => 'ok', 'text' => __( 'No common spam words found.', 'autopotamus' ) );
		}
		$words = '' === $text ? 0 : count( preg_split( '/\s+/u', $text ) );
		if ( $words < 20 ) {
			/* translators: %d: words. */
			$out[] = array( 'level' => 'warn', 'text' => sprintf( __( 'The text has only %d words. Very short emails with a link look like spam.', 'autopotamus' ), $words ) );
		} else {
			$out[] = array( 'level' => 'ok', 'text' => __( 'The text has a normal length.', 'autopotamus' ) );
		}
		$links = preg_match_all( '/<a\s[^>]*href=/i', $body );
		if ( $links > 3 ) {
			/* translators: %d: links. */
			$out[] = array( 'level' => 'warn', 'text' => sprintf( __( 'There are %d links. Three or fewer is safer.', 'autopotamus' ), $links ) );
		}
		if ( preg_match( '#https?://(?:bit\.ly|tinyurl\.com|t\.co|goo\.gl|ow\.ly)/#i', $body ) ) {
			$out[] = array( 'level' => 'bad', 'text' => __( 'A link shortener is used. Filters distrust them. Use the full address.', 'autopotamus' ) );
		}
		if ( preg_match_all( '/\{([a-z_]+)\}/', $subject . ' ' . $body, $m ) ) {
			$unknown = array_diff( array_unique( $m[1] ), array( 'name', 'first_name', 'email', 'unsubscribe_url' ) );
			if ( $unknown ) {
				/* translators: %s: tags. */
				$out[] = array( 'level' => 'bad', 'text' => sprintf( __( 'Unknown merge tags will print as typed: %s.', 'autopotamus' ), '{' . implode( '}, {', $unknown ) . '}' ) );
			}
		}
		if ( false === strpos( $subject . $body, '{first_name}' ) && false === strpos( $subject . $body, '{name}' ) ) {
			$out[] = array( 'level' => 'warn', 'text' => __( 'No name is used. Adding {first_name} makes the email feel personal.', 'autopotamus' ) );
		}
		$out[] = array( 'level' => 'ok', 'text' => __( 'The company line and the unsubscribe link are added to every email automatically.', 'autopotamus' ) );
		return $out;
	}
}
