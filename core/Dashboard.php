<?php
/**
 * Dashboard data helpers. Small pure functions (testable) plus one snapshot that reads existing tables. No external or AI call.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Dashboard {

	public const DAYS = 14;

	/**
	 * One entry per day for the last $days days (today last), zeros for days without rows.
	 *
	 * @param array $rows Map of Y-m-d to array( calls, cost_micro ).
	 * @param int   $days Number of days.
	 * @param int   $now  Unix time.
	 * @return array<int,array{date:string,calls:int,cost_micro:int}>
	 */
	public static function fill_days( array $rows, int $days, int $now ): array {
		$out = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$date  = gmdate( 'Y-m-d', $now - $i * DAY_IN_SECONDS );
			$row   = isset( $rows[ $date ] ) && is_array( $rows[ $date ] ) ? $rows[ $date ] : array();
			$out[] = array(
				'date'       => $date,
				'calls'      => (int) ( $row['calls'] ?? 0 ),
				'cost_micro' => (int) ( $row['cost_micro'] ?? 0 ),
			);
		}
		return $out;
	}

	/**
	 * Bar rectangles for a chart, scaled so the largest value fills the height. A value above zero is always at least 2 high.
	 *
	 * @param int[] $values Values.
	 * @param int   $width  Chart width.
	 * @param int   $height Chart height.
	 * @param int   $gap    Space between bars.
	 * @return array<int,array{x:int,y:int,w:int,h:int}>
	 */
	public static function bars( array $values, int $width, int $height, int $gap = 4 ): array {
		$values = array_values( $values );
		$count  = count( $values );
		if ( $count < 1 ) {
			return array();
		}
		$max = max( $values );
		$bw  = max( 1, (int) floor( ( $width - $gap * ( $count - 1 ) ) / $count ) );
		$out = array();
		foreach ( $values as $i => $value ) {
			$h = $max > 0 ? (int) round( $value / $max * $height ) : 0;
			if ( $value > 0 && $h < 2 ) {
				$h = 2;
			}
			$out[] = array(
				'x' => $i * ( $bw + $gap ),
				'y' => $height - $h,
				'w' => $bw,
				'h' => $h,
			);
		}
		return $out;
	}

	/**
	 * Whole percent of a whole, or null when there is no whole (no budget set).
	 *
	 * @param int $part  Part.
	 * @param int $whole Whole.
	 */
	public static function percent( int $part, int $whole ): ?int {
		return $whole > 0 ? (int) round( $part / $whole * 100 ) : null;
	}

	/**
	 * Everything the Dashboard shows, read from the existing tables.
	 *
	 * @return array<string,mixed>
	 */
	public static function snapshot(): array {
		$now    = time();
		$counts = Drafts::counts( Drafts::all() );
		$cap    = Budget::cap_micro();
		$spent  = Budget::spent_micro();
		return array(
			'requests'   => Approvals::total( 'pending' ),
			'refreshes'  => Refresh::waiting(),
			'review'     => (int) $counts['review'],
			'edited'     => (int) $counts['edited'],
			'approved'   => (int) $counts['approved'],
			'drafts'     => (int) array_sum( $counts ) - (int) $counts['rejected'],
			'cap_micro'  => $cap,
			'spent'      => $spent,
			'percent'    => self::percent( $spent, $cap ),
			'ai_calls'   => Runs::count_ai_since( gmdate( 'Y-m-01 00:00:00' ) ),
			'days'       => self::fill_days( Runs::daily( self::DAYS, $now ), self::DAYS, $now ),
			'recent'     => Runs::page( 1, 5 ),
		);
	}
}
