<?php
/**
 * The site's own API for other tools: one key, sent in a header (never in the address), switched on by the owner.
 * Routes: GET /autopotamus/v1/status and POST /autopotamus/v1/lead. Only a hash of the key is stored; the key is shown once.
 * Core makes no outgoing request here. Option autopotamus_api: on, hash, last4, created.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Api {

	public const OPTION     = 'autopotamus_api';
	public const ONCE       = 'autopotamus_api_once';
	public const MAX_FAILED = 20;

	/**
	 * The stored state.
	 *
	 * @return array{on:int,hash:string,last4:string,created:string}
	 */
	public static function state(): array {
		$o = get_option( self::OPTION, array() );
		$o = is_array( $o ) ? $o : array();
		return array(
			'on'      => empty( $o['on'] ) ? 0 : 1,
			'hash'    => isset( $o['hash'] ) && is_string( $o['hash'] ) && 1 === preg_match( '/^[a-f0-9]{64}$/', $o['hash'] ) ? $o['hash'] : '',
			'last4'   => isset( $o['last4'] ) && is_string( $o['last4'] ) ? substr( preg_replace( '/[^a-zA-Z0-9]/', '', $o['last4'] ), 0, 4 ) : '',
			'created' => isset( $o['created'] ) && is_string( $o['created'] ) ? substr( sanitize_text_field( $o['created'] ), 0, 10 ) : '',
		);
	}

	/**
	 * Whether the API answers requests: switched on and a key exists.
	 */
	public static function enabled(): bool {
		$s = self::state();
		return 1 === $s['on'] && '' !== $s['hash'];
	}

	/**
	 * Switch the API on or off.
	 *
	 * @param bool $on True to switch on.
	 */
	public static function set_on( bool $on ): void {
		$s       = self::state();
		$s['on'] = $on ? 1 : 0;
		update_option( self::OPTION, $s, false );
	}

	/**
	 * Make a new key (the old one stops working). The key itself is kept for five minutes, encrypted, so the screen can show it once.
	 *
	 * @return bool False when the key could not be kept for display.
	 */
	public static function create_key(): bool {
		$key   = 'apk_' . wp_generate_password( 40, false, false );
		$state = self::state();
		update_option(
			self::OPTION,
			array(
				'on'      => $state['on'],
				'hash'    => hash( 'sha256', $key ),
				'last4'   => substr( $key, -4 ),
				'created' => gmdate( 'Y-m-d' ),
			),
			false
		);
		$enc = Crypto::encrypt( $key );
		if ( null === $enc ) {
			return false;
		}
		set_transient( self::ONCE, $enc, 5 * MINUTE_IN_SECONDS );
		return true;
	}

	/**
	 * Take the new key for display. It can be read once.
	 */
	public static function take_once(): ?string {
		$enc = get_transient( self::ONCE );
		if ( ! is_string( $enc ) ) {
			return null;
		}
		delete_transient( self::ONCE );
		return Crypto::decrypt( $enc );
	}

	/**
	 * Remove the key and switch the API off.
	 */
	public static function revoke(): void {
		delete_option( self::OPTION );
		delete_transient( self::ONCE );
	}

	/**
	 * The key a request carries: Authorization: Bearer KEY, or the X-Autopotamus-Key header.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function presented( \WP_REST_Request $request ): string {
		$auth = (string) $request->get_header( 'authorization' );
		if ( 1 === preg_match( '/^Bearer\s+(\S+)$/i', $auth, $m ) ) {
			return $m[1];
		}
		return trim( (string) $request->get_header( 'x_autopotamus_key' ) );
	}

	/**
	 * Permission callback of the key routes. True, or a WP_Error (401 wrong or missing key, 403 API off, 429 too many wrong keys).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public static function authorize( \WP_REST_Request $request ) {
		if ( ! self::enabled() ) {
			return new \WP_Error( 'autopotamus_api_off', __( 'The API is switched off.', 'autopotamus' ), array( 'status' => 403 ) );
		}
		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$fails = 'autopotamus_api_fail_' . md5( $ip );
		if ( (int) get_transient( $fails ) >= self::MAX_FAILED ) {
			return new \WP_Error( 'autopotamus_api_limited', __( 'Too many wrong keys. Try again in ten minutes.', 'autopotamus' ), array( 'status' => 429 ) );
		}
		$given = self::presented( $request );
		$state = self::state();
		if ( '' !== $given && hash_equals( $state['hash'], hash( 'sha256', $given ) ) ) {
			return true;
		}
		set_transient( $fails, (int) get_transient( $fails ) + 1, 10 * MINUTE_IN_SECONDS );
		return new \WP_Error( 'autopotamus_api_key', __( 'The key is missing or wrong.', 'autopotamus' ), array( 'status' => 401 ) );
	}

	/**
	 * Register the routes.
	 */
	public static function routes(): void {
		register_rest_route(
			'autopotamus/v1',
			'/status',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'status' ),
				'permission_callback' => array( self::class, 'authorize' ),
			)
		);
		register_rest_route(
			'autopotamus/v1',
			'/lead',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'lead' ),
				'permission_callback' => array( self::class, 'authorize' ),
				'args'                => array(
					'email'        => array( 'type' => 'string', 'required' => true ),
					'consent_text' => array( 'type' => 'string', 'required' => true ),
					'name'         => array( 'type' => 'string' ),
					'post_id'      => array( 'type' => 'integer' ),
					'keyword'      => array( 'type' => 'string' ),
					'utm_source'   => array( 'type' => 'string' ),
					'utm_medium'   => array( 'type' => 'string' ),
					'utm_campaign' => array( 'type' => 'string' ),
					'device'       => array( 'type' => 'string' ),
				),
			)
		);
	}

	/**
	 * GET status: plugin version, extension API version and the number of leads.
	 */
	public static function status(): \WP_REST_Response {
		return new \WP_REST_Response(
			array(
				'plugin'      => 'autopotamus',
				'version'     => AUTOPOTAMUS_VERSION,
				'api_version' => (int) AUTOPOTAMUS_API_VERSION,
				'leads'       => Leads::total(),
			)
		);
	}

	/**
	 * POST lead: add a lead to the inbox. The sender must give the consent wording the person agreed to.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function lead( \WP_REST_Request $request ) {
		$data = array();
		foreach ( array( 'email', 'name', 'keyword', 'utm_source', 'utm_medium', 'utm_campaign', 'device', 'consent_text' ) as $k ) {
			$data[ $k ] = sanitize_text_field( (string) $request->get_param( $k ) );
		}
		$data['post_id'] = absint( $request->get_param( 'post_id' ) );
		if ( '' === $data['consent_text'] ) {
			return new \WP_Error( 'autopotamus_consent', __( 'consent_text is needed: the wording the person agreed to.', 'autopotamus' ), array( 'status' => 400 ) );
		}
		if ( '' === $data['utm_source'] ) {
			$data['utm_source'] = 'api';
		}
		$id = Leads::add( $data );
		if ( is_wp_error( $id ) ) {
			$status = array(
				'bad_email' => 400,
				'exists'    => 409,
			);
			$error_data = array( 'status' => $status[ $id->get_error_code() ] ?? 500 );
			if ( 'exists' === $id->get_error_code() ) {
				$error_data['id'] = (int) $id->get_error_data();
			}
			return new \WP_Error( 'autopotamus_' . $id->get_error_code(), $id->get_error_message(), $error_data );
		}
		return new \WP_REST_Response( array( 'id' => (int) $id ), 201 );
	}
}
