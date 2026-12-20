<?php
/**
 * Search Console: opt-in, read-only link to the owner's own Google Search Console through a service account.
 * Once a day (only while switched on) it reads search queries for the last 28 days and the 28 days before, and keeps one row per active keyword.
 * Every call goes to Google only. The key is stored encrypted by Secrets and is never shown again.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class SearchConsole {

	public const OPTION   = 'autopotamus_gsc';
	public const RANKINGS = 'autopotamus_rankings';
	public const PAGES    = 'autopotamus_gsc_pages';
	public const SECRET   = 'gsc_service_key';
	public const HOOK     = 'autopotamus_gsc_daily';
	public const SCOPE    = 'https://www.googleapis.com/auth/webmasters.readonly';
	public const TOKEN    = 'https://oauth2.googleapis.com/token';
	public const API      = 'https://www.googleapis.com/webmasters/v3/sites/';
	public const KEY_MAX  = 8000;
	public const WINDOW   = 28;
	public const LAG      = 3;
	public const MIN_GAP  = 300;

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( self::HOOK, array( self::class, 'run' ) );
		add_action( 'init', array( self::class, 'sync' ) );
	}

	/**
	 * Saved state.
	 *
	 * @return array{on:bool,site:string,last_run:int,last_ok:bool,last_msg:string}
	 */
	public static function state(): array {
		$raw = get_option( self::OPTION, array() );
		$raw = is_array( $raw ) ? $raw : array();
		return array(
			'on'       => ! empty( $raw['on'] ),
			'site'     => self::valid_site( (string) ( $raw['site'] ?? '' ) ) ? (string) $raw['site'] : '',
			'last_run' => (int) ( $raw['last_run'] ?? 0 ),
			'last_ok'  => ! empty( $raw['last_ok'] ),
			'last_msg' => substr( (string) ( $raw['last_msg'] ?? '' ), 0, 300 ),
		);
	}

	/**
	 * Save state (merged over the current one).
	 *
	 * @param array $change Keys to change.
	 */
	public static function save( array $change ): void {
		update_option( self::OPTION, array_merge( self::state(), $change ), false );
	}

	/**
	 * A Search Console property: "sc-domain:example.com" or a URL prefix address.
	 *
	 * @param string $site Property.
	 */
	public static function valid_site( string $site ): bool {
		if ( strlen( $site ) > 200 ) {
			return false;
		}
		if ( 0 === strpos( $site, 'sc-domain:' ) ) {
			return 1 === preg_match( '/^sc-domain:[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/i', $site );
		}
		return 1 === preg_match( '#^https?://[a-z0-9]([a-z0-9.-]*[a-z0-9])?(:\d+)?(/[A-Za-z0-9._~%/-]*)?$#i', $site );
	}

	/**
	 * Check a pasted service-account key. Only the fields needed are kept, so nothing else is stored.
	 *
	 * @param string $json Pasted JSON.
	 * @return array{client_email:string,private_key:string}|\WP_Error
	 */
	public static function parse_key( string $json ) {
		$json = trim( $json );
		if ( '' === $json || strlen( $json ) > self::KEY_MAX ) {
			return new \WP_Error( 'gsc_key', __( 'Paste the whole JSON key file (it is under 8,000 characters).', 'autopotamus' ) );
		}
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) || 'service_account' !== ( $data['type'] ?? '' ) ) {
			return new \WP_Error( 'gsc_key', __( 'That is not a service-account key. In Google Cloud, create a key of type JSON for a service account.', 'autopotamus' ) );
		}
		$email = (string) ( $data['client_email'] ?? '' );
		$pem   = (string) ( $data['private_key'] ?? '' );
		if ( 1 !== preg_match( '/^[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.gserviceaccount\.com$/', $email ) || false === strpos( $pem, '-----BEGIN PRIVATE KEY-----' ) ) {
			return new \WP_Error( 'gsc_key', __( 'The key is missing the service-account email or the private key.', 'autopotamus' ) );
		}
		return array(
			'client_email' => $email,
			'private_key'  => $pem,
		);
	}

	/**
	 * Base64 with the URL-safe alphabet and no padding.
	 *
	 * @param string $raw Bytes.
	 */
	public static function b64url( string $raw ): string {
		return rtrim( strtr( base64_encode( $raw ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- JWT encoding, not obfuscation.
	}

	/**
	 * Signed sign-in request (JWT, RS256) that Google exchanges for a short-lived access token.
	 *
	 * @param array $key Parsed key.
	 * @param int   $now Time.
	 * @return string|\WP_Error
	 */
	public static function jwt( array $key, int $now ) {
		if ( ! function_exists( 'openssl_sign' ) ) {
			return new \WP_Error( 'gsc_ssl', __( 'This server has no OpenSSL support, so the sign-in request cannot be signed.', 'autopotamus' ) );
		}
		$head   = self::b64url( (string) wp_json_encode( array( 'alg' => 'RS256', 'typ' => 'JWT' ) ) );
		$claims = self::b64url( (string) wp_json_encode( array( 'iss' => $key['client_email'], 'scope' => self::SCOPE, 'aud' => self::TOKEN, 'iat' => $now, 'exp' => $now + 3600 ) ) );
		$sig    = '';
		if ( ! openssl_sign( $head . '.' . $claims, $sig, $key['private_key'], OPENSSL_ALGO_SHA256 ) ) {
			return new \WP_Error( 'gsc_sign', __( 'The private key could not be used to sign. Paste the key file again.', 'autopotamus' ) );
		}
		return $head . '.' . $claims . '.' . self::b64url( $sig );
	}

	/**
	 * Short text from a Google error answer, safe to show.
	 *
	 * @param mixed $body Decoded JSON.
	 */
	public static function error_text( $body ): string {
		$msg = '';
		if ( is_array( $body ) ) {
			$msg = is_array( $body['error'] ?? null ) ? (string) ( $body['error']['message'] ?? '' ) : (string) ( $body['error_description'] ?? ( $body['error'] ?? '' ) );
		}
		return substr( trim( wp_strip_all_tags( $msg ) ), 0, 200 );
	}

	/**
	 * Access token from the stored key.
	 *
	 * @return string|\WP_Error
	 */
	public static function access_token() {
		$json = Secrets::get( self::SECRET );
		if ( null === $json ) {
			return new \WP_Error( 'gsc_nokey', __( 'No readable key is stored. Paste the key again.', 'autopotamus' ) );
		}
		$key = self::parse_key( $json );
		if ( is_wp_error( $key ) ) {
			return $key;
		}
		$jwt = self::jwt( $key, time() );
		if ( is_wp_error( $jwt ) ) {
			return $jwt;
		}
		$res = wp_safe_remote_post(
			self::TOKEN,
			array(
				'timeout' => 20,
				'body'    => array(
					'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
					'assertion'  => $jwt,
				),
			)
		);
		if ( is_wp_error( $res ) ) {
			return new \WP_Error( 'gsc_net', __( 'Google could not be reached.', 'autopotamus' ) );
		}
		$body = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( 200 !== (int) wp_remote_retrieve_response_code( $res ) || empty( $body['access_token'] ) ) {
			/* translators: %s: short error text from Google. */
			return new \WP_Error( 'gsc_auth', sprintf( __( 'Google refused the sign-in: %s', 'autopotamus' ), self::error_text( $body ) ) );
		}
		return (string) $body['access_token'];
	}

	/**
	 * The two date windows: the latest 28 days (ending 3 days ago, because the data arrives late) and the 28 days before.
	 *
	 * @param int $now Time.
	 * @return array{cur:array{0:string,1:string},prev:array{0:string,1:string}}
	 */
	public static function windows( int $now ): array {
		$end        = $now - self::LAG * DAY_IN_SECONDS;
		$start      = $end - ( self::WINDOW - 1 ) * DAY_IN_SECONDS;
		$prev_end   = $start - DAY_IN_SECONDS;
		$prev_start = $prev_end - ( self::WINDOW - 1 ) * DAY_IN_SECONDS;
		return array(
			'cur'  => array( gmdate( 'Y-m-d', $start ), gmdate( 'Y-m-d', $end ) ),
			'prev' => array( gmdate( 'Y-m-d', $prev_start ), gmdate( 'Y-m-d', $prev_end ) ),
		);
	}

	/**
	 * Search data for one window, grouped by query (the default) or by page address. One dimension at a time keeps the request cheap for Google.
	 *
	 * @param string $token  Access token.
	 * @param string $site   Property.
	 * @param array  $window Start and end date.
	 * @param string $dimension query or page.
	 * @return array<int,array>|\WP_Error
	 */
	public static function fetch( string $token, string $site, array $window, string $dimension = 'query' ) {
		$res = wp_safe_remote_post(
			self::API . rawurlencode( $site ) . '/searchAnalytics/query',
			array(
				'timeout' => 30,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
				),
				'body'    => (string) wp_json_encode(
					array(
						'startDate'  => $window[0],
						'endDate'    => $window[1],
						'dimensions' => array( 'page' === $dimension ? 'page' : 'query' ),
						'rowLimit'   => 25000,
					)
				),
			)
		);
		if ( is_wp_error( $res ) ) {
			return new \WP_Error( 'gsc_net', __( 'Google could not be reached.', 'autopotamus' ) );
		}
		$body = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			/* translators: %s: short error text from Google. */
			return new \WP_Error( 'gsc_api', sprintf( __( 'Search Console refused the request: %s', 'autopotamus' ), self::error_text( $body ) ) );
		}
		return is_array( $body['rows'] ?? null ) ? $body['rows'] : array();
	}

	/**
	 * Query text as a comparison key.
	 *
	 * @param string $text Query.
	 */
	public static function norm( string $text ): string {
		return mb_strtolower( trim( (string) preg_replace( '/\s+/u', ' ', $text ) ) );
	}

	/**
	 * One row per keyword from the two windows. A keyword Google has no data for gets no row.
	 *
	 * @param array<int,array> $cur      Rows of the latest window.
	 * @param array<int,array> $prev     Rows of the window before.
	 * @param array<int,string> $keywords Keyword id => text.
	 * @return array<int,array{pos:float,prev:?float,clicks:int,impr:int,ctr:float}>
	 */
	public static function merge( array $cur, array $prev, array $keywords ): array {
		$by = static function ( array $rows ): array {
			$out = array();
			foreach ( $rows as $row ) {
				$q = self::norm( (string) ( $row['keys'][0] ?? '' ) );
				if ( '' !== $q ) {
					$out[ $q ] = $row;
				}
			}
			return $out;
		};
		$c   = $by( $cur );
		$p   = $by( $prev );
		$out = array();
		foreach ( $keywords as $id => $text ) {
			$q = self::norm( (string) $text );
			if ( ! isset( $c[ $q ] ) ) {
				continue;
			}
			$out[ (int) $id ] = array(
				'pos'    => round( (float) $c[ $q ]['position'], 1 ),
				'prev'   => isset( $p[ $q ] ) ? round( (float) $p[ $q ]['position'], 1 ) : null,
				'clicks' => (int) $c[ $q ]['clicks'],
				'impr'   => (int) $c[ $q ]['impressions'],
				'ctr'    => round( (float) $c[ $q ]['ctr'], 4 ),
			);
		}
		return $out;
	}

	/**
	 * One row per page address from the two windows, the busiest 200 by impressions.
	 *
	 * @param array<int,array> $cur  Rows of the latest window (keys[0] is the page address).
	 * @param array<int,array> $prev Rows of the window before.
	 * @return array<int,array{url:string,clicks:int,impr:int,ctr:float,pos:float,prev_clicks:?int,prev_pos:?float}>
	 */
	public static function merge_pages( array $cur, array $prev ): array {
		$before = array();
		foreach ( $prev as $row ) {
			$url = (string) ( $row['keys'][0] ?? '' );
			if ( '' !== $url ) {
				$before[ $url ] = $row;
			}
		}
		$out = array();
		foreach ( $cur as $row ) {
			$url = (string) ( $row['keys'][0] ?? '' );
			if ( '' === $url ) {
				continue;
			}
			$old   = $before[ $url ] ?? null;
			$out[] = array(
				'url'         => esc_url_raw( $url ),
				'clicks'      => (int) ( $row['clicks'] ?? 0 ),
				'impr'        => (int) ( $row['impressions'] ?? 0 ),
				'ctr'         => round( (float) ( $row['ctr'] ?? 0 ), 4 ),
				'pos'         => round( (float) ( $row['position'] ?? 0 ), 1 ),
				'prev_clicks' => $old ? (int) ( $old['clicks'] ?? 0 ) : null,
				'prev_pos'    => $old ? round( (float) ( $old['position'] ?? 0 ), 1 ) : null,
			);
		}
		usort(
			$out,
			static function ( array $a, array $b ): int {
				return array( $b['impr'], $a['url'] ) <=> array( $a['impr'], $b['url'] );
			}
		);
		return array_slice( $out, 0, 200 );
	}

	/**
	 * Stored page rows.
	 *
	 * @return array{updated:int,rows:array<int,array>}
	 */
	public static function pages(): array {
		$raw = get_option( self::PAGES, array() );
		return array(
			'updated' => is_array( $raw ) ? (int) ( $raw['updated'] ?? 0 ) : 0,
			'rows'    => is_array( $raw ) && is_array( $raw['rows'] ?? null ) ? $raw['rows'] : array(),
		);
	}

	/**
	 * Stored positions.
	 *
	 * @return array{updated:int,rows:array<int,array>}
	 */
	public static function rankings(): array {
		$raw = get_option( self::RANKINGS, array() );
		return array(
			'updated' => is_array( $raw ) ? (int) ( $raw['updated'] ?? 0 ) : 0,
			'rows'    => is_array( $raw ) && is_array( $raw['rows'] ?? null ) ? $raw['rows'] : array(),
		);
	}

	/**
	 * Fetch now and store. Returns a message for the screen.
	 *
	 * @param bool $force Ignore the 5 minute pause between fetches (used by the daily job).
	 * @return array{ok:bool,message:string}
	 */
	public static function run( bool $force = true ): array {
		$st = self::state();
		if ( ! $st['on'] || '' === $st['site'] ) {
			return array( 'ok' => false, 'message' => __( 'Search Console is switched off or has no property.', 'autopotamus' ) );
		}
		if ( ! $force && time() - $st['last_run'] < self::MIN_GAP ) {
			return array( 'ok' => false, 'message' => __( 'It was fetched a moment ago. Try again in a few minutes.', 'autopotamus' ) );
		}
		$result = self::pull( $st['site'] );
		self::save( array( 'last_run' => time(), 'last_ok' => $result['ok'], 'last_msg' => $result['message'] ) );
		return $result;
	}

	/**
	 * Do the fetch and store the rows.
	 *
	 * @param string $site Property.
	 * @return array{ok:bool,message:string}
	 */
	private static function pull( string $site ): array {
		$token = self::access_token();
		if ( is_wp_error( $token ) ) {
			return array( 'ok' => false, 'message' => $token->get_error_message() );
		}
		$win  = self::windows( time() );
		$cur  = self::fetch( $token, $site, $win['cur'] );
		if ( is_wp_error( $cur ) ) {
			return array( 'ok' => false, 'message' => $cur->get_error_message() );
		}
		$prev = self::fetch( $token, $site, $win['prev'] );
		if ( is_wp_error( $prev ) ) {
			return array( 'ok' => false, 'message' => $prev->get_error_message() );
		}
		$kw = array();
		foreach ( Keywords::page( 'active', 1, 500 ) as $row ) {
			$kw[ (int) $row['id'] ] = (string) $row['keyword'];
		}
		$rows = self::merge( $cur, $prev, $kw );
		update_option(
			self::RANKINGS,
			array(
				'updated' => time(),
				'rows'    => $rows,
			),
			false
		);
		$note      = '';
		$page_cur  = self::fetch( $token, $site, $win['cur'], 'page' );
		$page_prev = is_wp_error( $page_cur ) ? $page_cur : self::fetch( $token, $site, $win['prev'], 'page' );
		if ( is_wp_error( $page_cur ) || is_wp_error( $page_prev ) ) {
			$note = ' ' . __( 'Page data could not be fetched this time.', 'autopotamus' );
		} else {
			update_option(
				self::PAGES,
				array(
					'updated' => time(),
					'rows'    => self::merge_pages( $page_cur, $page_prev ),
				),
				false
			);
		}
		/* translators: 1: keywords with data, 2: active keywords. */
		return array( 'ok' => true, 'message' => sprintf( __( 'Fetched. %1$d of %2$d active keywords have data.', 'autopotamus' ), count( $rows ), count( $kw ) ) . $note );
	}

	/**
	 * Keep the daily job scheduled only while Search Console is on and complete.
	 */
	public static function sync(): void {
		$st   = self::state();
		$want = $st['on'] && '' !== $st['site'] && 'ok' === Secrets::status( self::SECRET );
		$next = wp_next_scheduled( self::HOOK );
		if ( $want && ! $next ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
		} elseif ( ! $want && $next ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	/**
	 * Remove the key, the settings and every stored position.
	 */
	public static function disconnect(): void {
		Secrets::delete( self::SECRET );
		delete_option( self::OPTION );
		delete_option( self::RANKINGS );
		delete_option( self::PAGES );
		wp_clear_scheduled_hook( self::HOOK );
	}
}
