<?php
/**
 * Earnings source: the Affigato program on this same site.
 * Reads the stored referral rows of Affigato (its own database table) and turns approved and paid ones into ledger rows.
 * No Affigato class is called, nothing is sent outside this site, and nothing is added until the owner presses the button.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core;

defined( 'ABSPATH' ) || exit;

final class EarningsAffigato {

	/** Rows read per press, so a very large program is added in a few presses. */
	public const BATCH = 500;

	/**
	 * Name of Affigato's referral table on this site.
	 */
	private static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'affigato_referrals';
	}

	/**
	 * Whether Affigato's referral table exists here.
	 */
	public static function available(): bool {
		global $wpdb;
		$table = self::table();
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- reads the table list once.
	}

	/**
	 * Approved and paid referrals that are not in the ledger yet, oldest first.
	 *
	 * @param int $limit Most rows.
	 * @return array<int,array<string,mixed>>
	 */
	private static function waiting( int $limit ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT r.id, r.created_at, r.amount, r.commission, r.currency, r.description FROM %i r LEFT JOIN %i e ON e.origin = 'affigato' AND e.ext_key = CAST(r.id AS CHAR) WHERE r.status IN ('approved','paid') AND e.id IS NULL ORDER BY r.id ASC LIMIT %d", self::table(), Db::table( 'earnings' ), max( 1, $limit ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- reads another plugin's table on this site.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * What a press would add: count and net amount per currency, and rows that cannot be added.
	 *
	 * @return array{count:int,more:bool,totals:array<string,int>,no_currency:int}
	 */
	public static function preview(): array {
		$out = array( 'count' => 0, 'more' => false, 'totals' => array(), 'no_currency' => 0 );
		if ( ! self::available() ) {
			return $out;
		}
		$rows        = self::waiting( self::BATCH + 1 );
		$out['more'] = count( $rows ) > self::BATCH;
		foreach ( array_slice( $rows, 0, self::BATCH ) as $row ) {
			$currency = strtoupper( trim( (string) $row['currency'] ) );
			if ( ! preg_match( '/^[A-Z]{3}$/', $currency ) ) {
				++$out['no_currency'];
				continue;
			}
			$out['totals'][ $currency ] = ( $out['totals'][ $currency ] ?? 0 ) + self::net_minor( $row );
			++$out['count'];
		}
		return $out;
	}

	/**
	 * Net amount of one referral in minor units: the sale minus the commission owed to the affiliate.
	 *
	 * @param array<string,mixed> $row Referral row.
	 */
	private static function net_minor( array $row ): int {
		return (int) round( ( (float) $row['amount'] - (float) $row['commission'] ) * 100 );
	}

	/**
	 * Add the waiting referrals to the ledger.
	 *
	 * @return array{added:int,failed:int,no_currency:int}
	 */
	public static function sync(): array {
		$out = array( 'added' => 0, 'failed' => 0, 'no_currency' => 0 );
		if ( ! self::available() ) {
			return $out;
		}
		foreach ( self::waiting( self::BATCH ) as $row ) {
			$currency = strtoupper( trim( (string) $row['currency'] ) );
			if ( ! preg_match( '/^[A-Z]{3}$/', $currency ) ) {
				++$out['no_currency'];
				continue;
			}
			$minor  = self::net_minor( $row );
			$added  = Earnings::add(
				array(
					'earned_on' => substr( (string) $row['created_at'], 0, 10 ),
					'source'    => 'affigato',
					'amount'    => ( $minor < 0 ? '-' : '' ) . intdiv( abs( $minor ), 100 ) . '.' . str_pad( (string) ( abs( $minor ) % 100 ), 2, '0', STR_PAD_LEFT ),
					'currency'  => $currency,
					/* translators: %d: Affigato referral number. */
					'note'      => sprintf( __( 'Affigato referral #%d', 'autopotamus' ), (int) $row['id'] ),
				),
				'affigato',
				(string) (int) $row['id']
			);
			if ( is_wp_error( $added ) ) {
				++$out['failed'];
			} else {
				++$out['added'];
			}
		}
		return $out;
	}
}
