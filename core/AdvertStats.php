<?php
/**
 * Advert counts: daily totals of views and clicks per slot and advert. Off until the owner switches it on in Revenue Settings.
 * Stores a day, a slot, an advert and two numbers. No cookie, no IP address, no user id. The only caller is the page's own small script.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class AdvertStats {

	public const MAX_EVENTS = 10;
	public const PER_MINUTE = 600;
	public const KEEP_DAYS  = 90;

	/**
	 * Is counting switched on?
	 */
	public static function enabled(): bool {
		return (bool) Settings::get( 'rev_track_on' ) && (bool) Settings::get( 'rev_adverts_on' );
	}

	/**
	 * Register the public route. It only adds to counters of existing slots and adverts.
	 */
	public static function routes(): void {
		register_rest_route(
			'autopotamus/v1',
			'/track',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'handle' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Count the events of one request.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function handle( \WP_REST_Request $request ): \WP_REST_Response {
		$done = new \WP_REST_Response( null, 204 );
		if ( ! self::enabled() ) {
			return $done;
		}
		$minute = (int) get_transient( 'autopotamus_trk_min' );
		if ( $minute >= self::PER_MINUTE ) {
			return $done;
		}
		$body   = $request->get_json_params();
		$events = is_array( $body ) && isset( $body['e'] ) && is_array( $body['e'] ) ? array_slice( $body['e'], 0, self::MAX_EVENTS ) : array();
		$slots  = Adverts::slots();
		$sum    = array();
		foreach ( $events as $event ) {
			if ( ! is_array( $event ) ) {
				continue;
			}
			$slot  = isset( $event['s'] ) && is_string( $event['s'] ) ? sanitize_key( $event['s'] ) : '';
			$offer = isset( $event['o'] ) ? absint( $event['o'] ) : 0;
			$kind  = isset( $event['t'] ) && is_string( $event['t'] ) ? $event['t'] : '';
			$base = $slot;
			if ( 1 === preg_match( '/^(.+)_([ab])$/', $slot, $part ) ) {
				$base = Placement::running( $part[1] ) ? $part[1] : '';
			}
			if ( '' === $slot || '' === $base || ! isset( $slots[ $base ] ) || $offer < 1 || ! in_array( $kind, array( 'v', 'c' ), true ) || ! Offers::get( $offer ) ) {
				continue;
			}
			$key = $slot . '|' . $offer;
			if ( ! isset( $sum[ $key ] ) ) {
				$sum[ $key ] = array( $slot, $offer, 0, 0 );
			}
			++$sum[ $key ][ 'v' === $kind ? 2 : 3 ];
		}
		foreach ( $sum as $row ) {
			self::add( $row[0], $row[1], $row[2], $row[3] );
		}
		set_transient( 'autopotamus_trk_min', $minute + count( $events ), 60 );
		return $done;
	}

	/**
	 * Add to today's totals.
	 *
	 * @param string $slot   Slot id.
	 * @param int    $offer  Offer id.
	 * @param int    $views  Views to add.
	 * @param int    $clicks Clicks to add.
	 */
	public static function add( string $slot, int $offer, int $views, int $clicks ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (day, slot, offer_id, views, clicks) VALUES (%s, %s, %d, %d, %d) ON DUPLICATE KEY UPDATE views = views + VALUES(views), clicks = clicks + VALUES(clicks)', Db::table( 'advert_stats' ), gmdate( 'Y-m-d' ), $slot, $offer, $views, $clicks ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; a counter that must be written at once.
		if ( 1 === wp_rand( 1, 100 ) ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day < %s', Db::table( 'advert_stats' ), gmdate( 'Y-m-d', time() - self::KEEP_DAYS * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; old counts are dropped.
		}
	}

	/**
	 * Totals per slot and advert for the last days, most views first.
	 *
	 * @param int $days Days back.
	 * @return array<int,array{slot:string,offer_id:int,views:int,clicks:int}>
	 */
	public static function report( int $days ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT slot, offer_id, SUM(views) AS views, SUM(clicks) AS clicks FROM %i WHERE day >= %s GROUP BY slot, offer_id ORDER BY views DESC, clicks DESC LIMIT 200', Db::table( 'advert_stats' ), gmdate( 'Y-m-d', time() - max( 1, $days ) * DAY_IN_SECONDS ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, read for the report.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Views and clicks of one counted key (a slot id, or a slot id with _a or _b for a placement test) since a day.
	 *
	 * @param string $key   Counted key.
	 * @param string $since Day, Y-m-d.
	 * @return array{views:int,clicks:int}
	 */
	public static function totals( string $key, string $since ): array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT SUM(views) AS views, SUM(clicks) AS clicks FROM %i WHERE slot = %s AND day >= %s', Db::table( 'advert_stats' ), $key, $since ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, read for a placement test.
		return array(
			'views'  => (int) ( $row['views'] ?? 0 ),
			'clicks' => (int) ( $row['clicks'] ?? 0 ),
		);
	}

	/**
	 * Views today (UTC) per advert, for add-on daily caps.
	 *
	 * @return array<int,int> Advert id => views.
	 */
	public static function views_today(): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT offer_id, SUM(views) AS views FROM %i WHERE day = %s GROUP BY offer_id LIMIT 500', Db::table( 'advert_stats' ), gmdate( 'Y-m-d' ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, kept by the add-on for ten minutes.
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[ (int) $row['offer_id'] ] = (int) $row['views'];
		}
		return $out;
	}

	/**
	 * Totals per advert over all slots for the last days.
	 *
	 * @param int $days Days back.
	 * @return array<int,array{offer_id:int,views:int,clicks:int}>
	 */
	public static function by_offer( int $days ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT offer_id, SUM(views) AS views, SUM(clicks) AS clicks FROM %i WHERE day >= %s GROUP BY offer_id LIMIT 500', Db::table( 'advert_stats' ), gmdate( 'Y-m-d', time() - max( 1, $days ) * DAY_IN_SECONDS ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, read for the engine and cached by it for an hour.
		return is_array( $rows ) ? $rows : array();
	}
}
