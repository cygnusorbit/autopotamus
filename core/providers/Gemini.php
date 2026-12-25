<?php
/**
 * Google Gemini provider.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Providers;

defined( 'ABSPATH' ) || exit;

final class Gemini extends Base {

	/**
	 * {@inheritdoc}
	 */
	public function id(): string {
		return 'gemini';
	}

	/**
	 * {@inheritdoc}
	 */
	public function name(): string {
		return 'Google Gemini';
	}

	/**
	 * {@inheritdoc}
	 */
	protected function url(): string {
		return 'https://generativelanguage.googleapis.com/v1beta/models';
	}

	/**
	 * {@inheritdoc}
	 *
	 * @param string $key API key.
	 */
	protected function headers( string $key ): array {
		return array(
			'x-goog-api-key' => $key,
		);
	}

	/**
	 * {@inheritdoc}
	 *
	 * @param string $model Model name.
	 */
	protected function generate_url( string $model ): string {
		return 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $model ) . ':generateContent';
	}

	/**
	 * {@inheritdoc}
	 *
	 * @param string $model      Model name.
	 * @param string $prompt     Prompt.
	 * @param int    $max_tokens Reply length limit.
	 */
	protected function generate_body( string $model, string $prompt, int $max_tokens ): array {
		unset( $model );
		return array(
			'contents'         => array( array( 'parts' => array( array( 'text' => $prompt ) ) ) ),
			'generationConfig' => array( 'maxOutputTokens' => $max_tokens ),
		);
	}

	/**
	 * {@inheritdoc}
	 *
	 * @param array $json Decoded reply.
	 */
	protected function parse( array $json ): array {
		$text = '';
		foreach ( is_array( $json['candidates'][0]['content']['parts'] ?? null ) ? $json['candidates'][0]['content']['parts'] : array() as $part ) {
			if ( is_array( $part ) && is_string( $part['text'] ?? null ) ) {
				$text .= $part['text'];
			}
		}
		return array(
			'text'       => $text,
			'tokens_in'  => absint( $json['usageMetadata']['promptTokenCount'] ?? 0 ),
			'tokens_out' => absint( $json['usageMetadata']['candidatesTokenCount'] ?? 0 ) + absint( $json['usageMetadata']['thoughtsTokenCount'] ?? 0 ),
		);
	}
}
