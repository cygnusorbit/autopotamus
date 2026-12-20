<?php
/**
 * Reports > Lead Report: leads by day, article, keyword and source for 7, 30 or 90 days.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Leads;

defined( 'ABSPATH' ) || exit;

final class LeadReportPage {

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		$days = isset( $_GET['days'] ) ? absint( wp_unslash( $_GET['days'] ) ) : 30; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice of period.
		$days = in_array( $days, array( 7, 30, 90 ), true ) ? $days : 30;
		$tabs = array();
		foreach ( array( 7, 30, 90 ) as $period ) {
			/* translators: %d: number of days. */
			$tabs[ (string) $period ] = array( sprintf( _n( 'Last %d day', 'Last %d days', $period, 'autopotamus' ), $period ), add_query_arg( 'days', (string) $period, remove_query_arg( 'days' ) ) );
		}
		Ui::sub_tabs(
			$tabs,
			(string) $days,
			static function () use ( $days ): void {
				ModulePage::lead_tables( $days );
				self::sources( $days );
				echo '<p><a href="' . esc_url( Menu::url( 'report_export' ) ) . '">' . esc_html__( 'Download this report as CSV', 'autopotamus' ) . '</a></p>';
			},
			__( 'Period', 'autopotamus' )
		);
	}

	/**
	 * Where the leads of the period came from.
	 *
	 * @param int $days Period.
	 */
	private static function sources( int $days ): void {
		$rows = Leads::sources( $days, 10 );
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Leads by source', 'autopotamus' ), '', 'info' );
		if ( ! $rows ) {
			echo '<p class="ap-muted">' . esc_html__( 'No new leads in this period.', 'autopotamus' ) . '</p></div>';
			return;
		}
		echo '<table class="ap-table"><thead><tr><th scope="col">' . esc_html__( 'Source', 'autopotamus' ) . '</th><th scope="col">' . esc_html__( 'Medium', 'autopotamus' ) . '</th><th scope="col" class="ap-num">' . esc_html__( 'Leads', 'autopotamus' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr><td>' . esc_html( '' !== $row['source'] ? $row['source'] : __( '(direct or untagged)', 'autopotamus' ) ) . '</td><td>' . esc_html( $row['medium'] ) . '</td><td class="ap-num">' . esc_html( number_format_i18n( $row['count'] ) ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}
}
