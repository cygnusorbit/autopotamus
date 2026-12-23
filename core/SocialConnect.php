<?php
/**
 * Social Media one-click connect for Facebook Pages and Instagram. The owner registers his own Meta app once (app ID and secret, the secret
 * stored encrypted in Secrets), clicks Connect, signs in on Meta's own page and comes back; the plugin keeps the Page or Instagram token
 * encrypted. Nothing is sent to Meta before the owner clicks Connect. No hosted service of ours is involved.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class SocialConnect {

	public const OPTION    = 'autopotamus_social_apps';
	public const CALLBACK  = 'autopotamus_social_oauth';
	public const HOOK      = 'autopotamus_social_refresh';
	public const FB_DIALOG = 'https://www.facebook.com/v26.0/dialog/oauth';
	public const IG_DIALOG = 'https://www.instagram.com/oauth/authorize';
	public const IG_TOKEN  = 'https://api.instagram.com/oauth/access_token';
	public const IG_HOST   = 'https://graph.instagram.com/';
	public const FB_SCOPE  = 'pages_show_list,pages_manage_posts,pages_read_engagement';
	public const IG_SCOPE  = 'instagram_business_basic,instagram_business_content_publish';
	public const X_DIALOG  = 'https://x.com/i/oauth2/authorize';
	public const X_TOKEN   = 'https://api.x.com/2/oauth2/token';
	public const X_SCOPE   = 'tweet.read tweet.write users.read offline.access';

	/**
	 * Hook registration: the daily Instagram token renewal.
	 */
	public static function init(): void {
		add_action( self::HOOK, array( self::class, 'refresh' ) );
		add_action( 'init', array( self::class, 'schedule' ) );
	}

	/**
	 * Run the renewal only while an Instagram account that was connected with one click exists.
	 */
	public static function schedule(): void {
		$next = wp_next_scheduled( self::HOOK );
		$any  = false;
		foreach ( Social::accounts() as $acc ) {
			if ( 'instagram' === ( $acc['network'] ?? '' ) && ! empty( $acc['expires'] ) ) {
				$any = true;
			}
		}
		if ( $any && ! $next ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
		} elseif ( ! $any && $next ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	/**
	 * Visible name of a network key.
	 *
	 * @param string $net fb or ig.
	 */
	public static function label( string $net ): string {
		$names = array( 'fb' => 'Facebook', 'ig' => 'Instagram', 'x' => 'X' );
		return $names[ self::net( $net ) ];
	}

	/**
	 * Normalise a network key to fb, ig or x.
	 *
	 * @param string $net Raw key.
	 */
	public static function net( string $net ): string {
		return in_array( $net, array( 'ig', 'x' ), true ) ? $net : 'fb';
	}

	/**
	 * The saved app IDs (not secret). Secrets live in Secrets.
	 *
	 * @return array{fb:string,ig:string,x:string}
	 */
	public static function apps(): array {
		$raw = get_option( self::OPTION, array() );
		$raw = is_array( $raw ) ? $raw : array();
		return array(
			'fb' => isset( $raw['fb'] ) && is_string( $raw['fb'] ) ? $raw['fb'] : '',
			'ig' => isset( $raw['ig'] ) && is_string( $raw['ig'] ) ? $raw['ig'] : '',
			'x'  => isset( $raw['x'] ) && is_string( $raw['x'] ) ? $raw['x'] : '',
		);
	}

	/**
	 * Secret id of an app secret.
	 *
	 * @param string $net fb or ig.
	 */
	public static function secret_id( string $net ): string {
		return 'social_app_' . ( self::net( $net ) );
	}

	/**
	 * Whether the app ID and secret are both saved.
	 *
	 * @param string $net fb or ig.
	 */
	public static function ready( string $net ): bool {
		return '' !== self::apps()[ self::net( $net ) ] && 'ok' === Secrets::status( self::secret_id( $net ) );
	}

	/**
	 * The address Meta sends the owner back to. The owner adds it to his Meta app.
	 */
	public static function redirect_uri(): string {
		return admin_url( 'admin-post.php?action=' . self::CALLBACK );
	}

	/**
	 * Save the owner's app ID and secret. A blank secret keeps the saved one (only while the app ID is unchanged).
	 *
	 * @param string $net    fb or ig.
	 * @param string $app_id App ID.
	 * @param string $secret App secret.
	 * @return true|\WP_Error
	 */
	public static function save_app( string $net, string $app_id, string $secret ) {
		$net    = self::net( $net );
		$app_id = trim( $app_id );
		$secret = trim( $secret );
		$all    = self::apps();
		if ( 'x' === $net ? ! preg_match( '/^[A-Za-z0-9_\-]{10,100}$/', $app_id ) : ! preg_match( '/^\d{5,25}$/', $app_id ) ) {
			return new \WP_Error( 'app', 'x' === $net ? __( 'The client ID looks wrong. Paste it again without spaces.', 'autopotamus' ) : __( 'The app ID is only digits.', 'autopotamus' ) );
		}
		if ( '' === $secret ) {
			if ( $all[ $net ] !== $app_id || 'ok' !== Secrets::status( self::secret_id( $net ) ) ) {
				return new \WP_Error( 'secret', __( 'Please paste the app secret.', 'autopotamus' ) );
			}
		} else {
			if ( ! preg_match( 'x' === $net ? '/^[A-Za-z0-9_\-]{16,100}$/' : '/^[A-Za-z0-9]{16,64}$/', $secret ) ) {
				return new \WP_Error( 'secret', __( 'The app secret looks wrong. Paste it again without spaces.', 'autopotamus' ) );
			}
			if ( ! Secrets::set( self::secret_id( $net ), $secret ) ) {
				return new \WP_Error( 'secret', __( 'The app secret could not be saved (encryption is not available).', 'autopotamus' ) );
			}
		}
		$all[ $net ] = $app_id;
		update_option( self::OPTION, $all, false );
		return true;
	}

	/**
	 * Remove the saved app ID and secret.
	 *
	 * @param string $net fb or ig.
	 */
	public static function forget_app( string $net ): void {
		$net = self::net( $net );
		$all = self::apps();
		unset( $all[ $net ] );
		update_option( self::OPTION, $all, false );
		Secrets::delete( self::secret_id( $net ) );
	}

	/**
	 * Key of the one-time sign-in check for the signed-in user.
	 */
	private static function state_key(): string {
		return 'autopotamus_oauth_' . get_current_user_id();
	}

	/**
	 * Key of the Page list that waits for the owner's choice.
	 */
	private static function pages_key(): string {
		return 'autopotamus_oauth_pages_' . get_current_user_id();
	}

	/**
	 * Build the address of Meta's sign-in page and remember the one-time check value for 10 minutes. Nothing is sent from the server.
	 *
	 * @param string $net fb or ig.
	 * @return string|\WP_Error
	 */
	public static function begin( string $net ) {
		$net = self::net( $net );
		if ( ! self::ready( $net ) ) {
			return new \WP_Error( 'app', __( 'Save the app ID and app secret first.', 'autopotamus' ) );
		}
		$state    = wp_generate_password( 32, false, false );
		$verifier = 'x' === $net ? wp_generate_password( 64, false, false ) : '';
		set_transient( self::state_key(), array( 's' => hash( 'sha256', $state ), 'n' => $net, 'v' => $verifier ), 600 );
		$scopes = array( 'fb' => self::FB_SCOPE, 'ig' => self::IG_SCOPE, 'x' => self::X_SCOPE );
		$page   = array( 'fb' => self::FB_DIALOG, 'ig' => self::IG_DIALOG, 'x' => self::X_DIALOG );
		$args   = array(
			'client_id'     => self::apps()[ $net ],
			'redirect_uri'  => self::redirect_uri(),
			'state'         => $state,
			'response_type' => 'code',
			'scope'         => $scopes[ $net ],
		);
		if ( 'x' === $net ) {
			$args['code_challenge']        = rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PKCE code challenge (RFC 7636), not obfuscation.
			$args['code_challenge_method'] = 'S256';
		}
		return $page[ $net ] . '?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
	}

	/**
	 * One call to Meta. The token, when there is one, goes in the header; documented token exchanges carry the app secret as Meta specifies.
	 *
	 * @param string $method GET or POST.
	 * @param string $url    Address.
	 * @param array  $args   Query (GET) or body (POST).
	 * @param string $bearer Access token for the header.
	 * @return array|\WP_Error Decoded JSON.
	 */
	private static function call( string $method, string $url, array $args = array(), string $bearer = '', string $basic = '' ) {
		$req = array( 'method' => $method, 'timeout' => 20 );
		if ( '' !== $bearer ) {
			$req['headers'] = array( 'Authorization' => 'Bearer ' . $bearer );
		} elseif ( '' !== $basic ) {
			$req['headers'] = array( 'Authorization' => 'Basic ' . $basic );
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
			return new \WP_Error( 'json', __( 'Meta sent an answer that could not be read.', 'autopotamus' ) );
		}
		$msg = '';
		if ( isset( $data['error'] ) ) {
			$msg = is_array( $data['error'] ) ? (string) ( $data['error']['message'] ?? '' ) : trim( (string) $data['error'] . ' ' . (string) ( $data['error_description'] ?? '' ) );
			$msg = '' !== $msg ? $msg : 'Meta refused the request.';
		} elseif ( isset( $data['error_message'] ) ) {
			$msg = (string) $data['error_message'];
		}
		if ( '' !== $msg ) {
			return new \WP_Error( 'api', Leads::cut( sanitize_text_field( $msg ), 180 ) );
		}
		return $data;
	}

	/**
	 * The saved app ID and secret.
	 *
	 * @param string $net fb or ig.
	 * @return array{0:string,1:string}|\WP_Error
	 */
	private static function credentials( string $net ) {
		$secret = Secrets::get( self::secret_id( $net ) );
		$app_id = self::apps()[ $net ];
		if ( '' === $app_id || null === $secret ) {
			return new \WP_Error( 'app', __( 'The saved app details cannot be read. Save them again.', 'autopotamus' ) );
		}
		return array( $app_id, $secret );
	}

	/**
	 * Handle Meta's return. The one-time check value must match, then the code is exchanged on the server.
	 *
	 * @param array $q state, code, error, error_description from the return address.
	 * @return array|\WP_Error kind facebook (count of Pages waiting) or instagram (name).
	 */
	public static function finish( array $q ) {
		$saved = get_transient( self::state_key() );
		delete_transient( self::state_key() );
		$state = (string) ( $q['state'] ?? '' );
		if ( ! is_array( $saved ) || '' === $state || ! hash_equals( (string) $saved['s'], hash( 'sha256', $state ) ) ) {
			return new \WP_Error( 'state', __( 'The sign-in could not be checked (it may have timed out). Please click Connect again.', 'autopotamus' ) );
		}
		$net = self::net( (string) ( $saved['n'] ?? '' ) );
		if ( '' !== (string) ( $q['error'] ?? '' ) ) {
			$why = '' !== (string) ( $q['error_description'] ?? '' ) ? (string) $q['error_description'] : (string) $q['error'];
			/* translators: 1: network, 2: reason from the network. */
			return new \WP_Error( 'denied', sprintf( __( '%1$s did not give access: %2$s', 'autopotamus' ), self::label( $net ), Leads::cut( sanitize_text_field( $why ), 160 ) ) );
		}
		$code = preg_replace( '/#_$/', '', trim( (string) ( $q['code'] ?? '' ) ) );
		if ( ! is_string( $code ) || strlen( $code ) < 10 || strlen( $code ) > 1000 || preg_match( '/\s/', $code ) ) {
			return new \WP_Error( 'code', __( 'No sign-in code came back. Please click Connect again.', 'autopotamus' ) );
		}
		if ( 'x' === $net ) {
			return self::finish_x( $code, (string) ( $saved['v'] ?? '' ) );
		}
		return 'ig' === $net ? self::finish_instagram( $code ) : self::finish_facebook( $code );
	}

	/**
	 * Facebook: code to token, token to long-lived token, then the Pages the owner manages with their own Page tokens. The list waits, encrypted, for the owner's choice.
	 *
	 * @param string $code One-time code.
	 * @return array|\WP_Error
	 */
	private static function finish_facebook( string $code ) {
		$cred = self::credentials( 'fb' );
		if ( is_wp_error( $cred ) ) {
			return $cred;
		}
		$short = self::call( 'GET', Social::GRAPH . 'oauth/access_token', array( 'client_id' => $cred[0], 'redirect_uri' => self::redirect_uri(), 'client_secret' => $cred[1], 'code' => $code ) );
		if ( is_wp_error( $short ) ) {
			return $short;
		}
		$user = (string) ( $short['access_token'] ?? '' );
		if ( '' === $user ) {
			return new \WP_Error( 'token', __( 'Facebook did not send an access token.', 'autopotamus' ) );
		}
		$long = self::call( 'GET', Social::GRAPH . 'oauth/access_token', array( 'grant_type' => 'fb_exchange_token', 'client_id' => $cred[0], 'client_secret' => $cred[1], 'fb_exchange_token' => $user ) );
		if ( ! is_wp_error( $long ) && ! empty( $long['access_token'] ) ) {
			$user = (string) $long['access_token'];
		}
		$pages = self::call( 'GET', Social::GRAPH . 'me/accounts', array( 'fields' => 'id,name,access_token', 'limit' => 25 ), $user );
		if ( is_wp_error( $pages ) ) {
			return $pages;
		}
		$rows = array();
		foreach ( is_array( $pages['data'] ?? null ) ? $pages['data'] : array() as $p ) {
			if ( is_array( $p ) && preg_match( '/^\d{5,25}$/', (string) ( $p['id'] ?? '' ) ) && ! empty( $p['access_token'] ) ) {
				$rows[] = array( 'id' => (string) $p['id'], 'name' => Leads::cut( sanitize_text_field( (string) ( $p['name'] ?? '' ) ), 80 ), 'token' => (string) $p['access_token'] );
			}
		}
		if ( ! $rows ) {
			return new \WP_Error( 'none', __( 'Facebook found no Page that you can post to. The signed-in person must be able to create content on the Page, and the Page must be ticked on the permission screen.', 'autopotamus' ) );
		}
		$enc = Crypto::encrypt( (string) wp_json_encode( $rows ) );
		if ( null === $enc ) {
			return new \WP_Error( 'secret', __( 'The Page list could not be kept safely (encryption is not available).', 'autopotamus' ) );
		}
		set_transient( self::pages_key(), $enc, 900 );
		return array( 'kind' => 'facebook', 'count' => count( $rows ) );
	}

	/**
	 * Instagram: code to short token, then a long-lived token (60 days), then the account. The same account is reconnected in place.
	 *
	 * @param string $code One-time code.
	 * @return array|\WP_Error
	 */
	private static function finish_instagram( string $code ) {
		$cred = self::credentials( 'ig' );
		if ( is_wp_error( $cred ) ) {
			return $cred;
		}
		$t = self::call( 'POST', self::IG_TOKEN, array( 'client_id' => $cred[0], 'client_secret' => $cred[1], 'grant_type' => 'authorization_code', 'redirect_uri' => self::redirect_uri(), 'code' => $code ) );
		if ( is_wp_error( $t ) ) {
			return $t;
		}
		if ( isset( $t['data'][0] ) && is_array( $t['data'][0] ) ) {
			$t = $t['data'][0];
		}
		$short = (string) ( $t['access_token'] ?? '' );
		if ( '' === $short ) {
			return new \WP_Error( 'token', __( 'Instagram did not send an access token.', 'autopotamus' ) );
		}
		$long = self::call( 'GET', self::IG_HOST . 'access_token', array( 'grant_type' => 'ig_exchange_token', 'client_secret' => $cred[1], 'access_token' => $short ) );
		if ( is_wp_error( $long ) ) {
			return $long;
		}
		$token = (string) ( $long['access_token'] ?? '' );
		if ( '' === $token ) {
			return new \WP_Error( 'token', __( 'Instagram did not send a long-lived token.', 'autopotamus' ) );
		}
		$left = (int) ( $long['expires_in'] ?? 0 );
		$me   = self::call( 'GET', Social::GRAPH_IG . 'me', array( 'fields' => 'user_id,username' ), $token );
		if ( is_wp_error( $me ) ) {
			return $me;
		}
		$ig_id = (string) ( $me['user_id'] ?? $me['id'] ?? '' );
		if ( ! preg_match( '/^\d{5,25}$/', $ig_id ) ) {
			return new \WP_Error( 'page', __( 'Instagram did not say which account this is.', 'autopotamus' ) );
		}
		$name = Leads::cut( sanitize_text_field( (string) ( $me['username'] ?? '' ) ), 80 );
		$name = '' !== $name ? '@' . $name : 'Instagram';
		$id   = 'ig' . substr( md5( $ig_id ), 0, 8 );
		if ( isset( Social::accounts()[ $id ] ) ) {
			if ( ! Secrets::set( Social::secret_id( $id ), $token ) ) {
				return new \WP_Error( 'secret', __( 'The token could not be saved (encryption is not available).', 'autopotamus' ) );
			}
		} else {
			$added = Social::add_instagram( $name, $ig_id, $token );
			if ( is_wp_error( $added ) ) {
				return $added;
			}
		}
		self::set_expiry( $id, time() + ( $left > 0 ? $left : 60 * DAY_IN_SECONDS ) );
		return array( 'kind' => 'instagram', 'name' => $name );
	}

	/**
	 * Base64 of "client ID:client secret" for X's token calls (a confidential client).
	 *
	 * @param array $cred App ID and secret.
	 */
	private static function basic( array $cred ): string {
		return base64_encode( $cred[0] . ':' . $cred[1] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic header encoding, not obfuscation.
	}

	/**
	 * X: code and PKCE verifier to a 2-hour access token plus a refresh token, then who the account is. The same account is reconnected in place.
	 *
	 * @param string $code     One-time code.
	 * @param string $verifier PKCE verifier made when the owner clicked Connect.
	 * @return array|\WP_Error
	 */
	private static function finish_x( string $code, string $verifier ) {
		$cred = self::credentials( 'x' );
		if ( is_wp_error( $cred ) ) {
			return $cred;
		}
		if ( '' === $verifier ) {
			return new \WP_Error( 'state', __( 'The sign-in could not be checked (it may have timed out). Please click Connect again.', 'autopotamus' ) );
		}
		$t = self::call( 'POST', self::X_TOKEN, array( 'code' => $code, 'grant_type' => 'authorization_code', 'redirect_uri' => self::redirect_uri(), 'code_verifier' => $verifier ), '', self::basic( $cred ) );
		if ( is_wp_error( $t ) ) {
			return $t;
		}
		$access  = (string) ( $t['access_token'] ?? '' );
		$refresh = (string) ( $t['refresh_token'] ?? '' );
		if ( '' === $access ) {
			return new \WP_Error( 'token', __( 'X did not send an access token.', 'autopotamus' ) );
		}
		if ( '' === $refresh ) {
			return new \WP_Error( 'token', __( 'X sent no refresh token, so the sign-in would end after 2 hours. In your X app, check that the app type is Web App (confidential client), then click Connect again.', 'autopotamus' ) );
		}
		$me = self::call( 'GET', Social::X_API . 'users/me', array(), $access );
		if ( is_wp_error( $me ) ) {
			return $me;
		}
		$uid  = (string) ( $me['data']['id'] ?? '' );
		$user = Leads::cut( sanitize_text_field( (string) ( $me['data']['username'] ?? '' ) ), 80 );
		if ( ! preg_match( '/^\d{1,25}$/', $uid ) || '' === $user ) {
			return new \WP_Error( 'page', Leads::cut( sanitize_text_field( (string) ( $me['detail'] ?? $me['title'] ?? 'X did not say which account this is.' ) ), 180 ) );
		}
		$secret = (string) wp_json_encode( array( 'v' => 2, 'at' => $access, 'rt' => $refresh, 'exp' => time() + max( 60, (int) ( $t['expires_in'] ?? 7200 ) ) ) );
		$id     = 'x' . substr( md5( 'o2:' . $uid ), 0, 8 );
		if ( isset( Social::accounts()[ $id ] ) ) {
			if ( ! Secrets::set( Social::secret_id( $id ), $secret ) ) {
				return new \WP_Error( 'secret', __( 'The token could not be saved (encryption is not available).', 'autopotamus' ) );
			}
		} else {
			$added = Social::add_x_oauth( '@' . $user, $uid, $secret );
			if ( is_wp_error( $added ) ) {
				return $added;
			}
		}
		return array( 'kind' => 'x', 'name' => '@' . $user );
	}

	/**
	 * A usable X access token for an account connected with one click. When it ends within 2 minutes, the refresh token gets a new pair (X's refresh tokens are replaced
	 * on every use, so the new pair is saved at once, under a short lock so two runs cannot spend the same refresh token).
	 *
	 * @param string $id Account id.
	 * @return string|\WP_Error
	 */
	public static function x_access_token( string $id ) {
		$raw = Secrets::get( Social::secret_id( $id ) );
		$j   = null === $raw ? null : json_decode( $raw, true );
		if ( ! is_array( $j ) || 2 !== (int) ( $j['v'] ?? 0 ) || empty( $j['at'] ) ) {
			return new \WP_Error( 'token', __( 'The saved X sign-in cannot be read. Remove the account and connect it again.', 'autopotamus' ) );
		}
		if ( (int) ( $j['exp'] ?? 0 ) > time() + 120 ) {
			return (string) $j['at'];
		}
		$again = __( 'Click Connect with X again.', 'autopotamus' );
		$cred  = self::credentials( 'x' );
		if ( empty( $j['rt'] ) || is_wp_error( $cred ) ) {
			return new \WP_Error( 'token', __( 'The X sign-in ended.', 'autopotamus' ) . ' ' . $again );
		}
		if ( get_transient( 'autopotamus_x_refresh_lock' ) ) {
			return new \WP_Error( 'busy', __( 'X is being renewed right now. Try again in a minute.', 'autopotamus' ) );
		}
		set_transient( 'autopotamus_x_refresh_lock', 1, 30 );
		$d = self::call( 'POST', self::X_TOKEN, array( 'grant_type' => 'refresh_token', 'refresh_token' => (string) $j['rt'] ), '', self::basic( $cred ) );
		delete_transient( 'autopotamus_x_refresh_lock' );
		if ( is_wp_error( $d ) || empty( $d['access_token'] ) ) {
			/* translators: %s: reason from X. */
			return new \WP_Error( 'token', sprintf( __( 'X did not renew the sign-in: %s', 'autopotamus' ), is_wp_error( $d ) ? $d->get_error_message() : __( 'no token came back.', 'autopotamus' ) ) . ' ' . $again );
		}
		$new = array( 'v' => 2, 'at' => (string) $d['access_token'], 'rt' => (string) ( $d['refresh_token'] ?? $j['rt'] ), 'exp' => time() + max( 60, (int) ( $d['expires_in'] ?? 7200 ) ) );
		if ( ! Secrets::set( Social::secret_id( $id ), (string) wp_json_encode( $new ) ) ) {
			return new \WP_Error( 'secret', __( 'The renewed token could not be saved (encryption is not available).', 'autopotamus' ) );
		}
		return $new['at'];
	}

	/**
	 * Remember when an account's token ends (or clear a renewal note).
	 *
	 * @param string $id      Account id.
	 * @param int    $expires Unix time.
	 * @param string $note    Note, empty for none.
	 */
	private static function set_expiry( string $id, int $expires, string $note = '' ): void {
		$all = Social::accounts();
		if ( ! isset( $all[ $id ] ) ) {
			return;
		}
		$all[ $id ]['expires'] = $expires;
		$all[ $id ]['note']    = $note;
		update_option( Social::ACCOUNTS, $all, false );
	}

	/**
	 * The Pages that wait for the owner's choice (without their tokens).
	 *
	 * @return array<int,array{id:string,name:string}>
	 */
	public static function pending(): array {
		$rows = self::pending_rows();
		return array_map(
			static function ( array $r ): array {
				return array( 'id' => $r['id'], 'name' => $r['name'] );
			},
			$rows
		);
	}

	/**
	 * The waiting Pages with tokens (server side only).
	 *
	 * @return array<int,array{id:string,name:string,token:string}>
	 */
	private static function pending_rows(): array {
		$enc = get_transient( self::pages_key() );
		if ( ! is_string( $enc ) ) {
			return array();
		}
		$plain = Crypto::decrypt( $enc );
		$rows  = null === $plain ? null : json_decode( $plain, true );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Drop the waiting list.
	 */
	public static function discard(): void {
		delete_transient( self::pages_key() );
	}

	/**
	 * Connect the Pages the owner ticked.
	 *
	 * @param string[] $ids Page IDs.
	 * @return array{added:int,errors:string[]}|\WP_Error
	 */
	public static function save_pages( array $ids ) {
		$rows = self::pending_rows();
		if ( ! $rows ) {
			return new \WP_Error( 'gone', __( 'The list of Pages timed out. Click Connect with Facebook again.', 'autopotamus' ) );
		}
		$added  = 0;
		$errors = array();
		foreach ( $rows as $r ) {
			if ( ! in_array( $r['id'], $ids, true ) ) {
				continue;
			}
			$res = Social::add_account( $r['name'], $r['id'], $r['token'] );
			if ( is_wp_error( $res ) ) {
				$errors[] = $r['name'] . ': ' . $res->get_error_message();
			} else {
				++$added;
			}
		}
		self::discard();
		return array( 'added' => $added, 'errors' => $errors );
	}

	/**
	 * Renew the Instagram tokens that end within 10 days (Meta allows a renewal once a token is at least 24 hours old).
	 */
	public static function refresh(): void {
		foreach ( Social::accounts() as $id => $acc ) {
			if ( 'instagram' !== ( $acc['network'] ?? '' ) || empty( $acc['expires'] ) || (int) $acc['expires'] - time() > 10 * DAY_IN_SECONDS ) {
				continue;
			}
			$token = Secrets::get( Social::secret_id( (string) $id ) );
			if ( null === $token ) {
				continue;
			}
			$d = self::call( 'GET', self::IG_HOST . 'refresh_access_token', array( 'grant_type' => 'ig_refresh_token', 'access_token' => $token ) );
			if ( is_wp_error( $d ) || empty( $d['access_token'] ) ) {
				self::set_expiry( (string) $id, (int) $acc['expires'], is_wp_error( $d ) ? $d->get_error_message() : __( 'Instagram sent no new token.', 'autopotamus' ) );
				continue;
			}
			Secrets::set( Social::secret_id( (string) $id ), (string) $d['access_token'] );
			self::set_expiry( (string) $id, time() + max( DAY_IN_SECONDS, (int) ( $d['expires_in'] ?? 60 * DAY_IN_SECONDS ) ) );
		}
	}
}
