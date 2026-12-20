<?php
/**
 * REST route autopotamus/v1/run: runs an ability through the same Abilities::run as the admin screens (plan section 10).
 * Logged-in administrators only (cookie login needs the REST nonce). Medium and high risk abilities are queued for approval, not run.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Rest {

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
		add_action( 'rest_api_init', array( AdvertStats::class, 'routes' ) );
		add_action( 'rest_api_init', array( Api::class, 'routes' ) );
	}

	/**
	 * Register the routes.
	 */
	public static function routes(): void {
		register_rest_route(
			'autopotamus/v1',
			'/run',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'run' ),
				'permission_callback' => static function (): bool {
					return Caps::can( 'admin' );
				},
				'args'                => array(
					'ability' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_key',
					),
					'input'   => array(
						'type'    => 'object',
						'default' => array(),
					),
				),
			)
		);
	}

	/**
	 * Run an ability for the logged-in user.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function run( \WP_REST_Request $request ) {
		$input  = $request->get_param( 'input' );
		$result = Abilities::run( (string) $request->get_param( 'ability' ), is_array( $input ) ? $input : array(), 'rest' );
		if ( is_wp_error( $result ) ) {
			$status = array(
				'autopotamus_unknown'   => 404,
				'autopotamus_forbidden' => 403,
			);
			return new \WP_Error( $result->get_error_code(), $result->get_error_message(), array( 'status' => $status[ $result->get_error_code() ] ?? 400 ) );
		}
		return new \WP_REST_Response( $result, empty( $result['queued'] ) ? 200 : 202 );
	}
}
