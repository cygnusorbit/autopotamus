<?php
/**
 * Monthly budget: the cap the owner sets, the cost recorded so far this month, and the cost of one call.
 * Money is kept as integer micro-dollars (millionths of one US dollar). A price of 1 USD per 1M tokens equals 1 micro-dollar per token.
 * A call is checked against the cap before it starts, so one call can finish a little over the cap.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Budget {

	/**
	 * The monthly cap in micro-dollars (0 when none is set, which means AI does not run).
	 */
	public static function cap_micro(): int {
		$value = Settings::get( 'monthly_budget' );
		return is_numeric( $value ) && (float) $value > 0 ? (int) round( (float) $value * 1000000 ) : 0;
	}

	/**
	 * Cost recorded since the start of this month (UTC).
	 */
	public static function spent_micro(): int {
		return Runs::cost_since( gmdate( 'Y-m-01 00:00:00' ) );
	}

	/**
	 * A module's monthly cap in micro-dollars (0 when none is set).
	 *
	 * @param string $module Module id (see Generator::modules()).
	 */
	public static function module_cap_micro( string $module ): int {
		$caps  = Settings::get( 'module_budget' );
		$value = is_array( $caps ) && isset( $caps[ $module ] ) ? $caps[ $module ] : '';
		return is_numeric( $value ) && (float) $value > 0 ? (int) round( (float) $value * 1000000 ) : 0;
	}

	/**
	 * Cost recorded for a module since the start of this month (UTC), from the actions that belong to it.
	 *
	 * @param string $module Module id.
	 */
	public static function module_spent_micro( string $module ): int {
		$modules = Generator::modules();
		$total   = 0;
		foreach ( (array) ( $modules[ $module ]['abilities'] ?? array() ) as $ability ) {
			$total += Runs::cost_since_ability( gmdate( 'Y-m-01 00:00:00' ), (string) $ability );
		}
		return $total;
	}

	/**
	 * Cost of one call from token counts and the owner's prices.
	 *
	 * @param int   $tokens_in  Input tokens.
	 * @param int   $tokens_out Output tokens.
	 * @param array $cfg        Provider settings with price_in and price_out (USD per 1M tokens).
	 */
	public static function cost_micro( int $tokens_in, int $tokens_out, array $cfg ): int {
		return (int) ceil( $tokens_in * (float) $cfg['price_in'] + $tokens_out * (float) $cfg['price_out'] );
	}

	/**
	 * Micro-dollars as dollars for display.
	 *
	 * @param int $micro Micro-dollars.
	 */
	public static function format( int $micro ): string {
		return number_format_i18n( $micro / 1000000, 4 );
	}
}
