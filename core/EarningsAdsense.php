<?php
/**
 * Earnings source: Google AdSense, read-only, opt-in.
 * The owner creates a Google OAuth client of their own, signs in once, and the plugin reads the daily estimated earnings
 * of the last 31 days into the earnings ledger (one row per day, updated when Google changes the figure).
 * Nothing is sent until the owner connects; the daily job runs only while "Sync every day" is on. Disconnect deletes the tokens.
 * Sends: the OAuth sign-in to Google, and a read-only report request. Sends no visitor data and no post content.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class EarningsAdsense {

	public const OPTION   = 'autopotamus_adsense_sync';
	public const HOOK     = 'autopotamus_adsense_daily';
	public const SECRET   = 'adsense_client_secret';
	public const REFRESH  = 'adsense_refresh_token';
	public const AUTH     = 'https://accounts.google.com/o/oauth2/v2/auth';
	public const TOKEN    = 'https://oauth2.googleapis.com/token';
	public const API      = 'https://adsense.googleapis.com/v2/';
	public const SCOPE    = 'https://www.googleapis.com/auth/adsense.readonly';
	public const CALLBACK = 'autopotamus_adsense_oauth';
	public const DAYS     = 31;

	/**
	 * Hook registration: the daily job and its scheduling.
	 */
	public static function init(): void {
		add_action( self::HOOK, array( self::class, 'run' ) );
		add_action( 'init', array( self::class, 'schedule' ) );
	}

	/**
	 * Saved state.
	 *
	 * @return array{client_id:string,on:bool,account:string,last:int,message:string,ok:bool}
	 */
	public static function state(): array {
		$s = get_option( self::OPTION, array() );
		$s = is_array( $s ) ? $s : array();
		return array(
			'client_id' => isset( $s['client_id'] ) && is_string( $s['client_id'] ) ? $s['client_id'] : '',
			'on'        => ! empty( $s['on'] ),
			'account'   => isset( $s['account'] ) && is_string( $s['account'] ) ? $s['account'] : '',
			'last'      => isset( $s['last'] ) ? (int) $s['last'] : 0,
			'message'   => isset( $s['message'] ) && is_string( $s['message'] ) ? $s['message'] : '',
			'ok'        => ! empty( $s['ok'] ),
		);
	}

	/**
	 * Save part of the state.
	 *
	 * @param array<string,mixed> $change Keys to change.
	 */
	private static function save( array $change ): void {
		update_option( self::OPTION, array_merge( self::state(), $change ), false );
	}

	/**
	 * Address Google sends the owner back to. The owner adds it to their OAuth client.
	 */
	public static function redirect_uri(): string {
		return admin_url( 'admin-post.php?action=' . self::CALLBACK );
	}

	/**
	 * Whether the client id and secret are saved.
	 */
	public static function has_client(): bool {
		return '' !== self::state()['client_id'] && 'ok' === Secrets::status( self::SECRET );
	}

	/**
	 * Whether the owner has signed in (a refresh token is stored).
	 */
	public static function connected(): bool {
		return 'ok' === Secrets::status( self::REFRESH );
	}

	/**
	 * Save the owner's OAuth client. Replacing it signs the owner out, because the old token belongs to the old client.
	 *
	 * @param string $client_id Client id.
	 * @param string $secret    Client secret (empty keeps the saved one).
	 */
	public static function save_client( string $client_id, string $secret ): bool {
		$client_id = trim( $client_id );
		if ( ! preg_match( '/^[A-Za-z0-9._\-]{10,200}$/', $client_id ) ) {
			return false;
		}
		$changed = $client_id !== self::state()['client_id'];
		if ( '' !== trim( $secret ) ) {
			if ( ! Secrets::set( self::SECRET, $secret ) ) {
				return false;
			}
			$changed = true;
		} elseif ( 'ok' !== Secrets::status( self::SECRET ) ) {
			return false;
		}
		if ( $changed ) {
			Secrets::delete( self::REFRESH );
			self::save( array( 'account' => '', 'on' => false, 'ok' => false, 'message' => '' ) );
			self::schedule();
		}
		self::save( array( 'client_id' => $client_id ) );
		return true;
	}

	/**
	 * Key of the one-time sign-in check.
	 */
	private static function state_key(): string {
		return 'autopotamus_adsense_oauth_' . get_current_user_id();
	}

	/**
	 * Address of Google's sign-in page. Nothing is sent from the server.
	 *
	 * @return string|\WP_Error
	 */
	public static function begin() {
		if ( ! self::has_client() ) {
			return new \WP_Error( 'client', __( 'Save the client ID and client secret first.', 'autopotamus' ) );
		}
		$state = wp_generate_password( 32, false, false );
		set_transient( self::state_key(), hash( 'sha256', $state ), 600 );
		return self::AUTH . '?' . http_build_query(
			array(
				'client_id'     => self::state()['client_id'],
				'redirect_uri'  => self::redirect_uri(),
				'response_type' => 'code',
				'scope'         => self::SCOPE,
				'access_type'   => 'offline',
				'prompt'        => 'consent',
				'state'         => $state,
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);
	}

	/**
	 * Finish the sign-in: check the one-time value, trade the code for a refresh token and keep it encrypted.
	 *
	 * @param array<string,mixed> $q state, code, error from the return address.
	 * @return true|\WP_Error
	 */
	public static function finish( array $q ) {
		$saved = get_transient( self::state_key() );
		delete_transient( self::state_key() );
		$state = isset( $q['state'] ) && is_string( $q['state'] ) ? $q['state'] : '';
		if ( ! is_string( $saved ) || '' === $state || ! hash_equals( $saved, hash( 'sha256', $state ) ) ) {
			return new \WP_Error( 'state', __( 'The sign-in could not be checked (it may have timed out). Please click Connect again.', 'autopotamus' ) );
		}
		if ( ! empty( $q['error'] ) ) {
			return new \WP_Error( 'denied', __( 'Google did not give access. Click Connect again and allow read-only access to AdSense.', 'autopotamus' ) );
		}
		$code = isset( $q['code'] ) && is_string( $q['code'] ) ? $q['code'] : '';
		if ( '' === $code || ! self::has_client() ) {
			return new \WP_Error( 'code', __( 'Google sent no sign-in code. Please click Connect again.', 'autopotamus' ) );
		}
		$t = self::request(
			'POST',
			self::TOKEN,
			array(
				'code'          => $code,
				'client_id'     => self::state()['client_id'],
				'client_secret' => (string) Secrets::get( self::SECRET ),
				'redirect_uri'  => self::redirect_uri(),
				'grant_type'    => 'authorization_code',
			)
		);
		if ( is_wp_error( $t ) ) {
			return $t;
		}
		$refresh = (string) ( $t['refresh_token'] ?? '' );
		if ( '' === $refresh || ! Secrets::set( self::REFRESH, $refresh ) ) {
			return new \WP_Error( 'token', __( 'Google sent no refresh token, so the connection would end after an hour. Remove the app under your Google account permissions, then click Connect again.', 'autopotamus' ) );
		}
		self::save( array( 'ok' => true, 'message' => __( 'Connected. Press Sync now to read your earnings.', 'autopotamus' ) ) );
		return true;
	}

	/**
	 * One HTTP call to Google. Returns the decoded JSON or an error with Google's own message.
	 *
	 * @param string              $method GET or POST.
	 * @param string              $url    Address.
	 * @param array<string,mixed> $args   Form fields (POST) or query (GET).
	 * @param string              $bearer Access token.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function request( string $method, string $url, array $args = array(), string $bearer = '' ) {
		$req = array( 'method' => $method, 'timeout' => 20 );
		if ( '' !== $bearer ) {
			$req['headers'] = array( 'Authorization' => 'Bearer ' . $bearer );
		}
		if ( 'POST' === $method ) {
			$req['body'] = $args;
		} elseif ( $args ) {
			$url .= '?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
		}
		$res = wp_remote_request( $url, $req );
		if ( is_wp_error( $res ) ) {
			return new \WP_Error( 'http', Leads::cut( $res->get_error_message(), 160 ) );
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $data ) ) {
			return new \WP_Error( 'json', __( 'Google sent an answer that could not be read.', 'autopotamus' ) );
		}
		if ( isset( $data['error'] ) ) {
			$msg = is_array( $data['error'] ) ? (string) ( $data['error']['message'] ?? '' ) : trim( (string) $data['error'] . ' ' . (string) ( $data['error_description'] ?? '' ) );
			/* translators: %s: Google's message. */
			return new \WP_Error( 'api', sprintf( __( 'Google refused the request: %s', 'autopotamus' ), Leads::cut( sanitize_text_field( '' !== $msg ? $msg : 'unknown error' ), 180 ) ) );
		}
		return $data;
	}

	/**
	 * A fresh access token from the stored refresh token.
	 *
	 * @return string|\WP_Error
	 */
	private static function access_token() {
		if ( ! self::has_client() || ! self::connected() ) {
			return new \WP_Error( 'conn', __( 'AdSense is not connected.', 'autopotamus' ) );
		}
		$t = self::request(
			'POST',
			self::TOKEN,
			array(
				'client_id'     => self::state()['client_id'],
				'client_secret' => (string) Secrets::get( self::SECRET ),
				'refresh_token' => (string) Secrets::get( self::REFRESH ),
				'grant_type'    => 'refresh_token',
			)
		);
		if ( is_wp_error( $t ) ) {
			return $t;
		}
		$token = (string) ( $t['access_token'] ?? '' );
		return '' !== $token ? $token : new \WP_Error( 'token', __( 'Google sent no access token.', 'autopotamus' ) );
	}

	/**
	 * Read the last days of estimated earnings and write one ledger row per day.
	 *
	 * @return array{ok:bool,message:string}
	 */
	public static function sync(): array {
		$token = self::access_token();
		if ( is_wp_error( $token ) ) {
			return self::done( false, $token->get_error_message() );
		}
		$account = self::state()['account'];
		if ( '' === $account ) {
			$list = self::request( 'GET', self::API . 'accounts', array(), $token );
			if ( is_wp_error( $list ) ) {
				return self::done( false, $list->get_error_message() );
			}
			$first   = isset( $list['accounts'][0]['name'] ) ? (string) $list['accounts'][0]['name'] : '';
			$account = preg_match( '#^accounts/[A-Za-z0-9\-_]+$#', $first ) ? $first : '';
			if ( '' === $account ) {
				return self::done( false, __( 'Google lists no AdSense account for this sign-in.', 'autopotamus' ) );
			}
			self::save( array( 'account' => $account ) );
		}
		$end   = time();
		$start = $end - ( self::DAYS - 1 ) * DAY_IN_SECONDS;
		$rep   = self::request(
			'GET',
			self::API . $account . '/reports:generate',
			array(
				'metrics'          => 'ESTIMATED_EARNINGS',
				'dimensions'       => 'DATE',
				'startDate.year'   => (int) gmdate( 'Y', $start ),
				'startDate.month'  => (int) gmdate( 'n', $start ),
				'startDate.day'    => (int) gmdate( 'j', $start ),
				'endDate.year'     => (int) gmdate( 'Y', $end ),
				'endDate.month'    => (int) gmdate( 'n', $end ),
				'endDate.day'      => (int) gmdate( 'j', $end ),
			),
			$token
		);
		if ( is_wp_error( $rep ) ) {
			return self::done( false, $rep->get_error_message() );
		}
		$currency = '';
		foreach ( (array) ( $rep['headers'] ?? array() ) as $h ) {
			if ( is_array( $h ) && ! empty( $h['currencyCode'] ) ) {
				$currency = strtoupper( (string) $h['currencyCode'] );
			}
		}
		if ( ! preg_match( '/^[A-Z]{3}$/', $currency ) ) {
			return self::done( false, __( 'Google sent no currency for the report, so nothing was added.', 'autopotamus' ) );
		}
		$added   = 0;
		$changed = 0;
		foreach ( (array) ( $rep['rows'] ?? array() ) as $row ) {
			$date   = isset( $row['cells'][0]['value'] ) ? (string) $row['cells'][0]['value'] : '';
			$amount = isset( $row['cells'][1]['value'] ) ? (string) $row['cells'][1]['value'] : '';
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || ! is_numeric( $amount ) ) {
				continue;
			}
			$r = self::put( $date, $amount, $currency );
			if ( 'added' === $r ) {
				++$added;
			} elseif ( 'changed' === $r ) {
				++$changed;
			}
		}
		/* translators: 1: days added, 2: days changed. */
		return self::done( true, sprintf( __( 'Read from Google AdSense: %1$d new days, %2$d days changed.', 'autopotamus' ), $added, $changed ) );
	}

	/**
	 * Add the day, or change its amount when Google's estimate moved.
	 *
	 * @param string $date     Day (Y-m-d).
	 * @param string $amount   Amount as Google sends it.
	 * @param string $currency Currency code.
	 * @return string added, changed or same.
	 */
	private static function put( string $date, string $amount, string $currency ): string {
		global $wpdb;
		$in    = array( 'earned_on' => $date, 'source' => 'adsense', 'amount' => $amount, 'currency' => $currency, 'note' => __( 'Google AdSense, daily estimate', 'autopotamus' ) );
		$added = Earnings::add( $in, 'adsense', $date );
		if ( ! is_wp_error( $added ) ) {
			return 'added';
		}
		if ( 'autopotamus_earning_dup' !== $added->get_error_code() ) {
			return 'same';
		}
		$row = Earnings::clean( $in );
		if ( is_wp_error( $row ) ) {
			return 'same';
		}
		$id  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE origin = %s AND ext_key = %s', Db::table( 'earnings' ), 'adsense', $date ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$old = $id ? Earnings::get( $id ) : null;
		if ( ! $old || ( (int) $old['amount_minor'] === (int) $row['amount_minor'] && (string) $old['currency'] === (string) $row['currency'] ) ) {
			return 'same';
		}
		$wpdb->update( Db::table( 'earnings' ), array( 'amount_minor' => (int) $row['amount_minor'], 'currency' => $row['currency'] ), array( 'id' => $id ), array( '%d', '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return 'changed';
	}

	/**
	 * Remember how the last sync went.
	 *
	 * @param bool   $ok      Whether it worked.
	 * @param string $message Text for the owner.
	 * @return array{ok:bool,message:string}
	 */
	private static function done( bool $ok, string $message ): array {
		self::save( array( 'ok' => $ok, 'last' => time(), 'message' => $message ) );
		return array( 'ok' => $ok, 'message' => $message );
	}

	/**
	 * Daily job.
	 */
	public static function run(): void {
		if ( self::state()['on'] && self::connected() ) {
			self::sync();
		}
	}

	/**
	 * Keep the daily job scheduled only while sync is on and connected.
	 */
	public static function schedule(): void {
		$want = self::state()['on'] && self::connected();
		$next = wp_next_scheduled( self::HOOK );
		if ( $want && ! $next ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
		} elseif ( ! $want && $next ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	/**
	 * Turn the daily sync on or off.
	 *
	 * @param bool $on Whether to sync every day.
	 */
	public static function set_daily( bool $on ): void {
		self::save( array( 'on' => $on ) );
		self::schedule();
	}

	/**
	 * Sign out: delete the tokens and the secret. Earnings already in the ledger stay.
	 */
	public static function disconnect(): void {
		Secrets::delete( self::REFRESH );
		Secrets::delete( self::SECRET );
		delete_option( self::OPTION );
		wp_clear_scheduled_hook( self::HOOK );
	}
}
