<?php
/**
 * Reports > Export: download a report as CSV. Totals only.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;
use Autopotamus\Core\Reports;

defined( 'ABSPATH' ) || exit;

final class ReportExportPage {

	public const ACTION = 'autopotamus_report_export';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Send the file.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$id   = isset( $_POST['report'] ) ? sanitize_key( wp_unslash( $_POST['report'] ) ) : '';
		$days = isset( $_POST['days'] ) ? absint( $_POST['days'] ) : 30;
		$data = isset( Reports::catalog()[ $id ] ) ? Reports::build( $id, $days ) : null;
		if ( null === $data ) {
			Notices::flash( 'error', __( 'Choose one of the reports in the list.', 'autopotamus' ) );
			wp_safe_redirect( Menu::url( 'report_export' ) );
			exit;
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="autopotamus-' . $id . '-' . gmdate( 'Y-m-d' ) . '.csv"' );
		echo "\xEF\xBB\xBF" . Reports::csv( $data['header'], $data['rows'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV file, not HTML.
		exit;
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		Notices::show();
		echo '<div class="ap-card">';
		Ui::card_head( __( 'Download a report', 'autopotamus' ), 'CSV', 'info' );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		wp_nonce_field( self::ACTION );
		echo '<p><label for="ap-rx-report">' . esc_html__( 'Report', 'autopotamus' ) . '</label><br /><select id="ap-rx-report" name="report">';
		foreach ( Reports::catalog() as $id => $label ) {
			echo '<option value="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select></p><p><label for="ap-rx-days">' . esc_html__( 'Period', 'autopotamus' ) . '</label><br /><select id="ap-rx-days" name="days">';
		foreach ( Reports::PERIODS as $period ) {
			/* translators: %d: number of days. */
			echo '<option value="' . esc_attr( (string) $period ) . '"' . selected( 30, $period, false ) . '>' . esc_html( sprintf( _n( 'Last %d day', 'Last %d days', $period, 'autopotamus' ), $period ) ) . '</option>';
		}
		echo '</select></p>';
		echo '<p class="ap-muted">' . esc_html__( 'A report holds totals only: no email addresses and no names. To export your contacts, use Leads, Import and Export. Article performance always shows the latest 28 days from your Search Console and ignores the period.', 'autopotamus' ) . '</p>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Download CSV', 'autopotamus' ) . '</button></p></form></div>';
	}
}
