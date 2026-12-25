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
			'ai_openai' => array(
				'name'          => __( 'AI-generated (OpenAI)', 'autopotamus' ),
				'uses_provider' => 'openai',
			),
			'ai_gemini' => array(
				'name'          => __( 'AI-generated (Google Gemini)', 'autopotamus' ),
				'uses_provider' => 'gemini',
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
	 * Turn an image reply from OpenAI or Google Gemini into picture bytes. Pure, so it can be tested without a network. Both return the picture as base64.
	 *
	 * @param int    $code   HTTP status.
	 * @param string $body   Reply body.
	 * @param string $source Image source id.
	 * @return array{ok:bool,message:string,data:string,ext:string}
	 */
	public static function interpret_ai_image( int $code, string $body, string $source = 'ai_openai' ): array {
		$gemini = 'ai_gemini' === $source;
		$name   = $gemini ? 'Google Gemini' : 'OpenAI';
		$fail   = static function ( string $message ) use ( $name ): array {
			return array( 'ok' => false, 'message' => sprintf( $message, $name ), 'data' => '', 'ext' => '' );
		};
		// The provider's own reason as plain text: no markup, no line breaks, no % (the message goes through sprintf), bounded length.
		$error  = json_decode( $body, true );
		$reason = is_array( $error ) && is_string( $error['error']['message'] ?? null ) ? $error['error']['message'] : '';
		$reason = trim( (string) preg_replace( '/\s+/', ' ', preg_replace( '/<[^>]*>|%/', '', $reason ) ) );
		$said   = '' !== $reason ? ' ' . mb_substr( $reason, 0, 500 ) : '';
		if ( in_array( $code, array( 401, 403 ), true ) ) {
			/* translators: %s: provider name. */
			return $fail( __( '%s did not accept the key for images.', 'autopotamus' ) );
		}
		if ( 429 === $code ) {
			/* translators: %s: provider name. */
			return $fail( __( '%s says the limit is reached. Image models need billing switched on for your account with them.', 'autopotamus' ) . $said );
		}
		if ( 200 !== $code ) {
			/* translators: 1: provider name (kept), 2: HTTP status number. */
			$message = sprintf( __( '%%s answered the image request with HTTP %d. Check the key and the image model name.', 'autopotamus' ), $code );
			return $fail( $message . $said );
		}
		$json = json_decode( $body, true );
		$json = is_array( $json ) ? $json : array();
		$b64  = '';
		if ( $gemini ) {
			foreach ( (array) ( $json['candidates'][0]['content']['parts'] ?? array() ) as $part ) {
				$blob = $part['inlineData'] ?? $part['inline_data'] ?? null;
				if ( empty( $part['thought'] ) && is_string( $blob['data'] ?? null ) ) {
					$b64 = $blob['data'];
				}
			}
		} elseif ( is_string( $json['data'][0]['b64_json'] ?? null ) ) {
			$b64 = $json['data'][0]['b64_json'];
		}
		if ( '' === $b64 ) {
			$reason = (string) ( $json['promptFeedback']['blockReason'] ?? $json['candidates'][0]['finishReason'] ?? '' );
			$reason = preg_replace( '/[^A-Z_]/', '', $reason );
			/* translators: %s: provider name. */
			$message = __( '%s sent no picture.', 'autopotamus' );
			return $fail( '' !== $reason ? $message . ' (' . $reason . ')' : $message );
		}
		$data = base64_decode( $b64, true );
		if ( false === $data || strlen( $data ) < 100 || strlen( $data ) > 15 * 1024 * 1024 ) {
			/* translators: %s: provider name. */
			return $fail( __( 'The picture from %s could not be read.', 'autopotamus' ) );
		}
		$info = getimagesizefromstring( $data );
		$map  = array(
			IMAGETYPE_PNG  => 'png',
			IMAGETYPE_JPEG => 'jpg',
			IMAGETYPE_WEBP => 'webp',
		);
		if ( ! is_array( $info ) || ! isset( $map[ $info[2] ] ) ) {
			/* translators: %s: provider name. */
			return $fail( __( 'The picture from %s is not a PNG, JPEG or WebP file.', 'autopotamus' ) );
		}
		return array( 'ok' => true, 'message' => '', 'data' => $data, 'ext' => $map[ $info[2] ] );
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
			return array( 'ok' => false, 'rejected' => true, 'message' => sprintf( __( '%s did not accept the key.', 'autopotamus' ), $name ) );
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
