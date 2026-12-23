<?php
/**
 * Reports > Revenue Report: earnings by source, article and advert slot for 7, 30 or 90 days. Reads the earnings ledger only.
 * Each currency is shown on its own. Earnings per 1,000 views appear only for slots that have counted views.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Adverts;
use Autopotamus\Core\AdvertStats;
use Autopotamus\Core\Earnings;
use Autopotamus\Core\Reports;

defined( 'ABSPATH' ) || exit;

final class RevenueReportPage {

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		$days = isset( $_GET['days'] ) ? absint( wp_unslash( $_GET['days'] ) ) : 30; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice of period.
		$days = in_array( $days, Reports::PERIODS, true ) ? $days : 30;
		$tabs = array();
		foreach ( Reports::PERIODS as $period ) {
			/* translators: %d: number of days. */
			$tabs[ (string) $period ] = array( sprintf( _n( 'Last %d day', 'Last %d days', $period, 'autopotamus' ), $period ), add_query_arg( 'days', (string) $period, remove_query_arg( 'days' ) ) );
		}
		Ui::sub_tabs(
			$tabs,
			(string) $days,
			static function () use ( $days ): void {
				self::body( $days );
			},
			__( 'Period', 'autopotamus' )
		);
	}

	/**
	 * The cards of one period.
	 *
	 * @param int $days Period.
	 */
	private static function body( int $days ): void {
		$totals = Earnings::totals( $days );
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Earned', 'autopotamus' ), '', 'info', Menu::url( 'rev_earnings' ) );
		if ( ! $totals ) {
			echo '<p class="ap-muted">' . esc_html__( 'No earnings in this period. Add them under Revenue Manager, Earnings.', 'autopotamus' ) . '</p></div>';
			return;
		}
		echo '<ul class="ap-list">';
		foreach ( $totals as $currency => $t ) {
			/* translators: %d: number of earnings. */
			echo '<li><strong>' . esc_html( Earnings::format( $t['amount'], $currency ) ) . '</strong> <span class="ap-muted">' . esc_html( sprintf( _n( 'from %d entry', 'from %d entries', $t['count'], 'autopotamus' ), $t['count'] ) ) . '</span></li>';
		}
		echo '</ul></div>';
		self::group_table( __( 'By source', 'autopotamus' ), __( 'Source', 'autopotamus' ), Earnings::by( 'source', $days ), static function ( string $key ): string {
			return Earnings::source_label( $key );
		} );
		self::group_table( __( 'By article', 'autopotamus' ), __( 'Article', 'autopotamus' ), Earnings::by( 'post', $days ), static function ( string $key ): string {
			$title = wp_strip_all_tags( get_the_title( (int) $key ) );
			return '' !== $title ? $title : __( '(deleted post)', 'autopotamus' );
		} );
		self::slots( $days );
		echo '<p><a href="' . esc_url( Menu::url( 'report_export' ) ) . '">' . esc_html__( 'Download this report as CSV', 'autopotamus' ) . '</a></p>';
	}

	/**
	 * One table of totals.
	 *
	 * @param string   $title   Card title.
	 * @param string   $label   First column heading.
	 * @param array    $rows    Rows from Earnings::by().
	 * @param callable $name_of Turns a key into text.
	 */
	private static function group_table( string $title, string $label, array $rows, callable $name_of ): void {
		if ( ! $rows ) {
			return;
		}
		echo '<div class="ap-card">';
		Ui::card_head( $title );
		echo '<table class="ap-table"><thead><tr><th scope="col">' . esc_html( $label ) . '</th><th scope="col" class="ap-num">' . esc_html__( 'Earned', 'autopotamus' ) . '</th><th scope="col" class="ap-num">' . esc_html__( 'Entries', 'autopotamus' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr><td>' . esc_html( call_user_func( $name_of, $row['key'] ) ) . '</td><td class="ap-num">' . esc_html( Earnings::format( $row['amount'], $row['currency'] ) ) . '</td><td class="ap-num">' . esc_html( number_format_i18n( $row['count'] ) ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Earnings per advert slot, with earnings per 1,000 views when views were counted.
	 *
	 * @param int $days Period.
	 */
	private static function slots( int $days ): void {
		$rows = Earnings::by( 'slot', $days );
		if ( ! $rows ) {
			return;
		}
		$slots = Adverts::slots();
		$since = Earnings::since( $days );
		echo '<div class="ap-card">';
		Ui::card_head( __( 'By advert slot', 'autopotamus' ), AdvertStats::enabled() ? __( 'Counting is on', 'autopotamus' ) : __( 'Counting is off', 'autopotamus' ), AdvertStats::enabled() ? 'ok' : 'warn', Menu::url( 'rev_settings' ) );
		echo '<table class="ap-table"><thead><tr><th scope="col">' . esc_html__( 'Slot', 'autopotamus' ) . '</th><th scope="col" class="ap-num">' . esc_html__( 'Earned', 'autopotamus' ) . '</th><th scope="col" class="ap-num">' . esc_html__( 'Views', 'autopotamus' ) . '</th><th scope="col" class="ap-num">' . esc_html__( 'Per 1,000 views', 'autopotamus' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$views = AdvertStats::totals( $row['key'], $since )['views'];
			$rpm   = $views > 0 ? Earnings::format( (int) round( $row['amount'] * 1000 / $views ), $row['currency'] ) : "\xE2\x80\x94";
			echo '<tr><td>' . esc_html( (string) ( $slots[ $row['key'] ]['name'] ?? $row['key'] ) ) . '</td><td class="ap-num">' . esc_html( Earnings::format( $row['amount'], $row['currency'] ) ) . '</td><td class="ap-num">' . esc_html( $views > 0 ? number_format_i18n( $views ) : "\xE2\x80\x94" ) . '</td><td class="ap-num">' . esc_html( $rpm ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}
}
