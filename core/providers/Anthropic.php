<?php
/**
 * Anthropic provider.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Providers;

defined( 'ABSPATH' ) || exit;

final class Anthropic extends Base {

	/**
	 * {@inheritdoc}
	 */
	public function id(): string {
		return 'anthropic';
	}

	/**
	 * {@inheritdoc}
	 */
	public function name(): string {
		return 'Anthropic';
	}

	/**
	 * {@inheritdoc}
	 */
	protected function url(): string {
		return 'https://api.anthropic.com/v1/models';
	}

	/**
	 * {@inheritdoc}
	 *
	 * @param string $key API key.
	 */
	protected function headers( string $key ): array {
		return array(
			'x-api-key'         => $key,
			'anthropic-version' => '2023-06-01',
		);
	}

	/**
	 * {@inheritdoc}
	 *
	 * @param string $model Model name.
	 */
	protected function generate_url( string $model ): string {
		unset( $model );
		return 'https://api.anthropic.com/v1/messages';
	}

	/**
	 * {@inheritdoc}
	 *
	 * @param string $model      Model name.
	 * @param string $prompt     Prompt.
	 * @param int    $max_tokens Reply length limit.
	 */
	protected function generate_body( string $model, string $prompt, int $max_tokens ): array {
		return array(
			'model'      => $model,
			'max_tokens' => $max_tokens,
			'messages'   => array( array( 'role' => 'user', 'content' => $prompt ) ),
		);
	}

	/**
	 * {@inheritdoc}
	 *
	 * @param array $json Decoded reply.
	 */
	protected function parse( array $json ): array {
		$text = '';
		foreach ( is_array( $json['content'] ?? null ) ? $json['content'] : array() as $block ) {
			if ( is_array( $block ) && 'text' === ( $block['type'] ?? '' ) && is_string( $block['text'] ?? null ) ) {
				$text .= $block['text'];
			}
		}
		return array(
			'text'       => $text,
			'tokens_in'  => absint( $json['usage']['input_tokens'] ?? 0 ),
			'tokens_out' => absint( $json['usage']['output_tokens'] ?? 0 ),
		);
	}
}
