<?php
/**
 * Earnings ledger: one row per amount earned. Every source (typed in, CSV file, AdSense, Affigato, an ability call) writes here, and the Revenue Report reads from here.
 * Amounts are stored in minor units (cents). Each currency stays separate: nothing is converted and no exchange rate is guessed.
 * Stored in the autopotamus_earnings table. Nothing here shows on the public site and no outside service is called.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class Earnings {

	public const MAX_ROWS = 50000;
	public const NOTE_MAX = 255;
	public const ORIGINS  = array( 'manual', 'csv', 'adsense', 'affigato', 'api' );

	/**
	 * Where money can come from: id => label. Add a source with the autopotamus_earning_sources filter.
	 *
	 * @return array<string,string>
	 */
	public static function sources(): array {
		$out = array(
			'adsense'  => __( 'Google AdSense', 'autopotamus' ),
			'affigato' => __( 'Affigato', 'autopotamus' ),
		);
		foreach ( Networks::catalog() as $id => $net ) {
			if ( 'other' !== $id ) {
				$out[ (string) $id ] = (string) $net['name'];
			}
		}
		$out['sponsored'] = __( 'Sponsored posts', 'autopotamus' );
		$out['direct']    = __( 'Direct deals', 'autopotamus' );
		$out['other']     = __( 'Other source', 'autopotamus' );
		$custom           = apply_filters( 'autopotamus_earning_sources', $out );
		if ( ! is_array( $custom ) ) {
			return $out;
		}
		$clean = array();
		foreach ( $custom as $id => $label ) {
			if ( is_string( $id ) && is_string( $label ) && preg_match( '/^[a-z][a-z0-9_]{1,31}$/', $id ) && '' !== trim( $label ) ) {
				$clean[ $id ] = $label;
			}
		}
		return array() !== $clean ? $clean : $out;
	}

	/**
	 * Label of a source id.
	 *
	 * @param string $id Source id.
	 */
	public static function source_label( string $id ): string {
		$all = self::sources();
		return $all[ $id ] ?? $id;
	}

	/**
	 * Turn a typed amount into minor units, or null when it is not a number with at most two decimals.
	 * Accepts "12.34", "1,234.56", "1.234,56", "12,5" and a leading minus (a refund).
	 *
	 * @param string $raw Typed amount.
	 */
	public static function parse_amount( string $raw ): ?int {
		$text = preg_replace( '/[^0-9,.\-]/', '', trim( $raw ) );
		if ( ! is_string( $text ) || '' === $text ) {
			return null;
		}
		$negative = 0 === strpos( $text, '-' );
		$text     = str_replace( '-', '', $text );
		$comma    = strrpos( $text, ',' );
		$dot      = strrpos( $text, '.' );
		if ( false !== $comma && false !== $dot ) {
			$decimal = $comma > $dot ? ',' : '.';
		} elseif ( false !== $comma ) {
			$decimal = 1 === preg_match( '/,\d{1,2}$/', $text ) && 1 === substr_count( $text, ',' ) ? ',' : '';
		} elseif ( false !== $dot ) {
			$decimal = 1 === preg_match( '/\.\d{1,2}$/', $text ) && 1 === substr_count( $text, '.' ) ? '.' : '';
		} else {
			$decimal = '';
		}
		if ( '' === $decimal ) {
			$text = str_replace( array( ',', '.' ), '', $text );
		} else {
			$other = ',' === $decimal ? '.' : ',';
			$text  = str_replace( $other, '', $text );
			$text  = str_replace( $decimal, '.', $text );
		}
		if ( ! preg_match( '/^\d{1,9}(\.\d{1,2})?$/', $text ) ) {
			return null;
		}
		$minor = (int) round( (float) $text * 100 );
		return $negative ? -$minor : $minor;
	}

	/**
	 * Clean and check one submitted earning. Returns the values to store, or an error that says what to fix.
	 *
	 * @param array $in earned_on, source, amount, currency, post_id, slot, note.
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function clean( array $in ) {
		$date = isset( $in['earned_on'] ) && is_scalar( $in['earned_on'] ) ? trim( (string) $in['earned_on'] ) : '';
		$dt   = \DateTime::createFromFormat( '!Y-m-d', $date, new \DateTimeZone( 'UTC' ) );
		if ( ! $dt || $dt->format( 'Y-m-d' ) !== $date || $date < '2000-01-01' ) {
			return new \WP_Error( 'autopotamus_earning', __( 'Enter the date the money was earned, as year-month-day.', 'autopotamus' ) );
		}
		if ( $date > gmdate( 'Y-m-d', time() + DAY_IN_SECONDS ) ) {
			return new \WP_Error( 'autopotamus_earning', __( 'That date is in the future.', 'autopotamus' ) );
		}
		$source = isset( $in['source'] ) && is_scalar( $in['source'] ) ? sanitize_key( (string) $in['source'] ) : '';
		if ( ! isset( self::sources()[ $source ] ) ) {
			return new \WP_Error( 'autopotamus_earning', __( 'Choose where the money came from.', 'autopotamus' ) );
		}
		$amount = self::parse_amount( isset( $in['amount'] ) && is_scalar( $in['amount'] ) ? (string) $in['amount'] : '' );
		if ( null === $amount ) {
			return new \WP_Error( 'autopotamus_earning', __( 'Enter the amount as a number with at most two decimals, for example 12.50. Use a minus sign for a refund.', 'autopotamus' ) );
		}
		$currency = strtoupper( (string) preg_replace( '/[^A-Za-z]/', '', isset( $in['currency'] ) && is_scalar( $in['currency'] ) ? (string) $in['currency'] : '' ) );
		$currency = '' === $currency ? 'USD' : $currency;
		if ( 3 !== strlen( $currency ) ) {
			return new \WP_Error( 'autopotamus_earning', __( 'Enter the currency as three letters, for example USD or EUR.', 'autopotamus' ) );
		}
		$post_id = isset( $in['post_id'] ) && is_scalar( $in['post_id'] ) ? absint( $in['post_id'] ) : 0;
		if ( $post_id > 0 && ! get_post( $post_id ) ) {
			return new \WP_Error( 'autopotamus_earning', __( 'There is no post with that number. Leave it empty if the money is not tied to one article.', 'autopotamus' ) );
		}
		$slot = isset( $in['slot'] ) && is_scalar( $in['slot'] ) ? sanitize_key( (string) $in['slot'] ) : '';
		if ( '' !== $slot && ! isset( Adverts::slots()[ $slot ] ) ) {
			return new \WP_Error( 'autopotamus_earning', __( 'Choose one of your advert slots, or leave it empty.', 'autopotamus' ) );
		}
		return array(
			'earned_on'    => $date,
			'source'       => $source,
			'amount_minor' => $amount,
			'currency'     => $currency,
			'post_id'      => $post_id,
			'slot'         => $slot,
			'note'         => trim( mb_substr( sanitize_text_field( isset( $in['note'] ) && is_scalar( $in['note'] ) ? (string) $in['note'] : '' ), 0, self::NOTE_MAX ) ),
		);
	}

	/**
	 * Add one earning from any source. A row with the same origin and outside key is skipped, so a file can be imported twice safely.
	 *
	 * @param array       $in      Submitted values (see clean()).
	 * @param string      $origin  One of ORIGINS.
	 * @param string|null $ext_key Key from the outside system (a report row id or a hash of the row), or null for typed rows.
	 * @return int|\WP_Error The new id. The error code autopotamus_earning_dup means the row was already there.
	 */
	public static function add( array $in, string $origin = 'manual', ?string $ext_key = null ) {
		global $wpdb;
		$row = self::clean( $in );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		$origin = in_array( $origin, self::ORIGINS, true ) ? $origin : 'api';
		if ( null !== $ext_key ) {
			$ext_key = substr( sanitize_text_field( $ext_key ), 0, 64 );
			$ext_key = '' === $ext_key ? null : $ext_key;
		}
		if ( null !== $ext_key && (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE origin = %s AND ext_key = %s', Db::table( 'earnings' ), $origin, $ext_key ) ) > 0 ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
			return new \WP_Error( 'autopotamus_earning_dup', __( 'That row was already added.', 'autopotamus' ) );
		}
		if ( self::count() >= self::MAX_ROWS ) {
			/* translators: %d: most rows. */
			return new \WP_Error( 'autopotamus_earning', sprintf( __( 'The ledger holds up to %d rows. Export it as CSV and remove old rows first.', 'autopotamus' ), self::MAX_ROWS ) );
		}
		$data = array_merge( $row, array( 'created_at' => gmdate( 'Y-m-d H:i:s' ), 'origin' => $origin, 'ext_key' => $ext_key ) );
		$ok   = $wpdb->insert( Db::table( 'earnings' ), $data, array( '%s', '%s', '%d', '%s', '%d', '%s', '%s', '%s', '%s', '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- own table.
		return $ok ? (int) $wpdb->insert_id : new \WP_Error( 'autopotamus_earning', __( 'The earning could not be saved.', 'autopotamus' ) );
	}

	/**
	 * Change a typed or imported row. Origin and outside key stay as they were.
	 *
	 * @param int   $id Row id.
	 * @param array $in Submitted values (see clean()).
	 * @return int|\WP_Error The id.
	 */
	public static function update( int $id, array $in ) {
		global $wpdb;
		if ( ! self::get( $id ) ) {
			return new \WP_Error( 'autopotamus_earning', __( 'That earning no longer exists.', 'autopotamus' ) );
		}
		$row = self::clean( $in );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		$wpdb->update( Db::table( 'earnings' ), $row, array( 'id' => $id ), array( '%s', '%s', '%d', '%s', '%d', '%s', '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return $id;
	}

	/**
	 * Remove one row for good. The screen asks for a second click first.
	 *
	 * @param int $id Row id.
	 */
	public static function delete( int $id ): bool {
		global $wpdb;
		if ( ! self::get( $id ) ) {
			return false;
		}
		$wpdb->delete( Db::table( 'earnings' ), array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return true;
	}

	/**
	 * One row by id, or null.
	 *
	 * @param int $id Row id.
	 * @return array<string,mixed>|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;
		$row = $id > 0 ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Db::table( 'earnings' ), $id ), ARRAY_A ) : null; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Number of rows in the ledger.
	 */
	public static function count(): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Db::table( 'earnings' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, admin list.
	}

	/**
	 * One page of rows, newest date first.
	 *
	 * @param int $page     Page number from 1.
	 * @param int $per_page Rows per page.
	 * @return array<int,array<string,mixed>>
	 */
	public static function page( int $page, int $per_page ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY earned_on DESC, id DESC LIMIT %d OFFSET %d', Db::table( 'earnings' ), $per_page, max( 0, ( max( 1, $page ) - 1 ) * $per_page ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, admin list.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * First day of a period that ends today (UTC), as Y-m-d.
	 *
	 * @param int $days Number of days.
	 */
	public static function since( int $days ): string {
		return gmdate( 'Y-m-d', time() - max( 1, $days - 1 ) * DAY_IN_SECONDS );
	}

	/**
	 * Total and number of rows per currency for a period.
	 *
	 * @param int $days Number of days.
	 * @return array<string,array{amount:int,count:int}> Currency => totals, biggest first.
	 */
	public static function totals( int $days ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT currency, SUM(amount_minor) AS amount, COUNT(*) AS n FROM %i WHERE earned_on >= %s GROUP BY currency ORDER BY amount DESC', Db::table( 'earnings' ), self::since( $days ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, report.
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[ (string) $row['currency'] ] = array(
				'amount' => (int) $row['amount'],
				'count'  => (int) $row['n'],
			);
		}
		return $out;
	}

	/**
	 * Totals grouped by source, article or advert slot, per currency.
	 *
	 * @param string $dim   source, post or slot.
	 * @param int    $days  Number of days.
	 * @param int    $limit Most rows.
	 * @return array<int,array{key:string,currency:string,amount:int,count:int}>
	 */
	public static function by( string $dim, int $days, int $limit = 50 ): array {
		global $wpdb;
		$columns = array(
			'source' => 'source',
			'post'   => 'post_id',
			'slot'   => 'slot',
		);
		if ( ! isset( $columns[ $dim ] ) ) {
			return array();
		}
		$extra = 'source' === $dim ? '' : ( 'post' === $dim ? ' AND post_id > 0' : " AND slot <> ''" );
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT %i AS k, currency, SUM(amount_minor) AS amount, COUNT(*) AS n FROM %i WHERE earned_on >= %s' . $extra . ' GROUP BY %i, currency ORDER BY amount DESC LIMIT %d', $columns[ $dim ], Db::table( 'earnings' ), self::since( $days ), $columns[ $dim ], max( 1, $limit ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table, fixed text from a short list.
		$out   = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[] = array(
				'key'      => (string) $row['k'],
				'currency' => (string) $row['currency'],
				'amount'   => (int) $row['amount'],
				'count'    => (int) $row['n'],
			);
		}
		return $out;
	}

	/**
	 * Hook registration: the add-earning ability.
	 */
	public static function init(): void {
		add_filter( 'autopotamus_abilities', array( self::class, 'register' ) );
		add_filter( 'autopotamus_approval_hint', array( self::class, 'approval_hint' ), 10, 2 );
	}

	/**
	 * A line under an earning request in the Approval Queue: the source name is typed by the sender and is not checked.
	 *
	 * @param mixed  $hint    Hint so far.
	 * @param string $ability Ability id.
	 */
	public static function approval_hint( $hint, $ability ): string {
		if ( 'earning_add' === $ability ) {
			return __( 'The source name is text typed by the sender. Autopotamus does not check it against a network or a payment.', 'autopotamus' );
		}
		return is_string( $hint ) ? $hint : '';
	}

	/**
	 * Add the earning ability to the registry. Medium risk: a call from outside (REST or MCP) waits in the Approval Queue unless Autopilot lets it through.
	 *
	 * @param mixed $defs Registered abilities.
	 */
	public static function register( $defs ): array {
		$defs = is_array( $defs ) ? $defs : array();
		return $defs + array(
			'earning_add' => array(
				'label'    => __( 'Add an earning', 'autopotamus' ),
				'callback' => array( self::class, 'ability_add' ),
				'preview'  => array( self::class, 'ability_preview' ),
				'risk'     => 'medium',
				'ai'       => false,
			),
		);
	}

	/**
	 * Input of the earning ability: earned_on (or date, default today), source, amount, currency, post_id, slot, note.
	 *
	 * @param array $input Ability input.
	 * @return array<string,mixed>
	 */
	private static function ability_input( array $input ): array {
		if ( empty( $input['earned_on'] ) ) {
			$input['earned_on'] = isset( $input['date'] ) && is_scalar( $input['date'] ) ? (string) $input['date'] : gmdate( 'Y-m-d' );
		}
		return $input;
	}

	/**
	 * Ability earning_add.
	 *
	 * @param array $input earned_on or date, source, amount, currency, post_id, slot, note.
	 * @return array|\WP_Error
	 */
	public static function ability_add( array $input ) {
		$in  = self::ability_input( $input );
		$id  = self::add( $in, 'api', isset( $input['key'] ) && is_scalar( $input['key'] ) ? (string) $input['key'] : null );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$row = self::get( $id );
		return array(
			'id'      => $id,
			/* translators: 1: amount, 2: source, 3: date. */
			'summary' => sprintf( __( 'Added %1$s from %2$s for %3$s.', 'autopotamus' ), self::format( (int) $row['amount_minor'], (string) $row['currency'] ), self::source_label( (string) $row['source'] ), (string) $row['earned_on'] ),
		);
	}

	/**
	 * What the Approval Queue shows before the earning is added.
	 *
	 * @param array $input Ability input.
	 * @return array{before:string,after:string}
	 */
	public static function ability_preview( array $input ): array {
		$row = self::clean( self::ability_input( $input ) );
		return array(
			'before' => '',
			'after'  => is_wp_error( $row ) ? $row->get_error_message() : self::format( (int) $row['amount_minor'], (string) $row['currency'] ) . ' ' . self::source_label( (string) $row['source'] ) . ' ' . (string) $row['earned_on'],
		);
	}

	/**
	 * Rows of a period for a report, oldest first.
	 *
	 * @param int $days  Number of days.
	 * @param int $limit Most rows.
	 * @return array<int,array<string,mixed>>
	 */
	public static function ledger( int $days, int $limit = 5000 ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE earned_on >= %s ORDER BY earned_on ASC, id ASC LIMIT %d', Db::table( 'earnings' ), self::since( $days ), max( 1, $limit ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own table, report.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Money as text: currency code, then the amount with two decimals, for example "USD 12.50" or "USD -3.00".
	 *
	 * @param int    $minor    Amount in minor units.
	 * @param string $currency Three-letter code.
	 */
	public static function format( int $minor, string $currency ): string {
		return $currency . ' ' . ( $minor < 0 ? '-' : '' ) . number_format_i18n( abs( $minor ) / 100, 2 );
	}
}
