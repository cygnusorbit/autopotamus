<?php
/**
 * Dashboard data helpers. Small pure functions (testable) plus one snapshot that reads existing tables. No external or AI call.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Dashboard {

	public const DAYS   = 14;
	public const RANGES = array( 7, 30, 90 );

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
	 * @param int   $scale_max Value that fills the full height; null uses the largest value.
	 * @return array<int,array{x:int,y:int,w:int,h:int}>
	 */
	public static function bars( array $values, int $width, int $height, int $gap = 4, ?int $scale_max = null ): array {
		$values = array_values( $values );
		$count  = count( $values );
		if ( $count < 1 ) {
			return array();
		}
		$max = null !== $scale_max ? max( $scale_max, max( $values ) ) : max( $values );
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
	 * Round axis values for a chart: 0 and steps of 1, 2 or 5 times a power of ten, up to the first one that covers $max.
	 *
	 * @param int $max       Largest value.
	 * @param int $intervals Wanted number of steps (the real number can differ).
	 * @return int[] Ascending, starts at 0.
	 */
	public static function ticks( int $max, int $intervals = 3 ): array {
		if ( $max < 1 ) {
			return array( 0 );
		}
		$raw  = (int) ceil( $max / max( 1, $intervals ) );
		$mag  = 10 ** (int) floor( log10( $raw ) );
		$norm = $raw / $mag;
		$step = (int) ( ( $norm <= 1 ? 1 : ( $norm <= 2 ? 2 : ( $norm <= 5 ? 5 : 10 ) ) ) * $mag );
		$out  = array( 0 );
		$tick = 0;
		while ( $tick < $max ) {
			$tick += $step;
			$out[] = $tick;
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
	public static function snapshot( int $days = self::DAYS ): array {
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
			'days'       => self::fill_days( Runs::daily( $days, $now ), $days, $now ),
			'recent'     => Runs::page( 1, 5 ),
			'social_failed' => (int) ( Social::counts()['failed'] ?? 0 ),
			'mail_errors'   => self::recent_mail_errors( 7 ),
		);
	}

	/**
	 * The period chosen with the 7, 30 or 90 day switch (read-only query value; 30 when missing or unknown).
	 */
	public static function range(): int {
		$days = isset( $_GET['range'] ) ? absint( wp_unslash( $_GET['range'] ) ) : 30; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice of period.
		return in_array( $days, self::RANGES, true ) ? $days : 30;
	}

	/**
	 * Email problems logged in the last N days (the log keeps the latest 50).
	 *
	 * @param int $days Period.
	 */
	public static function recent_mail_errors( int $days ): int {
		$since = Leads::since( $days );
		$count = 0;
		foreach ( Mailer::errors() as $error ) {
			if ( is_array( $error ) && (string) ( $error['at'] ?? '' ) >= $since ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Published posts in the last N days.
	 *
	 * @param int $days Period.
	 */
	public static function published_posts( int $days ): int {
		$query = new \WP_Query(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'date_query'     => array(
					array(
						'column'    => 'post_date_gmt',
						'after'     => gmdate( 'Y-m-d H:i:s', time() - max( 1, $days ) * DAY_IN_SECONDS ),
						'inclusive' => true,
					),
				),
			)
		);
		return (int) $query->found_posts;
	}

	/**
	 * Space between chart bars so a long period still fits the plot.
	 *
	 * @param int $count Number of bars.
	 */
	public static function chart_gap( int $count ): int {
		return $count > 45 ? 1 : ( $count > 20 ? 3 : 6 );
	}

	/**
	 * Print a date label under every Nth bar.
	 *
	 * @param int $count Number of bars.
	 */
	public static function label_step( int $count ): int {
		return $count > 45 ? 15 : ( $count > 20 ? 5 : 2 );
	}
}
