<?php
/**
 * Provider registry. Add-ons add providers with the autopotamus_providers filter (objects implementing Provider).
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Providers;

defined( 'ABSPATH' ) || exit;

final class Registry {

	/**
	 * All providers keyed by id.
	 *
	 * @return array<string,Provider>
	 */
	public static function all(): array {
		$list = apply_filters( 'autopotamus_providers', array( new OpenAI(), new Anthropic(), new Gemini() ) );
		$out  = array();
		foreach ( is_array( $list ) ? $list : array() as $provider ) {
			if ( $provider instanceof Provider && preg_match( '/^[a-z][a-z0-9_]{1,30}$/', $provider->id() ) ) {
				$out[ $provider->id() ] = $provider;
			}
		}
		return $out;
	}

	/**
	 * Address of the provider's own page where you create an API key. Shown as a link; nothing is requested from it by this plugin.
	 *
	 * @param string $id Provider id.
	 */
	public static function key_url( string $id ): string {
		$urls   = array(
			'openai'    => 'https://platform.openai.com/api-keys',
			'anthropic' => 'https://console.anthropic.com/settings/keys',
			'gemini'    => 'https://aistudio.google.com/app/apikey',
		);
		$custom = apply_filters( 'autopotamus_provider_key_urls', $urls );
		$url    = is_array( $custom ) && isset( $custom[ $id ] ) ? (string) $custom[ $id ] : '';
		return 0 === strpos( $url, 'https://' ) ? $url : '';
	}

	/**
	 * One provider, or null.
	 *
	 * @param string $id Provider id.
	 */
	public static function get( string $id ): ?Provider {
		$all = self::all();
		return $all[ $id ] ?? null;
	}
}
