<?php
/**
 * Monetization Engine: inside a group, adverts that earn more per view get a bigger share. Expected value per view = smoothed click rate x the owner's own
 * value of one click for that kind of advert (entered by hand; nothing is read from a network). Off until switched on. It only changes weights: no advert is
 * hidden or redirected, every advert keeps at least a quarter of its normal share, and an advert with too few views stays at its normal share while it learns.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Engine {

	public const OPTION    = 'autopotamus_engine_values';
	public const CACHE     = 'autopotamus_eng_stats';
	public const MIN_VIEWS = 50;
	public const FLOOR     = 0.25;
	public const CEIL      = 4.0;
	public const DAYS      = 30;
	public const MAX_VALUE = 100000;

	/**
	 * Is the engine on? It needs counting, because it learns from the counts.
	 */
	public static function enabled(): bool {
		return (bool) Settings::get( 'rev_engine_on' ) && AdvertStats::enabled();
	}

	/**
	 * The kinds of advert you can put a value on: each network, and your own offers.
	 *
	 * @return array<string,string>
	 */
	public static function keys(): array {
		$out = array();
		foreach ( Networks::catalog() as $id => $net ) {
			$out[ (string) $id ] = (string) $net['name'];
		}
		$out['own'] = __( 'Own offers and lead magnets', 'autopotamus' );
		return $out;
	}

	/**
	 * Stored values of one click, only for known kinds.
	 *
	 * @return array<string,float>
	 */
	public static function values(): array {
		$raw = get_option( self::OPTION, array() );
		$out = array();
		if ( ! is_array( $raw ) ) {
			return $out;
		}
		foreach ( array_keys( self::keys() ) as $key ) {
			if ( isset( $raw[ $key ] ) && is_numeric( $raw[ $key ] ) ) {
				$out[ $key ] = max( 0.0, min( (float) self::MAX_VALUE, (float) $raw[ $key ] ) );
			}
		}
		return $out;
	}

	/**
	 * Save the values. An empty value is not stored, so that kind counts as 1.
	 *
	 * @param array<string,mixed> $in Kind => value text.
	 */
	public static function save_values( array $in ): void {
		$clean = array();
		foreach ( array_keys( self::keys() ) as $key ) {
			if ( isset( $in[ $key ] ) && is_scalar( $in[ $key ] ) && is_numeric( trim( (string) $in[ $key ] ) ) ) {
				$clean[ $key ] = round( max( 0.0, min( (float) self::MAX_VALUE, (float) trim( (string) $in[ $key ] ) ) ), 4 );
			}
		}
		update_option( self::OPTION, $clean, false );
	}

	/**
	 * Which value the offer uses: its network, or "own".
	 *
	 * @param array $offer Offer row.
	 */
	public static function key_for( array $offer ): string {
		return 'affiliate' === $offer['kind'] ? (string) $offer['network'] : 'own';
	}

	/**
	 * Views and clicks per advert over the last DAYS days, from all slots. Kept for an hour so a page view costs no extra query.
	 *
	 * @param bool $fresh Read the table now and refresh the kept copy (the screen does this; public pages do not).
	 * @return array<int,array{views:int,clicks:int}>
	 */
	public static function stats( bool $fresh = false ): array {
		$cached = $fresh ? false : get_transient( self::CACHE );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$out = array();
		foreach ( AdvertStats::by_offer( self::DAYS ) as $row ) {
			$out[ (int) $row['offer_id'] ] = array(
				'views'  => (int) $row['views'],
				'clicks' => (int) $row['clicks'],
			);
		}
		set_transient( self::CACHE, $out, HOUR_IN_SECONDS );
		return $out;
	}

	/**
	 * Pure scoring. Each row: views, clicks, value. Expected value per view = (clicks + 1) / (views + 20) x value. An advert with fewer than
	 * MIN_VIEWS views keeps factor 1. The others get their value divided by the average, kept between FLOOR and CEIL. At least two adverts need data.
	 *
	 * @param array<int,array{views:int,clicks:int,value:float}> $rows Adverts by id.
	 * @return array<int,array{ev:float,learning:bool,factor:float}>
	 */
	public static function score( array $rows ): array {
		$out = array();
		$evs = array();
		foreach ( $rows as $id => $row ) {
			$ev       = ( ( (int) $row['clicks'] + 1 ) / ( (int) $row['views'] + 20 ) ) * (float) $row['value'];
			$learning = (int) $row['views'] < self::MIN_VIEWS;
			$out[ $id ] = array(
				'ev'       => $ev,
				'learning' => $learning,
				'factor'   => 1.0,
			);
			if ( ! $learning ) {
				$evs[ $id ] = $ev;
			}
		}
		if ( count( $evs ) >= 2 ) {
			$avg = array_sum( $evs ) / count( $evs );
			if ( $avg > 0 ) {
				foreach ( $evs as $id => $ev ) {
					$out[ $id ]['factor'] = max( self::FLOOR, min( self::CEIL, $ev / $avg ) );
				}
			}
		}
		return $out;
	}

	/**
	 * Scores for a set of offers.
	 *
	 * @param array<int,array> $offers Offer rows by id.
	 * @param bool             $fresh  Use counts read now, not the kept copy.
	 * @return array<int,array{views:int,clicks:int,value:float,ev:float,learning:bool,factor:float}>
	 */
	public static function factors( array $offers, bool $fresh = false ): array {
		$values = self::values();
		$stats  = self::stats( $fresh );
		$rows   = array();
		foreach ( $offers as $id => $offer ) {
			$rows[ (int) $id ] = array(
				'views'  => (int) ( $stats[ (int) $id ]['views'] ?? 0 ),
				'clicks' => (int) ( $stats[ (int) $id ]['clicks'] ?? 0 ),
				'value'  => (float) ( $values[ self::key_for( $offer ) ] ?? 1.0 ),
			);
		}
		$scored = self::score( $rows );
		foreach ( $scored as $id => $s ) {
			$rows[ $id ] = array_merge( $rows[ $id ], $s );
		}
		return $rows;
	}

	/**
	 * Change the weights of one group's adverts. Returns them unchanged while the engine is off or there is nothing to compare.
	 *
	 * @param array<int,int>   $weights Offer id => weight.
	 * @param array<int,array> $offers  Offer rows by id.
	 * @return array<int,int>
	 */
	public static function adjust( array $weights, array $offers ): array {
		if ( count( $weights ) < 2 || ! self::enabled() ) {
			return $weights;
		}
		$factors = self::factors( array_intersect_key( $offers, $weights ) );
		foreach ( $weights as $id => $weight ) {
			$weights[ $id ] = max( 1, (int) round( $weight * ( $factors[ $id ]['factor'] ?? 1.0 ) ) );
		}
		return $weights;
	}
}
