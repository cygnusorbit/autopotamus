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
	 * One provider, or null.
	 *
	 * @param string $id Provider id.
	 */
	public static function get( string $id ): ?Provider {
		$all = self::all();
		return $all[ $id ] ?? null;
	}
}
