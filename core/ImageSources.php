<?php
/**
 * Image sources: services Autopotamus can fetch licensed images from. Only Pixabay for now; the key is stored encrypted
 * (Secrets) and used only when you press Test connection. Filter autopotamus_image_sources can add sources.
 * Each source: name, terms (URL shown in readme.txt), test (callable taking the key and returning array{ok,message}).
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class ImageSources {

	/**
	 * Registered sources.
	 *
	 * @return array<string,array>
	 */
	public static function all(): array {
		$all    = array(
			'pixabay' => array(
				'name' => 'Pixabay',
				'test' => array( self::class, 'test_pixabay' ),
			),
		);
		$custom = apply_filters( 'autopotamus_image_sources', $all );
		return is_array( $custom ) ? $custom : $all;
	}

	/**
	 * Secret id for a source key.
	 *
	 * @param string $id Source id.
	 */
	public static function secret_id( string $id ): string {
		return 'image_' . $id;
	}

	/**
	 * Turn an HTTP answer into a test result. Pure, so it can be tested without a network.
	 *
	 * @param string $name Source name.
	 * @param int    $code HTTP status.
	 * @param string $body Reply body.
	 * @return array{ok:bool,message:string}
	 */
	public static function interpret_test( string $name, int $code, string $body ): array {
		if ( in_array( $code, array( 400, 401, 403 ), true ) ) {
			/* translators: %s: source name. */
			return array( 'ok' => false, 'message' => sprintf( __( '%s did not accept the key.', 'autopotamus' ), $name ) );
		}
		if ( 429 === $code ) {
			/* translators: %s: source name. */
			return array( 'ok' => false, 'message' => sprintf( __( '%s says too many requests were sent. Wait a minute and try again.', 'autopotamus' ), $name ) );
		}
		if ( 200 !== $code ) {
			/* translators: 1: source name, 2: HTTP status number. */
			return array( 'ok' => false, 'message' => sprintf( __( '%1$s answered with HTTP %2$d.', 'autopotamus' ), $name, $code ) );
		}
		$json = json_decode( $body, true );
		if ( ! is_array( $json ) || ! isset( $json['hits'] ) || ! is_array( $json['hits'] ) ) {
			/* translators: %s: source name. */
			return array( 'ok' => false, 'message' => sprintf( __( '%s sent an answer that could not be read.', 'autopotamus' ), $name ) );
		}
		/* translators: %s: source name. */
		return array( 'ok' => true, 'message' => sprintf( __( '%s accepted the key.', 'autopotamus' ), $name ) );
	}

	/**
	 * Pixabay test: one small search. Pixabay only accepts the key as a request parameter.
	 *
	 * @param string $key API key.
	 * @return array{ok:bool,message:string}
	 */
	public static function test_pixabay( string $key ): array {
		$url      = add_query_arg(
			array(
				'key'        => rawurlencode( $key ),
				'q'          => 'coffee',
				'image_type' => 'photo',
				'per_page'   => 3,
			),
			'https://pixabay.com/api/'
		);
		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 15,
				'redirection' => 0,
			)
		);
		if ( is_wp_error( $response ) ) {
			/* translators: %s: error text from WordPress. */
			return array( 'ok' => false, 'message' => sprintf( __( 'Could not reach Pixabay: %s', 'autopotamus' ), $response->get_error_message() ) );
		}
		return self::interpret_test( 'Pixabay', (int) wp_remote_retrieve_response_code( $response ), (string) wp_remote_retrieve_body( $response ) );
	}
}
