<?php
/**
 * Content Calendar: a publish date planned for a keyword. Stored in one option (keyword id => date). The state of each plan comes from the site's own posts.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class ContentCalendar {

	public const OPTION = 'autopotamus_calendar';
	public const MAX    = 200;

	/**
	 * Is this a real calendar date in the form YYYY-MM-DD?
	 *
	 * @param string $date Date text.
	 */
	public static function valid_date( string $date ): bool {
		return 1 === preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	/**
	 * Stored plans, checked: keyword id => date, sorted by date, then id.
	 *
	 * @return array<int,string>
	 */
	public static function plans(): array {
		$stored = get_option( self::OPTION, array() );
		$plans  = array();
		foreach ( is_array( $stored ) ? $stored : array() as $id => $date ) {
			if ( (int) $id > 0 && is_string( $date ) && self::valid_date( $date ) ) {
				$plans[ (int) $id ] = $date;
			}
		}
		uksort( $plans, static function ( int $a, int $b ) use ( $plans ): int {
			return array( $plans[ $a ], $a ) <=> array( $plans[ $b ], $b );
		} );
		return $plans;
	}

	/**
	 * Plan or move a keyword.
	 *
	 * @param int    $keyword_id Active keyword id.
	 * @param string $date       YYYY-MM-DD.
	 * @return true|\WP_Error
	 */
	public static function plan( int $keyword_id, string $date ) {
		$kw = Keywords::get( $keyword_id );
		if ( ! $kw || 'active' !== $kw['status'] ) {
			return new \WP_Error( 'autopotamus_calendar', __( 'Choose an active keyword.', 'autopotamus' ) );
		}
		if ( ! self::valid_date( $date ) ) {
			return new \WP_Error( 'autopotamus_calendar', __( 'Choose a date.', 'autopotamus' ) );
		}
		$plans = self::plans();
		if ( ! isset( $plans[ $keyword_id ] ) && count( $plans ) >= self::MAX ) {
			/* translators: %d: most plans. */
			return new \WP_Error( 'autopotamus_calendar', sprintf( __( 'You can keep up to %d plans. Remove one first.', 'autopotamus' ), self::MAX ) );
		}
		$plans[ $keyword_id ] = $date;
		update_option( self::OPTION, $plans, false );
		return true;
	}

	/**
	 * Remove a plan.
	 *
	 * @param int $keyword_id Keyword id.
	 */
	public static function remove( int $keyword_id ): bool {
		$plans = self::plans();
		if ( ! isset( $plans[ $keyword_id ] ) ) {
			return false;
		}
		unset( $plans[ $keyword_id ] );
		update_option( self::OPTION, $plans, false );
		return true;
	}

	/**
	 * State of a plan from the covering post and today's date: idea, draft, published or overdue.
	 *
	 * @param string     $date  Planned date.
	 * @param array|null $cover Covering post from TopicMap::cover(), or null.
	 * @param string     $today Today's date, YYYY-MM-DD.
	 */
	public static function state( string $date, ?array $cover, string $today ): string {
		if ( $cover ) {
			return in_array( $cover['status'], array( 'publish', 'private' ), true ) ? 'published' : 'draft';
		}
		return $date < $today ? 'overdue' : 'idea';
	}
}
