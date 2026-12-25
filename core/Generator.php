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
	 * Modules that call AI, with the actions that belong to each (used for the provider choice and the per-module cap).
	 *
	 * @return array<string,array{title:string,abilities:string[]}>
	 */
	public static function modules(): array {
		$all = array(
			'content' => array(
				'title'     => __( 'Content Generation', 'autopotamus' ),
				'abilities' => array( 'generate_article', 'refresh_propose', 'fetch_image' ),
			),
			'seo'     => array(
				'title'     => __( 'SEO Manager', 'autopotamus' ),
				'abilities' => array( 'keyword_suggest' ),
			),
		);
		$custom = apply_filters( 'autopotamus_ai_modules', $all );
		return is_array( $custom ) ? $custom : $all;
	}

	/**
	 * Can this provider be used right now: it exists, its key can be read, and its model and both prices are set.
	 *
	 * @param string $id Provider id.
	 */
	public static function usable( string $id ): bool {
		if ( '' === $id || ! Registry::get( $id ) || null === Secrets::get( ConnectionsPage::secret_id( $id ) ) ) {
			return false;
		}
		$cfg = Settings::provider_cfg( $id );
		return '' !== $cfg['model'] && '' !== $cfg['price_in'] && '' !== $cfg['price_out'];
	}

	/**
	 * The provider a module uses: the one chosen for it when that one is usable, otherwise the default provider.
	 *
	 * @param string $module Module id, or an empty string for the default.
	 */
	public static function provider_for( string $module ): string {
		$map  = Settings::get( 'module_provider' );
		$pick = is_array( $map ) && '' !== $module && isset( $map[ $module ] ) ? (string) $map[ $module ] : '';
		return ( '' !== $pick && self::usable( $pick ) ) ? $pick : (string) Settings::get( 'default_provider' );
	}

	/**
	 * Providers to try for a module, in order: its own pick, the default, then every other usable one. Only the first is used unless the owner switched fallback on.
	 *
	 * @param string $module Module id, or an empty string.
	 * @return string[]
	 */
	public static function chain( string $module ): array {
		$first = self::provider_for( $module );
		$out   = '' !== $first ? array( $first ) : array();
		if ( ! Settings::get( 'provider_fallback' ) ) {
			return $out;
		}
		$default = (string) Settings::get( 'default_provider' );
		foreach ( array_merge( array( $default ), array_keys( Registry::all() ) ) as $id ) {
			if ( '' !== $id && ! in_array( $id, $out, true ) && self::usable( $id ) ) {
				$out[] = $id;
			}
		}
		return $out;
	}

	/**
	 * Budget checks shared by every AI call: an overall monthly budget must be set and not used up, and the module's own cap must not be reached.
	 *
	 * @param string $module Module id (see modules()), or an empty string.
	 * @return \WP_Error|null Error, or null when the call may go ahead.
	 */
	public static function check_budget( string $module ): ?\WP_Error {
		$cap = Budget::cap_micro();
		if ( $cap < 1 ) {
			return new \WP_Error( 'autopotamus_budget', __( 'Set a monthly budget on the Agents screen first. AI does not run without one.', 'autopotamus' ) );
		}
		if ( Budget::spent_micro() >= $cap ) {
			return new \WP_Error( 'autopotamus_budget', __( 'The monthly budget is used up. Raise it on the Agents screen to continue.', 'autopotamus' ) );
		}
		$module_cap = '' !== $module ? Budget::module_cap_micro( $module ) : 0;
		if ( $module_cap > 0 && Budget::module_spent_micro( $module ) >= $module_cap ) {
			return new \WP_Error( 'autopotamus_budget', __( 'This module has used its monthly cap. Raise it on the Budget and Limits screen in AI Settings to continue.', 'autopotamus' ) );
		}
		return null;
	}

	/** Smallest reply limit sent to a provider: some models spend reply tokens on reasoning before any text. A limit, not a charge. */
	public const MIN_REPLY_TOKENS = 2000;

	/**
	 * The reply limit to send for a task that asked for $max_tokens. Filter autopotamus_min_reply_tokens.
	 *
	 * @param int $max_tokens Limit the task asked for.
	 */
	public static function reply_room( int $max_tokens ): int {
		return max( $max_tokens, (int) apply_filters( 'autopotamus_min_reply_tokens', self::MIN_REPLY_TOKENS ) );
	}

	/**
	 * Send one prompt to the provider for a module (the default provider when no module is given or the chosen one cannot be used).
	 *
	 * @param string $prompt     Prompt text.
	 * @param int    $max_tokens Most tokens the reply may use.
	 * @param string $module     Module id (see modules()), or an empty string.
	 * @return array{text:string,summary:string,log:array<string,mixed>}|\WP_Error
	 */
	public static function complete( string $prompt, int $max_tokens, string $module = '' ) {
		$max_tokens = self::reply_room( $max_tokens );
		$id       = self::provider_for( $module );
		$provider = '' !== $id ? Registry::get( $id ) : null;
		if ( ! $provider ) {
			return new \WP_Error( 'autopotamus_provider', __( 'Choose a default provider on the Agents screen first.', 'autopotamus' ) );
		}
		$key = Secrets::get( ConnectionsPage::secret_id( $id ) );
		if ( null === $key ) {
			return new \WP_Error( 'autopotamus_key', __( 'The default provider has no readable key. Save it again on the Agents screen.', 'autopotamus' ) );
		}
		$cfg = Settings::provider_cfg( $id );
		if ( '' === $cfg['model'] || '' === $cfg['price_in'] || '' === $cfg['price_out'] ) {
			return new \WP_Error( 'autopotamus_cfg', __( 'The default provider uses a model with no known price. Enter both prices under Advanced on the Agents screen.', 'autopotamus' ) );
		}
		$guard = self::check_budget( $module );
		if ( $guard ) {
			return $guard;
		}
		$reply  = $provider->generate( $key, $cfg['model'], $prompt, $max_tokens );
		$failed = array();
		if ( ! $reply['ok'] ) {
			$failed[] = $provider->name();
			$last     = $reply['message'];
			foreach ( array_slice( self::chain( $module ), 1 ) as $next_id ) {
				$next = Registry::get( $next_id );
				$nkey = Secrets::get( ConnectionsPage::secret_id( $next_id ) );
				if ( ! $next || null === $nkey ) {
					continue;
				}
				$ncfg  = Settings::provider_cfg( $next_id );
				$reply = $next->generate( $nkey, $ncfg['model'], $prompt, $max_tokens );
				if ( $reply['ok'] ) {
					$id       = $next_id;
					$provider = $next;
					$cfg      = $ncfg;
					break;
				}
				$failed[] = $next->name();
				$last     = $reply['message'];
			}
			if ( ! $reply['ok'] ) {
				return new \WP_Error( 'autopotamus_provider', $last );
			}
		}
		return array(
			'text'    => $reply['text'],
			/* translators: 1: provider name, 2: model name. */
			'summary' => sprintf( __( 'Generated text with %1$s, model %2$s.', 'autopotamus' ), $provider->name(), $cfg['model'] ) . ( $failed ? ' ' . sprintf( /* translators: %s: provider names that failed. */ __( 'Tried first and failed: %s.', 'autopotamus' ), implode( ', ', $failed ) ) : '' ),
			'log'     => array(
				'provider'   => $id,
				'tokens_in'  => $reply['tokens_in'],
				'tokens_out' => $reply['tokens_out'],
				'cost_micro' => Budget::cost_micro( $reply['tokens_in'], $reply['tokens_out'], $cfg ),
			),
		);
	}
}
