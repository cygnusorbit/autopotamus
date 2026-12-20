<?php
/**
 * AdSense units: the owner pastes the code AdSense gives; it is checked on save and printed exactly as saved. Stored in one option.
 * Rules from Google's AdSense policies (read 2026-12-20): the code is never hidden or auto-refreshed, no pop-ups, labels such as "Advertisements" are fine, no clicking your own ads.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class AdSense {

	public const OPTION    = 'autopotamus_adsense';
	public const MAX_UNITS = 10;
	public const CODE_MAX  = 4000;

	/**
	 * Hook registration: the public output (see AdSenseOutput).
	 */
	public static function init(): void {
		AdSenseOutput::init();
	}

	/**
	 * Is this really AdSense code? Only Google hosts, only the AdSense script, the "adsbygoogle" ins tag and its push call are accepted. Nothing else.
	 *
	 * @param string $code Pasted code.
	 * @return true|\WP_Error
	 */
	public static function check_code( string $code ) {
		$code = trim( $code );
		if ( '' === $code ) {
			return new \WP_Error( 'autopotamus_adsense', __( 'Paste the code AdSense gave you.', 'autopotamus' ) );
		}
		$bad = new \WP_Error( 'autopotamus_adsense', __( 'This is not AdSense ad code. Paste the code exactly as AdSense gives it, with nothing added.', 'autopotamus' ) );
		if ( strlen( $code ) > self::CODE_MAX || ! preg_match( '/ca-pub-\d{8,20}/', $code ) ) {
			return $bad;
		}
		$hosts = '/(^|\.)(googlesyndication\.com|googleadservices\.com|googletagservices\.com|doubleclick\.net|google\.com)$/i';
		$push  = '/^\(\s*adsbygoogle\s*=\s*window\.adsbygoogle\s*\|\|\s*\[\]\s*\)\.push\(\s*\{[\w\s:,"\'.{}\-]*\}\s*\)\s*;?$/';
		$lib   = false;
		preg_match_all( '#<script\b([^>]*)>(.*?)</script\s*>#is', $code, $scripts, PREG_SET_ORDER );
		foreach ( $scripts as $script ) {
			$attrs = $script[1];
			$body  = trim( $script[2] );
			if ( preg_match( '/\bon[a-z]+\s*=/i', $attrs ) ) {
				return $bad;
			}
			if ( preg_match( '#\bsrc\s*=\s*(["\'])(.*?)\1#i', $attrs, $src ) ) {
				$url = 0 === strpos( $src[2], '//' ) ? 'https:' . $src[2] : $src[2];
				$p   = wp_parse_url( $url );
				$host = is_array( $p ) && isset( $p['host'] ) ? strtolower( (string) $p['host'] ) : '';
				if ( '' !== $body || ! is_array( $p ) || 'https' !== ( $p['scheme'] ?? '' ) || '' === $host || ! preg_match( $hosts, $host ) ) {
					return $bad;
				}
				if ( false !== stripos( $url, 'adsbygoogle.js' ) ) {
					$lib = true;
				}
			} elseif ( ! preg_match( $push, $body ) ) {
				return $bad;
			}
		}
		if ( ! $lib ) {
			return $bad;
		}
		preg_match_all( '#<ins\b([^>]*)>\s*</ins\s*>#i', $code, $ins, PREG_SET_ORDER );
		foreach ( $ins as $tag ) {
			if ( preg_match( '/\bon[a-z]+\s*=/i', $tag[1] ) || ! preg_match( '#\bclass\s*=\s*(["\'])[^"\']*\badsbygoogle\b[^"\']*\1#i', $tag[1] ) ) {
				return $bad;
			}
		}
		$rest = preg_replace( array( '#<script\b[^>]*>.*?</script\s*>#is', '#<ins\b[^>]*>\s*</ins\s*>#i', '#<!--.*?-->#s' ), '', $code );
		if ( '' !== trim( (string) $rest ) ) {
			return $bad;
		}
		return true;
	}

	/**
	 * The publisher id (ca-pub-...) inside the code, or an empty string.
	 *
	 * @param string $code Ad code.
	 */
	public static function publisher_id( string $code ): string {
		return preg_match( '/ca-pub-\d{8,20}/', $code, $m ) ? $m[0] : '';
	}

	/**
	 * Stored units, checked again on every read.
	 *
	 * @return array<string,array{name:string,place:string,para:int,code:string,on:int}>
	 */
	public static function units(): array {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$units  = array();
		foreach ( is_array( $stored['units'] ?? null ) ? $stored['units'] : array() as $id => $u ) {
			$id = sanitize_key( (string) $id );
			if ( '' === $id || ! is_array( $u ) || ! isset( $u['name'], $u['place'], $u['code'] ) || ! is_string( $u['name'] ) || ! is_string( $u['code'] ) || ! isset( Adverts::places()[ (string) $u['place'] ] ) || true !== self::check_code( $u['code'] ) ) {
				continue;
			}
			$units[ $id ] = array(
				'name'  => $u['name'],
				'place' => (string) $u['place'],
				'para'  => max( 1, min( 20, (int) ( $u['para'] ?? 3 ) ) ),
				'code'  => trim( $u['code'] ),
				'on'    => empty( $u['on'] ) ? 0 : 1,
			);
		}
		return $units;
	}

	/**
	 * Add (empty id) or change a unit.
	 *
	 * @param string $id Unit id, or empty for a new unit.
	 * @param array  $in name, place, para, code, on.
	 * @return string|\WP_Error The id.
	 */
	public static function save_unit( string $id, array $in ) {
		$units = self::units();
		$name  = trim( mb_substr( sanitize_text_field( isset( $in['name'] ) && is_scalar( $in['name'] ) ? (string) $in['name'] : '' ), 0, 60 ) );
		$place = isset( $in['place'] ) && is_scalar( $in['place'] ) ? (string) $in['place'] : '';
		$code  = isset( $in['code'] ) && is_scalar( $in['code'] ) ? trim( (string) $in['code'] ) : '';
		if ( '' === $name ) {
			return new \WP_Error( 'autopotamus_adsense', __( 'Enter a name for the unit.', 'autopotamus' ) );
		}
		if ( ! isset( Adverts::places()[ $place ] ) ) {
			return new \WP_Error( 'autopotamus_adsense', __( 'Choose where the unit shows.', 'autopotamus' ) );
		}
		$checked = self::check_code( $code );
		if ( is_wp_error( $checked ) ) {
			return $checked;
		}
		if ( '' === $id ) {
			if ( count( $units ) >= self::MAX_UNITS ) {
				/* translators: %d: most units. */
				return new \WP_Error( 'autopotamus_adsense', sprintf( __( 'You can keep up to %d units. Delete one first.', 'autopotamus' ), self::MAX_UNITS ) );
			}
			$id = 'u' . strtolower( wp_generate_password( 8, false, false ) );
		} elseif ( ! isset( $units[ $id ] ) ) {
			return new \WP_Error( 'autopotamus_adsense', __( 'That unit no longer exists.', 'autopotamus' ) );
		}
		$units[ $id ] = array(
			'name'  => $name,
			'place' => $place,
			'para'  => max( 1, min( 20, absint( $in['para'] ?? 3 ) ) ),
			'code'  => $code,
			'on'    => empty( $in['on'] ) ? 0 : 1,
		);
		update_option( self::OPTION, array( 'units' => $units ), false );
		return $id;
	}

	/**
	 * Delete a unit.
	 *
	 * @param string $id Unit id.
	 */
	public static function delete_unit( string $id ): bool {
		$units = self::units();
		if ( ! isset( $units[ $id ] ) ) {
			return false;
		}
		unset( $units[ $id ] );
		update_option( self::OPTION, array( 'units' => $units ), false );
		return true;
	}

	/**
	 * The policy check: one row per rule, with the state of this site. Wording follows Google's AdSense program policies and EU user consent policy (read 2026-12-20).
	 *
	 * @return array<int,array{0:string,1:string,2:string}> Rows of title, state (ok, warn or info), text.
	 */
	public static function checks(): array {
		$on    = (bool) Settings::get( 'rev_adsense_on' );
		$units = self::units();
		$live  = count( array_filter( $units, static function ( array $u ): bool { return ! empty( $u['on'] ); } ) );
		return array(
			array( __( 'Switch', 'autopotamus' ), $on ? 'ok' : 'info', $on ? __( 'AdSense is switched on. Units that are switched on show on single posts.', 'autopotamus' ) : __( 'AdSense is switched off, so no AdSense code is printed on your pages.', 'autopotamus' ) ),
			array( __( 'Units', 'autopotamus' ), $live > 0 ? 'ok' : 'warn', $live > 0 ? __( 'At least one unit is switched on.', 'autopotamus' ) : __( 'No unit is switched on yet.', 'autopotamus' ) ),
			array( __( 'Ad code', 'autopotamus' ), 'ok', __( 'Each unit holds only AdSense code, checked when you saved it. It is printed exactly as saved: never changed, hidden or refreshed.', 'autopotamus' ) ),
			array( __( 'Your own clicks', 'autopotamus' ), Settings::get( 'rev_adsense_hide_editors' ) ? 'ok' : 'warn', Settings::get( 'rev_adsense_hide_editors' ) ? __( 'Units are hidden while you are signed in as an editor. Clicking your own ads is not allowed.', 'autopotamus' ) : __( 'Clicking your own ads is not allowed. Switch on "Hide AdSense from logged-in editors" in Revenue Settings.', 'autopotamus' ) ),
			array( __( 'Label', 'autopotamus' ), Settings::get( 'rev_adsense_label' ) ? 'ok' : 'info', Settings::get( 'rev_adsense_label' ) ? __( 'Each unit has the label "Advertisement", which Google accepts.', 'autopotamus' ) : __( 'No label is shown. Google accepts labels such as "Advertisements"; labels that mislead, such as "favorite sites", are not allowed.', 'autopotamus' ) ),
			array( __( 'Look-alikes', 'autopotamus' ), 'info', __( 'Units sit in the post text, not in menus. Do not place a unit where it could be taken for a menu, navigation or download link.', 'autopotamus' ) ),
			array( __( 'Pop-ups', 'autopotamus' ), 'info', __( 'Google ads are not allowed in pop-ups or pop-unders. Autopotamus never prints AdSense in a pop-up. Do not paste AdSense code into a pop-up made by another plugin.', 'autopotamus' ) ),
			array( __( 'Visitor consent', 'autopotamus' ), 'warn', __( 'For visitors in the EEA, UK and Switzerland, Google requires you to tell them how their data is used for ads and to ask for consent where the law requires it. Use Google\'s consent tool, another consent tool, or your own dialog. Autopotamus does not collect consent.', 'autopotamus' ) ),
			array( __( 'Caching', 'autopotamus' ), 'ok', __( 'Every visitor sees the same units. Nothing changes per visit, so page caching works.', 'autopotamus' ) ),
		);
	}
}
