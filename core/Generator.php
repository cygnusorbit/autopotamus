<?php
/**
 * One path for AI text calls: default provider, key, model, prices and the monthly budget are checked here, then the provider is called once.
 * Used by abilities that need AI text (generate_text, keyword_suggest, later the AI Writer). Returns text plus the log fields for the Activity Log.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

use Autopotamus\Core\Admin\ConnectionsPage;
use Autopotamus\Core\Providers\Registry;

defined( 'ABSPATH' ) || exit;

final class Generator {

	/**
	 * Send one prompt to the default provider.
	 *
	 * @param string $prompt     Prompt text.
	 * @param int    $max_tokens Most tokens the reply may use.
	 * @return array{text:string,summary:string,log:array<string,mixed>}|\WP_Error
	 */
	public static function complete( string $prompt, int $max_tokens ) {
		$id       = (string) Settings::get( 'default_provider' );
		$provider = '' !== $id ? Registry::get( $id ) : null;
		if ( ! $provider ) {
			return new \WP_Error( 'autopotamus_provider', __( 'Choose a default provider on the Connections screen first.', 'autopotamus' ) );
		}
		$key = Secrets::get( ConnectionsPage::secret_id( $id ) );
		if ( null === $key ) {
			return new \WP_Error( 'autopotamus_key', __( 'The default provider has no readable key. Save it again on the Connections screen.', 'autopotamus' ) );
		}
		$cfg = Settings::provider_cfg( $id );
		if ( '' === $cfg['model'] || '' === $cfg['price_in'] || '' === $cfg['price_out'] ) {
			return new \WP_Error( 'autopotamus_cfg', __( 'Enter the model name and both prices for the default provider on the Connections screen first.', 'autopotamus' ) );
		}
		$cap = Budget::cap_micro();
		if ( $cap < 1 ) {
			return new \WP_Error( 'autopotamus_budget', __( 'Set a monthly budget on the Connections screen first. AI does not run without one.', 'autopotamus' ) );
		}
		if ( Budget::spent_micro() >= $cap ) {
			return new \WP_Error( 'autopotamus_budget', __( 'The monthly budget is used up. Raise it on the Connections screen to continue.', 'autopotamus' ) );
		}
		$reply = $provider->generate( $key, $cfg['model'], $prompt, $max_tokens );
		if ( ! $reply['ok'] ) {
			return new \WP_Error( 'autopotamus_provider', $reply['message'] );
		}
		return array(
			'text'    => $reply['text'],
			/* translators: 1: provider name, 2: model name. */
			'summary' => sprintf( __( 'Generated text with %1$s, model %2$s.', 'autopotamus' ), $provider->name(), $cfg['model'] ),
			'log'     => array(
				'provider'   => $id,
				'tokens_in'  => $reply['tokens_in'],
				'tokens_out' => $reply['tokens_out'],
				'cost_micro' => Budget::cost_micro( $reply['tokens_in'], $reply['tokens_out'], $cfg ),
			),
		);
	}
}
