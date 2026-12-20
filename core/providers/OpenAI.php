<?php
/**
 * OpenAI provider.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Providers;

defined( 'ABSPATH' ) || exit;

final class OpenAI extends Base {

	/**
	 * {@inheritdoc}
	 */
	public function id(): string {
		return 'openai';
	}

	/**
	 * {@inheritdoc}
	 */
	public function name(): string {
		return 'OpenAI';
	}

	/**
	 * {@inheritdoc}
	 */
	protected function url(): string {
		return 'https://api.openai.com/v1/models';
	}

	/**
	 * {@inheritdoc}
	 *
	 * @param string $key API key.
	 */
	protected function headers( string $key ): array {
		return array(
			'Authorization' => 'Bearer ' . $key,
		);
	}

	/**
	 * {@inheritdoc}
	 *
	 * @param string $model Model name.
	 */
	protected function generate_url( string $model ): string {
		unset( $model );
		return 'https://api.openai.com/v1/chat/completions';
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
			'model'                 => $model,
			'max_completion_tokens' => $max_tokens,
			'messages'              => array( array( 'role' => 'user', 'content' => $prompt ) ),
		);
	}

	/**
	 * {@inheritdoc}
	 *
	 * @param array $json Decoded reply.
	 */
	protected function parse( array $json ): array {
		$text = $json['choices'][0]['message']['content'] ?? '';
		return array(
			'text'       => is_string( $text ) ? $text : '',
			'tokens_in'  => absint( $json['usage']['prompt_tokens'] ?? 0 ),
			'tokens_out' => absint( $json['usage']['completion_tokens'] ?? 0 ),
		);
	}
}
