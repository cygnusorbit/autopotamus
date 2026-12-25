<?php
/**
 * Shared test logic: a GET to the provider's "list models" endpoint, key in a header (never in the URL).
 * The key is never put in a message or a log.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Providers;

defined( 'ABSPATH' ) || exit;

abstract class Base implements Provider {

	/**
	 * Endpoint URL (https only).
	 */
	abstract protected function url(): string;

	/**
	 * Request headers carrying the key.
	 *
	 * @param string $key API key.
	 * @return array<string,string>
	 */
	abstract protected function headers( string $key ): array;

	/**
	 * Text generation URL (https only).
	 *
	 * @param string $model Model name, already checked.
	 */
	abstract protected function generate_url( string $model ): string;

	/**
	 * Text generation request body.
	 *
	 * @param string $model      Model name.
	 * @param string $prompt     Prompt.
	 * @param int    $max_tokens Reply length limit.
	 * @return array<string,mixed>
	 */
	abstract protected function generate_body( string $model, string $prompt, int $max_tokens ): array;

	/**
	 * Read text and token counts from the decoded reply.
	 *
	 * @param array $json Decoded reply.
	 * @return array{text:string,tokens_in:int,tokens_out:int}
	 */
	abstract protected function parse( array $json ): array;

	/**
	 * Failure result for generate().
	 *
	 * @param string $message Message for the owner.
	 */
	private function fail( string $message ): array {
		return array(
			'ok'         => false,
			'message'    => $message,
			'text'       => '',
			'tokens_in'  => 0,
			'tokens_out' => 0,
		);
	}

	/**
	 * {@inheritdoc}
	 *
	 * @param string $key        API key.
	 * @param string $model      Model name.
	 * @param string $prompt     Prompt.
	 * @param int    $max_tokens Reply length limit.
	 */
	public function generate( string $key, string $model, string $prompt, int $max_tokens ): array {
		if ( ! preg_match( '/^[A-Za-z0-9._-]{1,80}$/', $model ) ) {
			return $this->fail( __( 'The model name is not valid.', 'autopotamus' ) );
		}
		$response = wp_remote_post(
			$this->generate_url( $model ),
			array(
				'timeout'     => max( 10, min( 180, (int) \Autopotamus\Core\Settings::get( 'ai_timeout' ) ) ),
				'redirection' => 0,
				'headers'     => array_merge( $this->headers( $key ), array( 'Content-Type' => 'application/json' ) ),
				'body'        => wp_json_encode( $this->generate_body( $model, $prompt, max( 1, $max_tokens ) ) ),
			)
		);
		if ( is_wp_error( $response ) ) {
			/* translators: 1: provider name, 2: error text from WordPress. */
			return $this->fail( sprintf( __( 'Could not reach %1$s: %2$s', 'autopotamus' ), $this->name(), $response->get_error_message() ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( in_array( $code, array( 401, 403 ), true ) ) {
			/* translators: %s: provider name. */
			return $this->fail( sprintf( __( '%s did not accept the key.', 'autopotamus' ), $this->name() ) );
		}
		if ( 200 !== $code ) {
			/* translators: 1: provider name, 2: HTTP status number. */
			return $this->fail( sprintf( __( '%1$s answered with HTTP %2$d. Check the model name and your account.', 'autopotamus' ), $this->name(), $code ) );
		}
		$json = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $json ) ) {
			/* translators: %s: provider name. */
			return $this->fail( sprintf( __( '%s sent an answer that could not be read.', 'autopotamus' ), $this->name() ) );
		}
		$parsed = $this->parse( $json );
		if ( '' === trim( $parsed['text'] ) ) {
			/* translators: %s: provider name. */
			return $this->fail( sprintf( __( '%s answered with no text.', 'autopotamus' ), $this->name() ) );
		}
		return array(
			'ok'         => true,
			'message'    => '',
			'text'       => $parsed['text'],
			'tokens_in'  => $parsed['tokens_in'],
			'tokens_out' => $parsed['tokens_out'],
		);
	}

	/**
	 * {@inheritdoc}
	 *
	 * @param string $key API key.
	 */
	public function test( string $key ): array {
		$response = wp_remote_get(
			$this->url(),
			array(
				'timeout'     => 15,
				'redirection' => 0,
				'headers'     => $this->headers( $key ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return array(
				'ok'      => false,
				/* translators: 1: provider name, 2: error text from WordPress. */
				'message' => sprintf( __( 'Could not reach %1$s: %2$s', 'autopotamus' ), $this->name(), $response->get_error_message() ),
			);
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 === $code ) {
			/* translators: %s: provider name. */
			return array( 'ok' => true, 'message' => sprintf( __( '%s accepted the key.', 'autopotamus' ), $this->name() ) );
		}
		if ( in_array( $code, array( 400, 401, 403 ), true ) ) {
			/* translators: %s: provider name. */
			return array( 'ok' => false, 'rejected' => true, 'message' => sprintf( __( '%s did not accept the key.', 'autopotamus' ), $this->name() ) );
		}
		/* translators: 1: provider name, 2: HTTP status number. */
		return array( 'ok' => false, 'message' => sprintf( __( '%1$s answered with HTTP %2$d, so the key could not be checked.', 'autopotamus' ), $this->name(), $code ) );
	}
}
